<?php
/**
 * Plugin Name: Echo UI Toasts
 * Plugin URI: https://github.com/deEbenkeyz/echo-ui
 * Description: Toast notifications and confirmation dialogs for WP Admin, WooCommerce, and the public site.
 * Version: 0.5.0
 * Author: Onkyer Studio Labs
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: echo-ui-toasts
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Update URI: https://github.com/deEbenkeyz/echo-ui-wordpress-toastr-plugin
 *
 * @package Echo_UI_Toasts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ECHO_UI_TOASTS_VERSION', '0.5.0' );
define( 'ECHO_UI_TOASTS_FILE', __FILE__ );
define( 'ECHO_UI_TOASTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ECHO_UI_TOASTS_URL', plugin_dir_url( __FILE__ ) );

require_once ECHO_UI_TOASTS_DIR . 'includes/class-echo-ui-toastr-dialogs.php';
require_once ECHO_UI_TOASTS_DIR . 'includes/class-echo-ui-toastr-rules.php';
require_once ECHO_UI_TOASTS_DIR . 'includes/class-echo-ui-toastr-updater.php';
require_once ECHO_UI_TOASTS_DIR . 'includes/class-echo-ui-toastr-plugin.php';

register_activation_hook( __FILE__, array( 'Echo_UI_Toastr_Plugin', 'activate' ) );

add_action( 'plugins_loaded', array( 'Echo_UI_Toastr_Plugin', 'instance' ) );

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'echo-ui-toasts', false, dirname( plugin_basename( ECHO_UI_TOASTS_FILE ) ) . '/languages' );
	}
);

if ( ! function_exists( 'echo_ui_toast' ) ) {
	/**
	 * Queue a toast from PHP.
	 *
	 * @param string $type    Toast type: success, error, warning, info, or loading.
	 * @param string $title   Toast title.
	 * @param array  $options Optional Echo UI options.
	 * @return string Toast id.
	 */
	function echo_ui_toast( $type, $title, $options = array() ) {
		return Echo_UI_Toastr_Plugin::instance()->add_toast( $type, $title, $options );
	}
}

if ( ! function_exists( 'echo_ui_flash_toast' ) ) {
	/**
	 * Save a toast for the current user's next page load, for example before a redirect.
	 *
	 * @param string $type    Toast type: success, error, warning, info, or loading.
	 * @param string $title   Toast title.
	 * @param array  $options Optional Echo UI options. Leave out context to use whichever side loads next.
	 * @return string Toast id, or '' for logged-out visitors.
	 */
	function echo_ui_flash_toast( $type, $title, $options = array() ) {
		return Echo_UI_Toastr_Plugin::instance()->add_toast( $type, $title, array_merge( (array) $options, array( 'flash' => true ) ) );
	}
}

if ( ! function_exists( 'echo_ui_confirm_attribute' ) ) {
	/**
	 * Attribute that makes a link, button, or form ask first. Already escaped.
	 *
	 * @param array<string,string> $args title, body, action, cancel, eyebrow, and tone (default, warn, danger).
	 * @return string
	 */
	function echo_ui_confirm_attribute( $args ) {
		return Echo_UI_Toastr_Plugin::instance()->dialogs()->attribute( $args );
	}
}
