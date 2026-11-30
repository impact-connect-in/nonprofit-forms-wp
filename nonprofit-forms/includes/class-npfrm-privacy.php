<?php
/**
 * Privacy: policy text, personal data export and erase.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into the WordPress privacy tools.
 */
class NPFRM_Privacy {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Suggested privacy policy text.
	 *
	 * @return void
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'Forms collect what you type (for example name, email and message) and attempt to email it to the organisation through the site mail system. The site owner can also enable saving entries in the website database. With saving off, no entry copy is stored. The form adds no third-party service, cookies or trackers; the site mail provider may process notification emails. Spam is blocked on this server with a hidden field, a timer and a rate limit. Your IP address is not stored. Validation errors do not keep your answers for re-display. Stored entries are kept until the site owner deletes them or sets a retention period. Email-based export and erasure find only entries with that email address. Entries without an email need the site owner to locate and delete them manually.', 'nonprofit-forms' ) . '</p>';
		wp_add_privacy_policy_content( 'Nonprofit Forms', wp_kses_post( $text ) );
	}

	/**
	 * Plain starter text for a draft privacy page. DPDP-aware, makes no legal claims.
	 *
	 * @return string
	 */
	public static function starter_page_text() {
		return "<!-- wp:paragraph --><p><em>This is a starter draft, not legal advice. Please read it, change it to match how your organisation actually works, and only then publish it.</em></p><!-- /wp:paragraph -->\n"
			. "<!-- wp:paragraph --><p>This page explains how our organisation handles the details you share with us through this website, for example when you fill a form or make a donation.</p><!-- /wp:paragraph -->\n"
			. "<!-- wp:heading --><h2>What we collect</h2><!-- /wp:heading -->\n"
			. "<!-- wp:paragraph --><p>Only what you type yourself: your name, email, phone number and state, your donation amount, and any message you send us. We do not see your bank password, card number or OTP; payments happen inside your own payment app.</p><!-- /wp:paragraph -->\n"
			. "<!-- wp:heading --><h2>Why we collect it</h2><!-- /wp:heading -->\n"
			. "<!-- wp:paragraph --><p>To process your donation or request, to send receipts and updates you ask for, and to keep the records Indian law requires of us.</p><!-- /wp:paragraph -->\n"
			. "<!-- wp:heading --><h2>What we never do</h2><!-- /wp:heading -->\n"
			. "<!-- wp:paragraph --><p>We do not sell your details, we do not share them with advertisers, and this website adds no advertising trackers.</p><!-- /wp:paragraph -->\n"
			. "<!-- wp:heading --><h2>Your choices</h2><!-- /wp:heading -->\n"
			. "<!-- wp:paragraph --><p>You can ask us to show, correct or delete your details at any time by writing to us at the contact address on this website. Under India&apos;s Digital Personal Data Protection Act, 2023, you have rights over your personal data, and we will honour a genuine request.</p><!-- /wp:paragraph -->\n";
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['nonprofit-forms'] = array(
			'exporter_friendly_name' => __( 'Nonprofit Forms entries', 'nonprofit-forms' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['nonprofit-forms'] = array(
			'eraser_friendly_name' => __( 'Nonprofit Forms entries', 'nonprofit-forms' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export entries stored under an email address.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		$items = array();
		foreach ( NPFRM_Entries::by_email( sanitize_email( $email ) ) as $row ) {
			$data = array();
			foreach ( NPFRM_Entries::data( $row ) as $pair ) {
				$data[] = array(
					'name'  => $pair['label'],
					'value' => $pair['value'],
				);
			}
			$items[] = array(
				'group_id'    => 'nonprofit-forms',
				'group_label' => __( 'Form entries', 'nonprofit-forms' ),
				'item_id'     => 'npfrm-entry-' . $row->id,
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erase entries stored under an email address.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		$count = NPFRM_Entries::delete_by_email( sanitize_email( $email ) );
		return array(
			'items_removed'  => $count > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
