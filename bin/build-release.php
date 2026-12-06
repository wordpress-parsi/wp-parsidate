#!/usr/bin/env php
<?php
/**
 * Build a WordPress.org SVN-ready release directory.
 *
 * Usage:
 *   php bin/build-release.php [version] [--output=dist] [--force] [--no-zip]
 *
 * The version defaults to the "Version:" header in wp-parsidate.php. It must
 * match "Stable tag:" and have a "= version =" changelog section in readme.txt.
 *
 * Only files tracked by Git are copied, filtered by .distignore. Development
 * Composer packages are removed in the staging copy, never in the working
 * tree, because vendor/ is committed and its autoloader loads PHPUnit on every
 * request. composer.json and composer.lock stay in the build, as the
 * WordPress.org plugin team recommends.
 *
 * The build is written to dist/<version>/ (copy its contents into the SVN tag)
 * and dist/wp-parsidate-<version>.zip (installable test build).
 */

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "This script must be run from the command line.\n" );
	exit( 1 );
}

$root      = dirname( __DIR__ );
$distBase  = $root . '/dist';
$version   = null;
$force     = false;
$buildZip  = true;
$outputDir = null;

/**
 * Print a line to stdout.
 *
 * @param string $message Message.
 */
function out( $message = '' ) {
	fwrite( STDOUT, $message . PHP_EOL );
}

/**
 * Abort the build.
 *
 * @param string $message Error message.
 */
function fail( $message ) {
	fwrite( STDERR, 'Error: ' . $message . PHP_EOL );
	exit( 1 );
}

/**
 * Run a command and return its exit code, stdout and stderr.
 *
 * @param string      $command Command line.
 * @param string|null $cwd     Working directory.
 * @param string      $stdout  Captured stdout.
 * @param string      $stderr  Captured stderr.
 *
 * @return int Exit code.
 */
function run_command( $command, $cwd, &$stdout, &$stderr ) {
	// Redirect stderr into stdout. Reading two pipes sequentially can deadlock
	// when the child fills the stderr buffer while we wait on stdout (Composer
	// writes progress there).
	$descriptors = array(
		1 => array( 'pipe', 'w' ),
		2 => array( 'redirect', 1 ),
	);

	$process = proc_open( $command, $descriptors, $pipes, $cwd );
	if ( ! is_resource( $process ) ) {
		$stdout = '';
		$stderr = 'Could not start the command.';

		return 1;
	}

	$stdout = stream_get_contents( $pipes[1] );
	$stderr = '';
	fclose( $pipes[1] );

	return proc_close( $process );
}

/**
 * Combine command output for error messages.
 *
 * @param string $stdout Captured stdout (stderr is merged into it).
 * @param string $stderr Captured stderr.
 *
 * @return string
 */
function command_output( $stdout, $stderr ) {
	return trim( $stdout . "\n" . $stderr );
}

/**
 * Read the plugin version from the main plugin file.
 *
 * @param string $file Plugin file.
 *
 * @return string
 */
function read_plugin_version( $file ) {
	$contents = file_get_contents( $file );
	if ( preg_match( '/^\s*\*\s*Version:\s*([0-9A-Za-z._-]+)\s*$/mi', $contents, $matches ) ) {
		return $matches[1];
	}

	fail( 'Could not find a "Version:" header in ' . $file );
}

/**
 * Read the stable tag from readme.txt.
 *
 * @param string $file readme.txt path.
 *
 * @return string
 */
function read_stable_tag( $file ) {
	$contents = file_get_contents( $file );
	if ( preg_match( '/^Stable tag:\s*([0-9A-Za-z._-]+)\s*$/mi', $contents, $matches ) ) {
		return $matches[1];
	}

	fail( 'Could not find a "Stable tag:" line in ' . $file );
}

/**
 * Whether readme.txt has a changelog section for the version.
 *
 * @param string $contents readme.txt contents.
 * @param string $version  Version.
 *
 * @return bool
 */
function has_changelog_entry( $contents, $version ) {
	return (bool) preg_match( '/^=\s*' . preg_quote( $version, '/' ) . '\s*=\s*$/m', $contents );
}

