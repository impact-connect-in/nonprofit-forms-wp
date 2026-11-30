<?php
/**
 * Email notifications.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends the notification email through wp_mail().
 */
class NPFRM_Mailer {

	/**
	 * Notify the form owner.
	 *
	 * @param array  $form    Form array from NPFRM_Form::get().
	 * @param array  $values  List of label/value pairs.
	 * @param string $reply_to Submitter email, if any.
	 * @param array  $extra_to Extra recipients chosen by routing rules.
	 * @return bool
	 */
	public static function notify( array $form, array $values, $reply_to = '', array $extra_to = array() ) {
		$to = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $form['settings']['to'] ) ) ), 'is_email' );
		if ( empty( $to ) ) {
			$to = array( get_option( 'admin_email' ) );
		}
		$to = array_values( array_unique( array_merge( $to, $extra_to ) ) );

		/* translators: 1: form title, 2: site name. */
		$subject = sprintf( __( '[%2$s] New submission: %1$s', 'nonprofit-forms' ), $form['title'], wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$subject = self::strip_newlines( $subject );

		$lines = array();
		foreach ( $values as $pair ) {
			$lines[] = $pair['label'] . ': ' . $pair['value'];
		}
		$body = implode( "\n\n", $lines ) . "\n\n--\n" . home_url();

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . self::strip_newlines( $reply_to );
		}

		/**
		 * Filter the notification before it is sent.
		 *
		 * @param array $mail Keys: to, subject, body, headers.
		 * @param array $form Form.
		 */
		$mail = apply_filters(
			'npfrm_notification',
			array(
				'to'      => $to,
				'subject' => $subject,
				'body'    => $body,
				'headers' => $headers,
			),
			$form
		);

		return wp_mail( $mail['to'], $mail['subject'], $mail['body'], $mail['headers'] );
	}

	/**
	 * Remove line breaks so header injection is impossible.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function strip_newlines( $text ) {
		return trim( preg_replace( '/[\r\n]+/', ' ', $text ) );
	}

	/**
	 * Work out extra recipients from routing rules.
	 * One rule per line: Field label = value => email@example.org
	 *
	 * @param string $rules    Rules text.
	 * @param array  $by_label Submitted values keyed by lower-case field label.
	 * @return string[]
	 */
	public static function route( $rules, array $by_label ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $rules ) as $line ) {
			$halves = explode( '=>', $line );
			if ( 2 !== count( $halves ) ) {
				continue;
			}
			$cond = explode( '=', $halves[0], 2 );
			$addr = sanitize_email( trim( $halves[1] ) );
			if ( 2 !== count( $cond ) || ! is_email( $addr ) ) {
				continue;
			}
			$label = strtolower( trim( $cond[0] ) );
			$want  = trim( $cond[1] );
			if ( ! isset( $by_label[ $label ] ) ) {
				continue;
			}
			$have = $by_label[ $label ];
			if ( is_array( $have ) ? in_array( $want, $have, true ) : 0 === strcasecmp( (string) $have, $want ) ) {
				$out[] = $addr;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Thank-you email to the person who filled the form. Goes only to the address they typed.
	 *
	 * @param array  $form  Form.
	 * @param string $email Submitter address.
	 * @param array  $pairs Label/value pairs.
	 * @return bool
	 */
	public static function auto_reply( array $form, $email, array $pairs ) {
		if ( ! is_email( $email ) ) {
			return false;
		}
		$name = '';
		foreach ( $form['fields'] as $i => $field ) {
			if ( 'text' === $field['type'] && isset( $pairs[ $i ] ) ) {
				$name = $pairs[ $i ]['value'];
				break;
			}
		}
		$name = mb_substr( trim( preg_replace( '/[\r\n]+/', ' ', wp_strip_all_tags( $name ) ) ), 0, 60 );
		$body = str_replace( '{name}', '' !== $name ? $name : __( 'there', 'nonprofit-forms' ), $form['settings']['reply_body'] );
		$mail = array(
			'to'      => $email,
			'subject' => self::strip_newlines( $form['settings']['reply_subject'] ),
			'body'    => $body . "\n\n--\n" . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'headers' => array( 'Content-Type: text/plain; charset=UTF-8' ),
		);
		/**
		 * Filter the auto-reply before it is sent.
		 *
		 * @param array $mail Keys: to, subject, body, headers.
		 * @param array $form Form.
		 */
		$mail = apply_filters( 'npfrm_auto_reply', $mail, $form );
		return wp_mail( $mail['to'], $mail['subject'], $mail['body'], $mail['headers'] );
	}
}
