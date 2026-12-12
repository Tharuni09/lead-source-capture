<?php
/**
 * Saves one row per form submission in its own table.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSC_Store {

	const DB_VERSION = '1';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'lsc_leads';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				form_plugin varchar(40) NOT NULL DEFAULT '',
				form_id varchar(64) NOT NULL DEFAULT '',
				form_name varchar(191) NOT NULL DEFAULT '',
				email varchar(191) NOT NULL DEFAULT '',
				channel varchar(80) NOT NULL DEFAULT '',
				first_channel varchar(80) NOT NULL DEFAULT '',
				utm_campaign varchar(191) NOT NULL DEFAULT '',
				utm_term varchar(191) NOT NULL DEFAULT '',
				click_id varchar(300) NOT NULL DEFAULT '',
				page_url text NOT NULL,
				first_touch longtext NOT NULL,
				last_touch longtext NOT NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY channel (channel)
			) {$charset};"
		);
		update_option( 'lsc_db_version', self::DB_VERSION );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'lsc_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * @param array $lead {form_plugin, form_id, form_name, email, page_url}
	 * @param array $attr {first, last} from LSC_Attribution::from_request().
	 * @return int Insert ID, or 0.
	 */
	public static function save( array $lead, array $attr ) {
		global $wpdb;
		$last  = $attr['last'];
		$first = $attr['first'];
		$click = '';
		foreach ( array( 'gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'ttclid', 'li_fat_id' ) as $k ) {
			if ( ! empty( $last[ $k ] ) ) {
				$click = $k . ':' . $last[ $k ];
				break;
			}
		}
		$row = array(
			'created_at'    => current_time( 'mysql', true ),
			'form_plugin'   => substr( (string) $lead['form_plugin'], 0, 40 ),
			'form_id'       => substr( (string) $lead['form_id'], 0, 64 ),
			'form_name'     => substr( sanitize_text_field( (string) $lead['form_name'] ), 0, 191 ),
			'email'         => substr( sanitize_email( (string) $lead['email'] ), 0, 191 ),
			'channel'       => LSC_Attribution::channel( $last ),
			'first_channel' => LSC_Attribution::channel( $first ),
			'utm_campaign'  => substr( isset( $last['utm_campaign'] ) ? $last['utm_campaign'] : '', 0, 191 ),
			'utm_term'      => substr( isset( $last['utm_term'] ) ? $last['utm_term'] : '', 0, 191 ),
			'click_id'      => substr( $click, 0, 300 ),
			'page_url'      => esc_url_raw( (string) $lead['page_url'] ),
			'first_touch'   => wp_json_encode( $first ),
			'last_touch'    => wp_json_encode( $last ),
		);
		/**
		 * Filter a lead row before it is saved. Return false to skip saving.
		 */
		$row = apply_filters( 'lsc_lead_row', $row, $lead, $attr );
		if ( ! $row ) {
			return 0;
		}
		$ok = $wpdb->insert( self::table(), $row );
		$id = $ok ? (int) $wpdb->insert_id : 0;
		if ( $id ) {
			do_action( 'lsc_lead_saved', $id, $row, $attr );
		}
		return $id;
	}

	public static function count( $channel = '' ) {
		global $wpdb;
		$t = self::table();
		if ( $channel ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE channel = %s", $channel ) );
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
	}

	public static function rows( $limit = 50, $offset = 0, $channel = '' ) {
		global $wpdb;
		$t = self::table();
		if ( $channel ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE channel = %s ORDER BY id DESC LIMIT %d OFFSET %d", $channel, $limit, $offset ), ARRAY_A );
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
	}

	/** All leads saved since a UTC datetime, oldest first. */
	public static function rows_since( $since_utc ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE created_at >= %s ORDER BY id ASC", $since_utc ), ARRAY_A );
	}

	/** Lead counts by channel, for the summary row. */
	public static function by_channel() {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_results( "SELECT channel, COUNT(*) AS leads FROM {$t} GROUP BY channel ORDER BY leads DESC", ARRAY_A );
	}

	/** Flattened row for CSV export. */
	public static function flatten( array $row ) {
		$first = json_decode( $row['first_touch'], true );
		$last  = json_decode( $row['last_touch'], true );
		$out   = array(
			'id'            => $row['id'],
			'date_utc'      => $row['created_at'],
			'form_plugin'   => $row['form_plugin'],
			'form_id'       => $row['form_id'],
			'form_name'     => $row['form_name'],
			'email'         => $row['email'],
			'page_url'      => $row['page_url'],
			'channel'       => $row['channel'],
			'first_channel' => $row['first_channel'],
		);
		foreach ( LSC_Attribution::KEYS as $k ) {
			$out[ 'last_' . $k ] = is_array( $last ) && isset( $last[ $k ] ) ? $last[ $k ] : '';
		}
		foreach ( LSC_Attribution::KEYS as $k ) {
			$out[ 'first_' . $k ] = is_array( $first ) && isset( $first[ $k ] ) ? $first[ $k ] : '';
		}
		return $out;
	}
}