/**
 * Parse .distignore into a list of patterns.
 *
 * @param string $file Path to .distignore.
 *
 * @return string[]
 */
function read_distignore( $file ) {
	if ( ! is_file( $file ) ) {
		fail( '.distignore is missing.' );
	}

	$patterns = array();
	foreach ( file( $file, FILE_IGNORE_NEW_LINES ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		$patterns[] = $line;
	}

	return $patterns;
}

/**
 * Convert a shell-style wildcard to a regular expression.
 *
 * fnmatch() is not portable (not available on Windows), so keep this tiny.
 *
 * @param string $pattern Pattern.
 *
 * @return string
 */
function wildcard_regex( $pattern ) {
	$quoted = preg_quote( $pattern, '#' );

	return '#^' . str_replace( array( '\*', '\?' ), array( '.*', '.' ), $quoted ) . '$#i';
}

/**
 * Whether a path is excluded by .distignore.
 *
 * Patterns with a slash are matched as a root-relative path/prefix. Patterns
 * without a slash match a top-level file or directory name, like the current
 * .distignore expects. `*` and `?` wildcards are supported.
 *
 * @param string   $path     Repo-relative path, forward slashes.
 * @param string[] $patterns .distignore patterns.
 *
 * @return bool
 */
function is_ignored( $path, array $patterns ) {
	$path = ltrim( str_replace( '\\', '/', $path ), '/' );

	foreach ( $patterns as $pattern ) {
		$pattern = trim( str_replace( '\\', '/', $pattern ) );
		if ( '' === $pattern || '#' === $pattern[0] ) {
			continue;
		}

		$pattern = trim( $pattern, '/' );
		if ( '' === $pattern ) {
			continue;
		}

		$has_wildcard = false !== strpbrk( $pattern, '*?' );
		$has_slash    = false !== strpos( $pattern, '/' );

		if ( $has_slash ) {
			if ( $has_wildcard ) {
				if ( preg_match( wildcard_regex( $pattern ), $path ) ) {
					return true;
				}
			} elseif ( $path === $pattern || 0 === strpos( $path, $pattern . '/' ) ) {
				return true;
			}

			continue;
		}

		$top_level = strtok( $path, '/' );
		if ( $has_wildcard ) {
			if ( preg_match( wildcard_regex( $pattern ), $top_level ) ) {
				return true;
			}
		} elseif ( $top_level === $pattern ) {
			return true;
		}
	}

	return false;
}

/**
 * Recursively delete a directory.
 *
 * @param string $directory Directory.
 */
function remove_directory( $directory ) {
	if ( ! is_dir( $directory ) ) {
		return;
	}

	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ( $items as $item ) {
		if ( $item->isDir() ) {
			rmdir( $item->getPathname() );
		} else {
			unlink( $item->getPathname() );
		}
	}

	rmdir( $directory );
}

/**
 * Count files and total bytes inside a directory.
 *
 * @param string $directory Directory.
 *
 * @return array{0:int,1:int} File count and bytes.
 */
function directory_totals( $directory ) {
	$count = 0;
	$bytes = 0;

	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $items as $item ) {
		if ( $item->isFile() ) {
			$count ++;
			$bytes += $item->getSize();
		}
	}

	return array( $count, $bytes );
}

/**
 * Add a directory to a ZIP under a top-level prefix.
 *
 * @param ZipArchive $zip    Archive.
 * @param string     $dir    Directory.
 * @param string     $prefix Top-level folder name.
 */
function zip_directory( ZipArchive $zip, $dir, $prefix ) {
	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $items as $item ) {
		if ( ! $item->isFile() ) {
			continue;
		}

		$relative = substr( $item->getPathname(), strlen( $dir ) + 1 );
		$relative = str_replace( '\\', '/', $relative );
		$zip->addFile( $item->getPathname(), $prefix . '/' . $relative );
	}
}

// -----------------------------------------------------------------------------
// Arguments.
// -----------------------------------------------------------------------------

