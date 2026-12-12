<?php
define( 'ABSPATH', '/tmp/' );
require __DIR__ . '/../includes/class-lsc-google-ads.php';
function eq( $a, $b, $m ) { if ( $a !== $b ) { fwrite( STDERR, "FAIL $m: " . var_export( $a, true ) . "\n" ); exit( 1 ); } }
$G = 'LSC_Google_Ads';
// Email normalization / hashing (Google rules).
eq( $G::normalize_email( '  Jane.Doe@GMail.com ' ), 'janedoe@gmail.com', 'gmail dots' );
eq( $G::normalize_email( 'jane.doe@example.com' ), 'jane.doe@example.com', 'non-gmail keeps dots' );
eq( $G::normalize_email( 'nope' ), '', 'invalid' );
eq( $G::hash_email( 'Jane.Doe@gmail.com' ), hash( 'sha256', 'janedoe@gmail.com' ), 'hash' );
eq( $G::valid_click_id( 'EAIaIQobChMI_test-123' ), true, 'valid id' );
eq( $G::valid_click_id( '=HYPERLINK("x")' ), false, 'formula id' );
eq( $G::valid_click_id( '-2+3' ), false, 'leading dash' );

$now = strtotime( '2026-12-11 12:00:00 UTC' );
$mk  = function ( $created, $email, $first, $last ) {
	return array( 'created_at' => $created, 'email' => $email, 'first_touch' => json_encode( $first ), 'last_touch' => json_encode( $last ) );
};
$leads = array(
	$mk( '2026-12-10 15:00:00', 'jane@example.com', array( 'gclid' => 'GCLID_AAAA1', 'ts' => '2026-12-10T14:50:00Z' ), array( 'gclid' => 'GCLID_AAAA1', 'ts' => '2026-12-10T14:50:00Z' ) ),
	// Came back organically: credit the first touch's click.
	$mk( '2026-12-09 10:00:00', 'Bob.Smith@gmail.com', array( 'gclid' => 'GCLID_BBBB2', 'ts' => '2026-12-01T10:00:00Z' ), array( 'referrer' => 'https://google.com/' ) ),
	// Microsoft click, no GCLID, has email.
	$mk( '2026-12-08 10:00:00', 'maria@example.com', array( 'msclkid' => 'M1' ), array( 'msclkid' => 'M1' ) ),
	// Click 70 days before now: OK for GCLID (90), too old for ECL (63).
	$mk( '2026-12-05 10:00:00', 'old@example.com', array( 'gclid' => 'GCLID_OLD70', 'ts' => '2026-10-02T12:00:00Z' ), array( 'gclid' => 'GCLID_OLD70', 'ts' => '2026-10-02T12:00:00Z' ) ),
	// Junk click id and no email.
	$mk( '2026-12-07 10:00:00', '', array(), array( 'gclid' => '=cmd|x' ) ),
);
$opt = array( 'conversion_name' => 'Website lead', 'value' => '50', 'currency' => 'usd', 'now' => $now );

$g = $G::build( $leads, 'gclid', $opt );
eq( $g['rows'][0], array( 'Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency' ), 'gclid header' );
eq( count( $g['rows'] ), 4, 'gclid row count' ); // jane, bob (first touch), old70
eq( $g['rows'][1], array( 'GCLID_AAAA1', 'Website lead', '2026-12-10 15:00:00+0000', '50', 'USD' ), 'gclid row' );
eq( $g['rows'][2][0], 'GCLID_BBBB2', 'first-touch gclid' );
eq( $g['skipped']['no_gclid'], 2, 'skipped no gclid' );

$e = $G::build( $leads, 'ecl', $opt );
eq( count( $e['rows'][0] ), 9, 'ecl header width' );
eq( count( $e['rows'] ), 4, 'ecl row count' ); // jane, bob, maria (email only)
eq( $e['rows'][2][5], hash( 'sha256', 'bobsmith@gmail.com' ), 'ecl hashed gmail' );
eq( $e['rows'][3][0], '', 'ecl email-only row has blank gclid' );
eq( $e['skipped']['too_old'], 1, 'ecl 63 day window' );
eq( $e['skipped']['no_match_id'], 1, 'ecl nothing to match' );

// Blank value -> blank currency too.
$b = $G::build( array( $leads[0] ), 'gclid', array( 'conversion_name' => '=Lead', 'value' => '', 'currency' => 'USD', 'now' => $now ) );
eq( array_slice( $b['rows'][1], 1 ), array( 'Lead', '2026-12-10 15:00:00+0000', '', '' ), 'blank value + name sanitized' );
echo "google ads ok\n";
