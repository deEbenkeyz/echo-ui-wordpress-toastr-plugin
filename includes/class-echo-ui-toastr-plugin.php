<?php
/**
 * Main plugin integration.
 *
 * @package Echo_UI_Toasts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers Echo UI assets and exposes WordPress-friendly helpers.
 */
class Echo_UI_Toastr_Plugin {
	const SCRIPT_VENDOR = 'echo-ui';
	const SCRIPT_BRIDGE = 'echo-ui-toasts';
	const STYLE_VENDOR  = 'echo-ui';
	const STYLE_BRIDGE  = 'echo-ui-toasts';
	const STYLE_ADMIN   = 'echo-ui-toasts-admin';
	const STYLE_FONT    = 'echo-ui-admin-font';
	const SCRIPT_ADMIN  = 'echo-ui-toasts-admin';
	const OPTION_NAME   = 'echo_ui_toasts_options';
	const SETTINGS_SLUG = 'echo-ui-toasts-dashboard';
	const FLASH_META    = '_echo_ui_toasts_flash';
	const FLASH_TTL     = 300;

	/**
	 * Singleton instance.
	 *
	 * @var Echo_UI_Toastr_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Toasts queued from PHP.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private $toasts = array();

	/**
	 * Whether boot settings have been injected.
	 *
	 * @var bool
	 */
	private $settings_printed = false;

	/**
	 * Active admin notice output buffer level.
	 *
	 * @var int|null
	 */
	private $notice_buffer_level = null;

	/**
	 * Dialog features.
	 *
	 * @var Echo_UI_Toastr_Dialogs
	 */
	private $dialogs;

	/**
	 * No-code rules.
	 *
	 * @var Echo_UI_Toastr_Rules
	 */
	private $rules;

