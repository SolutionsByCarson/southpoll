<?php
/**
 * restore-db.php — load a backup made by backup-db.php back into the Local database (Local only; never production).
 *
 * Usage: ./wp-run.sh restore-db.php <path-to-backup.sql.gz> [--yes]
 * Without --yes it only prints what it would do. The password goes to mysql through MYSQL_PWD and is never printed.
 * After a restore of a production pull: ./wp-run.sh sp-integrations.php set stripe.mode test
 */
if ( ! defined( 'SP_WP_RUN' ) ) { die( "Run via wp-run.sh\n" ); }
if ( ! str_contains( (string) home_url(), '.local' ) ) { die( "Refusing: not a .local site\n" ); }

$file = (string) ( $argv[2] ?? '' );
$yes  = in_array( '--yes', $argv, true );
if ( '' === $file || ! file_exists( $file ) ) { fwrite( STDERR, "Usage: restore-db.php <backup.sql.gz> [--yes]\n" ); exit( 1 ); }
$bin = 'C:/Users/Carson/AppData/Roaming/Local/lightning-services/mysql-8.0.35+4/bin/win64/bin/mysql.exe';
if ( ! file_exists( $bin ) ) { fwrite( STDERR, "mysql not found at $bin — update the path for this Local MySQL version\n" ); exit( 1 ); }
$port = (int) ini_get( 'mysqli.default_port' ) ?: 3306;
echo 'Restore ', basename( $file ), ' (', round( filesize( $file ) / 1048576, 1 ), " MB gz) into database ", DB_NAME, " on 127.0.0.1:$port", $yes ? "\n" : " — dry run, add --yes to do it\n";
if ( ! $yes ) { exit( 0 ); }

$cmd  = sprintf( '"%s" --host=127.0.0.1 --port=%d --user=%s --default-character-set=utf8mb4 %s', $bin, $port, escapeshellarg( DB_USER ), escapeshellarg( DB_NAME ) );
$env  = array_merge( $_SERVER, [ 'MYSQL_PWD' => DB_PASSWORD ] );
$proc = proc_open( $cmd, [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes, ABSPATH, $env );
if ( ! is_resource( $proc ) ) { fwrite( STDERR, "could not start mysql\n" ); exit( 1 ); }
$gz = gzopen( $file, 'rb' );
$bytes = 0;
while ( ! gzeof( $gz ) ) { $chunk = gzread( $gz, 1048576 ); $bytes += strlen( $chunk ); fwrite( $pipes[0], $chunk ); }
gzclose( $gz );
fclose( $pipes[0] );
$out = stream_get_contents( $pipes[1] ); $err = stream_get_contents( $pipes[2] );
fclose( $pipes[1] ); fclose( $pipes[2] );
$code = proc_close( $proc );
if ( 0 !== $code ) { fwrite( STDERR, "mysql failed (exit $code): $err\n" ); exit( 1 ); }
echo 'restored ', round( $bytes / 1048576, 1 ), " MB of SQL\n";
wp_cache_flush();
echo "Remember: ./wp-run.sh sp-integrations.php set stripe.mode test\n";
