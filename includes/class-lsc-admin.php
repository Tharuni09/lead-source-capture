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

	/** Stops spreadsheet formula injection from visitor-supplied values. */
	public static function csv_safe( $v ) {
		$v = (string) $v;
		return ( '' !== $v && false !== strpos( '=+-@', $v[0] ) ) ? "'" . $v : $v;
	}
}
