<?php
/**
 * Admin screens: form editor, entries, settings.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class NPFRM_Admin {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes_' . NPFRM_Form::POST_TYPE, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . NPFRM_Form::POST_TYPE, array( __CLASS__, 'save' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_npfrm_export', array( __CLASS__, 'export_csv' ) );
		add_action( 'admin_notices', array( __CLASS__, 'privacy_notice' ) );
		add_action( 'admin_post_npfrm_create_privacy', array( __CLASS__, 'create_privacy' ) );
		add_action( 'admin_post_npfrm_delete_entry', array( __CLASS__, 'delete_entry' ) );
		add_action( 'admin_post_npfrm_save_entry', array( __CLASS__, 'save_entry' ) );
		add_action( 'admin_post_npfrm_bulk_entries', array( __CLASS__, 'bulk_entries' ) );
		add_action( 'admin_post_npfrm_erase_person', array( __CLASS__, 'erase_person' ) );
		add_filter( 'manage_' . NPFRM_Form::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . NPFRM_Form::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
	}

	/**
	 * Title placeholder.
	 *
	 * @param string  $text Text.
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function title_placeholder( $text, $post ) {
		return NPFRM_Form::POST_TYPE === $post->post_type ? __( 'Form name, for example Contact us', 'nonprofit-forms' ) : $text;
	}

	/**
	 * List table columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		return array(
			'cb'        => $cols['cb'],
			'title'     => __( 'Form', 'nonprofit-forms' ),
			'shortcode' => __( 'Shortcode', 'nonprofit-forms' ),
			'date'      => $cols['date'],
		);
	}

	/**
	 * Column output.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public static function column_content( $col, $post_id ) {
		if ( 'shortcode' === $col ) {
			echo '<code>[nonprofit_form id="' . (int) $post_id . '"]</code>';
		}
	}

	/**
	 * Which forms can the current user read entries for?
	 *
	 * @return array{all:bool,ids:int[]}
	 */
	public static function allowed_forms() {
		if ( current_user_can( 'manage_options' ) ) {
			return array(
				'all' => true,
				'ids' => array(),
			);
		}
		$ids   = array();
		$user  = wp_get_current_user();
		$posts = get_posts(
			array(
				'post_type'      => NPFRM_Form::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
			)
		);
		foreach ( $posts as $id ) {
			$form = NPFRM_Form::get( $id );
			if ( $form && array_intersect( (array) $form['settings']['entry_roles'], (array) $user->roles ) ) {
				$ids[] = (int) $id;
			}
		}
		return array(
			'all' => false,
			'ids' => $ids,
		);
	}

	/**
	 * May the current user read this form's entries?
	 *
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	public static function can_view_form( $form_id ) {
		$allowed = self::allowed_forms();
		return $allowed['all'] || in_array( (int) $form_id, $allowed['ids'], true );
	}

	/**
	 * Entries screen address for the current user.
	 *
	 * @return string
	 */
	public static function entries_url() {
		return current_user_can( 'manage_options' )
			? admin_url( 'edit.php?post_type=' . NPFRM_Form::POST_TYPE . '&page=npfrm-entries' )
			: admin_url( 'admin.php?page=npfrm-entries' );
	}

	/**
	 * Menu entries.
	 *
	 * @return void
	 */
	public static function menu() {
		$parent = 'edit.php?post_type=' . NPFRM_Form::POST_TYPE;
		if ( current_user_can( 'manage_options' ) ) {
			$unread = NPFRM_Entries::unread_count();
			$badge  = $unread ? ' <span class="awaiting-mod">' . (int) $unread . '</span>' : '';
			add_submenu_page( $parent, __( 'Entries', 'nonprofit-forms' ), __( 'Entries', 'nonprofit-forms' ) . $badge, 'manage_options', 'npfrm-entries', array( __CLASS__, 'entries_page' ) );
			add_submenu_page( $parent, __( 'Analytics', 'nonprofit-forms' ), __( 'Analytics', 'nonprofit-forms' ), 'manage_options', 'npfrm-analytics', array( __CLASS__, 'analytics_page' ) );
			add_submenu_page( $parent, __( 'Settings', 'nonprofit-forms' ), __( 'Settings', 'nonprofit-forms' ), 'manage_options', 'npfrm-settings', array( __CLASS__, 'settings_page' ) );
			return;
		}
		$allowed = self::allowed_forms();
		if ( ! empty( $allowed['ids'] ) ) {
			add_menu_page( __( 'Form entries', 'nonprofit-forms' ), __( 'Form entries', 'nonprofit-forms' ), 'read', 'npfrm-entries', array( __CLASS__, 'entries_page' ), 'dashicons-feedback', 58 );
		}
	}

	/**
	 * Settings API.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'npfrm_settings',
			'npfrm_retention_days',
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => 0,
			)
		);
		register_setting(
			'npfrm_settings',
			'npfrm_rate_limit',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_rate' ),
				'default'           => 5,
			)
		);
		register_setting(
			'npfrm_settings',
			'npfrm_block_disposable',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_flag' ),
				'default'           => 1,
			)
		);
		register_setting(
			'npfrm_settings',
			'npfrm_spam_keywords',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);
	}

	/**
	 * Rate limit: 1 to 50 attempts.
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	public static function sanitize_rate( $v ) {
		return min( 50, max( 1, absint( $v ) ) );
	}

	/**
	 * Checkbox to 0 or 1.
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	public static function sanitize_flag( $v ) {
		return empty( $v ) ? 0 : 1;
	}

	/**
	 * Settings page.
	 *
	 * @return void
	 */
	public static function settings_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Nonprofit Forms settings', 'nonprofit-forms' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'npfrm_settings' ); ?>
				<h2><?php esc_html_e( 'Keeping data', 'nonprofit-forms' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="npfrm_retention_days"><?php esc_html_e( 'Delete entries after (days)', 'nonprofit-forms' ); ?></label></th>
						<td>
							<input type="number" min="0" id="npfrm_retention_days" name="npfrm_retention_days" value="<?php echo esc_attr( (int) get_option( 'npfrm_retention_days', 0 ) ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Keep personal data only as long as you need it. Use 0 to keep entries until you delete them.', 'nonprofit-forms' ); ?></p>
						</td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'Spam protection', 'nonprofit-forms' ); ?></h2>
				<p><?php esc_html_e( 'Always on: a hidden field, a timer and a link limit. All of it runs on your own server. Nothing is sent to other companies.', 'nonprofit-forms' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="npfrm_rate_limit"><?php esc_html_e( 'Attempts allowed per visitor', 'nonprofit-forms' ); ?></label></th>
						<td>
							<input type="number" min="1" max="50" id="npfrm_rate_limit" name="npfrm_rate_limit" value="<?php echo esc_attr( (int) get_option( 'npfrm_rate_limit', 5 ) ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Every 10 minutes. A visitor who goes over is asked to wait.', 'nonprofit-forms' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Temporary email addresses', 'nonprofit-forms' ); ?></th>
						<td><label><input type="checkbox" name="npfrm_block_disposable" value="1" <?php checked( (int) get_option( 'npfrm_block_disposable', 1 ), 1 ); ?> /> <?php esc_html_e( 'Ask people to use a permanent address (blocks well-known throwaway email services)', 'nonprofit-forms' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="npfrm_spam_keywords"><?php esc_html_e( 'Blocked words or phrases', 'nonprofit-forms' ); ?></label></th>
						<td>
							<textarea id="npfrm_spam_keywords" name="npfrm_spam_keywords" rows="5" class="large-text"><?php echo esc_textarea( (string) get_option( 'npfrm_spam_keywords', '' ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One per line. A message containing any of them is quietly dropped. Be careful with common words.', 'nonprofit-forms' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Analytics screen: 30 day totals per form, daily detail for one form.
	 *
	 * @return void
	 */
	public static function analytics_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$forms  = NPFRM_Form::choices();
		$totals = array();
		foreach ( NPFRM_Stats::totals( 30 ) as $row ) {
			$totals[ (int) $row->form_id ] = $row;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Form analytics', 'nonprofit-forms' ) . '</h1>';
		echo '<p>' . esc_html__( 'Last 30 days. These are plain totals kept on your own site. No cookies, no IP addresses and no outside tools. If a page cache serves your page, some views may not be counted.', 'nonprofit-forms' ) . '</p>';
		if ( empty( $forms ) ) {
			echo '<p>' . esc_html__( 'No forms yet.', 'nonprofit-forms' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__( 'Form', 'nonprofit-forms' ) . '</th><th>' . esc_html__( 'Views', 'nonprofit-forms' ) . '</th><th>' . esc_html__( 'Submitted', 'nonprofit-forms' ) . '</th><th>' . esc_html__( 'Out of 100 visitors', 'nonprofit-forms' ) . '</th></tr></thead><tbody>';
		foreach ( $forms as $id => $title ) {
			$views = isset( $totals[ $id ] ) ? (int) $totals[ $id ]->views : 0;
			$subs  = isset( $totals[ $id ] ) ? (int) $totals[ $id ]->submissions : 0;
			$rate  = $views > 0 ? min( 100, round( $subs * 100 / $views ) ) : 0;
			echo '<tr><td>' . esc_html( $title ) . '</td><td>' . (int) $views . '</td><td>' . (int) $subs . '</td><td>';
			echo '<span style="display:inline-block;background:#dcdcde;width:120px;height:10px;vertical-align:middle"><span style="display:block;background:#2271b1;height:10px;width:' . (int) $rate . '%"></span></span> ' . (int) $rate . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Admin assets for the form editor only.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || NPFRM_Form::POST_TYPE !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'npfrm-admin', NPFRM_URL . 'assets/admin.css', array(), NPFRM_VERSION );
		wp_enqueue_script( 'npfrm-admin', NPFRM_URL . 'assets/admin.js', array( 'wp-i18n' ), NPFRM_VERSION, true );
		wp_set_script_translations( 'npfrm-admin', 'nonprofit-forms' );

		$types = array();
		foreach ( NPFRM_Fields::types() as $slug => $type ) {
			$types[] = array(
				'slug'    => $slug,
				'label'   => $type['label'],
				'choices' => ! empty( $type['choices'] ),
			);
		}
		wp_localize_script( 'npfrm-admin', 'npfrmAdmin', array( 'types' => $types ) );
	}

	/**
	 * Meta boxes.
	 *
	 * @return void
	 */
	public static function meta_boxes() {
		$t = NPFRM_Form::POST_TYPE;
		add_meta_box( 'npfrm_fields', __( 'Fields', 'nonprofit-forms' ), array( __CLASS__, 'box_fields' ), $t, 'normal', 'high' );
		add_meta_box( 'npfrm_settings', __( 'Email and messages', 'nonprofit-forms' ), array( __CLASS__, 'box_settings' ), $t, 'normal', 'default' );
		add_meta_box( 'npfrm_privacy', __( 'Privacy notice (DPDP)', 'nonprofit-forms' ), array( __CLASS__, 'box_privacy' ), $t, 'normal', 'default' );
		add_meta_box( 'npfrm_access', __( 'Who can use this form and read entries', 'nonprofit-forms' ), array( __CLASS__, 'box_access' ), $t, 'normal', 'default' );
		add_meta_box( 'npfrm_schedule', __( 'Open, close and limits', 'nonprofit-forms' ), array( __CLASS__, 'box_schedule' ), $t, 'normal', 'default' );
		add_meta_box( 'npfrm_embed', __( 'Show this form', 'nonprofit-forms' ), array( __CLASS__, 'box_embed' ), $t, 'side', 'high' );
	}

	/**
	 * Current settings for a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private static function settings_for( $post ) {
		$s = get_post_meta( $post->ID, '_npfrm_settings', true );
		return wp_parse_args( is_array( $s ) ? $s : array(), NPFRM_Form::default_settings() );
	}

	/**
	 * Roles a site owner can pick (administrators always have access).
	 *
	 * @return array slug => name
	 */
	private static function role_choices() {
		$roles = wp_roles()->get_names();
		unset( $roles['administrator'] );
		return $roles;
	}

	/**
	 * Print role checkboxes.
	 *
	 * @param string $name     Input name.
	 * @param array  $selected Selected role slugs.
	 * @return void
	 */
	private static function role_boxes( $name, $selected ) {
		foreach ( self::role_choices() as $slug => $label ) {
			echo '<label style="display:inline-block;margin-right:14px"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $slug ) . '" ' . checked( in_array( $slug, (array) $selected, true ), true, false ) . ' /> ' . esc_html( translate_user_role( $label ) ) . '</label>';
		}
	}

	/**
	 * Fields box. The JS builds the rows and writes JSON to the hidden input.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_fields( $post ) {
		wp_nonce_field( 'npfrm_save_form', 'npfrm_nonce' );
		$fields = json_decode( (string) get_post_meta( $post->ID, '_npfrm_fields', true ), true );
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			$fields = NPFRM_Form::default_fields();
		}
		?>
		<input type="hidden" id="npfrm-fields-json" name="npfrm_fields_json" value="<?php echo esc_attr( wp_json_encode( $fields ) ); ?>" />
		<div id="npfrm-builder" aria-live="polite"></div>
		<p><button type="button" class="button" id="npfrm-add-field"><?php esc_html_e( 'Add field', 'nonprofit-forms' ); ?></button>
		<button type="button" class="button" id="npfrm-add-guardian"><?php esc_html_e( 'Add under-18 guardian consent', 'nonprofit-forms' ); ?></button></p>
		<p class="npfrm-templates"><?php esc_html_e( 'Start from a template:', 'nonprofit-forms' ); ?>
		<button type="button" class="button" data-npfrm-template="enquiry"><?php esc_html_e( 'Enquiry', 'nonprofit-forms' ); ?></button>
		<button type="button" class="button" data-npfrm-template="volunteer"><?php esc_html_e( 'Volunteer signup', 'nonprofit-forms' ); ?></button>
		<button type="button" class="button" data-npfrm-template="beneficiary"><?php esc_html_e( 'Beneficiary registration', 'nonprofit-forms' ); ?></button></p>
		<p class="description"><?php esc_html_e( 'A template replaces the fields below with a ready set you can edit. It does not change your email or privacy settings.', 'nonprofit-forms' ); ?></p>
		<p class="description"><?php esc_html_e( 'Under-18 block: asks if the person is under 18 and then asks for a parent or guardian name, mobile and consent.', 'nonprofit-forms' ); ?></p>
		<noscript><p><?php esc_html_e( 'JavaScript is needed to edit fields.', 'nonprofit-forms' ); ?></p></noscript>
		<?php
	}

	/**
	 * Email box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_settings( $post ) {
		$s = self::settings_for( $post );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="npfrm_to"><?php esc_html_e( 'Send submissions to', 'nonprofit-forms' ); ?></label></th>
				<td><input type="text" class="large-text" id="npfrm_to" name="npfrm_settings[to]" value="<?php echo esc_attr( $s['to'] ); ?>" />
				<p class="description"><?php esc_html_e( 'One or more email addresses, separated by commas.', 'nonprofit-forms' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="npfrm_routing"><?php esc_html_e( 'Also send to, depending on an answer', 'nonprofit-forms' ); ?></label></th>
				<td><textarea id="npfrm_routing" class="large-text" rows="3" name="npfrm_settings[routing]"><?php echo esc_textarea( $s['routing'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One rule per line, like: Interest = Teaching => coordinator@example.org. The first part is the field label, then the answer, then who also gets the email.', 'nonprofit-forms' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="npfrm_submit"><?php esc_html_e( 'Button text', 'nonprofit-forms' ); ?></label></th>
				<td><input type="text" class="regular-text" id="npfrm_submit" name="npfrm_settings[submit]" value="<?php echo esc_attr( $s['submit'] ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="npfrm_success"><?php esc_html_e( 'Thank-you message', 'nonprofit-forms' ); ?></label></th>
				<td><input type="text" class="large-text" id="npfrm_success" name="npfrm_settings[success]" value="<?php echo esc_attr( $s['success'] ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Reply to the visitor', 'nonprofit-forms' ); ?></th>
				<td>
					<label><input type="checkbox" name="npfrm_settings[reply_on]" value="1" <?php checked( ! empty( $s['reply_on'] ) ); ?> /> <?php esc_html_e( 'Send a thank-you email to the address they entered', 'nonprofit-forms' ); ?></label>
					<p><input type="text" class="large-text" name="npfrm_settings[reply_subject]" value="<?php echo esc_attr( $s['reply_subject'] ); ?>" aria-label="<?php esc_attr_e( 'Email subject', 'nonprofit-forms' ); ?>" /></p>
					<p><textarea class="large-text" rows="4" name="npfrm_settings[reply_body]" aria-label="<?php esc_attr_e( 'Email message', 'nonprofit-forms' ); ?>"><?php echo esc_textarea( $s['reply_body'] ); ?></textarea></p>
					<p class="description"><?php esc_html_e( 'Write {name} to use the first short-text answer, usually their name. It goes only to the address they typed, once per submission.', 'nonprofit-forms' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Entries', 'nonprofit-forms' ); ?></th>
				<td><label><input type="checkbox" name="npfrm_settings[store]" value="1" <?php checked( ! empty( $s['store'] ) ); ?> /> <?php esc_html_e( 'Save entries in WordPress as well as emailing them', 'nonprofit-forms' ); ?></label></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Privacy notice box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_privacy( $post ) {
		$s = self::settings_for( $post );
		?>
		<p><label><input type="checkbox" name="npfrm_settings[notice_on]" value="1" <?php checked( ! empty( $s['notice_on'] ) ); ?> /> <?php esc_html_e( 'Show a plain-language privacy notice above the button', 'nonprofit-forms' ); ?></label></p>
		<p class="description"><?php esc_html_e( 'It lists what the form collects (from your field labels), why, and how to withdraw consent. The wording shown is saved with each entry. This helps you prepare for India\'s DPDP Rules; it is not legal advice.', 'nonprofit-forms' ); ?></p>
		<p><label for="npfrm_purpose"><?php esc_html_e( 'Why you collect this (one sentence)', 'nonprofit-forms' ); ?></label><br />
		<input type="text" class="large-text" id="npfrm_purpose" name="npfrm_settings[notice_purpose]" value="<?php echo esc_attr( $s['notice_purpose'] ); ?>" /></p>
		<p><label for="npfrm_contact"><?php esc_html_e( 'Email for withdrawing consent or deleting data', 'nonprofit-forms' ); ?></label><br />
		<input type="text" class="regular-text" id="npfrm_contact" name="npfrm_settings[notice_contact]" value="<?php echo esc_attr( $s['notice_contact'] ); ?>" /></p>
		<p><label for="npfrm_privacy_page"><?php esc_html_e( 'Privacy policy page (linked from the form)', 'nonprofit-forms' ); ?></label><br />
		<?php
		wp_dropdown_pages(
			array(
				'name'              => 'npfrm_settings[privacy_page]',
				'id'                => 'npfrm_privacy_page',
				'selected'          => (int) $s['privacy_page'],
				'show_option_none'  => __( 'WordPress default privacy page (if set)', 'nonprofit-forms' ),
				'option_none_value' => '0',
			)
		);
		?>
		</p>
		<?php
	}

	/**
	 * Access box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_access( $post ) {
		$s = self::settings_for( $post );
		?>
		<p><label for="npfrm_access"><strong><?php esc_html_e( 'Who can see and use the form', 'nonprofit-forms' ); ?></strong></label><br />
		<select id="npfrm_access" name="npfrm_settings[access]">
			<option value="everyone" <?php selected( $s['access'], 'everyone' ); ?>><?php esc_html_e( 'Everyone', 'nonprofit-forms' ); ?></option>
			<option value="logged_in" <?php selected( $s['access'], 'logged_in' ); ?>><?php esc_html_e( 'Anyone signed in', 'nonprofit-forms' ); ?></option>
			<option value="roles" <?php selected( $s['access'], 'roles' ); ?>><?php esc_html_e( 'Only the roles ticked below', 'nonprofit-forms' ); ?></option>
		</select></p>
		<p><?php self::role_boxes( 'npfrm_settings[access_roles]', $s['access_roles'] ); ?></p>
		<p><label for="npfrm_access_msg"><?php esc_html_e( 'Message for everyone else', 'nonprofit-forms' ); ?></label><br />
		<input type="text" class="large-text" id="npfrm_access_msg" name="npfrm_settings[access_msg]" value="<?php echo esc_attr( $s['access_msg'] ); ?>" /></p>
		<hr />
		<p><strong><?php esc_html_e( 'Roles that can read this form\'s entries', 'nonprofit-forms' ); ?></strong><br />
		<span class="description"><?php esc_html_e( 'Administrators always can. These roles see only this form, add notes and download a CSV. They cannot delete.', 'nonprofit-forms' ); ?></span></p>
		<p><?php self::role_boxes( 'npfrm_settings[entry_roles]', $s['entry_roles'] ); ?></p>
		<?php
	}

	/**
	 * Schedule box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_schedule( $post ) {
		$s = self::settings_for( $post );
		?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="npfrm_open"><?php esc_html_e( 'Opens', 'nonprofit-forms' ); ?></label></th>
			<td><input type="datetime-local" id="npfrm_open" name="npfrm_settings[open_from]" value="<?php echo esc_attr( $s['open_from'] ); ?>" /> <span class="description"><?php esc_html_e( 'Site time. Leave empty to open now.', 'nonprofit-forms' ); ?></span></td></tr>
			<tr><th scope="row"><label for="npfrm_close"><?php esc_html_e( 'Closes', 'nonprofit-forms' ); ?></label></th>
			<td><input type="datetime-local" id="npfrm_close" name="npfrm_settings[close_at]" value="<?php echo esc_attr( $s['close_at'] ); ?>" /></td></tr>
			<tr><th scope="row"><label for="npfrm_max"><?php esc_html_e( 'Close after this many entries', 'nonprofit-forms' ); ?></label></th>
			<td><input type="number" min="0" id="npfrm_max" class="small-text" name="npfrm_settings[max_entries]" value="<?php echo esc_attr( (int) $s['max_entries'] ); ?>" /> <span class="description"><?php esc_html_e( '0 means no limit. Needs "Save entries" turned on.', 'nonprofit-forms' ); ?></span></td></tr>
			<tr><th scope="row"><label for="npfrm_closed"><?php esc_html_e( 'Message when closed', 'nonprofit-forms' ); ?></label></th>
			<td><input type="text" class="large-text" id="npfrm_closed" name="npfrm_settings[closed_msg]" value="<?php echo esc_attr( $s['closed_msg'] ); ?>" /></td></tr>
		</table>
		<?php
	}

	/**
	 * Embed box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function box_embed( $post ) {
		if ( 'publish' !== $post->post_status ) {
			esc_html_e( 'Publish the form to get its shortcode.', 'nonprofit-forms' );
			return;
		}
		echo '<p><code>[nonprofit_form id="' . (int) $post->ID . '"]</code></p>';
		echo '<p class="description">' . esc_html__( 'Or add the "Nonprofit Form" block in the editor.', 'nonprofit-forms' ) . '</p>';
	}

	/**
	 * Clean a list of role slugs against real roles.
	 *
	 * @param mixed $roles Raw list.
	 * @return string[]
	 */
	private static function clean_roles( $roles ) {
		$valid = array_keys( self::role_choices() );
		return array_values( array_intersect( array_map( 'sanitize_key', (array) $roles ), $valid ) );
	}

	/**
	 * Clean a datetime-local value.
	 *
	 * @param mixed $v Raw.
	 * @return string
	 */
	private static function clean_datetime( $v ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		return preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v ) ? $v : '';
	}

	/**
	 * Save the editor.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST['npfrm_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npfrm_nonce'] ) ), 'npfrm_save_form' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_POST['npfrm_fields_json'] ) ) {
			$json    = sanitize_textarea_field( wp_unslash( $_POST['npfrm_fields_json'] ) );
			$decoded = json_decode( $json, true );
			// json_decode() transforms but does not sanitize; clean every decoded value before use.
			$decoded = is_array( $decoded ) ? map_deep( $decoded, 'sanitize_textarea_field' ) : array();
			$fields  = NPFRM_Fields::sanitize_definitions( $decoded );
			update_post_meta( $post_id, '_npfrm_fields', wp_slash( wp_json_encode( $fields ) ) );
		}

		// Sanitize on intake (textarea-safe, keeps line breaks), then validate per key below.
		$in = isset( $_POST['npfrm_settings'] ) && is_array( $_POST['npfrm_settings'] ) ? map_deep( wp_unslash( $_POST['npfrm_settings'] ), 'sanitize_textarea_field' ) : array();
		$to = array();
		foreach ( explode( ',', isset( $in['to'] ) ? (string) $in['to'] : '' ) as $addr ) {
			$addr = sanitize_email( trim( $addr ) );
			if ( is_email( $addr ) ) {
				$to[] = $addr;
			}
		}
		$text    = function ( $key ) use ( $in ) {
			return isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : '';
		};
		$access  = $text( 'access' );
		$contact = sanitize_email( $text( 'notice_contact' ) );
		update_post_meta(
			$post_id,
			'_npfrm_settings',
			array(
				'to'             => $to ? implode( ', ', $to ) : get_option( 'admin_email' ),
				'submit'         => $text( 'submit' ),
				'success'        => $text( 'success' ),
				'store'          => ! empty( $in['store'] ),
				'access'         => in_array( $access, array( 'everyone', 'logged_in', 'roles' ), true ) ? $access : 'everyone',
				'access_roles'   => self::clean_roles( isset( $in['access_roles'] ) ? $in['access_roles'] : array() ),
				'access_msg'     => $text( 'access_msg' ),
				'entry_roles'    => self::clean_roles( isset( $in['entry_roles'] ) ? $in['entry_roles'] : array() ),
				'open_from'      => self::clean_datetime( isset( $in['open_from'] ) ? $in['open_from'] : '' ),
				'close_at'       => self::clean_datetime( isset( $in['close_at'] ) ? $in['close_at'] : '' ),
				'max_entries'    => isset( $in['max_entries'] ) ? absint( $in['max_entries'] ) : 0,
				'closed_msg'     => $text( 'closed_msg' ),
				'notice_on'      => ! empty( $in['notice_on'] ),
				'notice_purpose' => $text( 'notice_purpose' ),
				'notice_contact' => is_email( $contact ) ? $contact : '',
				'privacy_page'   => isset( $in['privacy_page'] ) ? absint( $in['privacy_page'] ) : 0,
				'routing'        => isset( $in['routing'] ) ? sanitize_textarea_field( $in['routing'] ) : '',
				'reply_on'       => ! empty( $in['reply_on'] ),
				'reply_subject'  => $text( 'reply_subject' ),
				'reply_body'     => isset( $in['reply_body'] ) ? sanitize_textarea_field( $in['reply_body'] ) : '',
			)
		);
	}

	/**
	 * Entries screen.
	 *
	 * @return void
	 */
	public static function entries_page() {
		$allowed = self::allowed_forms();
		if ( ! $allowed['all'] && empty( $allowed['ids'] ) ) {
			wp_die( esc_html__( 'You are not allowed to see entries.', 'nonprofit-forms' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		$form_id  = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$base  = self::entries_url();
		$forms = NPFRM_Form::choices();
		if ( ! $allowed['all'] ) {
			$forms = array_intersect_key( $forms, array_flip( $allowed['ids'] ) );
		}
		echo '<div class="wrap npfrm-entries"><h1>' . esc_html__( 'Entries', 'nonprofit-forms' ) . '</h1>';

		if ( $entry_id ) {
			self::entry_detail( $entry_id, $base, $forms );
			echo '</div>';
			return;
		}

		echo '<form method="get" style="margin:1em 0">';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<input type="hidden" name="post_type" value="' . esc_attr( NPFRM_Form::POST_TYPE ) . '" />';
		}
		echo '<input type="hidden" name="page" value="npfrm-entries" />';
		echo '<label for="npfrm-form-filter" class="screen-reader-text">' . esc_html__( 'Filter by form', 'nonprofit-forms' ) . '</label><select id="npfrm-form-filter" name="form"><option value="0">' . esc_html__( 'All forms', 'nonprofit-forms' ) . '</option>';
		foreach ( $forms as $id => $title ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $form_id, $id, false ) . '>' . esc_html( $title ) . '</option>';
		}
		echo '</select> <label for="npfrm-status-filter" class="screen-reader-text">' . esc_html__( 'Status', 'nonprofit-forms' ) . '</label><select id="npfrm-status-filter" name="status"><option value="">' . esc_html__( 'Any status', 'nonprofit-forms' ) . '</option>';
		foreach ( self::statuses() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label for="npfrm-search" class="screen-reader-text">' . esc_html__( 'Search', 'nonprofit-forms' ) . '</label><input type="search" id="npfrm-search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search entries', 'nonprofit-forms' ) . '" /> <button class="button">' . esc_html__( 'Filter', 'nonprofit-forms' ) . '</button>';
		if ( $form_id && isset( $forms[ $form_id ] ) ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=npfrm_export&form=' . $form_id ), 'npfrm_export_' . $form_id );
			echo ' <a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download CSV', 'nonprofit-forms' ) . '</a>';
		}
		echo ' <button type="button" class="button" onclick="window.print()">' . esc_html__( 'Print', 'nonprofit-forms' ) . '</button></form>';

		if ( $form_id && ! isset( $forms[ $form_id ] ) ) {
			$form_id = 0;
		}
		$ids    = $form_id ? array( $form_id ) : ( $allowed['all'] ? array() : $allowed['ids'] );
		$per    = 20;
		$result = NPFRM_Entries::query( $ids, $per, $paged, $search, $status );
		if ( empty( $result['rows'] ) ) {
			echo '<p>' . esc_html__( 'No entries found.', 'nonprofit-forms' ) . '</p></div>';
			return;
		}
		$is_admin = current_user_can( 'manage_options' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'npfrm_bulk', 'npfrm_bulk_nonce' );
		echo '<input type="hidden" name="action" value="npfrm_bulk_entries" />';
		echo '<table class="widefat striped"><thead><tr>';
		if ( $is_admin ) {
			echo '<td class="check-column"></td>';
		}
		echo '<th>' . esc_html__( 'Date', 'nonprofit-forms' ) . '</th><th>' . esc_html__( 'Form', 'nonprofit-forms' ) . '</th><th>' . esc_html__( 'Summary', 'nonprofit-forms' ) . '</th><th>' . esc_html__( 'Status', 'nonprofit-forms' ) . '</th><th></th></tr></thead><tbody>';
		$labels = self::statuses();
		foreach ( $result['rows'] as $row ) {
			$data    = NPFRM_Entries::data( $row );
			$first   = $data ? reset( $data ) : array( 'value' => '' );
			$summary = wp_trim_words( $first['value'] . ( $row->email ? ' (' . $row->email . ')' : '' ), 12 );
			$view    = add_query_arg( 'entry', $row->id, $base );
			echo '<tr>';
			if ( $is_admin ) {
				echo '<th class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $row->id . '" aria-label="' . esc_attr__( 'Select entry', 'nonprofit-forms' ) . '" /></th>';
			}
			echo '<td>' . ( $row->is_read ? '' : '<strong>' ) . esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . ( $row->is_read ? '' : '</strong>' ) . '</td>';
			echo '<td>' . esc_html( isset( $forms[ $row->form_id ] ) ? $forms[ $row->form_id ] : '#' . $row->form_id ) . '</td>';
			echo '<td>' . esc_html( $summary ) . '</td>';
			echo '<td>' . esc_html( isset( $labels[ $row->status ] ) ? $labels[ $row->status ] : $row->status ) . '</td>';
			echo '<td><a href="' . esc_url( $view ) . '">' . esc_html__( 'Open', 'nonprofit-forms' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		if ( $is_admin ) {
			echo '<p><button class="button" name="bulk" value="delete" onclick="return confirm(\'' . esc_js( __( 'Delete the selected entries for good?', 'nonprofit-forms' ) ) . '\');">' . esc_html__( 'Delete selected', 'nonprofit-forms' ) . '</button></p>';
		}
		echo '</form>';
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%', remove_query_arg( 'paged' ) ),
				'format'  => '',
				'current' => $paged,
				'total'   => (int) ceil( $result['total'] / $per ),
				'type'    => 'plain',
			)
		);
		if ( $links ) {
			echo wp_kses_post( $links );
		}
		echo '</div>';
	}

	/**
	 * Follow-up statuses.
	 *
	 * @return array
	 */
	private static function statuses() {
		return array(
			'new'       => __( 'New', 'nonprofit-forms' ),
			'contacted' => __( 'Contacted', 'nonprofit-forms' ),
			'done'      => __( 'Done', 'nonprofit-forms' ),
		);
	}

	/**
	 * One entry, with status and a private note.
	 *
	 * @param int    $entry_id Entry ID.
	 * @param string $base     Entries address.
	 * @param array  $forms    Forms the user can see.
	 * @return void
	 */
	private static function entry_detail( $entry_id, $base, array $forms ) {
		$row = NPFRM_Entries::get( $entry_id );
		if ( ! $row || ! self::can_view_form( $row->form_id ) ) {
			echo '<p>' . esc_html__( 'Entry not found.', 'nonprofit-forms' ) . '</p>';
			return;
		}
		NPFRM_Entries::mark_read( $row->id );
		echo '<p><a href="' . esc_url( $base ) . '">&larr; ' . esc_html__( 'All entries', 'nonprofit-forms' ) . '</a></p>';
		echo '<table class="widefat striped" style="max-width:720px"><tbody>';
		echo '<tr><th scope="row" style="width:30%">' . esc_html__( 'Form', 'nonprofit-forms' ) . '</th><td>' . esc_html( isset( $forms[ $row->form_id ] ) ? $forms[ $row->form_id ] : '#' . $row->form_id ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Received', 'nonprofit-forms' ) . '</th><td>' . esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</td></tr>';
		foreach ( NPFRM_Entries::data( $row ) as $pair ) {
			echo '<tr><th scope="row">' . esc_html( $pair['label'] ) . '</th><td>' . nl2br( esc_html( $pair['value'] ) ) . '</td></tr>';
		}
		$meta = $row->meta ? json_decode( $row->meta, true ) : array();
		if ( ! empty( $meta['notice'] ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Privacy notice shown', 'nonprofit-forms' ) . '</th><td>' . esc_html( $meta['notice'] ) . '<br /><span class="description">' . esc_html( $meta['shown_at'] ) . '</span></td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Follow-up', 'nonprofit-forms' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="max-width:720px">';
		wp_nonce_field( 'npfrm_entry_' . $row->id, 'npfrm_entry_nonce' );
		echo '<input type="hidden" name="action" value="npfrm_save_entry" /><input type="hidden" name="entry" value="' . (int) $row->id . '" />';
		echo '<p><label for="npfrm-status">' . esc_html__( 'Status', 'nonprofit-forms' ) . '</label> <select id="npfrm-status" name="status">';
		foreach ( self::statuses() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $row->status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p><label for="npfrm-note">' . esc_html__( 'Private note (only your team sees this)', 'nonprofit-forms' ) . '</label><br /><textarea id="npfrm-note" name="note" rows="4" class="large-text">' . esc_textarea( (string) $row->note ) . '</textarea></p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'nonprofit-forms' ) . '</button></p></form>';

		if ( current_user_can( 'manage_options' ) ) {
			$del = wp_nonce_url( admin_url( 'admin-post.php?action=npfrm_delete_entry&entry=' . $row->id ), 'npfrm_delete_' . $row->id );
			echo '<p><a href="' . esc_url( $del ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this entry for good?', 'nonprofit-forms' ) ) . '\');">' . esc_html__( 'Delete this entry', 'nonprofit-forms' ) . '</a>';
			if ( $row->email ) {
				$erase = wp_nonce_url( admin_url( 'admin-post.php?action=npfrm_erase_person&entry=' . $row->id ), 'npfrm_erase_' . $row->id );
				echo ' | <a href="' . esc_url( $erase ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete every entry from this email address, in all forms?', 'nonprofit-forms' ) ) . '\');">' . esc_html__( 'Erase everything from this person', 'nonprofit-forms' ) . '</a>';
			}
			echo '</p>';
		}
	}

	/**
	 * Save status and note.
	 *
	 * @return void
	 */
	public static function save_entry() {
		$id = isset( $_POST['entry'] ) ? absint( $_POST['entry'] ) : 0;
		check_admin_referer( 'npfrm_entry_' . $id, 'npfrm_entry_nonce' );
		$row = NPFRM_Entries::get( $id );
		if ( ! $row || ! self::can_view_form( $row->form_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nonprofit-forms' ) );
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'new';
		$note   = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		NPFRM_Entries::update_follow_up( $id, $status, $note );
		wp_safe_redirect( add_query_arg( 'entry', $id, self::entries_url() ) );
		exit;
	}

	/**
	 * Delete the selected entries (administrators only).
	 *
	 * @return void
	 */
	public static function bulk_entries() {
		check_admin_referer( 'npfrm_bulk', 'npfrm_bulk_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nonprofit-forms' ) );
		}
		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		foreach ( $ids as $id ) {
			NPFRM_Entries::delete( $id );
		}
		wp_safe_redirect( self::entries_url() );
		exit;
	}

	/**
	 * Erase every entry from one email address (administrators only).
	 *
	 * @return void
	 */
	public static function erase_person() {
		$id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		check_admin_referer( 'npfrm_erase_' . $id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nonprofit-forms' ) );
		}
		$row = NPFRM_Entries::get( $id );
		if ( $row && $row->email ) {
			NPFRM_Entries::delete_by_email( $row->email );
		}
		wp_safe_redirect( self::entries_url() );
		exit;
	}

	/**
	 * Delete one entry.
	 *
	 * @return void
	 */
	public static function delete_entry() {
		$id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		check_admin_referer( 'npfrm_delete_' . $id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nonprofit-forms' ) );
		}
		NPFRM_Entries::delete( $id );
		wp_safe_redirect( self::entries_url() );
		exit;
	}

	/**
	 * CSV export for one form.
	 *
	 * @return void
	 */
	public static function export_csv() {
		$form_id = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		check_admin_referer( 'npfrm_export_' . $form_id );
		if ( ! $form_id || ! self::can_view_form( $form_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nonprofit-forms' ) );
		}
		$rows    = NPFRM_Entries::all_for_form( $form_id );
		$headers = array();
		foreach ( $rows as $row ) {
			foreach ( NPFRM_Entries::data( $row ) as $pair ) {
				if ( ! in_array( $pair['label'], $headers, true ) ) {
					$headers[] = $pair['label'];
				}
			}
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="entries-' . $form_id . '-' . gmdate( 'Ymd' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM so Excel reads Indian scripts.
		fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), array_merge( array( 'Date (UTC)' ), $headers ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( $rows as $row ) {
			$map = array();
			foreach ( NPFRM_Entries::data( $row ) as $pair ) {
				$map[ $pair['label'] ] = $pair['value'];
			}
			$line = array( $row->created_at );
			foreach ( $headers as $h ) {
				$line[] = isset( $map[ $h ] ) ? $map[ $h ] : '';
			}
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $line ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Stop spreadsheet formula injection.
	 *
	 * @param string $cell Cell.
	 * @return string
	 */
	public static function csv_safe( $cell ) {
		$cell = (string) $cell;
		return preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
	}
	/**
	 * Admin notice: no published privacy policy page linked from forms.
	 *
	 * @return void
	 */
	public static function privacy_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$pid = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $pid > 0 && 'publish' === get_post_status( $pid ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>Nonprofit Forms:</strong> ';
		if ( $pid > 0 && 'draft' === get_post_status( $pid ) ) {
			esc_html_e( 'Your privacy policy page is still a draft. Forms will link to it once it is published.', 'nonprofit-forms' );
			echo ' <a href="' . esc_url( get_edit_post_link( $pid ) ) . '">' . esc_html__( 'Review and publish it', 'nonprofit-forms' ) . '</a>';
		} else {
			esc_html_e( 'No published privacy policy page yet. Forms show the privacy link only when one exists, so visitors never see a dead link.', 'nonprofit-forms' );
			echo ' <a class="button button-small" style="margin-left:6px" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=npfrm_create_privacy' ), 'npfrm_create_privacy' ) ) . '">' . esc_html__( 'Create a starter draft page', 'nonprofit-forms' ) . '</a>';
		}
		echo '</p></div>';
	}

	/**
	 * One-click starter privacy page, saved as DRAFT (never auto-published).
	 *
	 * @return void
	 */
	public static function create_privacy() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'nonprofit-forms' ), 403 );
		}
		check_admin_referer( 'npfrm_create_privacy' );
		$pid = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $pid <= 0 || ! get_post( $pid ) ) {
			$pid = wp_insert_post(
				array(
					'post_title'   => __( 'Privacy Policy', 'nonprofit-forms' ),
					'post_status'  => 'draft',
					'post_type'    => 'page',
					'post_content' => NPFRM_Privacy::starter_page_text(),
				)
			);
			if ( $pid && ! is_wp_error( $pid ) ) {
				update_option( 'wp_page_for_privacy_policy', $pid );
			}
		}
		wp_safe_redirect( $pid && ! is_wp_error( $pid ) ? get_edit_post_link( $pid, 'raw' ) : admin_url( 'admin.php?page=npfrm' ) );
		exit;
	}
}

