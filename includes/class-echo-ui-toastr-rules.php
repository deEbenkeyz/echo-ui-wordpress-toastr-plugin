<?php
/**
 * No-code rules: when something happens, show a toast or a dialog.
 *
 * @package Echo_UI_Toasts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores rules, matches them to the current request, and renders the Rules screen.
 *
 * PHP decides which rules belong on a page. The bridge script waits for the trigger.
 */
class Echo_UI_Toastr_Rules {
	const OPTION_NAME  = 'echo_ui_toasts_rules';
	const OPTION_GROUP = 'echo_ui_toasts_rules';
	const PAGE_SLUG    = 'echo-ui-toasts-rules';
	const SCRIPT_ADMIN = 'echo-ui-toasts-rules-admin';
	const LOGIN_META   = '_echo_ui_toasts_login';
	const LOGIN_TTL    = 300;
	const MAX_RULES    = 40;
	const PHP_TRIGGERS = array( 'login', 'order', 'stock' );
	const WOO_TRIGGERS = array( 'cart', 'order', 'stock' );
	const TEXT_FIELDS  = array( 'title', 'button', 'cancel', 'target' );

	/**
	 * Main plugin.
	 *
	 * @var Echo_UI_Toastr_Plugin
	 */
	private $plugin;

	/**
	 * Rules for this request, once worked out.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private $current = null;

	/**
	 * Wire WordPress hooks.
	 *
	 * @param Echo_UI_Toastr_Plugin $plugin Main plugin.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;

		add_action( 'admin_menu', array( $this, 'add_page' ), 11 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'wp_login', array( $this, 'remember_login' ), 10, 2 );
	}

	/**
	 * Triggers, in menu order.
	 *
	 * `value` is the number a trigger needs, `target` its text field, and `place` whether
	 * the owner chooses the pages (some triggers only ever happen in one spot).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function triggers() {
		return array(
			'page'   => array(
				'label' => __( 'A page is opened', 'echo-ui-toasts' ),
				'value' => array( __( 'Wait this many seconds', 'echo-ui-toasts' ), 0, 600, 3 ),
				'place' => true,
			),
			'scroll' => array(
				'label' => __( 'Someone scrolls down the page', 'echo-ui-toasts' ),
				'value' => array( __( 'How far, in percent', 'echo-ui-toasts' ), 1, 100, 50 ),
				'place' => true,
			),
			'exit'   => array(
				'label' => __( 'Someone is about to leave', 'echo-ui-toasts' ),
				'help'  => __( 'Fires when the mouse leaves through the top of the window. Phones and tablets have no mouse, so it does not run there.', 'echo-ui-toasts' ),
				'place' => true,
			),
			'idle'   => array(
				'label' => __( 'Someone stops using the page', 'echo-ui-toasts' ),
				'value' => array( __( 'Seconds without activity', 'echo-ui-toasts' ), 5, 3600, 60 ),
				'place' => true,
			),
			'click'  => array(
				'label'  => __( 'Something is clicked', 'echo-ui-toasts' ),
				'target' => __( 'CSS selector', 'echo-ui-toasts' ),
				'help'   => __( 'For example .download-button or #signup. If the click opens another page, that page replaces the message.', 'echo-ui-toasts' ),
				'place'  => true,
			),
			'form'   => array(
				'label' => __( 'A form is sent', 'echo-ui-toasts' ),
				'help'  => __( 'Works with Contact Form 7, WPForms, Gravity Forms, Fluent Forms and Elementor forms that send without reloading the page.', 'echo-ui-toasts' ),
				'place' => true,
			),
			'login'  => array(
				'label' => __( 'Someone logs in', 'echo-ui-toasts' ),
				'help'  => __( 'Shows on the first page they reach, including WP Admin.', 'echo-ui-toasts' ),
			),
			'cart'   => array(
				'label' => __( 'A product is added to the cart without a page reload', 'echo-ui-toasts' ),
				'help'  => __( 'When the page does reload, "WooCommerce notices as toasts" already covers it.', 'echo-ui-toasts' ),
				'place' => true,
			),
			'order'  => array(
				'label' => __( 'An order is placed', 'echo-ui-toasts' ),
				'help'  => __( 'Shows on the "Order received" page, separately for each order.', 'echo-ui-toasts' ),
			),
			'stock'  => array(
				'label' => __( 'A product page shows low stock', 'echo-ui-toasts' ),
				'value' => array( __( 'This many left, or fewer', 'echo-ui-toasts' ), 1, 1000, 5 ),
				'help'  => __( 'Needs "Track stock quantity" on the product. Use {stock} for the number left.', 'echo-ui-toasts' ),
			),
			'event'  => array(
				'label'  => __( 'A custom JavaScript event (advanced)', 'echo-ui-toasts' ),
				'target' => __( 'Event name', 'echo-ui-toasts' ),
				'help'   => __( 'Your code runs document.dispatchEvent( new Event( "my-event" ) ).', 'echo-ui-toasts' ),
				'place'  => true,
			),
		);
	}

	/**
	 * How often one person sees the same rule.
	 *
	 * @return array<string,string>
	 */
	private function repeats() {
		return array_merge( Echo_UI_Toastr_Dialogs::repeats(), array( 'always' => __( 'Every time', 'echo-ui-toasts' ) ) );
	}

