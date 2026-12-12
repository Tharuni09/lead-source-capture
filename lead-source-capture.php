<?php
/**
 * Plugin Name:       Lead Source Capture
 * Description:       Records which ad, keyword and campaign brought in every form lead (GCLID, MSCLKID, FBCLID, UTM tags, landing page, referrer) and adds it to your form entries and notification emails.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Tharuni
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lead-source-capture
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LSC_VERSION', '0.1.0' );
define( 'LSC_FILE', __FILE__ );
define( 'LSC_DIR', plugin_dir_path( __FILE__ ) );
define( 'LSC_URL', plugin_dir_url( __FILE__ ) );

require_once LSC_DIR . 'includes/class-lsc-attribution.php';
require_once LSC_DIR . 'includes/class-lsc-store.php';
require_once LSC_DIR . 'includes/class-lsc-integrations.php';
require_once LSC_DIR . 'includes/class-lsc-admin.php';

register_activation_hook( __FILE__, array( 'LSC_Store', 'install' ) );

/**
 * Plugin settings with defaults.
 *
 * @return array{cookie_days:int, require_consent:bool, email_append:bool}
 */
function lsc_settings() {
	$saved = get_option( 'lsc_settings', array() );
	$s     = wp_parse_args(
		is_array( $saved ) ? $saved : array(),
		array(
			'cookie_days'     => 90,
			'require_consent' => 0,
			'email_append'    => 1,
		)
	);
	return array(
		'cookie_days'     => max( 1, min( 730, (int) $s['cookie_days'] ) ),
		'require_consent' => (bool) $s['require_consent'],
		'email_append'    => (bool) $s['email_append'],
	);
}

add_action(
	'wp_enqueue_scripts',
	function () {
		$s = lsc_settings();
		wp_enqueue_script( 'lead-source-capture', LSC_URL . 'assets/lsc.js', array(), LSC_VERSION, false );
		wp_add_inline_script(
			'lead-source-capture',
			'window.lscConfig = ' . wp_json_encode(
				array(
					'cookieDays'     => $s['cookie_days'],
					'requireConsent' => $s['require_consent'],
				)
			) . ';',
			'before'
		);
	}
);

add_action( 'plugins_loaded', array( 'LSC_Store', 'maybe_upgrade' ) );
add_action( 'plugins_loaded', array( 'LSC_Integrations', 'init' ), 20 );
add_action( 'plugins_loaded', array( 'LSC_Admin', 'init' ) );
