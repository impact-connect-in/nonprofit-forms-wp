<?php
/**
 * Plugin Name:       Nonprofit Forms
 * Description:       Lightweight, spam-free, extendable forms for Indian nonprofits. No trackers, no CAPTCHA services, DPDP-friendly by default.
 * Version:           0.2.7
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Impact Connect
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nonprofit-forms
 * Domain Path:       /languages
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

define( 'NPFRM_VERSION', '0.2.7' );
define( 'NPFRM_FILE', __FILE__ );
define( 'NPFRM_DIR', plugin_dir_path( __FILE__ ) );
define( 'NPFRM_URL', plugin_dir_url( __FILE__ ) );

require_once NPFRM_DIR . 'includes/class-npfrm-fields.php';
require_once NPFRM_DIR . 'includes/class-npfrm-entries.php';
require_once NPFRM_DIR . 'includes/class-npfrm-stats.php';
require_once NPFRM_DIR . 'includes/class-npfrm-spam.php';
require_once NPFRM_DIR . 'includes/class-npfrm-mailer.php';
require_once NPFRM_DIR . 'includes/class-npfrm-form.php';
require_once NPFRM_DIR . 'includes/class-npfrm-render.php';
require_once NPFRM_DIR . 'includes/class-npfrm-submission.php';
require_once NPFRM_DIR . 'includes/class-npfrm-admin.php';
require_once NPFRM_DIR . 'includes/class-npfrm-privacy.php';
require_once NPFRM_DIR . 'includes/class-npfrm-plugin.php';

register_activation_hook( __FILE__, array( 'NPFRM_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NPFRM_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'NPFRM_Plugin', 'init' ) );
add_action( 'plugins_loaded', array( 'NPFRM_Entries', 'maybe_upgrade' ) );
