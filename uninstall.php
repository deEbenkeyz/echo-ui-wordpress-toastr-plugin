<?php
/**
 * Remove plugin data when Echo UI Toasts is deleted from the Plugins screen.
 *
 * @package Echo_UI_Toasts
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$echo_ui_toasts_option = 'echo_ui_toasts_options';

if ( is_multisite() ) {
	$echo_ui_toasts_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $echo_ui_toasts_sites as $echo_ui_toasts_site_id ) {
		switch_to_blog( $echo_ui_toasts_site_id );
		delete_option( $echo_ui_toasts_option );
		delete_option( 'echo_ui_toasts_rules' );
		restore_current_blog();
	}
} else {
	delete_option( $echo_ui_toasts_option );
	delete_option( 'echo_ui_toasts_rules' );
}

delete_site_transient( 'echo_ui_toasts_release' );

// User meta is shared by every site in a network.
delete_metadata( 'user', 0, '_echo_ui_toasts_flash', '', true );
delete_metadata( 'user', 0, '_echo_ui_toasts_login', '', true );
