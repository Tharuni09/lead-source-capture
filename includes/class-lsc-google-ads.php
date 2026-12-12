<?php
/**
 * Builds Google Ads offline conversion upload files from saved leads.
 * No WordPress calls here, so it can be unit tested on its own.
 *
 * Two formats:
 *  - "gclid": Google's "Conversions from clicks (using Google Click ID)" template.
 *    Only leads with a GCLID, uploaded within 90 days of the click.
 *  - "ecl":   "Conversions from clicks (enhanced conversions for leads)": GCLID when
 *    known plus the lead's SHA-256 hashed email, within 63 days of the click.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSC_Google_Ads {

	const DAY = 86400;

	const WINDOW_DAYS = array(
		'gclid' => 90,
		'ecl'   => 63,
	);

	/** Google's normalization: trim, lowercase; for Gmail addresses remove dots before the @. */
	public static function normalize_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return '';
		}
		list( $user, $domain ) = explode( '@', $email, 2 );
		if ( 'gmail.com' === $domain || 'googlemail.com' === $domain ) {
			$user = str_replace( '.', '', $user );
		}
		return $user . '@' . $domain;
	}

	public static function hash_email( $email ) {
		$n = self::normalize_email( $email );
		return '' === $n ? '' : hash( 'sha256', $n );
	}

	/** Real click IDs are URL-safe base64-like strings. Anything else is junk or an injection attempt. */
	public static function valid_click_id( $id ) {
		return (bool) preg_match( '/^[A-Za-z0-9_-]{8,300}$/', (string) $id ) && '-' !== substr( (string) $id, 0, 1 );
	}

	/**
	 * The Google click ID to credit: the last touch's, else the first touch's.
	 *
	 * @return array{gclid:string, ts:string} Empty gclid when none.
	 */
	public static function click_for( array $first, array $last ) {
		foreach ( array( $last, $first ) as $t ) {
			if ( ! empty( $t['gclid'] ) && self::valid_click_id( $t['gclid'] ) ) {
				return array(
					'gclid' => (string) $t['gclid'],
					'ts'    => isset( $t['ts'] ) ? (string) $t['ts'] : '',
				);
			}
		}
		return array( 'gclid' => '', 'ts' => '' );
	}

	/**
	 * @param array  $leads Rows from LSC_Store (created_at in UTC, first_touch/last_touch JSON, email).
	 * @param string $format "gclid" or "ecl".
	 * @param array  $opt    {conversion_name, value, currency, now (unix time)}.
	 * @return array{rows: array<int, array<int,string>>, skipped: array<string,int>}
	 *               rows[0] is the header.
	 */
	public static function build( array $leads, $format, array $opt ) {
		$format = isset( self::WINDOW_DAYS[ $format ] ) ? $format : 'gclid';
		$window = self::WINDOW_DAYS[ $format ] * self::DAY;
		$now    = isset( $opt['now'] ) ? (int) $opt['now'] : time();
		$name   = ltrim( trim( (string) $opt['conversion_name'] ), "=+-@\t\r" );
		$value  = '' === trim( (string) $opt['value'] ) ? '' : (string) round( (float) $opt['value'], 2 );
		$cur    = '' === $value ? '' : strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $opt['currency'] ), 0, 3 ) );

		$header = array( 'Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency' );
		if ( 'ecl' === $format ) {
			$header = array_merge( $header, array( 'Email', 'Phone Number', 'Ad User Data', 'Ad Personalization' ) );
		}

		$rows    = array( $header );
		$skipped = array(
			'no_gclid'    => 0,
			'no_match_id' => 0,
			'too_old'     => 0,
		);

		foreach ( $leads as $lead ) {
			$first = json_decode( (string) $lead['first_touch'], true );
			$last  = json_decode( (string) $lead['last_touch'], true );
			$click = self::click_for( is_array( $first ) ? $first : array(), is_array( $last ) ? $last : array() );
			$time  = strtotime( $lead['created_at'] . ' UTC' );
			$hash  = 'ecl' === $format ? self::hash_email( isset( $lead['email'] ) ? $lead['email'] : '' ) : '';

			if ( 'gclid' === $format && '' === $click['gclid'] ) {
				$skipped['no_gclid']++;
				continue;
			}
			if ( 'ecl' === $format && '' === $click['gclid'] && '' === $hash ) {
				$skipped['no_match_id']++;
				continue;
			}
			// Google rejects uploads made more than N days after the click. When the click
			// time is unknown, fall back to the lead time.
			$click_time = $click['ts'] ? strtotime( $click['ts'] ) : false;
			$age_from   = $click_time ? $click_time : $time;
			if ( ! $time || $now - $age_from > $window ) {
				$skipped['too_old']++;
				continue;
			}

			$row = array( $click['gclid'], $name, gmdate( 'Y-m-d H:i:s', $time ) . '+0000', $value, $cur );
			if ( 'ecl' === $format ) {
				// Consent columns are left blank: fill them in if your site collects consent.
				$row = array_merge( $row, array( $hash, '', '', '' ) );
			}
			$rows[] = $row;
		}

		return array(
			'rows'    => $rows,
			'skipped' => $skipped,
		);
	}
}