	/**
	 * Get the singleton instance.
	 *
	 * @return Echo_UI_Toastr_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Set default options on activation.
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION_NAME, false ) ) {
			add_option(
				self::OPTION_NAME,
				array(
					'enable_frontend' => 1,
				)
			);
		}
	}

	/**
	 * Wire WordPress hooks.
	 */
	private function __construct() {
		$this->dialogs = new Echo_UI_Toastr_Dialogs( $this );
		$this->rules   = new Echo_UI_Toastr_Rules( $this );
		new Echo_UI_Toastr_Updater();

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_print_footer_scripts', array( $this, 'print_settings' ), 5 );
		add_action( 'admin_print_footer_scripts', array( $this, 'print_settings' ), 5 );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ECHO_UI_TOASTS_FILE ), array( $this, 'plugin_action_links' ) );
		add_action( 'admin_page_access_denied', array( $this, 'redirect_legacy_settings_page' ) );
		add_action( 'admin_notices', array( $this, 'start_admin_notice_capture' ), -9999 );
		add_action( 'admin_notices', array( $this, 'finish_admin_notice_capture' ), 9999 );
		add_action( 'all_admin_notices', array( $this, 'start_admin_notice_capture' ), -9999 );
		add_action( 'all_admin_notices', array( $this, 'finish_admin_notice_capture' ), 9999 );
		add_action( 'network_admin_notices', array( $this, 'start_admin_notice_capture' ), -9999 );
		add_action( 'network_admin_notices', array( $this, 'finish_admin_notice_capture' ), 9999 );
		add_action( 'user_admin_notices', array( $this, 'start_admin_notice_capture' ), -9999 );
		add_action( 'user_admin_notices', array( $this, 'finish_admin_notice_capture' ), 9999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'queue_flashed_toasts' ), 20 );
		add_action( 'template_redirect', array( $this, 'queue_flashed_toasts' ), 99 );
		add_filter( 'wp_redirect', array( $this, 'keep_toasts_on_redirect' ), PHP_INT_MAX );
		add_action( 'template_redirect', array( $this, 'queue_woocommerce_notices' ), 100 );
		add_action( 'wp_footer', array( $this, 'queue_woocommerce_notices' ), 1 );
		add_shortcode( 'echo_ui_toast', array( $this, 'shortcode' ) );
	}

	/**
	 * Register plugin assets.
	 */
	public function register_assets() {
		wp_register_style(
			self::STYLE_VENDOR,
			ECHO_UI_TOASTS_URL . 'assets/vendor/echo-ui/style.css',
			array(),
			ECHO_UI_TOASTS_VERSION
		);

		wp_register_style(
			self::STYLE_BRIDGE,
			ECHO_UI_TOASTS_URL . 'assets/css/echo-ui-wp.css',
			array( self::STYLE_VENDOR ),
			ECHO_UI_TOASTS_VERSION
		);
		wp_add_inline_style( self::STYLE_BRIDGE, $this->appearance_css() );

		wp_register_style(
			self::STYLE_FONT,
			ECHO_UI_TOASTS_URL . 'assets/vendor/figtree/figtree.css',
			array(),
			ECHO_UI_TOASTS_VERSION
		);

		wp_register_style(
			self::STYLE_ADMIN,
			ECHO_UI_TOASTS_URL . 'assets/css/echo-ui-admin.css',
			array( self::STYLE_FONT, self::STYLE_BRIDGE ),
			ECHO_UI_TOASTS_VERSION
		);

		wp_register_script(
			self::SCRIPT_VENDOR,
			ECHO_UI_TOASTS_URL . 'assets/vendor/echo-ui/echo.umd.js',
			array(),
			ECHO_UI_TOASTS_VERSION,
			true
		);

		wp_register_script(
			self::SCRIPT_BRIDGE,
			ECHO_UI_TOASTS_URL . 'assets/js/echo-ui-wp.js',
			array( self::SCRIPT_VENDOR ),
			ECHO_UI_TOASTS_VERSION,
			true
		);

		wp_register_script(
			self::SCRIPT_ADMIN,
			ECHO_UI_TOASTS_URL . 'assets/js/echo-ui-admin.js',
			array( self::SCRIPT_BRIDGE ),
			ECHO_UI_TOASTS_VERSION,
			true
		);
	}

	/**
	 * Enqueue assets in WP Admin for users who can receive admin toasts.
	 */
	public function enqueue_admin_assets() {
		if ( $this->is_settings_screen() ) {
			if ( ! wp_style_is( self::STYLE_ADMIN, 'registered' ) ) {
				$this->register_assets();
			}

			wp_enqueue_style( self::STYLE_ADMIN );
			wp_enqueue_script( self::SCRIPT_ADMIN );
			wp_add_inline_script(
				self::SCRIPT_ADMIN,
				'window.echoUiAdmin = ' . wp_json_encode( $this->admin_script_data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
				'before'
			);
		}

		if ( Echo_UI_Toastr_Rules::is_screen() ) {
			if ( ! wp_style_is( self::STYLE_ADMIN, 'registered' ) ) {
				$this->register_assets();
			}

			wp_enqueue_style( self::STYLE_ADMIN );
			$this->rules->enqueue_screen_assets();
		}

		if ( $this->admin_enabled() && $this->can_show_admin_toasts() ) {
			$this->enqueue_assets( 'admin' );
		}
	}

	/**
	 * Enqueue assets on the public frontend when enabled.
	 */
	public function enqueue_frontend_assets() {
		if ( $this->frontend_enabled() && $this->needs_frontend_assets() ) {
			$this->enqueue_assets( 'frontend' );
		}
	}

	/**
	 * Whether this page needs the assets up front.
	 *
	 * With "Only when needed", toasts queued from PHP and shortcodes still load them on demand.
	 *
	 * @return bool
	 */
	private function needs_frontend_assets() {
		$options = $this->get_options();
		$needed  = 'always' === $options['load_mode'] || null !== $this->dialogs->site_dialog() || $this->rules->for_request();

		// The Cart and Checkout blocks add notices in the browser, after PHP is done.
		if ( ! $needed && function_exists( 'is_woocommerce' ) && $this->woocommerce_toasts_enabled() ) {
			$needed = is_woocommerce() || is_cart() || is_checkout() || is_account_page();
		}

		/**
		 * Filters whether Echo UI loads on this public page.
		 *
		 * @param bool $needed Whether to load the script and styles.
		 */
		return (bool) apply_filters( 'echo_ui_toasts_load_frontend', $needed );
	}

	/**
	 * CSS variables for the appearance settings. Every value is a clamped number or a hex color.
	 *
	 * @return string
	 */
	private function appearance_css() {
		$options = $this->sanitize_options( $this->get_options() );
		$css     = '';

		foreach ( array_keys( $this->toast_types() ) as $type ) {
			$css .= '--echo-' . $type . ':' . $options[ 'color_' . $type ] . ';';
		}

		$css .= '--echo-width:' . $options['toast_width'] . 'px;';
		$css .= '--echo-radius:' . $options['toast_radius'] . 'px;';
		$css .= '--echo-top:' . $options['offset_top'] . 'px;';
		$css .= '--echo-bottom:' . $options['offset_bottom'] . 'px;';

		return ':root{' . $css . '}' . ( $options['show_progress'] ? '' : '.echo-toast__progress{display:none}' );
	}

	/**
	 * Enqueue Echo UI assets.
	 *
	 * @param string $context Surface context.
	 * @return bool Whether assets were enqueued.
	 */
	public function enqueue_assets( $context = 'auto' ) {
		$context = $this->resolve_context( $context );

		if ( 'admin' === $context && ! $this->can_show_admin_toasts() ) {
			return false;
		}

		if ( 'admin' === $context && ! $this->admin_enabled() ) {
			return false;
		}

		if ( 'frontend' === $context && ! $this->frontend_enabled() ) {
			return false;
		}

		if ( ! wp_style_is( self::STYLE_VENDOR, 'registered' ) || ! wp_script_is( self::SCRIPT_BRIDGE, 'registered' ) ) {
			$this->register_assets();
		}

		wp_enqueue_style( self::STYLE_VENDOR );
		wp_enqueue_style( self::STYLE_BRIDGE );
		wp_enqueue_script( self::SCRIPT_VENDOR );
		wp_enqueue_script( self::SCRIPT_BRIDGE );

		return true;
	}

	/**
	 * Queue a toast for display on the current request.
	 *
	 * @param string $type    Toast type.
	 * @param string $title   Toast title.
	 * @param array  $options Echo UI options.
	 * @return string Toast id.
	 */
	public function add_toast( $type, $title, $options = array() ) {
		$toast = $this->normalize_toast( $type, $title, $options );

		if ( ! empty( $options['flash'] ) ) {
			// Without a context, show it on whichever side of the site loads next.
			if ( empty( $options['context'] ) || 'auto' === $options['context'] ) {
				$toast['context'] = 'any';
			}

			return $this->store_flash( array( $toast ) ) ? $toast['id'] : '';
		}

		if ( ! $this->can_show_context( $toast['context'] ) ) {
			return '';
		}

		$this->toasts[] = $toast;
		$this->enqueue_assets( $toast['context'] );

		return $toast['id'];
	}

	/**
	 * Save toasts for the current user's next page load.
	 *
	 * Logged-in users only: guests have nowhere private to keep them.
	 *
	 * @param array<int,array<string,mixed>> $toasts Normalized toasts.
	 * @return bool Whether they were saved.
	 */
	private function store_flash( $toasts ) {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return false;
		}

		$stored   = get_user_meta( $user_id, self::FLASH_META, true );
		$stored   = is_array( $stored ) && ( $stored['expires'] ?? 0 ) > time() ? $stored['toasts'] : array();
		$combined = array_slice( array_merge( $stored, $toasts ), -10 );

		return (bool) update_user_meta(
			$user_id,
			self::FLASH_META,
			wp_slash(
				array(
					'expires' => time() + self::FLASH_TTL,
					'toasts'  => $combined,
				)
			)
		);
	}

	/**
	 * Queue toasts saved by the previous request that belong on this side of the site.
	 */
	public function queue_flashed_toasts() {
		$user_id = get_current_user_id();
		$stored  = $user_id ? get_user_meta( $user_id, self::FLASH_META, true ) : '';

		if ( ! is_array( $stored ) || empty( $stored['toasts'] ) ) {
			return;
		}

		delete_user_meta( $user_id, self::FLASH_META );

		if ( ( $stored['expires'] ?? 0 ) <= time() ) {
			return;
		}

		$here  = is_admin() ? 'admin' : 'frontend';
		$later = array();

		foreach ( $stored['toasts'] as $toast ) {
			if ( 'any' !== $toast['context'] && $here !== $toast['context'] ) {
				$later[] = $toast;
				continue;
			}

			$toast['context'] = $here;
			$this->add_toast( $toast['type'], $toast['title'], $toast );
		}

		if ( $later ) {
			$this->store_flash( $later );
		}
	}

	/**
	 * A redirect throws the page away, so hand queued toasts to the next one.
	 *
	 * @param string $location Redirect target.
	 * @return string
	 */
	public function keep_toasts_on_redirect( $location ) {
		if ( $location && $this->toasts && ! $this->settings_printed && $this->store_flash( $this->toasts ) ) {
			$this->toasts = array();
		}

		return $location;
	}

	/**
	 * Dialog features.
	 *
	 * @return Echo_UI_Toastr_Dialogs
	 */
	public function dialogs() {
		return $this->dialogs;
	}

	/**
	 * Sanitize a space-separated list of class names.
	 *
	 * @param string $names Class names.
	 * @return string
	 */
	public static function class_names( $names ) {
		return implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $names ) ) ) );
	}

	/**
	 * Shortcode handler.
	 *
	 * Usage:
	 * [echo_ui_toast type="success" title="Saved" description="Profile updated"]
	 * [echo_ui_toast label="Show toast" type="info" title="Heads up"]
	 *
	 * @param array<string,string> $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'type'        => 'info',
				'title'       => '',
				'message'     => '',
				'description' => '',
				'duration'    => '',
				'position'    => '',
				'label'       => '',
				'class'       => '',
			),
			$atts,
			'echo_ui_toast'
		);

		$title       = $atts['title'] ? $atts['title'] : $atts['message'];
		$description = $atts['description'];
		$options     = array(
			'description' => $description,
			'duration'    => $atts['duration'],
			'position'    => $atts['position'],
			'context'     => is_admin() ? 'admin' : 'frontend',
		);

		if ( '' === trim( (string) $title ) ) {
			return '';
		}

		if ( ! $this->enqueue_assets( $options['context'] ) ) {
			return '';
		}

		if ( '' === trim( (string) $atts['label'] ) ) {
			$this->add_toast( $atts['type'], $title, $options );
			return '';
		}

		$toast = $this->normalize_toast( $atts['type'], $title, $options );
		$class = self::class_names( 'echo-ui-toast-button ' . $atts['class'] );

		return sprintf(
			'<button type="button" class="%1$s" data-echo-ui-toast="%2$s">%3$s</button>',
			esc_attr( $class ),
			esc_attr( wp_json_encode( $toast ) ),
			esc_html( $atts['label'] )
		);
	}

	/**
	 * Inject settings before the bridge script prints.
	 */
	public function print_settings() {
		if ( $this->settings_printed ) {
			return;
		}

		if ( ! wp_script_is( self::SCRIPT_BRIDGE, 'enqueued' ) && empty( $this->toasts ) ) {
			return;
		}

		$this->enqueue_assets();

		$options  = $this->get_options();
		$context  = is_admin() ? 'admin' : 'frontend';
		$settings = array(
			'options'        => $this->get_echo_config(),
			'toasts'         => $this->toasts,
			'context'        => $context,
			'wooBlocks'      => ! is_admin() && $this->woocommerce_toasts_enabled(),
			'mobilePosition' => $options['mobile_position'],
			'theme'          => $options['toast_theme'],
			'style'          => $options['toast_style'],
			'listen'         => ! empty( $options['listen_responses'] ),
			'historyScope'   => substr( wp_hash( $context . get_current_user_id() ), 0, 12 ),
			'dialog'         => $this->dialogs->defaults(),
			'siteDialog'     => $this->dialogs->site_dialog(),
			'rules'          => $this->rules->for_request(),
			'i18n'           => array(
				'dismiss'      => __( 'Dismiss notification', 'echo-ui-toasts' ),
				'history'      => __( 'Alert history', 'echo-ui-toasts' ),
				'historyTitle' => __( 'Alerts this session', 'echo-ui-toasts' ),
				'clear'        => __( 'Clear', 'echo-ui-toasts' ),
				'working'      => __( 'Working', 'echo-ui-toasts' ),
				'done'         => __( 'Done', 'echo-ui-toasts' ),
				'failed'       => __( 'Could not finish', 'echo-ui-toasts' ),
				'close'        => __( 'Close', 'echo-ui-toasts' ),
				'retry'        => __( 'Retry', 'echo-ui-toasts' ),
				'ok'           => __( 'OK', 'echo-ui-toasts' ),
			),
			/**
			 * Filters other origins whose JSON responses may show toasts, e.g. https://api.example.com.
			 *
			 * @param string[] $origins Origins. The site's own origin is always trusted.
			 */
			'trustedOrigins' => array_values( (array) apply_filters( 'echo_ui_toasts_trusted_origins', array() ) ),
		);

		wp_add_inline_script(
			self::SCRIPT_BRIDGE,
			'window.echoUiToastrSettings = ' . wp_json_encode( $settings, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);

		$this->settings_printed = true;

		if ( 'frontend' === $context ) {
			$this->print_noscript_toasts();
		}
	}

	/**
	 * Without JavaScript, show queued messages as plain text. WooCommerce errors live here too.
	 */
	private function print_noscript_toasts() {
		if ( ! $this->toasts ) {
			return;
		}

		echo '<noscript>';

		foreach ( $this->toasts as $toast ) {
			echo '<p class="echo-ui-noscript">' . esc_html( trim( $toast['title'] . ' ' . ( $toast['description'] ?? '' ) ) );

			if ( ! empty( $toast['action'] ) ) {
				echo ' <a href="' . esc_url( $toast['action']['url'] ) . '">' . esc_html( $toast['action']['label'] ) . '</a>';
			}

			echo '</p>';
		}

		echo '</noscript>';
	}

	/**
	 * Add settings screen and theme classes to the admin body.
	 *
	 * @param string $classes Space-separated body classes.
	 * @return string
	 */
	public function admin_body_class( $classes ) {
		if ( ! $this->is_settings_screen() && ! Echo_UI_Toastr_Rules::is_screen() ) {
			return $classes;
		}

		$options = $this->get_options();

		return $classes . ' echo-ui-settings-screen echo-ui-theme-' . sanitize_html_class( $options['settings_theme'] ) . ' ';
	}

	/**
	 * URL of the Notification Center settings page.
	 *
	 * @return string
	 */
	public static function settings_url() {
		return admin_url( 'admin.php?page=' . self::SETTINGS_SLUG );
	}

	/**
	 * Add a Settings link to the plugin's row on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public function plugin_action_links( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift( $links, sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::settings_url() ), esc_html__( 'Settings', 'echo-ui-toasts' ) ) );
		}

		return $links;
	}

	/**
	 * Send the retired Settings > Echo UI Toasts URL to the Notification Center.
	 *
	 * WordPress denies access to unregistered pages before admin_init, so this runs on
	 * admin_page_access_denied.
	 */
	public function redirect_legacy_settings_page() {
		global $pagenow;

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'options-general.php' === $pagenow && 'echo-ui-toasts' === $page && current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( self::settings_url() );
			exit;
		}
	}

	/**
	 * Add the settings page.
	 */
	public function add_settings_page() {
		add_menu_page(
			__( 'Echo UI Toasts', 'echo-ui-toasts' ),
			__( 'Echo UI', 'echo-ui-toasts' ),
			'manage_options',
			self::SETTINGS_SLUG,
			array( $this, 'render_settings_page' ),
			'dashicons-megaphone',
			80
		);

		// WordPress repeats the menu name as the first submenu item; say what it is instead.
		add_submenu_page( self::SETTINGS_SLUG, __( 'Echo UI Toasts', 'echo-ui-toasts' ), __( 'Settings', 'echo-ui-toasts' ), 'manage_options', self::SETTINGS_SLUG );
	}

	/**
	 * Register plugin settings.
	 */
	public function register_settings() {
		register_setting(
			'echo_ui_toasts',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => $this->default_options(),
			)
		);
	}

	/**
	 * Get default option values.
	 *
	 * @return array<string,mixed>
	 */
	private function default_options() {
		return array(
			'enable_admin'            => 1,
			'enable_frontend'         => 1,
			'position'                => 'top-right',
			'max'                     => 4,
			'enter'                   => 'slide',
			'exit'                    => 'fade',
			'motion_speed'            => 'normal',
			'duration_success'        => 4000,
			'duration_info'           => 4000,
			'duration_warning'        => 6000,
			'duration_error'          => 7000,
			'duration_loading'        => 0,
			'sound_enabled'           => 1,
			'sound_volume'            => 0.09,
			'sound_types'             => array( 'success', 'error', 'warning', 'info' ),
			'history_enabled'         => 1,
			'history_limit'           => 20,
			'history_types'           => array( 'error', 'warning' ),
			'settings_theme'          => 'dark',
			'woo_notices'             => 1,
			'admin_notices'           => 1,
			'mobile_position'         => 'top-center',
			'toast_theme'             => 'site',
			'toast_style'             => 'glass',
			'toast_width'             => 352,
			'toast_radius'            => 16,
			'offset_top'              => 88,
			'offset_bottom'           => 20,
			'show_progress'           => 1,
			'color_success'           => '#10b981',
			'color_error'             => '#f43f5e',
			'color_warning'           => '#f59e0b',
			'color_info'              => '#0ea5e9',
			'color_loading'           => '#6b5bd6',
			'listen_responses'        => 1,
			'load_mode'               => 'always',
			'dialog_title'            => '',
			'dialog_action'           => '',
			'dialog_cancel'           => '',
			'site_dialog'             => 0,
			'site_dialog_title'       => '',
			'site_dialog_body'        => '',
			'site_dialog_accept'      => '',
			'site_dialog_decline'     => '',
			'site_dialog_decline_url' => '',
			'site_dialog_link_label'  => '',
			'site_dialog_link_url'    => '',
			'site_dialog_tone'        => 'default',
			'site_dialog_repeat'      => 'once',
			'site_dialog_audience'    => 'everyone',
			'site_dialog_place'       => 'all',
			'site_dialog_ids'         => '',
			'site_dialog_delay'       => 1,
		);
	}

	/**
	 * Option keys saved as on/off switches.
	 */
	const SWITCHES = array( 'enable_admin', 'enable_frontend', 'sound_enabled', 'history_enabled', 'woo_notices', 'admin_notices', 'show_progress', 'listen_responses', 'site_dialog' );

	/**
	 * Sanitize settings.
	 *
	 * @param array<string,mixed> $options Raw options.
	 * @return array<string,int>
	 */
	public function sanitize_options( $options ) {
		$options  = is_array( $options ) ? $options : array();
		$defaults = $this->default_options();
		$pick     = function ( $key, $allowed ) use ( $options, $defaults ) {
			return in_array( $options[ $key ] ?? '', $allowed, true ) ? $options[ $key ] : $defaults[ $key ];
		};

		$number = function ( $key, $min, $max ) use ( $options, $defaults ) {
			return min( $max, max( $min, absint( $options[ $key ] ?? $defaults[ $key ] ) ) );
		};
		$line   = function ( $key ) use ( $options ) {
			return isset( $options[ $key ] ) && is_scalar( $options[ $key ] ) ? sanitize_text_field( (string) $options[ $key ] ) : '';
		};
		$url    = function ( $key ) use ( $options ) {
			return isset( $options[ $key ] ) && is_scalar( $options[ $key ] ) ? esc_url_raw( trim( (string) $options[ $key ] ), array( 'http', 'https' ) ) : '';
		};
		$color  = function ( $key ) use ( $options, $defaults ) {
			$value = isset( $options[ $key ] ) && is_scalar( $options[ $key ] ) ? sanitize_hex_color( (string) $options[ $key ] ) : '';
			return $value ? strtolower( $value ) : $defaults[ $key ];
		};
		$body   = isset( $options['site_dialog_body'] ) && is_scalar( $options['site_dialog_body'] ) ? (string) $options['site_dialog_body'] : '';

		return array(
			'enable_admin'            => empty( $options['enable_admin'] ) ? 0 : 1,
			'enable_frontend'         => empty( $options['enable_frontend'] ) ? 0 : 1,
			'position'                => $pick( 'position', array_keys( $this->positions() ) ),
			'max'                     => min( 10, max( 1, absint( $options['max'] ?? $defaults['max'] ) ) ),
			'enter'                   => $pick( 'enter', array_keys( $this->enter_animations() ) ),
			'exit'                    => $pick( 'exit', array_keys( $this->exit_animations() ) ),
			'motion_speed'            => $pick( 'motion_speed', array_keys( $this->motion_speeds() ) ),
			'duration_success'        => min( 60000, max( 0, absint( $options['duration_success'] ?? $defaults['duration_success'] ) ) ),
			'duration_info'           => min( 60000, max( 0, absint( $options['duration_info'] ?? $defaults['duration_info'] ) ) ),
			'duration_warning'        => min( 60000, max( 0, absint( $options['duration_warning'] ?? $defaults['duration_warning'] ) ) ),
			'duration_error'          => min( 60000, max( 0, absint( $options['duration_error'] ?? $defaults['duration_error'] ) ) ),
			'duration_loading'        => min( 60000, max( 0, absint( $options['duration_loading'] ?? $defaults['duration_loading'] ) ) ),
			'sound_enabled'           => empty( $options['sound_enabled'] ) ? 0 : 1,
			'sound_volume'            => min( 0.2, max( 0, (float) ( $options['sound_volume'] ?? $defaults['sound_volume'] ) ) ),
			'sound_types'             => $this->sanitize_types( $options['sound_types'] ?? array() ),
			'history_enabled'         => empty( $options['history_enabled'] ) ? 0 : 1,
			'history_limit'           => min( 100, max( 1, absint( $options['history_limit'] ?? $defaults['history_limit'] ) ) ),
			'history_types'           => $this->sanitize_types( $options['history_types'] ?? array() ),
			'settings_theme'          => $pick( 'settings_theme', array( 'auto', 'dark', 'light' ) ),
			'woo_notices'             => empty( $options['woo_notices'] ) ? 0 : 1,
			'admin_notices'           => empty( $options['admin_notices'] ) ? 0 : 1,
			'mobile_position'         => $pick( 'mobile_position', array_merge( array( 'same' ), array_keys( $this->positions() ) ) ),
			'toast_theme'             => $pick( 'toast_theme', array_keys( $this->toast_themes() ) ),
			'toast_style'             => $pick( 'toast_style', array_keys( $this->toast_styles() ) ),
			'toast_width'             => $number( 'toast_width', 240, 560 ),
			'toast_radius'            => $number( 'toast_radius', 0, 32 ),
			'offset_top'              => $number( 'offset_top', 0, 240 ),
			'offset_bottom'           => $number( 'offset_bottom', 0, 240 ),
			'show_progress'           => empty( $options['show_progress'] ) ? 0 : 1,
			'color_success'           => $color( 'color_success' ),
			'color_error'             => $color( 'color_error' ),
			'color_warning'           => $color( 'color_warning' ),
			'color_info'              => $color( 'color_info' ),
			'color_loading'           => $color( 'color_loading' ),
			'listen_responses'        => empty( $options['listen_responses'] ) ? 0 : 1,
			'load_mode'               => $pick( 'load_mode', array_keys( $this->load_modes() ) ),
			'dialog_title'            => $line( 'dialog_title' ),
			'dialog_action'           => $line( 'dialog_action' ),
			'dialog_cancel'           => $line( 'dialog_cancel' ),
			'site_dialog'             => empty( $options['site_dialog'] ) ? 0 : 1,
			'site_dialog_title'       => $line( 'site_dialog_title' ),
			'site_dialog_body'        => str_replace( "\r\n", "\n", sanitize_textarea_field( $body ) ),
			'site_dialog_accept'      => $line( 'site_dialog_accept' ),
			'site_dialog_decline'     => $line( 'site_dialog_decline' ),
			'site_dialog_decline_url' => $url( 'site_dialog_decline_url' ),
			'site_dialog_link_label'  => $line( 'site_dialog_link_label' ),
			'site_dialog_link_url'    => $url( 'site_dialog_link_url' ),
			'site_dialog_tone'        => $pick( 'site_dialog_tone', array_keys( Echo_UI_Toastr_Dialogs::tones() ) ),
			'site_dialog_repeat'      => $pick( 'site_dialog_repeat', array_keys( Echo_UI_Toastr_Dialogs::repeats() ) ),
			'site_dialog_audience'    => $pick( 'site_dialog_audience', array_keys( Echo_UI_Toastr_Dialogs::audiences() ) ),
			'site_dialog_place'       => $pick( 'site_dialog_place', array_keys( Echo_UI_Toastr_Dialogs::places() ) ),
			'site_dialog_ids'         => implode( ', ', array_filter( array_map( 'absint', preg_split( '/[\s,]+/', $line( 'site_dialog_ids' ) ) ) ) ),
			'site_dialog_delay'       => $number( 'site_dialog_delay', 0, 120 ),
		);
	}

	/**
	 * Keep only known toast types, in canonical order. An empty list is allowed.
	 *
	 * @param mixed $types Raw list.
	 * @return string[]
	 */
	private function sanitize_types( $types ) {
		$types = is_array( $types ) ? array_map( 'sanitize_key', $types ) : array();

		return array_values( array_intersect( array_keys( $this->toast_types() ), $types ) );
	}

	/**
	 * Render the Notification Center settings page.
	 *
	 * Every control is a real form field posted to options.php. The admin script keeps
	 * the live preview, summary pills, and save bar in sync with those fields.
	 */
	public function render_settings_page() {
		$options = $this->get_options();
		$types   = $this->toast_types();

		// The Settings API only prints "Settings saved." on options-general.php pages, not top-level ones.
		if ( $this->settings_just_saved() ) {
			$this->add_toast(
				'success',
				__( 'Settings saved', 'echo-ui-toasts' ),
				array(
					'description' => __( 'Echo UI defaults are now live.', 'echo-ui-toasts' ),
					'context'     => 'admin',
				)
			);
		}
		?>
		<div class="wrap echo-ui-nc">
			<form id="echo-ui-settings-form" method="post" action="options.php" novalidate>
				<?php settings_fields( 'echo_ui_toasts' ); ?>

				<header class="nc-top">
					<div>
						<div class="nc-brand"><?php esc_html_e( 'Onkyer Studio Labs · Echo UI', 'echo-ui-toasts' ); ?></div>
						<h1><?php esc_html_e( 'Notification Center', 'echo-ui-toasts' ); ?></h1>
						<p class="nc-sub"><?php esc_html_e( 'Choose where toasts appear, how long they stay, and what visitors can look back on. The preview updates as you change settings.', 'echo-ui-toasts' ); ?></p>
					</div>
					<div class="nc-side">
						<div class="nc-sum" id="nc-sum"></div>
						<?php $this->render_theme_switch( $options ); ?>
					</div>
				</header>
				<hr class="wp-header-end">

				<nav class="nc-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'echo-ui-toasts' ); ?>">
					<?php foreach ( $this->settings_sections() as $id => $label ) : ?>
						<a href="#<?php echo esc_attr( 'nc-s-' . $id ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>

				<div class="nc-grid">
					<main>
						<section class="nc-card" id="nc-s-where">
							<h2><?php esc_html_e( 'Where toasts show', 'echo-ui-toasts' ); ?></h2>
							<p class="nc-d"><?php esc_html_e( 'Turn notifications on or off for each side of your site.', 'echo-ui-toasts' ); ?></p>
							<?php
							$this->render_switch_row( 'enable_admin', __( 'WP admin dashboard', 'echo-ui-toasts' ), __( 'Operational notices for editors and administrators.', 'echo-ui-toasts' ), $options );
							$this->render_switch_row( 'admin_notices', __( 'Admin notices as toasts', 'echo-ui-toasts' ), __( 'Also show WordPress status messages, like "Settings saved", as toasts. Promotional banners are left alone.', 'echo-ui-toasts' ), $options );
							$this->render_switch_row( 'enable_frontend', __( 'Public frontend', 'echo-ui-toasts' ), __( 'Visitor-safe notices for visitors and logged-in users.', 'echo-ui-toasts' ), $options );

							if ( class_exists( 'WooCommerce' ) ) {
								$this->render_switch_row( 'woo_notices', __( 'WooCommerce notices as toasts', 'echo-ui-toasts' ), __( 'Show cart, checkout, and account messages as toasts instead of inline banners. Links like "View cart" become a toast button.', 'echo-ui-toasts' ), $options );
							} else {
								// Keep the stored value when WooCommerce is inactive so saving does not switch it off.
								printf( '<input type="hidden" name="%1$s" value="%2$d">', esc_attr( $this->field_name( 'woo_notices' ) ), (int) $options['woo_notices'] );
							}
							?>
						</section>

						<section class="nc-card" id="nc-s-motion">
							<h2><?php esc_html_e( 'Position and motion', 'echo-ui-toasts' ); ?></h2>
							<p class="nc-d"><?php esc_html_e( 'Defaults for every toast. Individual toasts can override them.', 'echo-ui-toasts' ); ?></p>
							<span class="nc-lab" id="nc-pos-label"><?php esc_html_e( 'Screen position', 'echo-ui-toasts' ); ?></span>
							<div class="nc-pos" id="nc-pos" role="group" aria-labelledby="nc-pos-label">
								<?php foreach ( $this->positions() as $value => $label ) : ?>
									<button type="button" data-p="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" aria-pressed="<?php echo $value === $options['position'] ? 'true' : 'false'; ?>"></button>
								<?php endforeach; ?>
							</div>
							<input type="hidden" name="<?php echo esc_attr( $this->field_name( 'position' ) ); ?>" value="<?php echo esc_attr( $options['position'] ); ?>" data-k="position">

							<div class="nc-two" style="margin-top:18px">
								<div>
									<label class="nc-lab" for="nc-mobile_position"><?php esc_html_e( 'Position on phones', 'echo-ui-toasts' ); ?></label>
									<?php $this->render_select( 'mobile_position', array( 'same' => __( 'Same as above', 'echo-ui-toasts' ) ) + $this->positions(), $options ); ?>
								</div>
								<div>
									<label class="nc-lab" for="nc-enter"><?php esc_html_e( 'Enter animation', 'echo-ui-toasts' ); ?></label>
									<?php $this->render_select( 'enter', $this->enter_animations(), $options ); ?>
								</div>
								<div>
									<label class="nc-lab" for="nc-exit"><?php esc_html_e( 'Exit animation', 'echo-ui-toasts' ); ?></label>
									<?php $this->render_select( 'exit', $this->exit_animations(), $options ); ?>
								</div>
								<div>
									<label class="nc-lab" for="nc-motion_speed"><?php esc_html_e( 'Animation speed', 'echo-ui-toasts' ); ?></label>
									<?php $this->render_select( 'motion_speed', wp_list_pluck( $this->motion_speeds(), 'label' ), $options ); ?>
								</div>
							</div>

							<div style="margin-top:18px">
								<span class="nc-lab"><?php esc_html_e( 'Maximum visible toasts', 'echo-ui-toasts' ); ?></span>
								<?php $this->render_stepper( 'max', 1, 10, 1, __( 'Maximum visible toasts', 'echo-ui-toasts' ), $options ); ?>
								<div class="nc-hint" style="margin-top:6px"><?php esc_html_e( 'Extra toasts wait in a queue until there is room.', 'echo-ui-toasts' ); ?></div>
							</div>
						</section>

						<section class="nc-card" id="nc-s-look">
							<h2><?php esc_html_e( 'Appearance', 'echo-ui-toasts' ); ?></h2>
							<p class="nc-d"><?php esc_html_e( 'Match toasts and dialogs to your brand. The preview shows the real thing.', 'echo-ui-toasts' ); ?></p>
							<div class="nc-two">
								<div>
									<label class="nc-lab" for="nc-toast_theme"><?php esc_html_e( 'Color theme', 'echo-ui-toasts' ); ?></label>
									<?php $this->render_select( 'toast_theme', $this->toast_themes(), $options ); ?>
								</div>
								<div>
									<label class="nc-lab" for="nc-toast_style"><?php esc_html_e( 'Toast style', 'echo-ui-toasts' ); ?></label>
									<?php $this->render_select( 'toast_style', $this->toast_styles(), $options ); ?>
								</div>
								<?php
								$this->render_number( 'toast_width', __( 'Width', 'echo-ui-toasts' ), 240, 560, 'px', $options );
								$this->render_number( 'toast_radius', __( 'Corner radius', 'echo-ui-toasts' ), 0, 32, 'px', $options );
								$this->render_number( 'offset_top', __( 'Gap from the top', 'echo-ui-toasts' ), 0, 240, 'px', $options );
								$this->render_number( 'offset_bottom', __( 'Gap from the bottom', 'echo-ui-toasts' ), 0, 240, 'px', $options );
								?>
							</div>
							<span class="nc-lab" style="margin-top:18px"><?php esc_html_e( 'Accent colors', 'echo-ui-toasts' ); ?></span>
							<div class="nc-colors">
								<?php foreach ( $types as $type => $label ) : ?>
									<label>
										<input type="color" name="<?php echo esc_attr( $this->field_name( 'color_' . $type ) ); ?>" value="<?php echo esc_attr( $options[ 'color_' . $type ] ); ?>" data-k="<?php echo esc_attr( 'color_' . $type ); ?>">
										<span><?php echo esc_html( $label ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
							<?php $this->render_switch_row( 'show_progress', __( 'Time-left line', 'echo-ui-toasts' ), __( 'A thin line that shrinks until the toast closes.', 'echo-ui-toasts' ), $options ); ?>
						</section>

						<section class="nc-card" id="nc-s-timing">
							<h2><?php esc_html_e( 'How long each type stays', 'echo-ui-toasts' ); ?></h2>
							<p class="nc-d"><?php esc_html_e( 'Set time in milliseconds. Enter 0 to keep a toast open until it is dismissed.', 'echo-ui-toasts' ); ?></p>
							<div>
								<?php foreach ( $types as $type => $label ) : ?>
									<div class="nc-dur" style="--c:var(--nc-<?php echo esc_attr( $type ); ?>)">
										<div class="nc-t"><span class="nc-dot"></span><?php echo esc_html( $label ); ?></div>
										<div>
											<div class="nc-msbox">
												<?php /* translators: %s: toast type label. */ ?>
												<input type="number" min="0" max="60000" step="500" name="<?php echo esc_attr( $this->field_name( 'duration_' . $type ) ); ?>" value="<?php echo esc_attr( $options[ 'duration_' . $type ] ); ?>" data-k="<?php echo esc_attr( 'duration_' . $type ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%s duration', 'echo-ui-toasts' ), $label ) ); ?>">
												<em>ms</em>
											</div>
										</div>
										<div class="nc-hint" data-h="<?php echo esc_attr( 'duration_' . $type ); ?>"></div>
									</div>
								<?php endforeach; ?>
							</div>
						</section>

						<section class="nc-card" id="nc-s-sound">
							<h2><?php esc_html_e( 'Sound and history', 'echo-ui-toasts' ); ?></h2>
							<p class="nc-d"><?php esc_html_e( 'Add subtle audio feedback and let people reopen toasts they missed.', 'echo-ui-toasts' ); ?></p>
							<?php $this->render_switch_row( 'sound_enabled', __( 'Play notification sounds', 'echo-ui-toasts' ), __( 'A short, quiet tone when a toast appears.', 'echo-ui-toasts' ), $options ); ?>
							<div id="nc-volwrap" style="padding:4px 0 14px">
								<label class="nc-lab" for="nc-vol"><?php esc_html_e( 'Volume', 'echo-ui-toasts' ); ?> <span class="nc-hint" id="nc-volv"></span></label>
								<div style="display:flex;gap:12px;align-items:center">
									<input type="range" id="nc-vol" min="0" max="0.2" step="0.01" name="<?php echo esc_attr( $this->field_name( 'sound_volume' ) ); ?>" value="<?php echo esc_attr( $options['sound_volume'] ); ?>" data-k="sound_volume">
									<button class="nc-btn" id="nc-tsnd" type="button"><?php esc_html_e( 'Test', 'echo-ui-toasts' ); ?></button>
								</div>
								<div class="nc-hint"><?php esc_html_e( 'Range 0 to 0.2. Kept low on purpose.', 'echo-ui-toasts' ); ?></div>
								<span class="nc-lab" style="margin-top:14px"><?php esc_html_e( 'Types that play a sound', 'echo-ui-toasts' ); ?></span>
								<?php $this->render_type_chips( 'sound_types', $options ); ?>
							</div>
							<?php $this->render_switch_row( 'history_enabled', __( 'Toast history', 'echo-ui-toasts' ), __( 'Let users reopen recent important toasts.', 'echo-ui-toasts' ), $options ); ?>
							<div id="nc-hwrap">
								<div style="margin:4px 0 16px">
									<span class="nc-lab"><?php esc_html_e( 'History limit', 'echo-ui-toasts' ); ?></span>
									<?php $this->render_stepper( 'history_limit', 1, 100, 5, __( 'History limit', 'echo-ui-toasts' ), $options ); ?>
									<div class="nc-hint" style="margin-top:6px"><?php esc_html_e( 'Maximum stored items per session.', 'echo-ui-toasts' ); ?></div>
								</div>
								<span class="nc-lab"><?php esc_html_e( 'Types saved to history', 'echo-ui-toasts' ); ?></span>
								<?php $this->render_type_chips( 'history_types', $options ); ?>
							</div>
						</section>

						<section class="nc-card" id="nc-s-dialog">
							<h2><?php esc_html_e( 'Confirmation dialogs', 'echo-ui-toasts' ); ?></h2>
							<p class="nc-d"><?php esc_html_e( 'Default wording for dialogs that ask before something happens. Leave a field empty to use the built-in, translated text.', 'echo-ui-toasts' ); ?></p>
							<?php $dialog_defaults = $this->dialogs->defaults(); ?>
							<div class="nc-two">
								<?php
								$this->render_text( 'dialog_title', __( 'Title', 'echo-ui-toasts' ), $options, $dialog_defaults['title'] );
								$this->render_text( 'dialog_action', __( 'Confirm button', 'echo-ui-toasts' ), $options, $dialog_defaults['action'] );
								$this->render_text( 'dialog_cancel', __( 'Cancel button', 'echo-ui-toasts' ), $options, $dialog_defaults['cancel'] );
								?>
							</div>
							<div class="nc-hint" style="margin:14px 0 6px"><?php esc_html_e( 'Add one to any page with a shortcode:', 'echo-ui-toasts' ); ?></div>
							<pre style="margin-top:0">[echo_ui_confirm url="/leave" label="Leave group" title="Leave this group?" action="Leave" tone="danger"]</pre>
							<button class="nc-btn" id="nc-dplay" type="button" style="margin-top:10px"><?php esc_html_e( 'Preview dialog', 'echo-ui-toasts' ); ?></button>
						</section>

						<section class="nc-card" id="nc-s-site">
							<h2><?php esc_html_e( 'Site dialog', 'echo-ui-toasts' ); ?></h2>
							<p class="nc-d"><?php esc_html_e( 'A message that opens by itself and asks visitors to accept: terms, an age check, a notice. It is not a cookie-consent tool: it does not block scripts or keep a record of who agreed.', 'echo-ui-toasts' ); ?></p>
							<?php $this->render_switch_row( 'site_dialog', __( 'Show the site dialog', 'echo-ui-toasts' ), __( 'Needs a title, and the public frontend switched on.', 'echo-ui-toasts' ), $options ); ?>
							<div id="nc-sitewrap">
								<?php $this->render_text( 'site_dialog_title', __( 'Title', 'echo-ui-toasts' ), $options ); ?>
								<div style="margin-top:14px">
									<label class="nc-lab" for="nc-site_dialog_body"><?php esc_html_e( 'Message', 'echo-ui-toasts' ); ?></label>
									<textarea id="nc-site_dialog_body" rows="4" name="<?php echo esc_attr( $this->field_name( 'site_dialog_body' ) ); ?>" data-k="site_dialog_body"><?php echo esc_textarea( $options['site_dialog_body'] ); ?></textarea>
								</div>
								<div class="nc-two" style="margin-top:14px">
									<?php
									$this->render_text( 'site_dialog_accept', __( 'Accept button', 'echo-ui-toasts' ), $options, __( 'Accept', 'echo-ui-toasts' ) );
									$this->render_text( 'site_dialog_decline', __( 'Decline button', 'echo-ui-toasts' ), $options, __( 'Empty hides it', 'echo-ui-toasts' ) );
									$this->render_text( 'site_dialog_link_label', __( 'Link text', 'echo-ui-toasts' ), $options, __( 'Read the terms', 'echo-ui-toasts' ) );
									$this->render_text( 'site_dialog_link_url', __( 'Link address', 'echo-ui-toasts' ), $options, 'https://', 'url' );
									$this->render_text( 'site_dialog_decline_url', __( 'Send people who decline to', 'echo-ui-toasts' ), $options, __( 'Empty just closes the dialog', 'echo-ui-toasts' ), 'url' );
									?>
									<div>
										<label class="nc-lab" for="nc-site_dialog_tone"><?php esc_html_e( 'Tone', 'echo-ui-toasts' ); ?></label>
										<?php $this->render_select( 'site_dialog_tone', Echo_UI_Toastr_Dialogs::tones(), $options ); ?>
									</div>
									<div>
										<label class="nc-lab" for="nc-site_dialog_repeat"><?php esc_html_e( 'How often', 'echo-ui-toasts' ); ?></label>
										<?php $this->render_select( 'site_dialog_repeat', Echo_UI_Toastr_Dialogs::repeats(), $options ); ?>
									</div>
									<div>
										<label class="nc-lab" for="nc-site_dialog_audience"><?php esc_html_e( 'Who sees it', 'echo-ui-toasts' ); ?></label>
										<?php $this->render_select( 'site_dialog_audience', Echo_UI_Toastr_Dialogs::audiences(), $options ); ?>
									</div>
									<div>
										<label class="nc-lab" for="nc-site_dialog_place"><?php esc_html_e( 'Where it shows', 'echo-ui-toasts' ); ?></label>
										<?php $this->render_select( 'site_dialog_place', Echo_UI_Toastr_Dialogs::places(), $options ); ?>
									</div>
									<div id="nc-idswrap">
										<?php $this->render_text( 'site_dialog_ids', __( 'Page or post IDs', 'echo-ui-toasts' ), $options, '12, 48' ); ?>
									</div>
									<?php $this->render_number( 'site_dialog_delay', __( 'Wait before opening', 'echo-ui-toasts' ), 0, 120, 's', $options ); ?>
								</div>
								<div class="nc-hint" style="margin-top:10px"><?php esc_html_e( 'Changing the title, message or link asks everyone again. Closing with Esc counts as declining.', 'echo-ui-toasts' ); ?></div>
								<button class="nc-btn" id="nc-splay" type="button" style="margin-top:10px"><?php esc_html_e( 'Preview site dialog', 'echo-ui-toasts' ); ?></button>
							</div>
						</section>

						<section class="nc-card" id="nc-s-load">
							<h2><?php esc_html_e( 'Loading', 'echo-ui-toasts' ); ?></h2>
							<p class="nc-d"><?php esc_html_e( 'Control what the plugin adds to your pages.', 'echo-ui-toasts' ); ?></p>
							<label class="nc-lab" for="nc-load_mode"><?php esc_html_e( 'Load on the public site', 'echo-ui-toasts' ); ?></label>
							<?php $this->render_select( 'load_mode', $this->load_modes(), $options ); ?>
							<div class="nc-hint" style="margin:6px 0 10px"><?php esc_html_e( '"Only when a page needs it" covers toasts from PHP, shortcodes, the site dialog and WooCommerce pages. Choose "On every page" if your own JavaScript shows toasts.', 'echo-ui-toasts' ); ?></div>
							<?php $this->render_switch_row( 'listen_responses', __( 'Show toasts from AJAX and REST', 'echo-ui-toasts' ), __( 'Watch this site\'s own JSON responses for a toast object. Other domains are ignored.', 'echo-ui-toasts' ), $options ); ?>
						</section>

						<section class="nc-card" id="nc-s-dev">
							<h2><?php esc_html_e( 'Developer reference', 'echo-ui-toasts' ); ?></h2>
							<p class="nc-d"><?php esc_html_e( 'AJAX and REST responses can include a toast object. Use the frontend context for visitor-facing messages.', 'echo-ui-toasts' ); ?></p>
							<div class="nc-chips" id="nc-ctx">
								<button type="button" class="nc-chip" data-cx="frontend" style="--c:var(--nc-brand)" aria-pressed="true"><i></i><?php esc_html_e( 'Frontend', 'echo-ui-toasts' ); ?></button>
								<button type="button" class="nc-chip" data-cx="admin" style="--c:var(--nc-brand)" aria-pressed="false"><i></i><?php esc_html_e( 'Admin', 'echo-ui-toasts' ); ?></button>
							</div>
							<pre id="nc-code"></pre>
							<button class="nc-btn" id="nc-copy" type="button" style="margin-top:10px"><?php esc_html_e( 'Copy snippet', 'echo-ui-toasts' ); ?></button>
						</section>
					</main>

					<aside class="nc-stagecol">
						<div class="nc-stagehead">
							<b><?php esc_html_e( 'Live preview', 'echo-ui-toasts' ); ?></b>
							<div style="display:flex;gap:6px">
								<button class="nc-btn" id="nc-stack" type="button"><?php esc_html_e( 'Test stack', 'echo-ui-toasts' ); ?></button>
								<button class="nc-btn nc-pri" id="nc-play" type="button" style="padding:7px 14px"><?php esc_html_e( 'Play toast', 'echo-ui-toasts' ); ?></button>
							</div>
						</div>
						<div class="nc-frame">
							<div class="nc-bar"><i></i><i></i><i></i></div>
							<div class="nc-vp" id="nc-vp">
								<div class="nc-skel" style="width:46%;height:16px"></div>
								<div class="nc-skel" style="width:90%"></div>
								<div class="nc-skel" style="width:78%"></div>
								<div class="nc-skel" style="width:84%"></div>
								<div class="nc-skel" style="width:60%"></div>
								<div class="echo-root" id="nc-tc" data-echo-position="<?php echo esc_attr( $options['position'] ); ?>"><div class="echo-stack" id="nc-stacker" aria-live="polite"></div></div>
							</div>
							<div class="nc-queue"><span id="nc-qinfo"></span><span><?php esc_html_e( 'Preview uses your real timings', 'echo-ui-toasts' ); ?></span></div>
						</div>
						<div class="nc-tabs" id="nc-ptypes" role="group" aria-label="<?php esc_attr_e( 'Preview type', 'echo-ui-toasts' ); ?>">
							<?php foreach ( $types as $type => $label ) : ?>
								<button type="button" class="nc-chip" data-pt="<?php echo esc_attr( $type ); ?>" style="--c:var(--nc-<?php echo esc_attr( $type ); ?>)" aria-pressed="<?php echo 'success' === $type ? 'true' : 'false'; ?>"><i></i><?php echo esc_html( $label ); ?></button>
							<?php endforeach; ?>
						</div>
					</aside>
				</div>

				<div class="nc-savebar" id="nc-savebar">
					<div>
						<span class="nc-status" role="status"><i></i><span id="nc-stxt"><?php esc_html_e( 'All changes saved', 'echo-ui-toasts' ); ?></span></span>
						<span style="display:flex;gap:8px">
							<button class="nc-btn" id="nc-reset" type="button"><?php esc_html_e( 'Reset to defaults', 'echo-ui-toasts' ); ?></button>
							<button class="nc-btn nc-pri" id="nc-save" type="submit"><?php esc_html_e( 'Save Echo UI settings', 'echo-ui-toasts' ); ?></button>
						</span>
					</div>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the settings page theme switcher.
	 *
	 * @param array<string,mixed> $options Current options.
	 */
	private function render_theme_switch( $options ) {
		$themes = array(
			'auto'  => __( 'Auto', 'echo-ui-toasts' ),
			'dark'  => __( 'Dark', 'echo-ui-toasts' ),
			'light' => __( 'Light', 'echo-ui-toasts' ),
		);
		?>
		<div class="nc-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'Settings page theme', 'echo-ui-toasts' ); ?>">
			<?php foreach ( $themes as $value => $label ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( $this->field_name( 'settings_theme' ) ); ?>" value="<?php echo esc_attr( $value ); ?>" data-k="settings_theme" <?php checked( $value, $options['settings_theme'] ); ?>>
					<span><?php echo esc_html( $label ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render a labelled on/off switch row.
	 *
	 * @param string              $key     Option key.
	 * @param string              $title   Row title.
	 * @param string              $copy    Row description.
	 * @param array<string,mixed> $options Current options.
	 */
	private function render_switch_row( $key, $title, $copy, $options ) {
		?>
		<div class="nc-row">
			<div>
				<div class="nc-t"><?php echo esc_html( $title ); ?></div>
				<div class="nc-s"><?php echo esc_html( $copy ); ?></div>
			</div>
			<label class="nc-sw">
				<input type="checkbox" name="<?php echo esc_attr( $this->field_name( $key ) ); ?>" value="1" data-k="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $title ); ?>" <?php checked( 1, (int) $options[ $key ] ); ?>>
				<span></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Render toggle chips for a list-of-types option, mirrored into hidden inputs for options.php.
	 *
	 * @param string              $key     Option key (history_types or sound_types).
	 * @param array<string,mixed> $options Current options.
	 */
	private function render_type_chips( $key, $options ) {
		$selected = (array) $options[ $key ];
		?>
		<div class="nc-chips">
			<?php foreach ( $this->toast_types() as $type => $label ) : ?>
				<button type="button" class="nc-chip" data-list="<?php echo esc_attr( $key ); ?>" data-type="<?php echo esc_attr( $type ); ?>" style="--c:var(--nc-<?php echo esc_attr( $type ); ?>)" aria-pressed="<?php echo in_array( $type, $selected, true ) ? 'true' : 'false'; ?>"><i></i><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
		</div>
		<span data-list-inputs="<?php echo esc_attr( $key ); ?>">
			<?php foreach ( $selected as $type ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $this->field_name( $key ) ); ?>[]" value="<?php echo esc_attr( $type ); ?>">
			<?php endforeach; ?>
		</span>
		<?php
	}

	/**
	 * Render a native select bound to an option.
	 *
	 * @param string               $key     Option key.
	 * @param array<string,string> $choices Value => label.
	 * @param array<string,mixed>  $options Current options.
	 */
	private function render_select( $key, $choices, $options ) {
		?>
		<select id="<?php echo esc_attr( 'nc-' . $key ); ?>" class="echo-ui-admin__select" name="<?php echo esc_attr( $this->field_name( $key ) ); ?>" data-k="<?php echo esc_attr( $key ); ?>">
			<?php foreach ( $choices as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $options[ $key ] ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Settings page sections, in order.
	 *
	 * @return array<string,string>
	 */
	private function settings_sections() {
		return array(
			'where'  => __( 'Where', 'echo-ui-toasts' ),
			'motion' => __( 'Position', 'echo-ui-toasts' ),
			'look'   => __( 'Appearance', 'echo-ui-toasts' ),
			'timing' => __( 'Timing', 'echo-ui-toasts' ),
			'sound'  => __( 'Sound and history', 'echo-ui-toasts' ),
			'dialog' => __( 'Dialogs', 'echo-ui-toasts' ),
			'site'   => __( 'Site dialog', 'echo-ui-toasts' ),
			'load'   => __( 'Loading', 'echo-ui-toasts' ),
			'dev'    => __( 'Developers', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Render a labelled text field bound to an option.
	 *
	 * @param string              $key         Option key.
	 * @param string              $label       Label.
	 * @param array<string,mixed> $options     Current options.
	 * @param string              $placeholder Placeholder.
	 * @param string              $type        Input type.
	 */
	private function render_text( $key, $label, $options, $placeholder = '', $type = 'text' ) {
		?>
		<div>
			<label class="nc-lab" for="<?php echo esc_attr( 'nc-' . $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( 'nc-' . $key ); ?>" name="<?php echo esc_attr( $this->field_name( $key ) ); ?>" value="<?php echo esc_attr( $options[ $key ] ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" data-k="<?php echo esc_attr( $key ); ?>">
		</div>
		<?php
	}

	/**
	 * Render a labelled number field with a unit.
	 *
	 * @param string              $key     Option key.
	 * @param string              $label   Label.
	 * @param int                 $min     Minimum value.
	 * @param int                 $max     Maximum value.
	 * @param string              $unit    Unit shown in the field.
	 * @param array<string,mixed> $options Current options.
	 */
	private function render_number( $key, $label, $min, $max, $unit, $options ) {
		?>
		<div>
			<label class="nc-lab" for="<?php echo esc_attr( 'nc-' . $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="nc-msbox">
				<input type="number" id="<?php echo esc_attr( 'nc-' . $key ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" name="<?php echo esc_attr( $this->field_name( $key ) ); ?>" value="<?php echo esc_attr( $options[ $key ] ); ?>" data-k="<?php echo esc_attr( $key ); ?>">
				<em><?php echo esc_html( $unit ); ?></em>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a number stepper bound to an option.
	 *
	 * @param string              $key     Option key.
	 * @param int                 $min     Minimum value.
	 * @param int                 $max     Maximum value.
	 * @param int                 $step    Button step.
	 * @param string              $label   Accessible label.
	 * @param array<string,mixed> $options Current options.
	 */
	private function render_stepper( $key, $min, $max, $step, $label, $options ) {
		?>
		<div class="nc-stepper">
			<button type="button" data-step="<?php echo esc_attr( -$step ); ?>" data-for="<?php echo esc_attr( $key ); ?>" aria-label="<?php esc_attr_e( 'Decrease', 'echo-ui-toasts' ); ?>">−</button>
			<input type="number" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" name="<?php echo esc_attr( $this->field_name( $key ) ); ?>" value="<?php echo esc_attr( $options[ $key ] ); ?>" data-k="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
			<button type="button" data-step="<?php echo esc_attr( $step ); ?>" data-for="<?php echo esc_attr( $key ); ?>" aria-label="<?php esc_attr_e( 'Increase', 'echo-ui-toasts' ); ?>">+</button>
		</div>
		<?php
	}

	/**
	 * Form field name for an option key.
	 *
	 * @param string $key Option key.
	 * @return string
	 */
	private function field_name( $key ) {
		return self::OPTION_NAME . '[' . $key . ']';
	}

	/**
	 * Whether the settings form was just saved.
	 *
	 * @return bool
	 */
	private function settings_just_saved() {
		return isset( $_GET['settings-updated'] ) && 'true' === sanitize_key( wp_unslash( $_GET['settings-updated'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Data for the settings page script.
	 *
	 * @return array<string,mixed>
	 */
	private function admin_script_data() {
		return array(
			'saved'     => $this->admin_state( $this->get_options() ),
			'defaults'  => $this->admin_state( $this->default_options() ),
			'justSaved' => $this->settings_just_saved(),
			'types'     => array_keys( $this->toast_types() ),
			'speeds'    => $this->motion_speeds(),
			// Echo UI keeps its icons private, so the preview needs a copy.
			'icons'     => array(
				'success' => '<svg class="echo-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path class="echo-icon__draw" d="M5 12.5 9.5 17 19 7.5" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
				'error'   => '<svg class="echo-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path class="echo-icon__draw" d="M7 7l10 10M17 7 7 17" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
				'warning' => '<svg class="echo-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path class="echo-icon__draw" d="M12 9v4.5M12 17h.01M4.7 19h14.6c1.2 0 1.9-1.3 1.3-2.4L13.3 4.8c-.6-1-2-1-2.6 0L3.4 16.6c-.6 1.1.1 2.4 1.3 2.4Z" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
				'info'    => '<svg class="echo-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path class="echo-icon__draw" d="M12 11.5V17M12 8h.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
				'loading' => '<svg class="echo-icon echo-icon--spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="8" stroke="currentColor" stroke-width="1.5" opacity=".22"/><path d="M20 12a8 8 0 0 0-8-8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>',
			),
			'i18n'      => array(
				'admin'      => __( 'Admin', 'echo-ui-toasts' ),
				'frontend'   => __( 'Frontend', 'echo-ui-toasts' ),
				'on'         => __( 'On', 'echo-ui-toasts' ),
				'off'        => __( 'Off', 'echo-ui-toasts' ),
				'stack'      => __( 'Stack', 'echo-ui-toasts' ),
				'positions'  => $this->positions(),
				'staysOpen'  => __( 'Stays until dismissed', 'echo-ui-toasts' ),
				/* translators: %s: duration in seconds, e.g. "4" or "1.5". */
				'seconds'    => __( '%s s', 'echo-ui-toasts' ),
				/* translators: %d: number of toasts on screen in the preview. */
				'visible'    => __( '%d visible', 'echo-ui-toasts' ),
				/* translators: 1: number of toasts on screen, 2: number of toasts waiting in the queue. */
				'queued'     => __( '%1$d visible · %2$d queued', 'echo-ui-toasts' ),
				'unsaved'    => __( 'You have unsaved changes', 'echo-ui-toasts' ),
				'allSaved'   => __( 'All changes saved', 'echo-ui-toasts' ),
				'copy'       => __( 'Copy snippet', 'echo-ui-toasts' ),
				'copied'     => __( 'Copied', 'echo-ui-toasts' ),
				'copyFailed' => __( 'Copy failed', 'echo-ui-toasts' ),
				'dismiss'    => __( 'Dismiss', 'echo-ui-toasts' ),
				'accept'     => __( 'Accept', 'echo-ui-toasts' ),
				'dialogBody' => __( 'This is how your confirmation dialogs look.', 'echo-ui-toasts' ),
				'untitled'   => __( 'Your title goes here', 'echo-ui-toasts' ),
				'siteName'   => html_entity_decode( get_bloginfo( 'name', 'display' ), ENT_QUOTES, 'UTF-8' ),
				'savedToast' => array( __( 'Settings saved', 'echo-ui-toasts' ), __( 'Echo UI defaults are now live.', 'echo-ui-toasts' ) ),
				'messages'   => array(
					'success' => array( __( 'Saved', 'echo-ui-toasts' ), __( 'Your changes are live.', 'echo-ui-toasts' ) ),
					'error'   => array( __( 'Could not save', 'echo-ui-toasts' ), __( 'Check the form and try again.', 'echo-ui-toasts' ) ),
					'warning' => array( __( 'Low stock', 'echo-ui-toasts' ), __( 'Only 3 items left.', 'echo-ui-toasts' ) ),
					'info'    => array( __( 'Order status updated', 'echo-ui-toasts' ), __( 'A concise message appears here.', 'echo-ui-toasts' ) ),
					'loading' => array( __( 'Uploading files', 'echo-ui-toasts' ), __( 'This stays until it finishes.', 'echo-ui-toasts' ) ),
				),
			),
		);
	}

	/**
	 * Typed option values for the settings page script.
	 *
	 * @param array<string,mixed> $options Option values.
	 * @return array<string,mixed>
	 */
	private function admin_state( $options ) {
		$state = array();

		foreach ( $this->default_options() as $key => $default ) {
			$value = $options[ $key ] ?? $default;

			if ( in_array( $key, self::SWITCHES, true ) ) {
				$state[ $key ] = ! empty( $value );
			} elseif ( 'sound_volume' === $key ) {
				$state[ $key ] = round( (float) $value, 2 );
			} elseif ( is_int( $default ) ) {
				$state[ $key ] = (int) $value;
			} else {
				$state[ $key ] = $value;
			}
		}

		$state['history_types'] = $this->sanitize_types( $state['history_types'] );
		$state['sound_types']   = $this->sanitize_types( $state['sound_types'] );

		return $state;
	}

	/**
	 * Toast types and labels.
	 *
	 * @return array<string,string>
	 */
	private function toast_types() {
		return array(
			'success' => __( 'Success', 'echo-ui-toasts' ),
			'error'   => __( 'Error', 'echo-ui-toasts' ),
			'warning' => __( 'Warning', 'echo-ui-toasts' ),
			'info'    => __( 'Info', 'echo-ui-toasts' ),
			'loading' => __( 'Loading', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Screen positions in grid order.
	 *
	 * @return array<string,string>
	 */
	private function positions() {
		return array(
			'top-left'      => __( 'Top left', 'echo-ui-toasts' ),
			'top-center'    => __( 'Top center', 'echo-ui-toasts' ),
			'top-right'     => __( 'Top right', 'echo-ui-toasts' ),
			'bottom-left'   => __( 'Bottom left', 'echo-ui-toasts' ),
			'bottom-center' => __( 'Bottom center', 'echo-ui-toasts' ),
			'bottom-right'  => __( 'Bottom right', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Toast and dialog color themes.
	 *
	 * @return array<string,string>
	 */
	private function toast_themes() {
		return array(
			'site'   => __( 'Match the site', 'echo-ui-toasts' ),
			'light'  => __( 'Light', 'echo-ui-toasts' ),
			'dark'   => __( 'Dark', 'echo-ui-toasts' ),
			'system' => __( "Follow the visitor's device", 'echo-ui-toasts' ),
		);
	}

	/**
	 * Toast surface styles.
	 *
	 * @return array<string,string>
	 */
	private function toast_styles() {
		return array(
			'glass'  => __( 'Glass', 'echo-ui-toasts' ),
			'solid'  => __( 'Solid', 'echo-ui-toasts' ),
			'tinted' => __( 'Tinted', 'echo-ui-toasts' ),
		);
	}

	/**
	 * When the public site loads Echo UI.
	 *
	 * @return array<string,string>
	 */
	private function load_modes() {
		return array(
			'always' => __( 'On every page', 'echo-ui-toasts' ),
			'needed' => __( 'Only when a page needs it', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Enter animations supported by Echo UI.
	 *
	 * @return array<string,string>
	 */
	private function enter_animations() {
		return array(
			'slide' => __( 'Slide', 'echo-ui-toasts' ),
			'fade'  => __( 'Fade', 'echo-ui-toasts' ),
			'pop'   => __( 'Pop', 'echo-ui-toasts' ),
			'drop'  => __( 'Drop', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Animation speed presets, in milliseconds (Echo UI enterMs / exitMs).
	 *
	 * @return array<string,array{label:string,enter:int,exit:int}>
	 */
	private function motion_speeds() {
		return array(
			'fast'    => array(
				'label' => __( 'Fast', 'echo-ui-toasts' ),
				'enter' => 160,
				'exit'  => 120,
			),
			'normal'  => array(
				'label' => __( 'Normal', 'echo-ui-toasts' ),
				'enter' => 240,
				'exit'  => 180,
			),
			'relaxed' => array(
				'label' => __( 'Relaxed', 'echo-ui-toasts' ),
				'enter' => 380,
				'exit'  => 280,
			),
		);
	}

	/**
	 * Exit animations supported by Echo UI.
	 *
	 * @return array<string,string>
	 */
	private function exit_animations() {
		return array(
			'fade'  => __( 'Fade', 'echo-ui-toasts' ),
			'slide' => __( 'Slide', 'echo-ui-toasts' ),
			'pop'   => __( 'Pop', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Start capturing admin notices so they can also be shown as toasts.
	 */
	public function start_admin_notice_capture() {
		if ( ! $this->can_show_admin_toasts() || ! $this->admin_notice_toasts_enabled() ) {
			return;
		}

		if ( null !== $this->notice_buffer_level ) {
			return;
		}

		$this->notice_buffer_level = ob_get_level();
		ob_start();
	}

	/**
	 * Finish capturing admin notices, preserve the original HTML, and queue toasts.
	 */
	public function finish_admin_notice_capture() {
		if ( null === $this->notice_buffer_level ) {
			return;
		}

		$level                     = $this->notice_buffer_level;
		$this->notice_buffer_level = null;

		// A notice callback may have left its own buffer open, or closed ours.
		while ( ob_get_level() > $level + 1 ) {
			ob_end_flush();
		}

		if ( ob_get_level() <= $level ) {
			return;
		}

		$html = ob_get_clean();

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$this->queue_admin_notices_from_html( $html );
	}

	/**
	 * Convert pending WooCommerce notices into toasts and remove them from the page.
	 *
	 * Runs on template_redirect (after WooCommerce's form handlers queue notices, before
	 * templates print them) and again on wp_footer for notices added while rendering.
	 * WooCommerce clears notices once it prints them, so collecting them any later misses them.
	 */
	public function queue_woocommerce_notices() {
		if ( is_admin() || wp_doing_ajax() || ! $this->woocommerce_toasts_enabled() || ! function_exists( 'wc_get_notices' ) ) {
			return;
		}

		$notices = wc_get_notices();
		if ( empty( $notices ) || ! is_array( $notices ) ) {
			return;
		}

		foreach ( $notices as $type => $items ) {
			foreach ( (array) $items as $item ) {
				$html  = (string) ( is_array( $item ) && isset( $item['notice'] ) ? $item['notice'] : $item );
				$toast = $this->parse_notice_html( $html );

				if ( '' === $toast['title'] ) {
					continue;
				}

				$options = array(
					'context' => 'frontend',
					'silent'  => true,
				);

				if ( $toast['action'] ) {
					$options['action'] = $toast['action'];
				}

				$this->add_toast( $this->map_woocommerce_type( $type ), $toast['title'], $options );
			}
		}

		wc_clear_notices();
	}

	/**
	 * Split a notice (WooCommerce or WP admin) into plain text and an optional link action.
	 *
	 * "<a href=".../cart/" class="button wc-forward">View cart</a> Hoodie has been added to your cart."
	 * becomes title "Hoodie has been added to your cart." with a "View cart" action.
	 *
	 * @param string $html Notice HTML.
	 * @return array{title:string,action:array<string,string>|null}
	 */
	private function parse_notice_html( $html ) {
		$action = null;

		if ( preg_match( '/<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', $html, $link ) ) {
			$url   = $this->absolute_url( html_entity_decode( $link[2], ENT_QUOTES, get_bloginfo( 'charset' ) ) );
			$label = trim( wp_strip_all_tags( $link[3] ) );

			if ( $url && '' !== $label ) {
				$action = array(
					'label' => $label,
					'url'   => $url,
				);
				$html   = str_replace( $link[0], ' ', $html );
			}
		}

		// Keep a space where block elements meet, so "<p>One</p><p>Two</p>" reads "One Two".
		$html  = preg_replace( '#</(p|div|li|h[1-6]|ul|ol|blockquote)>|<br\s*/?>#i', '$0 ', $html );
		$title = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, get_bloginfo( 'charset' ) );

		return array(
			'title'  => trim( preg_replace( '/\s+/', ' ', $title ) ),
			'action' => $action,
		);
	}

	/**
	 * Resolve a notice link to an absolute http(s) URL, or '' if it cannot be used.
	 *
	 * Admin notices often link relatively ("post.php?post=12&action=edit").
	 *
	 * @param string $url Raw href.
	 * @return string
	 */
	private function absolute_url( $url ) {
		$url = trim( $url );

		if ( '' === $url || '#' === $url[0] ) {
			return '';
		}

		if ( ! wp_parse_url( $url, PHP_URL_SCHEME ) && 0 !== strpos( $url, '//' ) ) {
			if ( '/' === $url[0] ) {
				$home = wp_parse_url( home_url() );
				$url  = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $url;
			} else {
				$url = is_admin() ? admin_url( $url ) : home_url( '/' . $url );
			}
		}

		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Default Echo UI config, filterable by themes/plugins.
	 *
	 * @return array<string,mixed>
	 */
	private function get_echo_config() {
		$options = $this->get_options();

		$config = array(
			'position' => $options['position'],
			'max'      => (int) $options['max'],
			'enter'    => $options['enter'],
			'exit'     => $options['exit'],
			'enterMs'  => $this->motion_speeds()[ $options['motion_speed'] ]['enter'] ?? 240,
			'exitMs'   => $this->motion_speeds()[ $options['motion_speed'] ]['exit'] ?? 180,
			'duration' => array(
				'success' => (int) $options['duration_success'],
				'info'    => (int) $options['duration_info'],
				'warning' => (int) $options['duration_warning'],
				'error'   => (int) $options['duration_error'],
				'loading' => (int) $options['duration_loading'],
			),
			'history'  => array(
				'enabled' => (bool) $options['history_enabled'],
				'limit'   => (int) $options['history_limit'],
				'types'   => $options['history_types'],
			),
			'sound'    => array(
				'enabled' => (bool) $options['sound_enabled'],
				'volume'  => (float) $options['sound_volume'],
				'types'   => array_values( (array) $options['sound_types'] ),
			),
		);

		/**
		 * Filters Echo UI frontend configuration.
		 *
		 * @param array<string,mixed> $config Echo UI config.
		 */
		return apply_filters( 'echo_ui_toastr_config', $config );
	}

	/**
	 * Get plugin options with defaults.
	 *
	 * @return array<string,int>
	 */
	public function get_options() {
		$options = get_option( self::OPTION_NAME, array() );
		$options = is_array( $options ) ? $options : array();

		return wp_parse_args(
			$options,
			$this->default_options()
		);
	}

	/**
	 * Whether admin notifications are enabled.
	 *
	 * @return bool
	 */
	private function admin_enabled() {
		$options = $this->get_options();
		return ! empty( $options['enable_admin'] );
	}

	/**
	 * Whether public frontend notifications are enabled.
	 *
	 * @return bool
	 */
	public function frontend_enabled() {
		$options = $this->get_options();
		return ! empty( $options['enable_frontend'] );
	}

	/**
	 * Whether WP admin notices should be repeated as toasts.
	 *
	 * @return bool
	 */
	private function admin_notice_toasts_enabled() {
		$options = $this->get_options();

		/**
		 * Filters whether admin notices are repeated as toasts.
		 *
		 * @param bool $enabled Whether the conversion runs on this request.
		 */
		return (bool) apply_filters( 'echo_ui_toasts_admin_notices', $this->admin_enabled() && ! empty( $options['admin_notices'] ) );
	}

	/**
	 * Whether WooCommerce notices should be shown as toasts.
	 *
	 * @return bool
	 */
	private function woocommerce_toasts_enabled() {
		$options = $this->get_options();

		/**
		 * Filters whether WooCommerce notices are converted into toasts.
		 *
		 * @param bool $enabled Whether the conversion runs on this request.
		 */
		return (bool) apply_filters( 'echo_ui_toasts_woocommerce_notices', $this->frontend_enabled() && ! empty( $options['woo_notices'] ) );
	}

	/**
	 * Whether the current admin page is an Echo UI settings page.
	 *
	 * @return bool
	 */
	private function is_settings_screen() {
		if ( ! is_admin() ) {
			return false;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return in_array( $page, array( self::SETTINGS_SLUG ), true );
	}

	/**
	 * Whether current user may receive admin toasts.
	 *
	 * @return bool
	 */
	private function can_show_admin_toasts() {
		return is_admin() && is_user_logged_in() && ( current_user_can( 'edit_posts' ) || current_user_can( 'manage_options' ) );
	}

	/**
	 * Normalize context into admin or frontend.
	 *
	 * @param string $context Requested context.
	 * @return string
	 */
	private function resolve_context( $context ) {
		$context = sanitize_key( (string) $context );

		if ( 'admin' === $context || 'frontend' === $context ) {
			return $context;
		}

		return is_admin() ? 'admin' : 'frontend';
	}

	/**
	 * Whether the current request may display a context.
	 *
	 * @param string $context Resolved context.
	 * @return bool
	 */
	private function can_show_context( $context ) {
		if ( 'admin' === $context ) {
			return $this->admin_enabled() && $this->can_show_admin_toasts();
		}

		if ( 'frontend' === $context ) {
			return ! is_admin() && $this->frontend_enabled();
		}

		return false;
	}

	/**
	 * Parse captured admin notices into toasts.
	 *
	 * The original notice HTML is always printed; this only adds toasts.
	 *
	 * @param string $html Captured admin notice HTML.
	 */
	private function queue_admin_notices_from_html( $html ) {
		if ( ! $this->admin_notice_toasts_enabled() ) {
			return;
		}

		foreach ( $this->extract_admin_notices( $html ) as $notice ) {
			$options = array(
				'context' => 'admin',
				'silent'  => true,
			);

			if ( $notice['action'] ) {
				$options['action'] = $notice['action'];
			}

			$this->add_toast( $notice['type'], $notice['title'], $options );
		}
	}

	/**
	 * Find toast-worthy admin notices in captured HTML.
	 *
	 * Only outermost elements carrying a real notice class (notice, updated, error) count,
	 * so nested markup inside a notice stays part of it. Hidden notices and promotional
	 * banners (forms, images, buttons) are skipped and remain inline only.
	 *
	 * @param string $html Captured admin notice HTML.
	 * @return array<int,array{type:string,title:string,action:array<string,string>|null}>
	 */
	private function extract_admin_notices( $html ) {
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return array();
		}

		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath   = new DOMXPath( $doc );
		$notices = array();

		foreach ( $xpath->query( '//div[@class]' ) as $node ) {
			$classes = $this->class_list( $node );

			if ( ! $this->is_notice( $classes ) || $this->has_notice_ancestor( $node ) ) {
				continue;
			}

			$inner = '';
			foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM API.
				$inner .= $doc->saveHTML( $child );
			}

			$type    = $this->map_admin_notice_type( $classes );
			$parsed  = $this->parse_notice_html( $inner );
			$capture = '' !== $parsed['title'] && ! in_array( 'hidden', $classes, true ) && ! $this->is_promotional_notice( $xpath, $node, $parsed['title'] );

			/**
			 * Filters whether an admin notice is repeated as a toast.
			 *
			 * @param bool   $capture Whether to show the notice as a toast.
			 * @param string $inner   Notice inner HTML.
			 * @param string $type    Toast type the notice maps to.
			 */
			if ( ! apply_filters( 'echo_ui_toasts_capture_admin_notice', $capture, $inner, $type ) ) {
				continue;
			}

			$notices[] = array(
				'type'   => $type,
				'title'  => $parsed['title'],
				'action' => $parsed['action'],
			);
		}

		return $notices;
	}

	/**
	 * Class tokens of a DOM element.
	 *
	 * @param DOMElement $node Element.
	 * @return string[]
	 */
	private function class_list( $node ) {
		return preg_split( '/\s+/', trim( (string) $node->getAttribute( 'class' ) ), -1, PREG_SPLIT_NO_EMPTY );
	}

	/**
	 * Whether class tokens mark a WordPress admin notice.
	 *
	 * @param string[] $classes Class tokens.
	 * @return bool
	 */
	private function is_notice( $classes ) {
		return (bool) array_intersect( array( 'notice', 'updated', 'error' ), $classes );
	}

	/**
	 * Whether an element sits inside another admin notice.
	 *
	 * @param DOMNode $node Element.
	 * @return bool
	 */
	private function has_notice_ancestor( $node ) {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM API.
		for ( $parent = $node->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode ) {
			if ( $this->is_notice( $this->class_list( $parent ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a notice looks like a banner or call to action rather than a status message.
	 *
	 * @param DOMXPath   $xpath XPath for the document.
	 * @param DOMElement $node  Notice element.
	 * @param string     $text  Notice plain text.
	 * @return bool
	 */
	private function is_promotional_notice( $xpath, $node, $text ) {
		$has_class = function ( $class_name ) {
			return "contains(concat(' ', normalize-space(@class), ' '), ' {$class_name} ')";
		};
		$query     = './/form | .//input | .//select | .//textarea | .//iframe | .//img | .//svg | .//video'
			. ' | .//button[not(' . $has_class( 'notice-dismiss' ) . ')]'
			. ' | .//a[' . $has_class( 'button' ) . ']';

		return $xpath->query( $query, $node )->length > 0 || mb_strlen( $text ) > 280;
	}

	/**
	 * Map admin notice classes to toast types.
	 *
	 * @param string[] $classes Notice class tokens.
	 * @return string
	 */
	private function map_admin_notice_type( $classes ) {
		if ( array_intersect( array( 'notice-error', 'error' ), $classes ) ) {
			return 'error';
		}

		if ( in_array( 'notice-warning', $classes, true ) ) {
			return 'warning';
		}

		if ( array_intersect( array( 'notice-success', 'updated' ), $classes ) ) {
			return 'success';
		}

		return 'info';
	}

	/**
	 * Map WooCommerce notice types to toast types.
	 *
	 * @param string $type WooCommerce notice type.
	 * @return string
	 */
	private function map_woocommerce_type( $type ) {
		if ( 'error' === $type ) {
			return 'error';
		}

		if ( 'success' === $type ) {
			return 'success';
		}

		return 'info';
	}

	/**
	 * Normalize a toast into frontend-safe data.
	 *
	 * @param string $type    Toast type.
	 * @param string $title   Toast title.
	 * @param array  $options Echo UI options.
	 * @return array<string,mixed>
	 */
	private function normalize_toast( $type, $title, $options ) {
		$options = is_array( $options ) ? $options : array();
		$type    = sanitize_key( $type );

		if ( ! in_array( $type, array( 'success', 'error', 'warning', 'info', 'loading' ), true ) ) {
			$type = 'info';
		}

		$toast = array(
			'id'    => 'echo-wp-' . wp_generate_uuid4(),
			'type'  => $type,
			'title' => wp_strip_all_tags( (string) $title ),
		);

		if ( ! empty( $options['description'] ) ) {
			$toast['description'] = wp_strip_all_tags( (string) $options['description'] );
		}

		if ( isset( $options['duration'] ) && '' !== $options['duration'] ) {
			$toast['duration'] = max( 0, absint( $options['duration'] ) );
		}

		foreach ( array( 'position', 'enter', 'exit', 'accent', 'icon' ) as $key ) {
			if ( ! empty( $options[ $key ] ) ) {
				$toast[ $key ] = sanitize_text_field( (string) $options[ $key ] );
			}
		}

		if ( isset( $options['silent'] ) ) {
			$toast['silent'] = (bool) $options['silent'];
		}

		if ( ! empty( $options['action']['label'] ) && ! empty( $options['action']['url'] ) ) {
			$url = esc_url_raw( (string) $options['action']['url'], array( 'http', 'https' ) );

			if ( $url ) {
				$toast['action'] = array(
					'label' => sanitize_text_field( (string) $options['action']['label'] ),
					'url'   => $url,
				);
			}
		}

		$toast['context'] = $this->resolve_context( isset( $options['context'] ) ? $options['context'] : 'auto' );

		return $toast;
	}
}