	/**
	 * A new, empty rule.
	 *
	 * @return array<string,mixed>
	 */
	public function blank() {
		return array(
			'id'       => '',
			'enabled'  => 1,
			'trigger'  => 'page',
			'value'    => 3,
			'target'   => '',
			'audience' => 'everyone',
			'place'    => 'all',
			'ids'      => '',
			'show'     => 'toast',
			'type'     => 'info',
			'tone'     => 'default',
			'title'    => '',
			'body'     => '',
			'button'   => '',
			'url'      => '',
			'cancel'   => '',
			'repeat'   => 'session',
		);
	}

	/**
	 * Saved rules.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function all() {
		$rules = get_option( self::OPTION_NAME, array() );

		return $this->sanitize( is_array( $rules ) ? $rules : array() );
	}

	/**
	 * Sanitize the whole list.
	 *
	 * @param mixed $rules Raw rules.
	 * @return array<int,array<string,mixed>>
	 */
	public function sanitize( $rules ) {
		$rules = is_array( $rules ) ? array_filter( $rules, 'is_array' ) : array();

		return array_map( array( $this, 'sanitize_rule' ), array_slice( array_values( $rules ), 0, self::MAX_RULES ) );
	}

	/**
	 * Sanitize one rule. An incomplete rule is kept, so nothing typed is lost; it just does not run.
	 *
	 * @param array<string,mixed> $raw Raw rule.
	 * @return array<string,mixed>
	 */
	public function sanitize_rule( $raw ) {
		$blank = $this->blank();
		$raw   = array_filter( $raw, 'is_scalar' );
		$pick  = function ( $key, $choices ) use ( $raw, $blank ) {
			return isset( $raw[ $key ] ) && array_key_exists( (string) $raw[ $key ], $choices ) ? (string) $raw[ $key ] : $blank[ $key ];
		};
		$rule  = array(
			'id'       => sanitize_key( $raw['id'] ?? '' ),
			'enabled'  => empty( $raw['enabled'] ) ? 0 : 1,
			'trigger'  => $pick( 'trigger', $this->triggers() ),
			'value'    => 0,
			'audience' => $pick( 'audience', Echo_UI_Toastr_Dialogs::audiences() ),
			'place'    => $pick( 'place', Echo_UI_Toastr_Dialogs::places() ),
			'ids'      => implode( ', ', array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) ( $raw['ids'] ?? '' ) ) ) ) ),
			'show'     => $pick( 'show', $this->kinds() ),
			'type'     => $pick( 'type', $this->types() ),
			'tone'     => $pick( 'tone', Echo_UI_Toastr_Dialogs::tones() ),
			'body'     => str_replace( "\r\n", "\n", sanitize_textarea_field( (string) ( $raw['body'] ?? '' ) ) ),
			'url'      => esc_url_raw( trim( (string) ( $raw['url'] ?? '' ) ), array( 'http', 'https' ) ),
			'repeat'   => $pick( 'repeat', $this->repeats() ),
		);

		foreach ( self::TEXT_FIELDS as $key ) {
			$rule[ $key ] = sanitize_text_field( (string) ( $raw[ $key ] ?? '' ) );
		}

		if ( '' === $rule['id'] ) {
			$rule['id'] = substr( md5( wp_generate_uuid4() ), 0, 10 );
		}

		$value = $this->triggers()[ $rule['trigger'] ]['value'] ?? null;

		if ( $value ) {
			$given         = isset( $raw['value'] ) && is_numeric( $raw['value'] ) ? absint( $raw['value'] ) : $value[3];
			$rule['value'] = min( $value[2], max( $value[1], $given ) );
		}

		return array_merge( $blank, $rule );
	}

	/**
	 * Note a login so the next page can greet the user.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       User who logged in.
	 */
	public function remember_login( $user_login, $user = null ) {
		if ( ! $user ) {
			return;
		}

		foreach ( $this->all() as $rule ) {
			if ( $rule['enabled'] && 'login' === $rule['trigger'] ) {
				update_user_meta( $user->ID, self::LOGIN_META, time() );
				return;
			}
		}
	}

	/**
	 * Whether the user logged in just before this page. True once per login.
	 *
	 * @return bool
	 */
	private function take_login() {
		$user_id = get_current_user_id();
		$at      = $user_id ? (int) get_user_meta( $user_id, self::LOGIN_META, true ) : 0;

		if ( ! $at ) {
			return false;
		}

		delete_user_meta( $user_id, self::LOGIN_META );

		return time() - $at < self::LOGIN_TTL;
	}

	/**
	 * Rules for the current page, ready for the bridge script.
	 *
	 * Call this only when the page will print them: it uses up the login marker.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function for_request() {
		if ( null !== $this->current ) {
			return $this->current;
		}

		$this->current = array();
		$rules         = array_filter(
			$this->all(),
			function ( $rule ) {
				return $rule['enabled'] && '' !== $rule['title'];
			}
		);
		$logged_in     = in_array( 'login', array_column( $rules, 'trigger' ), true ) && $this->take_login();

		foreach ( $rules as $rule ) {
			$match = $this->match( $rule, $logged_in );

			/**
			 * Filters whether a rule applies to this page. Its trigger still has to happen.
			 *
			 * @param bool                $applies Whether the rule applies.
			 * @param array<string,mixed> $rule    Rule settings.
			 */
			if ( apply_filters( 'echo_ui_toasts_rule_applies', null !== $match, $rule ) ) {
				$this->current[] = $this->payload( $rule, (array) $match );
			}
		}

		return $this->current;
	}

	/**
	 * Check a rule against the current request.
	 *
	 * @param array<string,mixed> $rule      Rule.
	 * @param bool                $logged_in Whether the user has just logged in.
	 * @return array<string,string>|null Placeholder values and a `scope`, or null when it does not apply.
	 */
	private function match( $rule, $logged_in ) {
		if ( 'login' === $rule['trigger'] ) {
			return $logged_in ? array() : null;
		}

		$dialogs = $this->plugin->dialogs();

		if ( is_admin() || ! $dialogs->matches_audience( $rule['audience'] ) ) {
			return null;
		}

		if ( in_array( $rule['trigger'], self::WOO_TRIGGERS, true ) && ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		if ( 'order' === $rule['trigger'] ) {
			return is_order_received_page() ? array( 'scope' => 'order-' . absint( get_query_var( 'order-received' ) ) ) : null;
		}

		if ( 'stock' === $rule['trigger'] ) {
			$product = is_product() ? wc_get_product( get_queried_object_id() ) : null;
			$left    = $product && $product->managing_stock() && $product->is_in_stock() ? (int) $product->get_stock_quantity() : 0;

			if ( $left < 1 || $left > $rule['value'] ) {
				return null;
			}

			return array(
				'scope'     => 'product-' . $product->get_id(),
				'{stock}'   => (string) $left,
				'{product}' => $product->get_name(),
			);
		}

		if ( '' === $rule['target'] && isset( $this->triggers()[ $rule['trigger'] ]['target'] ) ) {
			return null;
		}

		return $dialogs->matches_place( $rule['place'], $rule['ids'] ) ? array() : null;
	}

	/**
	 * Data the bridge script needs. Everything is printed as text in the browser.
	 *
	 * @param array<string,mixed>  $rule   Rule.
	 * @param array<string,string> $values Placeholder values and scope.
	 * @return array<string,mixed>
	 */
	private function payload( $rule, $values ) {
		// Changing the wording shows the rule again to people who have already seen it.
		$key   = 'echo-ui:rule:' . $rule['id'] . ':' . substr( md5( $rule['title'] . '|' . $rule['body'] ), 0, 8 );
		$scope = $values['scope'] ?? '';
		unset( $values['scope'] );

		$user   = is_user_logged_in() ? wp_get_current_user() : null;
		$values = array_merge(
			array(
				'{name}'    => $user ? $user->display_name : __( 'there', 'echo-ui-toasts' ),
				'{site}'    => $this->site_name(),
				'{stock}'   => '',
				'{product}' => '',
			),
			$values
		);

		return array(
			'trigger' => in_array( $rule['trigger'], self::PHP_TRIGGERS, true ) ? 'now' : $rule['trigger'],
			'value'   => $rule['value'],
			'target'  => $rule['target'],
			'show'    => $rule['show'],
			'type'    => $rule['type'],
			'tone'    => $rule['tone'],
			'eyebrow' => $this->site_name(),
			'title'   => strtr( $rule['title'], $values ),
			'body'    => strtr( $rule['body'], $values ),
			'button'  => $rule['button'],
			'url'     => $rule['url'],
			'cancel'  => $rule['cancel'],
			'repeat'  => $rule['repeat'],
			'key'     => $key . ( '' !== $scope ? ':' . $scope : '' ),
		);
	}

	/**
	 * Site name as plain text.
	 *
	 * @return string
	 */
	private function site_name() {
		return html_entity_decode( get_bloginfo( 'name', 'display' ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * What a rule can show.
	 *
	 * @return array<string,string>
	 */
	private function kinds() {
		return array(
			'toast'  => __( 'Toast', 'echo-ui-toasts' ),
			'dialog' => __( 'Dialog', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Toast types a rule can use. Loading makes no sense here: nothing would finish it.
	 *
	 * @return array<string,string>
	 */
	private function types() {
		return array(
			'success' => __( 'Success', 'echo-ui-toasts' ),
			'error'   => __( 'Error', 'echo-ui-toasts' ),
			'warning' => __( 'Warning', 'echo-ui-toasts' ),
			'info'    => __( 'Info', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Ready-made rules to start from.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function recipes() {
		$recipes = array(
			array(
				'label' => __( 'Welcome back', 'echo-ui-toasts' ),
				'rule'  => array(
					'trigger' => 'login',
					'type'    => 'success',
					'title'   => __( 'Welcome back, {name}', 'echo-ui-toasts' ),
					'repeat'  => 'always',
				),
			),
			array(
				'label' => __( 'Before you go', 'echo-ui-toasts' ),
				'rule'  => array(
					'trigger' => 'exit',
					'show'    => 'dialog',
					'title'   => __( 'Before you go', 'echo-ui-toasts' ),
					'body'    => __( 'Have a question? We are happy to help.', 'echo-ui-toasts' ),
					'button'  => __( 'Keep browsing', 'echo-ui-toasts' ),
					'repeat'  => 'week',
				),
			),
			array(
				'label' => __( 'Form sent', 'echo-ui-toasts' ),
				'rule'  => array(
					'trigger' => 'form',
					'type'    => 'success',
					'title'   => __( 'Thanks, we got your message', 'echo-ui-toasts' ),
					'body'    => __( 'We will reply as soon as we can.', 'echo-ui-toasts' ),
					'repeat'  => 'always',
				),
			),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$recipes[] = array(
				'label' => __( 'Thanks for your order', 'echo-ui-toasts' ),
				'rule'  => array(
					'trigger' => 'order',
					'type'    => 'success',
					'title'   => __( 'Thank you for your order', 'echo-ui-toasts' ),
					'body'    => __( 'A confirmation email is on its way.', 'echo-ui-toasts' ),
					'repeat'  => 'once',
				),
			);
			$recipes[] = array(
				'label' => __( 'Almost sold out', 'echo-ui-toasts' ),
				'rule'  => array(
					'trigger' => 'stock',
					'value'   => 5,
					'type'    => 'warning',
					'title'   => __( 'Only {stock} left', 'echo-ui-toasts' ),
					'body'    => __( '{product} is selling fast.', 'echo-ui-toasts' ),
				),
			);
		}

		return $recipes;
	}

	/**
	 * Whether the Rules screen is open.
	 *
	 * @return bool
	 */
	public static function is_screen() {
		return is_admin() && isset( $_GET['page'] ) && self::PAGE_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Register the setting.
	 */
	public function register_setting() {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Add the Rules screen under Echo UI.
	 */
	public function add_page() {
		add_submenu_page(
			Echo_UI_Toastr_Plugin::SETTINGS_SLUG,
			__( 'Echo UI Rules', 'echo-ui-toasts' ),
			__( 'Rules', 'echo-ui-toasts' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Load the Rules screen script.
	 */
	public function enqueue_screen_assets() {
		wp_enqueue_script(
			self::SCRIPT_ADMIN,
			ECHO_UI_TOASTS_URL . 'assets/js/echo-ui-rules-admin.js',
			array( Echo_UI_Toastr_Plugin::SCRIPT_BRIDGE ),
			ECHO_UI_TOASTS_VERSION,
			true
		);

		$triggers = array();

		foreach ( $this->triggers() as $id => $trigger ) {
			$triggers[ $id ] = array(
				'value'  => $trigger['value'] ?? null,
				'target' => $trigger['target'] ?? '',
				'help'   => $trigger['help'] ?? '',
				'place'  => ! empty( $trigger['place'] ),
			);
		}

		$user = wp_get_current_user();
		$data = array(
			'triggers' => $triggers,
			'recipes'  => wp_list_pluck( $this->recipes(), 'rule' ),
			'blank'    => $this->blank(),
			'max'      => self::MAX_RULES,
			'site'     => $this->site_name(),
			'examples' => array(
				'{name}'    => $user->display_name,
				'{site}'    => $this->site_name(),
				'{stock}'   => '3',
				'{product}' => __( 'Blue hoodie', 'echo-ui-toasts' ),
			),
			'i18n'     => array(
				'untitled'     => __( 'Untitled rule', 'echo-ui-toasts' ),
				'unsaved'      => __( 'You have unsaved changes', 'echo-ui-toasts' ),
				'allSaved'     => __( 'All changes saved', 'echo-ui-toasts' ),
				'deleteTitle'  => __( 'Delete this rule?', 'echo-ui-toasts' ),
				'deleteBody'   => __( 'It is gone for good once you save.', 'echo-ui-toasts' ),
				'deleteAction' => __( 'Delete', 'echo-ui-toasts' ),
				'toastButton'  => __( 'Button text', 'echo-ui-toasts' ),
				'acceptButton' => __( 'Main button', 'echo-ui-toasts' ),
			),
		);

		wp_add_inline_script( self::SCRIPT_ADMIN, 'window.echoUiRules = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Render the Rules screen.
	 */
	public function render_page() {
		$rules  = $this->all();
		$notice = '';
		$saved  = isset( $_GET['settings-updated'] ) && 'true' === sanitize_key( wp_unslash( $_GET['settings-updated'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $saved && ! $this->plugin->add_toast( 'success', __( 'Rules saved', 'echo-ui-toasts' ), array( 'context' => 'admin' ) ) ) {
			// Admin toasts are switched off.
			$notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Rules saved', 'echo-ui-toasts' ) . '</p></div>';
		}
		?>
		<div class="wrap echo-ui-nc echo-ui-rules">
			<form id="echo-ui-rules-form" method="post" action="options.php">
				<?php settings_fields( self::OPTION_GROUP ); ?>
				<?php // Posted even when every rule has been deleted, so an empty list can be saved. ?>
				<input type="hidden" name="<?php echo esc_attr( self::OPTION_NAME ); ?>" value="">

				<header class="nc-top">
					<div>
						<div class="nc-brand"><?php esc_html_e( 'Onkyer Studio Labs · Echo UI', 'echo-ui-toasts' ); ?></div>
						<h1><?php esc_html_e( 'Rules', 'echo-ui-toasts' ); ?></h1>
						<p class="nc-sub"><?php esc_html_e( 'When something happens on your site, show a toast or a dialog. No code needed.', 'echo-ui-toasts' ); ?></p>
					</div>
				</header>
				<hr class="wp-header-end">
				<?php echo wp_kses_post( $notice ); ?>

				<?php if ( ! $this->plugin->frontend_enabled() ) : ?>
					<section class="nc-card nr-warn">
						<?php esc_html_e( 'Public toasts are switched off, so visitors will not see any rules.', 'echo-ui-toasts' ); ?>
						<a href="<?php echo esc_url( Echo_UI_Toastr_Plugin::settings_url() ); ?>"><?php esc_html_e( 'Open settings', 'echo-ui-toasts' ); ?></a>
					</section>
				<?php endif; ?>

				<section class="nc-card">
					<h2><?php esc_html_e( 'Add a rule', 'echo-ui-toasts' ); ?></h2>
					<p class="nc-d"><?php esc_html_e( 'Start from an example and change anything you like.', 'echo-ui-toasts' ); ?></p>
					<div class="nc-chips">
						<?php foreach ( $this->recipes() as $index => $recipe ) : ?>
							<button type="button" class="nc-btn" data-recipe="<?php echo esc_attr( $index ); ?>"><?php echo esc_html( $recipe['label'] ); ?></button>
						<?php endforeach; ?>
						<button type="button" class="nc-btn" data-recipe="blank"><?php esc_html_e( 'Blank rule', 'echo-ui-toasts' ); ?></button>
					</div>
				</section>

				<div id="nr-list">
					<?php
					foreach ( $rules as $index => $rule ) {
						$this->render_rule( (string) $index, $rule );
					}
					?>
				</div>
				<p class="nr-empty" id="nr-empty" <?php echo $rules ? 'hidden' : ''; ?>><?php esc_html_e( 'No rules yet. Pick an example above to make your first one.', 'echo-ui-toasts' ); ?></p>

				<div class="nc-savebar" id="nr-savebar">
					<div>
						<span class="nc-status" role="status"><i></i><span id="nr-status"><?php esc_html_e( 'All changes saved', 'echo-ui-toasts' ); ?></span></span>
						<button class="nc-btn nc-pri" id="nr-save" type="submit"><?php esc_html_e( 'Save rules', 'echo-ui-toasts' ); ?></button>
					</div>
				</div>
			</form>
			<template id="nr-template"><?php $this->render_rule( '__i__', $this->blank() ); ?></template>
		</div>
		<?php
	}

	/**
	 * Render one rule card.
	 *
	 * @param string              $index Position in the posted list.
	 * @param array<string,mixed> $rule  Rule.
	 */
	private function render_rule( $index, $rule ) {
		$triggers = $this->triggers();

		// Hide shop triggers without a shop, unless a saved rule already uses one.
		if ( ! class_exists( 'WooCommerce' ) ) {
			$triggers = array_diff_key( $triggers, array_flip( array_diff( self::WOO_TRIGGERS, array( $rule['trigger'] ) ) ) );
		}
		?>
		<section class="nc-card nr-rule">
			<input type="hidden" name="<?php echo esc_attr( $this->field_name( $index, 'id' ) ); ?>" value="<?php echo esc_attr( $rule['id'] ); ?>" data-f="id">
			<div class="nr-head">
				<button type="button" class="nr-toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( 'nr-body-' . $index ); ?>">
					<span class="nr-title"><?php echo esc_html( '' !== $rule['title'] ? $rule['title'] : __( 'Untitled rule', 'echo-ui-toasts' ) ); ?></span>
					<span class="nc-s nr-summary"><?php echo esc_html( $triggers[ $rule['trigger'] ]['label'] ); ?></span>
				</button>
				<label class="nc-sw">
					<input type="checkbox" name="<?php echo esc_attr( $this->field_name( $index, 'enabled' ) ); ?>" value="1" data-f="enabled" aria-label="<?php esc_attr_e( 'Rule is on', 'echo-ui-toasts' ); ?>" <?php checked( 1, (int) $rule['enabled'] ); ?>>
					<span></span>
				</label>
			</div>
			<div class="nr-body" id="<?php echo esc_attr( 'nr-body-' . $index ); ?>" hidden>
				<h3><?php esc_html_e( 'When', 'echo-ui-toasts' ); ?></h3>
				<div class="nc-two">
					<?php
					$this->render_select( $index, 'trigger', __( 'This happens', 'echo-ui-toasts' ), wp_list_pluck( $triggers, 'label' ), $rule );
					$this->render_input( $index, 'value', __( 'Number', 'echo-ui-toasts' ), $rule, 'number' );
					$this->render_input( $index, 'target', __( 'Target', 'echo-ui-toasts' ), $rule );
					?>
				</div>
				<div class="nc-hint nr-help"></div>

				<h3><?php esc_html_e( 'For', 'echo-ui-toasts' ); ?></h3>
				<div class="nc-two">
					<?php
					$this->render_select( $index, 'audience', __( 'Who', 'echo-ui-toasts' ), Echo_UI_Toastr_Dialogs::audiences(), $rule );
					$this->render_select( $index, 'place', __( 'Where', 'echo-ui-toasts' ), Echo_UI_Toastr_Dialogs::places(), $rule );
					$this->render_input( $index, 'ids', __( 'Page or post IDs', 'echo-ui-toasts' ), $rule, 'text', '12, 48' );
					$this->render_select( $index, 'repeat', __( 'How often per person', 'echo-ui-toasts' ), $this->repeats(), $rule );
					?>
				</div>

				<h3><?php esc_html_e( 'Show', 'echo-ui-toasts' ); ?></h3>
				<div class="nc-two">
					<?php
					$this->render_select( $index, 'show', __( 'What', 'echo-ui-toasts' ), $this->kinds(), $rule );
					$this->render_select( $index, 'type', __( 'Toast type', 'echo-ui-toasts' ), $this->types(), $rule );
					$this->render_select( $index, 'tone', __( 'Dialog tone', 'echo-ui-toasts' ), Echo_UI_Toastr_Dialogs::tones(), $rule );
					?>
				</div>
				<div class="nr-field" data-field="title">
					<label class="nc-lab" for="<?php echo esc_attr( 'nr-' . $index . '-title' ); ?>"><?php esc_html_e( 'Title', 'echo-ui-toasts' ); ?></label>
					<input type="text" id="<?php echo esc_attr( 'nr-' . $index . '-title' ); ?>" name="<?php echo esc_attr( $this->field_name( $index, 'title' ) ); ?>" value="<?php echo esc_attr( $rule['title'] ); ?>" data-f="title" required>
				</div>
				<div class="nr-field" data-field="body">
					<label class="nc-lab" for="<?php echo esc_attr( 'nr-' . $index . '-body' ); ?>"><?php esc_html_e( 'Message', 'echo-ui-toasts' ); ?></label>
					<textarea id="<?php echo esc_attr( 'nr-' . $index . '-body' ); ?>" rows="2" name="<?php echo esc_attr( $this->field_name( $index, 'body' ) ); ?>" data-f="body"><?php echo esc_textarea( $rule['body'] ); ?></textarea>
					<div class="nc-hint"><?php esc_html_e( 'You can use {name}, {site}, and on low-stock rules {product} and {stock}.', 'echo-ui-toasts' ); ?></div>
				</div>
				<div class="nc-two">
					<?php
					$this->render_input( $index, 'button', __( 'Button text', 'echo-ui-toasts' ), $rule );
					$this->render_input( $index, 'url', __( 'Button link', 'echo-ui-toasts' ), $rule, 'url', 'https://' );
					$this->render_input( $index, 'cancel', __( 'Second button', 'echo-ui-toasts' ), $rule, 'text', __( 'Empty hides it', 'echo-ui-toasts' ) );
					?>
				</div>
				<div class="nr-actions">
					<button type="button" class="nc-btn" data-do="preview"><?php esc_html_e( 'Preview', 'echo-ui-toasts' ); ?></button>
					<button type="button" class="nc-btn" data-do="copy"><?php esc_html_e( 'Duplicate', 'echo-ui-toasts' ); ?></button>
					<button type="button" class="nc-btn nr-delete" data-do="delete"><?php esc_html_e( 'Delete', 'echo-ui-toasts' ); ?></button>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Form field name.
	 *
	 * @param string $index Position in the list.
	 * @param string $key   Field key.
	 * @return string
	 */
	private function field_name( $index, $key ) {
		return self::OPTION_NAME . '[' . $index . '][' . $key . ']';
	}

	/**
	 * Render a labelled select.
	 *
	 * @param string               $index   Position in the list.
	 * @param string               $key     Field key.
	 * @param string               $label   Label.
	 * @param array<string,string> $choices Value => label.
	 * @param array<string,mixed>  $rule    Rule.
	 */
	private function render_select( $index, $key, $label, $choices, $rule ) {
		$id = 'nr-' . $index . '-' . $key;
		?>
		<div class="nr-field" data-field="<?php echo esc_attr( $key ); ?>">
			<label class="nc-lab" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->field_name( $index, $key ) ); ?>" data-f="<?php echo esc_attr( $key ); ?>">
				<?php foreach ( $choices as $value => $text ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $rule[ $key ] ); ?>><?php echo esc_html( $text ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Render a labelled input.
	 *
	 * @param string              $index       Position in the list.
	 * @param string              $key         Field key.
	 * @param string              $label       Label.
	 * @param array<string,mixed> $rule        Rule.
	 * @param string              $type        Input type.
	 * @param string              $placeholder Placeholder.
	 */
	private function render_input( $index, $key, $label, $rule, $type = 'text', $placeholder = '' ) {
		$id = 'nr-' . $index . '-' . $key;
		?>
		<div class="nr-field" data-field="<?php echo esc_attr( $key ); ?>">
			<label class="nc-lab" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $this->field_name( $index, $key ) ); ?>" value="<?php echo esc_attr( $rule[ $key ] ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" data-f="<?php echo esc_attr( $key ); ?>">
		</div>
		<?php
	}
}