foreach ( array_slice( $argv, 1 ) as $argument ) {
	if ( '--force' === $argument ) {
		$force = true;
		continue;
	}

	if ( '--no-zip' === $argument ) {
		$buildZip = false;
		continue;
	}

	if ( 0 === strpos( $argument, '--output=' ) ) {
		$outputDir = substr( $argument, strlen( '--output=' ) );
		continue;
	}

	if ( '-h' === $argument || '--help' === $argument ) {
		out( 'Usage: php bin/build-release.php [version] [--output=dist] [--force] [--no-zip]' );
		out();
		out( '  version        Optional. Must match the plugin header; defaults to it.' );
		out( '  --output=DIR   Where to write the build. Default: dist' );
		out( '  --force        Replace an existing build for this version.' );
		out( '  --no-zip       Do not create the installable ZIP.' );
		exit( 0 );
	}

	if ( 0 === strpos( $argument, '-' ) ) {
		fail( 'Unknown option: ' . $argument );
	}

	if ( null !== $version ) {
		fail( 'Only one version argument is allowed.' );
	}

	$version = $argument;
}

if ( null !== $outputDir ) {
	if ( preg_match( '#^([A-Za-z]:[\\\\/]|/)#', $outputDir ) ) {
		$distBase = rtrim( $outputDir, '/\\' );
	} else {
		$distBase = $root . '/' . trim( $outputDir, '/\\' );
	}
}
$distBase = rtrim( str_replace( '/', DIRECTORY_SEPARATOR, $distBase ), '/\\' );

// -----------------------------------------------------------------------------
// Preflight.
// -----------------------------------------------------------------------------

$pluginFile = $root . '/wp-parsidate.php';
$readmeFile = $root . '/readme.txt';

if ( ! is_file( $pluginFile ) || ! is_file( $readmeFile ) ) {
	fail( 'Run this script from a complete plugin checkout (wp-parsidate.php and readme.txt are required).' );
}

$headerVersion = read_plugin_version( $pluginFile );
$stableTag     = read_stable_tag( $readmeFile );
$readme        = file_get_contents( $readmeFile );

if ( null === $version ) {
	$version = $headerVersion;
}

if ( $version !== $headerVersion ) {
	fail( 'Version ' . $version . ' does not match the plugin header (' . $headerVersion . '). Bump wp-parsidate.php first.' );
}

if ( $stableTag !== $version ) {
	fail( '"Stable tag:" in readme.txt is ' . $stableTag . ', expected ' . $version . '.' );
}

if ( ! has_changelog_entry( $readme, $version ) ) {
	fail( 'readme.txt has no "= ' . $version . ' =" changelog section.' );
}

$patterns = read_distignore( $root . '/.distignore' );

$code = run_command( 'git rev-parse --is-inside-work-tree', $root, $stdout, $stderr );
if ( 0 !== $code ) {
	fail( 'Not a Git checkout: ' . command_output( $stdout, $stderr ) );
}

$code = run_command( 'git status --porcelain --untracked-files=no', $root, $stdout, $stderr );
if ( 0 !== $code ) {
	fail( 'Could not read the Git status: ' . command_output( $stdout, $stderr ) );
}
if ( '' !== trim( $stdout ) ) {
	fail( "The working tree has uncommitted changes:\n" . rtrim( $stdout ) . "\nCommit or stash them so the build matches a tagged revision." );
}

$code = run_command( 'git ls-files -z', $root, $stdout, $stderr );
if ( 0 !== $code ) {
	fail( 'git ls-files failed: ' . command_output( $stdout, $stderr ) );
}
$tracked = array_values( array_filter( explode( "\0", $stdout ), 'strlen' ) );
if ( empty( $tracked ) ) {
	fail( 'git ls-files returned no files.' );
}

$composer = getenv( 'COMPOSER_BINARY' );
if ( ! $composer ) {
	$composer = 'composer';
}
// Quote only paths that need it. On Windows, quoting a bare "composer" makes
// cmd look for .\composer.phar instead of resolving composer.bat from PATH.
$composerCommand = preg_match( '/\s/', $composer ) ? escapeshellarg( $composer ) : $composer;

