<?php
/**
 * Front end output: shortcode, block and styles.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders forms.
 */
class NPFRM_Render {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_shortcode( 'nonprofit_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_script' ) );
	}

	/**
	 * Register the stylesheet. It loads only when a form is printed (and in the block editor).
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( 'nonprofit-forms', NPFRM_URL . 'assets/forms.css', array(), NPFRM_VERSION );
	}

	/**
	 * Register the small script that shows and hides conditional fields.
	 *
	 * @return void
	 */
	public static function register_script() {
		wp_register_script( 'nonprofit-forms', NPFRM_URL . 'assets/forms.js', array(), NPFRM_VERSION, true );
	}

	/**
	 * Register the server-rendered block.
	 *
	 * @return void
	 */
	public static function register_block() {
		register_block_type(
			NPFRM_DIR . 'blocks/form',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
		wp_set_script_translations( 'nonprofit-forms-form-editor-script', 'nonprofit-forms' );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$id   = isset( $attributes['formId'] ) ? (int) $attributes['formId'] : 0;
		$form = self::form( $id );
		if ( '' === $form ) {
			return '';
		}
		list( $classes, $style ) = self::block_style( $attributes );
		$wrapper                 = get_block_wrapper_attributes(
			array(
				'class' => 'npfrm-block ' . $classes,
				'style' => $style,
			)
		);
		return '<div ' . $wrapper . '>' . $form . '</div>';
	}

	/**
	 * Accept only plain colour values (hex, rgb, hsl) from block attributes.
	 *
	 * @param mixed $value Colour.
	 * @return string Empty when not valid.
	 */
	public static function clean_color( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		return preg_match( '/^(#[0-9a-f]{3,8}|(rgb|hsl)a?\([0-9\s.,%\/deg]+\))$/i', $value ) ? $value : '';
	}

	/**
	 * Turn block attributes into CSS custom properties and state classes.
	 *
	 * @param array $a Attributes.
	 * @return array{0:string,1:string} Classes and inline style.
	 */
	public static function block_style( array $a ) {
		$map     = array(
			'labelColor'       => '--npfrm-label',
			'fieldBackground'  => '--npfrm-field-bg',
			'fieldText'        => '--npfrm-field-text',
			'fieldBorder'      => '--npfrm-field-border',
			'buttonBackground' => '--npfrm-btn-bg',
			'buttonText'       => '--npfrm-btn-text',
		);
		$style   = '';
		$classes = array();
		foreach ( $map as $attr => $var ) {
			$color = isset( $a[ $attr ] ) ? self::clean_color( $a[ $attr ] ) : '';
			if ( '' !== $color ) {
				$style .= $var . ':' . $color . ';';
			}
		}
		if ( isset( $a['fieldRadius'] ) ) {
			$style .= '--npfrm-radius:' . min( 32, max( 0, (int) $a['fieldRadius'] ) ) . 'px;';
		}
		if ( ! empty( $a['buttonBackground'] ) || ! empty( $a['buttonText'] ) || ( isset( $a['buttonStyle'] ) && 'outline' === $a['buttonStyle'] ) ) {
			$classes[] = 'has-npfrm-button-colors';
		}
		if ( isset( $a['buttonStyle'] ) && 'outline' === $a['buttonStyle'] ) {
			$classes[] = 'is-npfrm-outline';
		}
		return array( implode( ' ', $classes ), $style );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'nonprofit_form' );
		return self::form( (int) $atts['id'] );
	}

	/**
	 * Build a form's HTML.
	 *
	 * @param int $id Form ID.
	 * @return string
	 */
	public static function form( $id ) {
		$form = NPFRM_Form::get( $id );
		if ( ! $form ) {
			return current_user_can( 'manage_options' )
				? '<p class="npfrm-notice">' . esc_html__( 'Nonprofit Forms: this form was not found or is not published.', 'nonprofit-forms' ) . '</p>'
				: '';
		}
		wp_enqueue_style( 'nonprofit-forms' );
		wp_enqueue_script( 'nonprofit-forms' );

		if ( ! NPFRM_Form::can_access( $form ) ) {
			return '<div class="npfrm-wrap"><p class="npfrm-notice">' . esc_html( $form['settings']['access_msg'] ) . '</p></div>';
		}
		$closed = NPFRM_Form::closed_reason( $form );

		// Read-only display state from the redirect after a submission.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status = '';
		if ( isset( $_GET['npfrm_form'] ) && (int) $_GET['npfrm_form'] === $form['id'] && isset( $_GET['npfrm_s'] ) ) {
			$status = sanitize_key( wp_unslash( $_GET['npfrm_s'] ) );
		}
		$state = array(
			'values' => array(),
			'errors' => array(),
		);
		if ( 'error' === $status && isset( $_GET['npfrm_k'] ) ) {
			$saved = get_transient( 'npfrm_state_' . sanitize_key( wp_unslash( $_GET['npfrm_k'] ) ) );
			if ( is_array( $saved ) ) {
				$state = wp_parse_args( $saved, $state );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$accepted = in_array( $status, array( 'success', 'saved_mail_failed', 'mail_only' ), true );
		if ( '' !== $closed && ! $accepted ) {
			return '<div class="npfrm-wrap"><p class="npfrm-notice">' . esc_html( $closed ) . '</p></div>';
		}
		if ( ! $accepted && ! is_user_logged_in() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! is_admin() ) {
			NPFRM_Stats::bump( $form['id'], 'views' );
		}

		$anchor = 'npfrm-form-' . $form['id'];
		$html   = '<div class="npfrm-wrap" id="' . esc_attr( $anchor ) . '">';

		if ( 'saved_mail_failed' === $status ) {
			return $html . '<div class="npfrm-summary" role="status">' . esc_html__( 'Your submission was saved on this website, but the notification email could not be sent. Please do not submit it again. Contact the website team if you need confirmation.', 'nonprofit-forms' ) . '</div></div>';
		}
		if ( 'mail_only' === $status ) {
			return $html . '<div class="npfrm-summary" role="status">' . esc_html__( 'The mail system accepted your submission, but a copy could not be saved on this website. This does not confirm email delivery. Please do not submit it again; contact the website team if you need confirmation.', 'nonprofit-forms' ) . '</div></div>';
		}
		if ( 'success' === $status ) {
			return $html . '<div class="npfrm-success" role="status">' . esc_html( $form['settings']['success'] ) . '</div></div>';
		}
		if ( 'error' === $status ) {
			$msg   = ! empty( $state['general'] ) ? $state['general'] : __( 'Please correct the highlighted fields. For your privacy, your answers were not kept. Please fill the form again.', 'nonprofit-forms' );
			$html .= '<div class="npfrm-summary" role="alert">' . esc_html( $msg ) . '</div>';
		}

		$return = get_permalink();
		if ( ! $return ) {
			$return = home_url( '/' );
		}

		$html .= '<form class="npfrm-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" novalidate>';
		$html .= '<input type="hidden" name="action" value="npfrm_submit" />';
		$html .= '<input type="hidden" name="npfrm_form_id" value="' . esc_attr( $form['id'] ) . '" />';
		$html .= '<input type="hidden" name="npfrm_return" value="' . esc_url( $return ) . '" />';
		$html .= NPFRM_Spam::render_inputs( $form['id'] );

		// Show the unconditional consent checkbox last, just above the privacy note and Send.
		$ordered = array();
		$consent = array();
		foreach ( $form['fields'] as $field ) {
			if ( 'consent' === $field['type'] && empty( $field['show_if']['field'] ) ) {
				$consent[] = $field;
			} else {
				$ordered[] = $field;
			}
		}
		$ordered = array_merge( $ordered, $consent );

		foreach ( $ordered as $field ) {
			if ( 'consent' === $field['type'] ) {
				$field['privacy_url'] = NPFRM_Form::privacy_url( $form );
			}
			$name  = NPFRM_Fields::name( $field );
			$value = isset( $state['values'][ $name ] ) ? $state['values'][ $name ] : '';
			$error = isset( $state['errors'][ $name ] ) ? $state['errors'][ $name ] : '';
			$html .= NPFRM_Fields::render( $field, $value, $form['id'], $error );
		}

		$notice = NPFRM_Form::notice_text( $form );
		if ( '' !== $notice ) {
			$html .= '<p class="npfrm-privacy">' . esc_html( $notice );
			$purl = NPFRM_Form::privacy_url( $form );
			if ( '' !== $purl ) {
				$html .= ' <a href="' . esc_url( $purl ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'nonprofit-forms' ) . '</a>';
			}
			$html .= '</p>';
		}
		$html .= '<div class="npfrm-actions"><button type="submit" class="npfrm-submit wp-element-button">' . esc_html( $form['settings']['submit'] ) . '</button></div>';
		$html .= '</form></div>';

		/**
		 * Filter the finished form HTML.
		 *
		 * @param string $html Markup.
		 * @param array  $form Form.
		 */
		return apply_filters( 'npfrm_form_html', $html, $form );
	}
}
