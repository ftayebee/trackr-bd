<?php
/**
 * Data Layer Event: generate_lead, for Contact Form 7.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pushes generate_lead when Contact Form 7 says a message was sent. A validation error, spam or a failed email is not
 * a lead. Works without WooCommerce.
 *
 * The browser pushes the event (assets/js/contact-form-7.js); its ID, the form's name and the visitor's details travel
 * in Contact Form 7's own response, so nothing is baked into a page that may be cached.
 */
class Trackr_BD_Event_Lead {
	use Trackr_BD_Singleton;

	/**
	 * Key of our data in Contact Form 7's response.
	 */
	const RESPONSE_KEY = 'trackr_bd';

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! Trackr_BD_Helpers::is_enable_data_layer_leads() ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'wp_enqueue_scripts' ) );
		add_filter( 'wpcf7_feedback_response', array( $this, 'feedback_response' ), 10, 2 );
	}

	/**
	 * Enqueue the listener when Contact Form 7 is active.
	 *
	 * @return void
	 */
	public function wp_enqueue_scripts() {
		if ( ! defined( 'WPCF7_VERSION' ) ) {
			return;
		}

		wp_enqueue_script( 'trackr-bd-cf7', TRACKR_BD_URL . 'assets/js/contact-form-7.js', array(), trackr_bd_version(), true );
		wp_localize_script(
			'trackr-bd-cf7',
			'varTrackrBdLead',
			array( 'event' => Trackr_BD_Helpers::get_data_layer_event_name( 'generate_lead' ) )
		);
	}

	/**
	 * Add the lead to Contact Form 7's answer to the visitor who sent the form.
	 *
	 * @param  array $response Response.
	 * @param  array $result   Submission result.
	 * @return array
	 */
	public function feedback_response( $response, $result ) {
		if ( ! is_array( $response ) || ! isset( $result['status'] ) || 'mail_sent' !== $result['status'] || ! class_exists( 'WPCF7_Submission' ) ) {
			return $response;
		}

		$submission = WPCF7_Submission::get_instance();
		$form       = $submission ? $submission->get_contact_form() : null;
		if ( ! $form ) {
			return $response;
		}

		$lead_forms = Trackr_BD_Helpers::get_lead_forms();
		if ( ! empty( $lead_forms ) && ! in_array( (int) $form->id(), $lead_forms, true ) ) {
			// Said here, not in the page: a cached page would keep an old choice of forms.
			$response[ self::RESPONSE_KEY ] = array( 'skip' => true );

			return $response;
		}

		$lead = array(
			'event_id'  => Trackr_BD_Helpers::event_id( 'generate_lead' ),
			'form_name' => wp_strip_all_tags( (string) $form->title() ),
		);

		if ( Trackr_BD_Helpers::is_enable_data_layer_user_data() ) {
			$user_data = self::user_data( $form, $submission );
			if ( ! empty( $user_data ) ) {
				$lead['user_data'] = $user_data;
			}
		}

		$response[ self::RESPONSE_KEY ] = $lead;

		return $response;
	}

	/**
	 * The email and phone the visitor typed: the form's first filled-in email field and telephone field.
	 *
	 * @param  WPCF7_ContactForm $form       Form.
	 * @param  WPCF7_Submission  $submission Submission.
	 * @return array
	 */
	private static function user_data( $form, $submission ) {
		$user_data = array();
		foreach ( array( 'email' => 'email', 'tel' => 'phone' ) as $basetype => $key ) {
			foreach ( $form->scan_form_tags( array( 'basetype' => $basetype ) ) as $tag ) {
				$value = $submission->get_posted_data( $tag->name );
				if ( is_string( $value ) && '' !== trim( $value ) ) {
					$user_data[ $key ] = trim( $value );
					break;
				}
			}
		}

		return Trackr_BD_Helpers::normalize_user_data_phones( $user_data );
	}
}
