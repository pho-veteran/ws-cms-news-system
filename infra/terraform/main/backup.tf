/**
 * Daily EBS snapshots of the origin, kept for one week.
 *
 * Amazon Data Lifecycle Manager takes the snapshots from the AWS side: nothing runs on the
 * instance, so the small t4g origin spends no CPU, memory or disk I/O on backups. The
 * policy targets the instance by tag and snapshots every attached volume (the root volume
 * holds the WordPress database, uploads and configuration).
 *
 * The snapshots are crash-consistent, like a power cut: MariaDB (InnoDB) recovers on
 * start. Restore steps are in RUNBOOK.md ("Backup and restore").
 */

data "aws_iam_policy_document" "dlm_assume" {
  statement {
    effect  = "Allow"
    actions = ["sts:AssumeRole"]

    principals {
      type        = "Service"
      identifiers = ["dlm.amazonaws.com"]
    }
  }
}

resource "aws_iam_role" "dlm" {
  count = local.ec2_instances

  name               = "pgds-dlm-snapshots"
  path               = "/pgds/"
  assume_role_policy = data.aws_iam_policy_document.dlm_assume.json
}

resource "aws_iam_role_policy_attachment" "dlm" {
  count = local.ec2_instances

  role       = aws_iam_role.dlm[0].name
  policy_arn = "arn:aws:iam::aws:policy/service-role/AWSDataLifecycleManagerServiceRole"
}

resource "aws_dlm_lifecycle_policy" "daily" {
  count = local.ec2_instances

  # DLM accepts only letters, digits, spaces, hyphens and underscores here.
  description        = "pgds origin daily snapshots kept ${var.backup_retain_days} days"
  execution_role_arn = aws_iam_role.dlm[0].arn
  state              = "ENABLED"

  policy_details {
    resource_types = ["INSTANCE"]

    target_tags = {
      Backup = local.backup_tag
    }

    schedule {
      name      = "daily"
      copy_tags = true

      create_rule {
        interval      = 24
        interval_unit = "HOURS"
        times         = [var.backup_time_utc]
      }

      retain_rule {
        count = var.backup_retain_days
      }

      tags_to_add = {
        SnapshotCreator = "pgds-dlm"
      }
    }
  }

  depends_on = [aws_iam_role_policy_attachment.dlm]
}

locals {
  # Tag that opts an instance into the daily policy (set on aws_instance.app in ec2.tf).
  backup_tag = "pgds-daily"
}
