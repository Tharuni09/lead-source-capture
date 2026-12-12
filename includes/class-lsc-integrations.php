<?php
/**
 * Hooks into popular form plugins: saves the lead source and adds it to
 * admin notification emails.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSC_Integrations {

	public static function init() {
		// Contact Form 7.
		add_action( 'wpcf7_submit', array( __CLASS__, 'cf7_submit' ), 10, 2 );
		add_filter( 'wpcf7_mail_components', array( __CLASS__, 'cf7_mail' ), 10, 3 );

		// WPForms: logs every entry and adds a {lead_source} smart tag for emails.
		add_action( 'wpforms_process_complete', array( __CLASS__, 'wpforms_complete' ), 10, 4 );
		add_filter( 'wpforms_smart_tags', array( __CLASS__, 'wpforms_tags' ) );
		add_filter( 'wpforms_smart_tag_process', array( __CLASS__, 'wpforms_tag_value' ), 10, 2 );

		// Gravity Forms.
		add_action( 'gform_after_submission', array( __CLASS__, 'gravity_submit' ), 10, 2 );
		add_filter( 'gform_notification', array( __CLASS__, 'gravity_notification' ), 10, 3 );

		// Elementor Pro forms.
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'elementor_record' ), 10, 2 );

		// Any custom form: do_action( 'lsc_capture', 'my-form', $id, $name, $values );
		add_action( 'lsc_capture', array( __CLASS__, 'capture' ), 10, 4 );
	}

	/** Source data for the request being handled. */
	public static function attribution() {
		static $attr = null;
		if ( null === $attr ) {
			$attr = LSC_Attribution::from_request( wp_unslash( $_POST ), wp_unslash( $_COOKIE ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		return $attr;
	}

	/** Saves one lead. Usable from custom code too. */
	public static function capture( $plugin, $form_id = '', $form_name = '', $values = array(), $page_url = '' ) {
		return LSC_Store::save(
			array(
				'form_plugin' => $plugin,
				'form_id'     => $form_id,
				'form_name'   => $form_name,
				'email'       => LSC_Attribution::find_email( $values ),
				'page_url'    => $page_url ? $page_url : (string) wp_get_raw_referer(),
			),
			self::attribution()
		);
	}

	// ---- Contact Form 7 ----------------------------------------------------

	public static function cf7_submit( $form, $result ) {
		$status = is_array( $result ) && isset( $result['status'] ) ? $result['status'] : '';
		if ( ! in_array( $status, array( 'mail_sent', 'mail_failed' ), true ) || ! class_exists( 'WPCF7_Submission' ) ) {
			return;
		}
		$sub    = WPCF7_Submission::get_instance();
		$values = $sub ? $sub->get_posted_data() : array();
		$url    = $sub ? (string) $sub->get_meta( 'url' ) : '';
		self::capture( 'contact-form-7', $form->id(), $form->title(), $values, $url );
	}

	public static function cf7_mail( $components, $form, $mail ) {
		if ( ! lsc_settings()['email_append'] || ! is_object( $mail ) || ! method_exists( $mail, 'name' ) ) {
			return $components;
		}
		if ( 'mail' !== $mail->name() ) {
			return $components; // Leave the auto-reply to the visitor alone.
		}
		$block = LSC_Attribution::email_block( self::attribution() );
		$html  = method_exists( $mail, 'get' ) && $mail->get( 'use_html' );
		$components['body'] .= $html ? nl2br( esc_html( $block ) ) : $block;
		return $components;
	}

	// ---- WPForms -------------------------------------------------------------

	public static function wpforms_complete( $fields, $entry, $form_data, $entry_id ) {
		$values = array();
		foreach ( (array) $fields as $f ) {
			$values[] = isset( $f['value'] ) ? $f['value'] : '';
		}
		$title = isset( $form_data['settings']['form_title'] ) ? $form_data['settings']['form_title'] : '';
		self::capture( 'wpforms', isset( $form_data['id'] ) ? $form_data['id'] : '', $title, $values );
	}

	public static function wpforms_tags( $tags ) {
		$tags['lead_source'] = __( 'Lead source (channel, campaign, keyword, click ID)', 'lead-source-capture' );
		return $tags;
	}

	public static function wpforms_tag_value( $content, $tag ) {
		if ( 'lead_source' === $tag ) {
			$content = str_replace( '{lead_source}', LSC_Attribution::email_block( self::attribution() ), $content );
		}
		return $content;
	}

	// ---- Gravity Forms -------------------------------------------------------

	public static function gravity_submit( $entry, $form ) {
		$values = array();
		foreach ( (array) $entry as $k => $v ) {
			if ( is_numeric( $k ) || false !== strpos( (string) $k, '.' ) ) {
				$values[] = $v;
			}
		}
		$url = isset( $entry['source_url'] ) ? $entry['source_url'] : '';
		self::capture( 'gravity-forms', isset( $form['id'] ) ? $form['id'] : '', isset( $form['title'] ) ? $form['title'] : '', $values, $url );
	}

	public static function gravity_notification( $notification, $form, $entry ) {
		if ( ! lsc_settings()['email_append'] ) {
			return $notification;
		}
		// "field" means the email goes to the address the visitor typed: skip those.
		if ( isset( $notification['toType'] ) && 'field' === $notification['toType'] ) {
			return $notification;
		}
		$block = LSC_Attribution::email_block( self::attribution() );
		$html  = ! isset( $notification['message_format'] ) || 'html' === $notification['message_format'];
		$notification['message'] .= $html ? nl2br( esc_html( $block ) ) : $block;
		return $notification;
	}

	// ---- Elementor Pro -------------------------------------------------------

	public static function elementor_record( $record, $handler ) {
		$values = array();
		foreach ( (array) $record->get( 'fields' ) as $f ) {
			$values[] = isset( $f['value'] ) ? $f['value'] : '';
		}
		self::capture( 'elementor', (string) $record->get_form_settings( 'id' ), (string) $record->get_form_settings( 'form_name' ), $values );
	}
}
