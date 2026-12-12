<?php
/**
 * "Lead Sources" admin screen: lead list, channel summary, CSV export, settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSC_Admin {

	const PER_PAGE = 50;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_lsc_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_lsc_gads_export', array( __CLASS__, 'gads_export' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LSC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_menu_page(
			__( 'Lead Sources', 'lead-source-capture' ),
			__( 'Lead Sources', 'lead-source-capture' ),
			'manage_options',
			'lead-sources',
			array( __CLASS__, 'render' ),
			'dashicons-chart-bar',
			26
		);
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=lead-sources' ) ) . '">' . esc_html__( 'View leads', 'lead-source-capture' ) . '</a>' );
		return $links;
	}

	public static function register_settings() {
		register_setting(
			'lsc_settings_group',
			'lsc_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => function ( $in ) {
					$in = is_array( $in ) ? $in : array();
					return array(
						'cookie_days'     => max( 1, min( 730, isset( $in['cookie_days'] ) ? (int) $in['cookie_days'] : 90 ) ),
						'require_consent' => empty( $in['require_consent'] ) ? 0 : 1,
						'email_append'    => empty( $in['email_append'] ) ? 0 : 1,
						'gads_conversion_name' => isset( $in['gads_conversion_name'] ) && '' !== trim( $in['gads_conversion_name'] ) ? sanitize_text_field( $in['gads_conversion_name'] ) : 'Website lead',
						'gads_value'           => isset( $in['gads_value'] ) && is_numeric( $in['gads_value'] ) ? (string) max( 0, (float) $in['gads_value'] ) : '',
						'gads_currency'        => isset( $in['gads_currency'] ) && preg_match( '/^[A-Za-z]{3}$/', $in['gads_currency'] ) ? strtoupper( $in['gads_currency'] ) : 'USD',
					);
				},
			)
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$channel = isset( $_GET['channel'] ) ? sanitize_text_field( wp_unslash( $_GET['channel'] ) ) : '';
		$paged   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		// phpcs:enable
		$total   = LSC_Store::count( $channel );
		$rows    = LSC_Store::rows( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE, $channel );
		$summary = LSC_Store::by_channel();
		$all     = array_sum( wp_list_pluck( $summary, 'leads' ) );
		$s       = lsc_settings();
		$base    = admin_url( 'admin.php?page=lead-sources' );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Lead Sources', 'lead-source-capture' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lsc_export&channel=' . rawurlencode( $channel ) ), 'lsc_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'lead-source-capture' ); ?></a>
			<hr class="wp-header-end">

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( $base ); ?>" <?php echo $channel ? '' : 'class="current"'; ?>><?php esc_html_e( 'All', 'lead-source-capture' ); ?> <span class="count">(<?php echo (int) $all; ?>)</span></a></li>
				<?php foreach ( $summary as $row ) : ?>
					<li>| <a href="<?php echo esc_url( add_query_arg( 'channel', rawurlencode( $row['channel'] ), $base ) ); ?>" <?php echo $channel === $row['channel'] ? 'class="current"' : ''; ?>><?php echo esc_html( $row['channel'] ); ?> <span class="count">(<?php echo (int) $row['leads']; ?>)</span></a></li>
				<?php endforeach; ?>
			</ul>

			<table class="widefat striped" style="margin-top:12px">
				<thead><tr>
					<th><?php esc_html_e( 'Date (UTC)', 'lead-source-capture' ); ?></th>
					<th><?php esc_html_e( 'Form', 'lead-source-capture' ); ?></th>
					<th><?php esc_html_e( 'Email', 'lead-source-capture' ); ?></th>
					<th><?php esc_html_e( 'Channel', 'lead-source-capture' ); ?></th>
					<th><?php esc_html_e( 'Campaign', 'lead-source-capture' ); ?></th>
					<th><?php esc_html_e( 'Keyword', 'lead-source-capture' ); ?></th>
					<th><?php esc_html_e( 'Click ID', 'lead-source-capture' ); ?></th>
					<th><?php esc_html_e( 'First visit', 'lead-source-capture' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="8"><?php esc_html_e( 'No leads yet. Submit a form on your site from a link with ?utm_source=test&gclid=test to try it.', 'lead-source-capture' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td><?php echo esc_html( $r['created_at'] ); ?></td>
						<td><?php echo esc_html( $r['form_name'] ? $r['form_name'] : $r['form_plugin'] . ' #' . $r['form_id'] ); ?></td>
						<td><?php echo esc_html( $r['email'] ); ?></td>
						<td><strong><?php echo esc_html( $r['channel'] ); ?></strong></td>
						<td><?php echo esc_html( $r['utm_campaign'] ); ?></td>
						<td><?php echo esc_html( $r['utm_term'] ); ?></td>
						<td><?php if ( $r['click_id'] ) : ?><code style="font-size:11px"><?php echo esc_html( strlen( $r['click_id'] ) > 28 ? substr( $r['click_id'], 0, 28 ) . '…' : $r['click_id'] ); ?></code><?php endif; ?></td>
						<td><?php echo esc_html( $r['first_channel'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php
			$pages = (int) ceil( $total / self::PER_PAGE );
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $paged,
							'total'   => $pages,
						)
					)
				);
				echo '</div></div>';
			}
			?>

			<?php self::render_gads_box( $s ); ?>

			<h2 style="margin-top:32px"><?php esc_html_e( 'Settings', 'lead-source-capture' ); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'lsc_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="lsc_days"><?php esc_html_e( 'Remember visitors for', 'lead-source-capture' ); ?></label></th>
						<td><input id="lsc_days" type="number" min="1" max="730" name="lsc_settings[cookie_days]" value="<?php echo (int) $s['cookie_days']; ?>" class="small-text"> <?php esc_html_e( 'days', 'lead-source-capture' ); ?>
						<p class="description"><?php esc_html_e( 'Google Ads accepts offline conversion uploads for 90 days after the click.', 'lead-source-capture' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Notification emails', 'lead-source-capture' ); ?></th>
						<td><label><input type="checkbox" name="lsc_settings[email_append]" value="1" <?php checked( $s['email_append'] ); ?>> <?php esc_html_e( 'Add the lead source to admin notification emails (Contact Form 7, Gravity Forms). For WPForms, add the {lead_source} smart tag to your notification.', 'lead-source-capture' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="lsc_gname"><?php esc_html_e( 'Google Ads conversion name', 'lead-source-capture' ); ?></label></th>
						<td><input id="lsc_gname" type="text" class="regular-text" name="lsc_settings[gads_conversion_name]" value="<?php echo esc_attr( $s['gads_conversion_name'] ); ?>">
						<p class="description"><?php esc_html_e( 'Must match the name of an "Import from clicks" conversion action in Google Ads exactly.', 'lead-source-capture' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="lsc_gvalue"><?php esc_html_e( 'Value per lead', 'lead-source-capture' ); ?></label></th>
						<td><input id="lsc_gvalue" type="number" step="0.01" min="0" class="small-text" name="lsc_settings[gads_value]" value="<?php echo esc_attr( $s['gads_value'] ); ?>">
						<input type="text" maxlength="3" class="small-text" name="lsc_settings[gads_currency]" value="<?php echo esc_attr( $s['gads_currency'] ); ?>" aria-label="<?php esc_attr_e( 'Currency', 'lead-source-capture' ); ?>">
						<p class="description"><?php esc_html_e( 'Optional. Leave blank to use the default value set on the conversion action.', 'lead-source-capture' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Cookie consent', 'lead-source-capture' ); ?></th>
						<td><label><input type="checkbox" name="lsc_settings[require_consent]" value="1" <?php checked( $s['require_consent'] ); ?>> <?php esc_html_e( 'Wait for consent before saving the cookie', 'lead-source-capture' ); ?></label>
						<p class="description"><?php echo wp_kses_post( __( 'When on, call <code>LSC.consent()</code> from your cookie banner once the visitor accepts. Forms submitted on the landing page still carry the source either way.', 'lead-source-capture' ) ); ?></p></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'lead-source-capture' ), 403 );
		}
		check_admin_referer( 'lsc_export' );
		$channel = isset( $_GET['channel'] ) ? sanitize_text_field( wp_unslash( $_GET['channel'] ) ) : '';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=lead-sources-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out    = fopen( 'php://output', 'w' );
		$header = false;
		$offset = 0;
		do {
			$rows = LSC_Store::rows( 500, $offset, $channel );
			foreach ( $rows as $r ) {
				$flat = LSC_Store::flatten( $r );
				if ( ! $header ) {
					fputcsv( $out, array_keys( $flat ) );
					$header = true;
				}
				fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $flat ) );
			}
			$offset += 500;
		} while ( count( $rows ) === 500 );
		if ( ! $header ) {
			fputcsv( $out, array( 'No leads yet' ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Leads from the last 90 days, the longest window Google accepts. */
	private static function gads_build( $format, array $s ) {
		$leads = LSC_Store::rows_since( gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) );
		return LSC_Google_Ads::build(
			$leads,
			$format,
			array(
				'conversion_name' => $s['gads_conversion_name'],
				'value'           => $s['gads_value'],
				'currency'        => $s['gads_currency'],
				'now'             => time(),
			)
		);
	}

	private static function render_gads_box( array $s ) {
		$gclid = self::gads_build( 'gclid', $s );
		$ecl   = self::gads_build( 'ecl', $s );
		$url   = function ( $format ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=lsc_gads_export&format=' . $format ), 'lsc_gads_export' );
		};
		?>
		<div class="card" style="max-width:none;margin-top:28px">
			<h2 class="title"><?php esc_html_e( 'Send leads back to Google Ads', 'lead-source-capture' ); ?></h2>
			<p><?php
			/* translators: %s: conversion action name. */
			echo esc_html( sprintf( __( 'Download a file for Goals → Conversions → Uploads in Google Ads. Each lead is uploaded as a "%s" conversion, so Smart Bidding learns which clicks became real leads.', 'lead-source-capture' ), $s['gads_conversion_name'] ) );
			?></p>
			<table class="widefat" style="max-width:820px">
				<tbody>
				<tr>
					<td><strong><?php esc_html_e( 'Enhanced conversions for leads', 'lead-source-capture' ); ?></strong> <em>(<?php esc_html_e( 'recommended by Google', 'lead-source-capture' ); ?>)</em><br>
					<span class="description"><?php esc_html_e( 'Google click ID plus the lead\'s email, hashed with SHA-256 before it leaves your site. Last 63 days.', 'lead-source-capture' ); ?></span></td>
					<td><?php echo esc_html( self::gads_summary( $ecl ) ); ?></td>
					<td><a class="button button-primary" href="<?php echo esc_url( $url( 'ecl' ) ); ?>"><?php esc_html_e( 'Download', 'lead-source-capture' ); ?></a></td>
				</tr>
				<tr>
					<td><strong><?php esc_html_e( 'Google click ID only', 'lead-source-capture' ); ?></strong><br>
					<span class="description"><?php esc_html_e( 'Standard offline conversion import. Leads with a GCLID from the last 90 days.', 'lead-source-capture' ); ?></span></td>
					<td><?php echo esc_html( self::gads_summary( $gclid ) ); ?></td>
					<td><a class="button" href="<?php echo esc_url( $url( 'gclid' ) ); ?>"><?php esc_html_e( 'Download', 'lead-source-capture' ); ?></a></td>
				</tr>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Use the upload template that matches your conversion action. If Google rejects the file, compare its column headers with the template you can download on the Uploads page.', 'lead-source-capture' ); ?></p>
		</div>
		<?php
	}

	private static function gads_summary( array $built ) {
		$ready = count( $built['rows'] ) - 1;
		$why   = array(
			'no_gclid'    => __( 'no Google click ID', 'lead-source-capture' ),
			'no_match_id' => __( 'no click ID or email', 'lead-source-capture' ),
			'too_old'     => __( 'click too old', 'lead-source-capture' ),
		);
		$parts = array();
		foreach ( $built['skipped'] as $k => $n ) {
			if ( $n ) {
				$parts[] = $n . ' ' . $why[ $k ];
			}
		}
		/* translators: %d: number of leads. */
		$out = sprintf( _n( '%d lead ready', '%d leads ready', $ready, 'lead-source-capture' ), $ready );
		return $parts ? $out . ' (' . __( 'skipped:', 'lead-source-capture' ) . ' ' . implode( ', ', $parts ) . ')' : $out;
	}

	public static function gads_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'lead-source-capture' ), 403 );
		}
		check_admin_referer( 'lsc_gads_export' );
		$format = isset( $_GET['format'] ) && 'ecl' === $_GET['format'] ? 'ecl' : 'gclid';
		$built  = self::gads_build( $format, lsc_settings() );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=google-ads-' . ( 'ecl' === $format ? 'enhanced-leads' : 'gclid' ) . '-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		// Values are validated in LSC_Google_Ads (click IDs are [A-Za-z0-9_-] only), so
		// they are written as-is: a quote prefix would corrupt real click IDs.
		foreach ( $built['rows'] as $row ) {
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Stops spreadsheet formula injection from visitor-supplied values. */
	public static function csv_safe( $v ) {
		$v = (string) $v;
		return ( '' !== $v && false !== strpos( '=+-@', $v[0] ) ) ? "'" . $v : $v;
	}
}
