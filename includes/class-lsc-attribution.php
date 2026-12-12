<?php
/**
 * Reads, cleans and classifies the source data sent with a form submission.
 * Kept free of WordPress calls so it can be unit tested on its own.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSC_Attribution {

	const KEYS = array(
		'gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'ttclid', 'li_fat_id',
		'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id',
		'landing_page', 'referrer', 'ts',
	);

	const LABELS = array(
		'channel'      => 'Channel',
		'utm_source'   => 'Source',
		'utm_medium'   => 'Medium',
		'utm_campaign' => 'Campaign',
		'utm_term'     => 'Keyword / term',
		'utm_content'  => 'Ad content',
		'gclid'        => 'Google click ID (GCLID)',
		'gbraid'       => 'Google click ID (GBRAID)',
		'wbraid'       => 'Google click ID (WBRAID)',
		'msclkid'      => 'Microsoft click ID (MSCLKID)',
		'fbclid'       => 'Meta click ID (FBCLID)',
		'ttclid'       => 'TikTok click ID',
		'li_fat_id'    => 'LinkedIn click ID',
		'landing_page' => 'Landing page',
		'referrer'     => 'Referrer',
		'ts'           => 'First seen (UTC)',
	);

	/**
	 * Attribution for the current request: hidden fields first, cookie as fallback.
	 *
	 * @param array $post   Usually $_POST (already unslashed).
	 * @param array $cookie Usually $_COOKIE (already unslashed).
	 * @return array{first:array, last:array}
	 */
	public static function from_request( array $post, array $cookie ) {
		$first = isset( $post['lsc_first'] ) ? self::decode( $post['lsc_first'] ) : array();
		$last  = isset( $post['lsc_last'] ) ? self::decode( $post['lsc_last'] ) : array();

		if ( ! $first && ! $last && isset( $cookie['lsc_touch'] ) ) {
			$state = json_decode( (string) $cookie['lsc_touch'], true );
			if ( is_array( $state ) ) {
				$first = self::clean( isset( $state['f'] ) ? $state['f'] : array() );
				$last  = self::clean( isset( $state['l'] ) ? $state['l'] : array() );
			}
		}
		return array(
			'first' => $first,
			'last'  => $last,
		);
	}

	public static function decode( $json ) {
		$data = json_decode( is_string( $json ) ? $json : '', true );
		return self::clean( is_array( $data ) ? $data : array() );
	}

	/** Keeps known keys only, as short plain strings. */
	public static function clean( $touch ) {
		$out = array();
		if ( ! is_array( $touch ) ) {
			return $out;
		}
		foreach ( self::KEYS as $k ) {
			if ( ! isset( $touch[ $k ] ) || ! is_scalar( $touch[ $k ] ) ) {
				continue;
			}
			$v = strip_tags( (string) $touch[ $k ] );
			$v = trim( preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $v ) );
			if ( in_array( $k, array( 'landing_page', 'referrer' ), true ) && ! preg_match( '#^https?://#i', $v ) ) {
				$v = '';
			}
			if ( '' !== $v ) {
				$out[ $k ] = function_exists( 'mb_substr' ) ? mb_substr( $v, 0, 300 ) : substr( $v, 0, 300 );
			}
		}
		return $out;
	}

	/** Plain-English channel for a touch, e.g. "Google Ads" or "Organic search". */
	public static function channel( array $t ) {
		if ( ! $t ) {
			return 'Direct / unknown';
		}
		$medium = strtolower( isset( $t['utm_medium'] ) ? $t['utm_medium'] : '' );
		$source = strtolower( isset( $t['utm_source'] ) ? $t['utm_source'] : '' );
		$paid   = (bool) preg_match( '/^(cpc|ppc|paid|paidsearch|paid_search|paid-search|paidsocial|paid_social|paid-social|cpm|display|retargeting|sem)$/', $medium );

		if ( ! empty( $t['gclid'] ) || ! empty( $t['gbraid'] ) || ! empty( $t['wbraid'] ) ) {
			return 'Google Ads';
		}
		if ( ! empty( $t['msclkid'] ) ) {
			return 'Microsoft Ads';
		}
		if ( ! empty( $t['ttclid'] ) ) {
			return 'TikTok Ads';
		}
		if ( ! empty( $t['li_fat_id'] ) ) {
			return 'LinkedIn Ads';
		}
		if ( ! empty( $t['fbclid'] ) ) {
			// Facebook adds fbclid to organic links too, so only call it paid when tagged.
			return $paid ? 'Meta Ads' : 'Facebook / Instagram';
		}
		if ( $paid ) {
			return 'Paid' . ( $source ? ' (' . $source . ')' : '' );
		}
		if ( 'email' === $medium || 'e-mail' === $medium || 'newsletter' === $medium ) {
			return 'Email';
		}
		if ( $medium || $source || ! empty( $t['utm_campaign'] ) || ! empty( $t['utm_id'] ) ) {
			return 'Campaign' . ( $source ? ' (' . $source . ')' : '' );
		}

		$ref = isset( $t['referrer'] ) ? strtolower( (string) parse_url( $t['referrer'], PHP_URL_HOST ) ) : '';
		if ( ! $ref ) {
			return 'Direct';
		}
		if ( preg_match( '/(^|\.)(google|bing|yahoo|duckduckgo|ecosia|baidu|yandex|search\.brave)\./', $ref ) ) {
			return 'Organic search';
		}
		if ( preg_match( '/(^|\.)(facebook|instagram|linkedin|lnkd|t|x|twitter|tiktok|pinterest|reddit|youtube)\.(com|co|in|it)$/', $ref ) ) {
			return 'Organic social';
		}
		return 'Referral';
	}

	/** Text block for notification emails. */
	public static function email_block( array $attr ) {
		$lines = array( '', '', '— Lead source —' );
		$last  = $attr['last'];
		$first = $attr['first'];
		if ( ! $last && ! $first ) {
			$lines[] = 'No source data (direct visit, or the visitor blocked cookies).';
			return implode( "\n", $lines ) . "\n";
		}
		$lines[] = 'Channel: ' . self::channel( $last );
		foreach ( self::LABELS as $k => $label ) {
			if ( 'channel' !== $k && 'ts' !== $k && ! empty( $last[ $k ] ) ) {
				$lines[] = $label . ': ' . $last[ $k ];
			}
		}
		if ( $first && $first !== $last ) {
			$lines[] = 'First visit channel: ' . self::channel( $first );
			if ( ! empty( $first['landing_page'] ) ) {
				$lines[] = 'First landing page: ' . $first['landing_page'];
			}
			if ( ! empty( $first['ts'] ) ) {
				$lines[] = 'First visit: ' . $first['ts'];
			}
		}
		return implode( "\n", $lines ) . "\n";
	}

	/** Pulls the first email address found in submitted form values. */
	public static function find_email( $values ) {
		foreach ( (array) $values as $v ) {
			if ( is_array( $v ) ) {
				$found = self::find_email( $v );
				if ( $found ) {
					return $found;
				}
			} elseif ( is_string( $v ) && filter_var( trim( $v ), FILTER_VALIDATE_EMAIL ) ) {
				return trim( $v );
			}
		}
		return '';
	}
}
