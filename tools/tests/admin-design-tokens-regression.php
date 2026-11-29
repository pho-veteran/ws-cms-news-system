<?php
/**
 * Admin design-token regression (EPIC #61, docs/plans/cms-visual-parity.md section 6).
 *
 * Reads the frontmatter of DESIGN.md and the PGDS admin CSS (wp-content/themes/pgds/assets/admin/*.css)
 * and checks that every colour, radius and spacing token exists as a `--pgds-*` custom property
 * with exactly the DESIGN.md value, that the font stack starts with Inter, and that the CSS uses no
 * hex colour outside the DESIGN.md palette.
 *
 * Plain PHP, no WordPress: it needs the repository checkout (DESIGN.md is not synced into the
 * containers). Run from the repository root:
 *
 *   php tools/tests/admin-design-tokens-regression.php
 */

if ( ! defined( 'ABSPATH' ) && 'cli' !== PHP_SAPI ) {
	exit;
}

$root     = dirname( __DIR__, 2 );
$failures = 0;
$check    = static function ( $condition, $message ) use ( &$failures ) {
	echo ( $condition ? 'PASS: ' : 'FAIL: ' ) . $message . PHP_EOL;
	if ( ! $condition ) {
		++$failures;
	}
};

/**
 * Normalize a CSS value for comparison: lower case, no spaces, `.45` → `0.45`, `#fff` → `#ffffff`.
 */
$normalize = static function ( $value ) {
	$value = strtolower( trim( (string) $value, " \t\"'" ) );
	$value = preg_replace( '/\s+/', '', $value );
	$value = preg_replace( '/(?<![\d.])\.(\d)/', '0.$1', $value );
	if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m ) ) {
		$value = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
	}

	return $value;
};

