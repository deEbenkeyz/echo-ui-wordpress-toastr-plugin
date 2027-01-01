<?php
/**
 * Updates from GitHub releases.
 *
 * @package Echo_UI_Toasts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells WordPress about new releases, so updates show up on the Plugins screen like any other.
 *
 * WordPress calls this through the plugin's Update URI header and decides when to check.
 * Each GitHub release carries an update.json file, built by bin/build-update-json.php.
 */
class Echo_UI_Toastr_Updater {
	const REPOSITORY = 'https://github.com/deEbenkeyz/echo-ui-wordpress-toastr-plugin';
	const ZIP_NAME   = 'echo-ui-wordpress-toastr-plugin';
	const CACHE      = 'echo_ui_toasts_release';

	/**
	 * Wire WordPress hooks.
	 */
	public function __construct() {
		add_filter( 'update_plugins_github.com', array( $this, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'details' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'keep_folder' ), 11, 4 );
	}

	/**
	 * The plugin's folder. WordPress finds the backup by this name when it undoes a broken update.
	 *
	 * @return string
	 */
	private function slug() {
		return dirname( plugin_basename( ECHO_UI_TOASTS_FILE ) );
	}

	/**
	 * Answer WordPress's update check.
	 *
	 * @param array<string,mixed>|false $update      Update data.
	 * @param array<string,string>      $plugin_data Plugin headers.
	 * @param string                    $plugin_file Plugin being checked. Others may use GitHub too.
	 * @return array<string,mixed>|false
	 */
	public function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( ECHO_UI_TOASTS_FILE ) !== $plugin_file ) {
			return $update;
		}

		$release = $this->fetch();

		if ( ! $release ) {
			return $update;
		}

		return array(
			'slug'         => $this->slug(),
			'version'      => $release['version'],
			'url'          => self::REPOSITORY,
			'package'      => $release['package'],
			'requires'     => $release['requires'],
			'requires_php' => $release['requires_php'],
			'tested'       => $release['tested'],
		);
	}

	/**
	 * Fill the "View version details" window.
	 *
	 * @param false|object|array $result Result so far.
	 * @param string             $action API action.
	 * @param object             $args   Request.
	 * @return false|object|array
	 */
	public function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || $this->slug() !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$release = $this->clean( get_site_transient( self::CACHE ) );
		$release = $release ? $release : $this->fetch();

		if ( ! $release ) {
			return $result;
		}

		return (object) array(
			'name'          => 'Echo UI Toasts',
			'slug'          => $this->slug(),
			'version'       => $release['version'],
			'author'        => 'Onkyer Studio Labs',
			'homepage'      => self::REPOSITORY,
			'requires'      => $release['requires'],
			'requires_php'  => $release['requires_php'],
			'tested'        => $release['tested'],
			'last_updated'  => $release['released'],
			'download_link' => $release['package'],
			'sections'      => array(
				'changelog' => '<h4>' . esc_html( $release['version'] ) . '</h4>' . wpautop( esc_html( $release['changelog'] ) ),
			),
		);
	}

	/**
	 * Install an update into the folder the plugin already uses.
	 *
	 * Someone who installed GitHub's source zip has a folder like "…-main". Without this the
	 * update would land in a new folder and WordPress would deactivate the plugin.
	 *
	 * @param string|WP_Error     $source        Unpacked plugin folder.
	 * @param string              $remote_source Folder that holds it.
	 * @param WP_Upgrader         $upgrader      Upgrader.
	 * @param array<string,mixed> $hook_extra    What is being updated.
	 * @return string|WP_Error
	 */
	public function keep_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;

		$plugin = plugin_basename( ECHO_UI_TOASTS_FILE );
		$folder = $this->slug();

		if ( is_wp_error( $source ) || ( $hook_extra['plugin'] ?? '' ) !== $plugin || '.' === $folder || basename( $source ) === $folder ) {
			return $source;
		}

		$target = trailingslashit( $remote_source ) . $folder;

		if ( ! $wp_filesystem->move( untrailingslashit( $source ), $target ) ) {
			return new WP_Error( 'echo_ui_toasts_rename_failed', __( 'The update could not be moved into the plugin folder.', 'echo-ui-toasts' ) );
		}

		return trailingslashit( $target );
	}

	/**
	 * Download the latest release's details. Falls back to the last good copy.
	 *
	 * @return array<string,string>|null
	 */
	private function fetch() {
		$response = wp_safe_remote_get(
			self::REPOSITORY . '/releases/latest/download/update.json',
			array(
				'timeout'    => 8,
				// WordPress would otherwise send the site's address along.
				'user-agent' => 'Echo-UI-Toasts/' . ECHO_UI_TOASTS_VERSION,
			)
		);

		$release = 200 === (int) wp_remote_retrieve_response_code( $response )
			? $this->clean( json_decode( wp_remote_retrieve_body( $response ), true ) )
			: null;

		if ( $release ) {
			set_site_transient( self::CACHE, $release, WEEK_IN_SECONDS );

			return $release;
		}

		return $this->clean( get_site_transient( self::CACHE ) );
	}

	/**
	 * Check release details. The zip may only come from this plugin's own releases.
	 *
	 * @param mixed $data Decoded update.json.
	 * @return array<string,string>|null
	 */
	private function clean( $data ) {
		if ( ! is_array( $data ) ) {
			return null;
		}

		$release = array();

		foreach ( array( 'version', 'requires', 'requires_php', 'tested', 'released', 'changelog' ) as $key ) {
			$release[ $key ] = isset( $data[ $key ] ) && is_string( $data[ $key ] ) ? trim( $data[ $key ] ) : '';
		}

		foreach ( array( 'version', 'requires', 'requires_php', 'tested' ) as $key ) {
			if ( ! preg_match( '/^\d+(\.\d+){1,3}$/', $release[ $key ] ) ) {
				return null;
			}
		}

		// Tested with 7.1 covers 7.1.5 too, but WordPress compares the numbers literally.
		if ( 0 === strpos( get_bloginfo( 'version' ), $release['tested'] . '.' ) ) {
			$release['tested'] = get_bloginfo( 'version' );
		}

		// Built here rather than read from the file, so the file can never point somewhere else.
		$release['package'] = self::REPOSITORY . '/releases/download/v' . $release['version'] . '/' . self::ZIP_NAME . '-' . $release['version'] . '.zip';

		return $release;
	}
}
