<?php
/**
 * Plugin bootstrap.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component together.
 */
class NPFRM_Plugin {

	const CRON_HOOK = 'npfrm_daily_cleanup';

	/**
	 * Start the plugin.
	 *
	 * @return void
	 */
	public static function init() {
		NPFRM_Form::init();
		NPFRM_Render::init();
		NPFRM_Submission::init();
		NPFRM_Admin::init();
		NPFRM_Privacy::init();
		add_action( self::CRON_HOOK, array( 'NPFRM_Entries', 'purge_expired' ) );
	}

	/**
	 * Activation: create the entries table and schedule cleanup.
	 *
	 * @return void
	 */
	public static function activate() {
		NPFRM_Entries::install();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Deactivation: stop the cleanup job. Data is kept.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}
}