/* ---- DESIGN.md frontmatter (the subset this test needs: two-level `key: value` maps). ---- */
// The checkout keeps DESIGN.md at the root; infra/local/sync.sh copies it next to tools/ in the containers.
$design_file = is_readable( $root . '/DESIGN.md' ) ? $root . '/DESIGN.md' : dirname( __DIR__ ) . '/DESIGN.md';
$design      = (string) @file_get_contents( $design_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
$check( '' !== $design, 'DESIGN.md is readable' );
$tokens = array();
if ( preg_match( '/\A---\R(.*?)\R---\R/s', $design, $match ) ) {
	$section = '';
	$group   = '';
	foreach ( preg_split( '/\R/', $match[1] ) as $line ) {
		if ( preg_match( '/^([a-z][\w-]*):\s*$/i', $line, $m ) ) {
			$section = $m[1];
			$group   = '';
			continue;
		}
		if ( preg_match( '/^  ([\w-]+):\s*$/', $line, $m ) ) {
			$group = $m[1];
			continue;
		}
		if ( preg_match( '/^  ([\w-]+):\s*(.+)$/', $line, $m ) ) {
			$tokens[ $section ][ $m[1] ] = trim( $m[2], " \"'" );
			continue;
		}
		if ( $group && preg_match( '/^    ([\w-]+):\s*(.+)$/', $line, $m ) ) {
			$tokens[ $section ][ $group ][ $m[1] ] = trim( $m[2], " \"'" );
		}
	}
}
$check( ! empty( $tokens['colors'] ) && ! empty( $tokens['rounded'] ) && ! empty( $tokens['spacing'] ), 'DESIGN.md frontmatter has colors, rounded and spacing' );

/* ---- PGDS admin CSS. ---- */
$files = glob( $root . '/wp-content/themes/pgds/assets/admin/*.css' );
$check( (bool) $files, 'admin CSS files exist under assets/admin/' );
$css = '';
foreach ( (array) $files as $file ) {
	$css .= "\n" . file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
}
$css = preg_replace( '#/\*.*?\*/#s', '', $css );

$props = array();
if ( preg_match_all( '/:root\s*\{([^}]*)\}/', $css, $blocks ) ) {
	foreach ( $blocks[1] as $block ) {
		if ( preg_match_all( '/--pgds-([\w-]+)\s*:\s*([^;]+);/', $block, $decls, PREG_SET_ORDER ) ) {
			foreach ( $decls as $decl ) {
				if ( ! isset( $props[ $decl[1] ] ) ) {
					$props[ $decl[1] ] = trim( $decl[2] );
				}
			}
		}
	}
}
$resolve = static function ( $name ) use ( &$resolve, $props ) {
	static $depth = 0;
	if ( ! isset( $props[ $name ] ) || $depth > 10 ) {
		return null;
	}
	$value = $props[ $name ];
	if ( preg_match( '/^var\(\s*--pgds-([\w-]+)\s*\)$/', $value, $m ) ) {
		++$depth;
		$value = $resolve( $m[1] );
		--$depth;
	}

	return $value;
};

$expect = array();
foreach ( (array) ( $tokens['colors'] ?? array() ) as $key => $value ) {
	$expect[ $key ] = $value;
}
foreach ( (array) ( $tokens['rounded'] ?? array() ) as $key => $value ) {
	$expect[ 'r-' . $key ] = $value;
}
foreach ( (array) ( $tokens['spacing'] ?? array() ) as $key => $value ) {
	$expect[ $key ] = $value;
}
foreach ( $expect as $name => $value ) {
	$actual = $resolve( $name );
	$check( null !== $actual && $normalize( $actual ) === $normalize( $value ), sprintf( '--pgds-%s is %s (got %s)', $name, $value, null === $actual ? 'nothing' : $actual ) );
}

/* ---- Typography. ---- */
$font = (string) $resolve( 'font' );
$check( 0 === strpos( ltrim( $font, " \"'" ), 'Inter' ), '--pgds-font starts with Inter (got ' . $font . ')' );
$design_font = (string) ( $tokens['typography']['body']['fontFamily'] ?? '' );
$check( 0 === strpos( $design_font, 'Inter' ), 'DESIGN.md body font starts with Inter' );
$check( (bool) preg_match( '/body\.pgds-shell[^{]*\{[^}]*font-family:\s*var\(--pgds-font\)/', $css ), 'the PGDS shell body uses --pgds-font' );
foreach ( array( 'fs-xs' => '12px', 'fs-sm' => '13px', 'fs-md' => '14px', 'fs-lg' => '16px', 'fs-xl' => '18px', 'fs-2xl' => '24px' ) as $name => $size ) {
	$check( $size === $resolve( $name ), sprintf( '--pgds-%s is %s', $name, $size ) );
}

/* ---- Status dots and control heights (cms-visual-parity.md section 5). ---- */
$status_dots = array(
	'st-draft'       => '#a1a1aa',
	'st-returned'    => '#dc2626',
	'st-pending'     => '#d97706',
	'st-ready'       => '#2563eb',
	'st-future'      => '#7c3aed',
	'st-publish'     => '#16a34a',
	'st-unpublished' => '#3f3f46',
	'st-trash'       => '#d4d4d8',
);
foreach ( $status_dots as $name => $value ) {
	$actual = $resolve( $name );
	$check( null !== $actual && $normalize( $actual ) === $value, sprintf( '--pgds-%s is %s (got %s)', $name, $value, null === $actual ? 'nothing' : $actual ) );
}
foreach ( array( 'control-h' => '36px', 'control-h-sm' => '32px', 'topbar-h' => '56px', 'rail-w' => '240px' ) as $name => $size ) {
	$check( $size === $resolve( $name ), sprintf( '--pgds-%s is %s', $name, $size ) );
}

/* ---- Closed palette: hex colours outside :root must be DESIGN.md colours. ---- */
$palette = array();
foreach ( (array) ( $tokens['colors'] ?? array() ) as $value ) {
	$palette[ $normalize( $value ) ] = true;
}
$outside = preg_replace( '/:root\s*\{[^}]*\}/', '', $css );
preg_match_all( '/#[0-9a-fA-F]{3,8}\b/', $outside, $hexes );
$stray = array();
foreach ( array_unique( $hexes[0] ) as $hex ) {
	if ( ! isset( $palette[ $normalize( $hex ) ] ) ) {
		$stray[] = $hex;
	}
}
$check( ! $stray, 'admin CSS uses only DESIGN.md colours outside :root' . ( $stray ? ' (stray: ' . implode( ', ', $stray ) . ')' : '' ) );

if ( $failures ) {
	echo sprintf( 'Admin design token regressions: %d failure(s).', $failures ) . PHP_EOL;
	exit( 1 );
}
echo 'Success: Admin design token regressions passed.' . PHP_EOL;
