<?php
/**
 * media-check.php — list every image file production should have (attachments uploaded since launch, every size) and
 * HEAD-check each URL on https://southpoll.com. Read-only against production; uses the Local DB (a recent production pull)
 * as the inventory. Writes temp/reports/media-check-<date>.csv with the missing files.
 *
 * Usage: ./wp-run.sh media-check.php [--since=2026-11-19] [--host=https://southpoll.com] [--all]
 *   --all   check attachments of any date (slow: ~7,000 requests); default is uploads since --since.
 */
if ( ! defined( 'SP_WP_RUN' ) ) { die( "Run via wp-run.sh\n" ); }
global $wpdb;
$opts  = getopt( '', [ 'since::', 'host::', 'all' ] );
$since = (string) ( $opts['since'] ?? '2026-11-19 00:00:00' );
$host  = rtrim( (string) ( $opts['host'] ?? 'https://southpoll.com' ), '/' );
$all   = isset( $opts['all'] );
$where = $all ? '' : $wpdb->prepare( ' AND post_date_gmt >= %s', $since );
$rows  = $wpdb->get_results( "SELECT ID, post_date_gmt, post_parent FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'{$where} ORDER BY ID" );
echo count( $rows ), ' image attachments', $all ? '' : " since $since", "\n";
$base   = wp_get_upload_dir()['baseurl'];
$urls   = [];
foreach ( $rows as $r ) {
	$meta = wp_get_attachment_metadata( $r->ID );
	$file = (string) ( $meta['file'] ?? get_post_meta( $r->ID, '_wp_attached_file', true ) );
	if ( '' === $file ) { continue; }
	$dir  = dirname( $file );
	$farm = (int) get_post_meta( $r->ID, '_sp_farm_id', true );
	$ctx  = sprintf( 'att %d%s%s %s', $r->ID, $farm ? " farm $farm" : '', $r->post_parent ? " parent {$r->post_parent}" : '', substr( (string) $r->post_date_gmt, 0, 16 ) );
	$urls[ "$base/$file" ] = $ctx;
	foreach ( (array) ( $meta['sizes'] ?? [] ) as $s ) {
		if ( ! empty( $s['file'] ) ) { $urls[ "$base/" . ( '.' === $dir ? '' : "$dir/" ) . $s['file'] ] = $ctx; }
	}
}
echo count( $urls ), " files to check on $host\n";
$missing = []; $n = 0; $local_base = $base;
foreach ( $urls as $url => $ctx ) {
	$prod = $host . '/wp-content/uploads' . substr( $url, strlen( $local_base ) );
	$res  = wp_remote_head( $prod, [ 'timeout' => 20, 'redirection' => 2 ] );
	$code = is_wp_error( $res ) ? 'ERR' : (string) wp_remote_retrieve_response_code( $res );
	$n++;
	if ( '200' !== $code ) { $missing[] = [ $code, $prod, $ctx, file_exists( str_replace( $local_base, wp_get_upload_dir()['basedir'], $url ) ) ? 'on Local' : 'not on Local' ]; echo "  $code $prod ($ctx)\n"; }
	if ( 0 === $n % 100 ) { echo "  …$n checked, ", count( $missing ), " missing\n"; }
}
$dir = dirname( __DIR__ ) . '/reports';
if ( ! is_dir( $dir ) ) { mkdir( $dir, 0777, true ); }
$out = $dir . '/media-check-' . gmdate( 'Ymd-His' ) . '.csv';
$fh  = fopen( $out, 'w' );
fputcsv( $fh, [ 'http', 'url', 'context', 'local_copy' ] );
foreach ( $missing as $m ) { fputcsv( $fh, $m ); }
fclose( $fh );
echo "\n$n checked, ", count( $missing ), " missing → $out\n";