$code = run_command( $composerCommand . ' --version', $root, $stdout, $stderr );
if ( 0 !== $code ) {
	fail(
		'Composer is not available ("' . $composer . '"). Install Composer or set COMPOSER_BINARY ' .
		'to the composer executable.' . ( '' !== command_output( $stdout, $stderr ) ? "\n" . command_output( $stdout, $stderr ) : '' )
	);
}

// -----------------------------------------------------------------------------
// Build the staging directory.
// -----------------------------------------------------------------------------

$stage = $distBase . DIRECTORY_SEPARATOR . $version;

if ( is_dir( $stage ) ) {
	if ( ! $force ) {
		fail( 'Build already exists at ' . $stage . '. Pass --force to replace it.' );
	}
	remove_directory( $stage );
}
if ( ! is_dir( $stage ) && ! mkdir( $stage, 0777, true ) && ! is_dir( $stage ) ) {
	fail( 'Could not create ' . $stage );
}

out( 'Building Parsi Date ' . $version . ' in ' . $stage );

$copied = 0;
foreach ( $tracked as $relative ) {
	if ( is_ignored( $relative, $patterns ) ) {
		continue;
	}

	$source = $root . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $relative );
	$target = $stage . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $relative );

	if ( ! is_file( $source ) ) {
		continue;
	}

	$targetDirectory = dirname( $target );
	if ( ! is_dir( $targetDirectory ) && ! mkdir( $targetDirectory, 0777, true ) && ! is_dir( $targetDirectory ) ) {
		fail( 'Could not create ' . $targetDirectory );
	}

	if ( ! copy( $source, $target ) ) {
		fail( 'Could not copy ' . $relative );
	}
	$copied ++;
}

// composer.json and composer.lock ship in the release: the WordPress.org
// plugin team recommends including them. They are also required to install the
// production dependencies below.
foreach ( array( 'composer.json', 'composer.lock' ) as $composerFile ) {
	if ( ! file_exists( $stage . '/' . $composerFile ) && ! copy( $root . '/' . $composerFile, $stage . '/' . $composerFile ) ) {
		fail( 'Could not copy ' . $composerFile . ' into the staging directory.' );
	}
}

out( '  Copied ' . $copied . ' tracked files (filtered by .distignore)' );

// -----------------------------------------------------------------------------
// Install production-only Composer dependencies in the staging copy.
// -----------------------------------------------------------------------------

out( '  Installing Composer dependencies without dev packages...' );

$code = run_command(
	$composerCommand . ' install --no-dev --optimize-autoloader --no-interaction --no-progress',
	$stage,
	$stdout,
	$stderr
);

if ( 0 !== $code ) {
	fail( "composer install --no-dev failed:\n" . trim( $stdout . "\n" . $stderr ) );
}

// Composer can leave an empty vendor/bin directory behind.
if ( is_dir( $stage . '/vendor/bin' ) ) {
	$entries = array_diff( scandir( $stage . '/vendor/bin' ), array( '.', '..' ) );
	if ( empty( $entries ) ) {
		rmdir( $stage . '/vendor/bin' );
	}
}

// -----------------------------------------------------------------------------
// Verify the result.
// -----------------------------------------------------------------------------

$required = array(
	'wp-parsidate.php',
	'readme.txt',
	'LICENSE',
	'composer.json',
	'composer.lock',
	'inc',
	'languages',
	'assets',
	'vendor/autoload.php',
);

foreach ( $required as $relative ) {
	if ( ! file_exists( $stage . '/' . $relative ) ) {
		fail( 'The build is missing required path: ' . $relative );
	}
}

$forbidden = array(
	'package.json',
	'package-lock.json',
	'phpunit.xml.dist',
	'README.md',
	'tests',
	'node_modules',
	'.git',
	'.github',
	'.distignore',
	'.editorconfig',
	'.gitignore',
	'documentation',
	'types',
	'assets/scss',
	'assets/js-admin-src',
	'assets/js-src',
	'vendor/phpunit',
	'vendor/yoast',
	'vendor/bin',
);

