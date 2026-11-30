<?php
/**
 * Form post type and form data access.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the form post type and reads forms.
 */
class NPFRM_Form {

	const POST_TYPE = 'npfrm_form';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ) );
	}

	/**
	 * Register the (private) form post type.
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Nonprofit Forms', 'nonprofit-forms' ),
					'singular_name' => __( 'Form', 'nonprofit-forms' ),
					'add_new_item'  => __( 'Add new form', 'nonprofit-forms' ),
					'edit_item'     => __( 'Edit form', 'nonprofit-forms' ),
					'all_items'     => __( 'All forms', 'nonprofit-forms' ),
					'menu_name'     => __( 'Nonprofit Forms', 'nonprofit-forms' ),
					'not_found'     => __( 'No forms yet.', 'nonprofit-forms' ),
				),
				'public'          => false,
				'show_in_rest'    => true,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-feedback',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array(
					'edit_post'              => 'manage_options',
					'read_post'              => 'manage_options',
					'delete_post'            => 'manage_options',
					'edit_posts'             => 'manage_options',
					'edit_others_posts'      => 'manage_options',
					'delete_posts'           => 'manage_options',
					'delete_others_posts'    => 'manage_options',
					'publish_posts'          => 'manage_options',
					'read_private_posts'     => 'manage_options',
					'delete_private_posts'   => 'manage_options',
					'delete_published_posts' => 'manage_options',
					'edit_private_posts'     => 'manage_options',
					'edit_published_posts'   => 'manage_options',
					'create_posts'           => 'manage_options',
				),
				'map_meta_cap'    => false,
			)
		);
	}

	/**
	 * Remove a form's entries when the form is deleted for good.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_delete( $post_id ) {
		if ( self::POST_TYPE === get_post_type( $post_id ) ) {
			NPFRM_Entries::delete_for_form( $post_id );
			NPFRM_Stats::delete_for_form( $post_id );
		}
	}

	/**
	 * A sensible starting form.
	 *
	 * @return array
	 */
	public static function default_fields() {
		return array(
			array(
				'id'          => 'name',
				'type'        => 'text',
				'label'       => __( 'Your name', 'nonprofit-forms' ),
				'required'    => true,
				'placeholder' => '',
				'options'     => '',
			),
			array(
				'id'          => 'email',
				'type'        => 'email',
				'label'       => __( 'Email', 'nonprofit-forms' ),
				'required'    => true,
				'placeholder' => '',
				'options'     => '',
			),
			array(
				'id'          => 'message',
				'type'        => 'textarea',
				'label'       => __( 'Message', 'nonprofit-forms' ),
				'required'    => true,
				'placeholder' => '',
				'options'     => '',
			),
			array(
				'id'          => 'consent',
				'type'        => 'consent',
				'label'       => __( 'I agree that this organisation may use my details to reply to me.', 'nonprofit-forms' ),
				'required'    => true,
				'placeholder' => '',
				'options'     => '',
			),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'to'             => get_option( 'admin_email' ),
			'success'        => __( 'Thank you. We have received your message.', 'nonprofit-forms' ),
			'submit'         => __( 'Send', 'nonprofit-forms' ),
			'store'          => true,
			// Who may see and use the form.
			'access'         => 'everyone',
			'access_roles'   => array(),
			'access_msg'     => __( 'This form is only for signed-in members.', 'nonprofit-forms' ),
			// Roles allowed to read this form's entries (administrators always can).
			'entry_roles'    => array(),
			// Schedule and limits.
			'open_from'      => '',
			'close_at'       => '',
			'max_entries'    => 0,
			'closed_msg'     => __( 'This form is closed. Thank you for your interest.', 'nonprofit-forms' ),
			// DPDP-style notice.
			'notice_on'      => false,
			'notice_purpose' => '',
			'notice_contact' => '',
			// Privacy policy page linked from the form (0 = use the WordPress privacy page).
			'privacy_page'   => 0,
			// Extras.
			'routing'        => '',
			'reply_on'       => false,
			'reply_subject'  => __( 'Thank you for contacting us', 'nonprofit-forms' ),
			'reply_body'     => __( "Hello {name},\n\nThank you for writing to us. We have received your message and will get back to you soon.", 'nonprofit-forms' ),
		);
	}

	/**
	 * Can the current visitor use this form? Administrators always can.
	 *
	 * @param array $form Form.
	 * @return bool
	 */
	public static function can_access( array $form ) {
		$s = $form['settings'];
		if ( 'everyone' === $s['access'] || current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( 'logged_in' === $s['access'] ) {
			return true;
		}
		$user = wp_get_current_user();
		return (bool) array_intersect( (array) $s['access_roles'], (array) $user->roles );
	}

	/**
	 * Is the form open right now? Returns an empty string when open, otherwise the message.
	 *
	 * @param array $form Form.
	 * @return string
	 */
	public static function closed_reason( array $form ) {
		$s   = $form['settings'];
		$now = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared with site-time inputs.
		if ( ! empty( $s['open_from'] ) && strtotime( $s['open_from'] ) > $now ) {
			return $s['closed_msg'];
		}
		if ( ! empty( $s['close_at'] ) && strtotime( $s['close_at'] ) <= $now ) {
			return $s['closed_msg'];
		}
		if ( (int) $s['max_entries'] > 0 && NPFRM_Entries::count_for_form( $form['id'] ) >= (int) $s['max_entries'] ) {
			return $s['closed_msg'];
		}
		return '';
	}

	/**
	 * Privacy policy URL for a form: its own setting first, then the
	 * WordPress privacy policy page. Empty when neither exists.
	 *
	 * @param array $form Form.
	 * @return string
	 */
	public static function privacy_url( array $form ) {
		$pid = isset( $form['settings']['privacy_page'] ) ? (int) $form['settings']['privacy_page'] : 0;
		if ( ! $pid ) {
			$pid = (int) get_option( 'wp_page_for_privacy_policy' );
		}
		if ( ! $pid || 'publish' !== get_post_status( $pid ) ) {
			return '';
		}
		$url = get_permalink( $pid );
		return $url ? $url : '';
	}

	/**
	 * Plain-language notice shown with the form. Lists what is collected and why,
	 * and how to withdraw consent or ask for deletion.
	 *
	 * @param array $form Form.
	 * @return string Empty when the notice is off.
	 */
	public static function notice_text( array $form ) {
		$s = $form['settings'];
		if ( empty( $s['notice_on'] ) ) {
			return '';
		}
		$labels = array();
		foreach ( $form['fields'] as $field ) {
			if ( 'consent' !== $field['type'] && '' !== $field['label'] ) {
				$labels[] = $field['label'];
			}
		}
		$text = sprintf(
			/* translators: %s: list of the details this form collects. */
			__( 'What we collect: %s.', 'nonprofit-forms' ),
			implode( ', ', $labels )
		);
		$text .= ' ' . sprintf(
			/* translators: %s: why the details are collected. */
			__( 'Why: %s', 'nonprofit-forms' ),
			'' !== $s['notice_purpose'] ? $s['notice_purpose'] : __( 'to reply to you.', 'nonprofit-forms' )
		);
		if ( '' !== $s['notice_contact'] ) {
			$text .= ' ' . sprintf(
				/* translators: %s: contact email. */
				__( 'To withdraw your consent, see or correct your details, or ask us to delete them, write to %s. It is as easy as giving consent.', 'nonprofit-forms' ),
				$s['notice_contact']
			);
		}
		return $text;
	}

	/**
	 * Load a published form.
	 *
	 * @param int $id Form ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$fields = json_decode( (string) get_post_meta( $post->ID, '_npfrm_fields', true ), true );
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			$fields = self::default_fields();
		}
		$settings = get_post_meta( $post->ID, '_npfrm_settings', true );
		$settings = wp_parse_args( is_array( $settings ) ? $settings : array(), self::default_settings() );

		return array(
			'id'       => $post->ID,
			'title'    => $post->post_title,
			'fields'   => $fields,
			'settings' => $settings,
		);
	}

	/**
	 * All published forms as id => title.
	 *
	 * @return array
	 */
	public static function choices() {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$out[ $post->ID ] = '' !== $post->post_title ? $post->post_title : '#' . $post->ID;
		}
		return $out;
	}
}
