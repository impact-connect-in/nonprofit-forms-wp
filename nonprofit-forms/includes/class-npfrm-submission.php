<?php
/**
 * Handles a submitted form.
 *
 * Works without JavaScript: a normal POST to admin-post.php, then a redirect.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Submission pipeline: spam check, validate, store, notify.
 */
class NPFRM_Submission {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_nopriv_npfrm_submit', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_npfrm_submit', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Process the request.
	 *
	 * @return void
	 */
	public static function handle() {
		// Public form: protected by a signed time token, honeypot and rate limit (see NPFRM_Spam), not a nonce, so cached pages keep working.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$post     = wp_unslash( $_POST );
		$form_id  = isset( $post['npfrm_form_id'] ) ? (int) $post['npfrm_form_id'] : 0;
		$redirect = isset( $post['npfrm_return'] ) ? esc_url_raw( $post['npfrm_return'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$redirect = wp_validate_redirect( $redirect, home_url( '/' ) );

		$form = NPFRM_Form::get( $form_id );
		if ( ! $form ) {
			wp_safe_redirect( $redirect );
			exit;
		}

		if ( ! NPFRM_Form::can_access( $form ) ) {
			self::fail( $redirect, $form['id'], array(), array(), $form['settings']['access_msg'] );
		}
		$closed = NPFRM_Form::closed_reason( $form );
		if ( '' !== $closed ) {
			self::fail( $redirect, $form['id'], array(), array(), $closed );
		}

		$clean    = array();
		$errors   = array();
		$pairs    = array();
		$texts    = array();
		$email    = '';
		$by_id    = array();
		$by_label = array();

		foreach ( $form['fields'] as $field ) {
			$name = NPFRM_Fields::name( $field );

			// Fields hidden by a rule are skipped, so they can't be forged or block the form.
			if ( ! NPFRM_Fields::is_visible( $field, $by_id ) ) {
				continue;
			}

			$raw   = isset( $post[ $name ] ) ? $post[ $name ] : '';
			$value = NPFRM_Fields::sanitize( $field, $raw );

			$clean[ $name ]        = $value;
			$by_id[ $field['id'] ] = $value;
			$error                 = NPFRM_Fields::validate( $field, $value );
			if ( ! $error && 'email' === $field['type'] && '' !== $value && NPFRM_Spam::is_disposable( $value ) ) {
				$error = __( 'Please use a permanent email address, not a temporary one.', 'nonprofit-forms' );
			}
			if ( $error ) {
				$errors[ $name ] = $error;
				continue;
			}
			$display = self::display_value( $field, $value );
			if ( '' === $display && empty( $field['required'] ) ) {
				$display = '-';
			}
			$label                            = '' !== $field['label'] ? $field['label'] : $field['id'];
			$pairs[]                          = array(
				'label' => $label,
				'value' => $display,
			);
			$by_label[ strtolower( $label ) ] = $value;
			if ( ! is_array( $value ) ) {
				$texts[] = $value;
			}
			if ( '' === $email && 'email' === $field['type'] && is_email( $value ) ) {
				$email = $value;
			}
		}

		// Spam first, so bots learn nothing about validation.
		// Only a fully sanitized copy of the request reaches the spam checks and
		// the pluggable npfrm_spam_reason filter. Raw values are used above only
		// through NPFRM_Fields::sanitize(), never passed on as-is.
		$spam_post = map_deep( $post, 'sanitize_text_field' );
		$reason    = NPFRM_Spam::check( $form['id'], $spam_post, $texts );
		if ( in_array( $reason, array( 'honeypot', 'links', 'keyword' ), true ) ) {
			self::redirect( $redirect, $form['id'], 'success' );
		}
		if ( '' !== $reason ) {
			self::fail( $redirect, $form['id'], $clean, array(), __( 'We could not send this just now. Please wait a few seconds and try again.', 'nonprofit-forms' ) );
		}
		if ( ! empty( $errors ) ) {
			self::fail( $redirect, $form['id'], $clean, $errors );
		}

		// Record which notice the person saw when they consented.
		$meta   = array();
		$notice = NPFRM_Form::notice_text( $form );
		if ( '' !== $notice ) {
			$meta['notice']    = $notice;
			$meta['notice_id'] = substr( md5( $notice ), 0, 10 );
			$meta['shown_at']  = gmdate( 'c' );
		}

		$store_requested = ! empty( $form['settings']['store'] );
		$saved = $store_requested ? NPFRM_Entries::insert( $form['id'], $pairs, $email, $meta ) : 0;
		$mail_ok = NPFRM_Mailer::notify( $form, $pairs, $email, NPFRM_Mailer::route( $form['settings']['routing'], $by_label ) );
		if ( ! $saved && ! $mail_ok ) {
			// Do not retain submitted values in a transient when storage is off.
			self::fail( $redirect, $form['id'], array(), array(), __( 'Your submission was not saved or sent. Please try again later or contact the website team.', 'nonprofit-forms' ) );
		}
		NPFRM_Stats::bump( $form['id'], 'submissions' );
		if ( ! empty( $form['settings']['reply_on'] ) && '' !== $email ) {
			NPFRM_Mailer::auto_reply( $form, $email, $pairs );
		}

		/**
		 * Fires after a clean submission was saved or accepted by the mail system.
		 *
		 * @param array $form  Form.
		 * @param array $pairs List of label/value pairs.
		 */
		do_action( 'npfrm_submitted', $form, $pairs );

		$status = 'success';
		if ( ! $mail_ok ) {
			$status = 'saved_mail_failed';
		} elseif ( $store_requested && ! $saved ) {
			$status = 'mail_only';
		}
		self::redirect( $redirect, $form['id'], $status );
	}

	/**
	 * Human readable value.
	 *
	 * @param array        $field Field.
	 * @param string|array $value Value.
	 * @return string
	 */
	private static function display_value( $field, $value ) {
		if ( 'consent' === $field['type'] ) {
			return '1' === $value ? __( 'Yes', 'nonprofit-forms' ) : __( 'No', 'nonprofit-forms' );
		}
		return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
	}

	/**
	 * Save state and redirect back with errors.
	 *
	 * @param string $redirect  URL.
	 * @param int    $form_id Form ID.
	 * @param array  $values  Submitted values.
	 * @param array  $errors  Field errors.
	 * @param string $general General message.
	 * @return void
	 */
	private static function fail( $redirect, $form_id, array $values, array $errors, $general = '' ) {
		$key = wp_generate_password( 12, false );
		set_transient(
			'npfrm_state_' . $key,
			array(
				'values'  => array(), // Error URLs must not reveal another submitter's answers.
				'errors'  => $errors,
				'general' => $general,
			),
			10 * MINUTE_IN_SECONDS
		);
		self::redirect( $redirect, $form_id, 'error', $key );
	}

	/**
	 * Redirect to the page holding the form.
	 *
	 * @param string $redirect  URL.
	 * @param int    $form_id Form ID.
	 * @param string $status  success|error|saved_mail_failed|mail_only.
	 * @param string $key     State key.
	 * @return void
	 */
	private static function redirect( $redirect, $form_id, $status, $key = '' ) {
		$args = array(
			'npfrm_form' => $form_id,
			'npfrm_s'    => $status,
		);
		if ( $key ) {
			$args['npfrm_k'] = $key;
		}
		wp_safe_redirect( add_query_arg( $args, remove_query_arg( array( 'npfrm_form', 'npfrm_s', 'npfrm_k' ), $redirect ) ) . '#npfrm-form-' . $form_id );
		exit;
	}
}