foreach ( $forbidden as $relative ) {
	if ( file_exists( $stage . '/' . $relative ) ) {
		fail( 'The build still contains a development path: ' . $relative );
	}
}

$autoloadFiles = array(
	'vendor/composer/autoload_files.php',
	'vendor/composer/autoload_static.php',
);

foreach ( $autoloadFiles as $relative ) {
	$path = $stage . '/' . $relative;
	if ( ! is_file( $path ) ) {
		fail( 'The build is missing ' . $relative );
	}

	if ( preg_match( '/phpunit|yoast/i', file_get_contents( $path ) ) ) {
		fail( $relative . ' still references PHPUnit. The dev packages were not removed.' );
	}
}

$installedJson = $stage . '/vendor/composer/installed.json';
if ( ! is_file( $installedJson ) ) {
	fail( 'The build is missing vendor/composer/installed.json.' );
}

$installed = json_decode( file_get_contents( $installedJson ), true );
if ( ! is_array( $installed ) || ! isset( $installed['packages'] ) ) {
	fail( 'Could not read vendor/composer/installed.json.' );
}

foreach ( $installed['packages'] as $package ) {
	if ( isset( $package['name'] ) && preg_match( '/^(phpunit|yoast)\//i', $package['name'] ) ) {
		fail( 'The build still installs ' . $package['name'] . '. The dev packages were not removed.' );
	}
}

$builtHeaderVersion = read_plugin_version( $stage . '/wp-parsidate.php' );
$builtStableTag     = read_stable_tag( $stage . '/readme.txt' );

if ( $builtHeaderVersion !== $version || $builtStableTag !== $version ) {
	fail( 'The staged version metadata does not match ' . $version . '.' );
}

out( '  Verifying PHP syntax...' );

$linted = 0;
foreach ( $tracked as $relative ) {
	if ( is_ignored( $relative, $patterns ) || '.php' !== substr( $relative, -4 ) || 0 === strpos( $relative, 'vendor/' ) ) {
		continue;
	}

	$path = $stage . '/' . $relative;
	if ( ! is_file( $path ) ) {
		continue;
	}

	$code = run_command( escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $path ), $stage, $stdout, $stderr );
	if ( 0 !== $code ) {
		fail( 'PHP syntax error in ' . $relative . ":\n" . trim( $stdout . "\n" . $stderr ) );
	}
	$linted ++;
}

out( '  PHP lint passed for ' . $linted . ' plugin files' );
out( '  No dev Composer packages or excluded paths found' );

// -----------------------------------------------------------------------------
// Optional installable ZIP.
// -----------------------------------------------------------------------------

$zipPath = null;
if ( $buildZip ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		out( '  Warning: the zip extension is not available; skipping the installable ZIP.' );
	} else {
		$zipPath = $distBase . DIRECTORY_SEPARATOR . 'wp-parsidate-' . $version . '.zip';
		if ( is_file( $zipPath ) && ! unlink( $zipPath ) ) {
			fail( 'Could not replace ' . $zipPath );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			fail( 'Could not create ' . $zipPath );
		}

		zip_directory( $zip, $stage, 'wp-parsidate' );

		if ( ! $zip->close() ) {
			fail( 'Could not finish ' . $zipPath );
		}

		out( '  Created installable ZIP: ' . $zipPath );
	}
}

// -----------------------------------------------------------------------------
// Summary.
// -----------------------------------------------------------------------------

list( $fileCount, $bytes ) = directory_totals( $stage );

out();
out( 'Release build ready.' );
out( '  Version: ' . $version );
out( '  Files:   ' . $fileCount . ' (' . number_format( $bytes / 1048576, 2 ) . ' MB)' );
out( '  Folder:  ' . $stage );
if ( $zipPath ) {
	out( '  ZIP:     ' . $zipPath );
}
out();
out( 'Next: publish ' . $stage . ' to WordPress.org SVN.' );
out( 'See "Publishing to WordPress.org SVN" in documentation/release/RELEASING.md.' );
