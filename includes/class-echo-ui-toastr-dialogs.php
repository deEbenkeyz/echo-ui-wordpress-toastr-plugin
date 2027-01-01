<?php
/**
 * Confirmation dialogs and the site dialog.
 *
 * @package Echo_UI_Toasts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds dialog data for the bridge script and the [echo_ui_confirm] shortcode.
 */
class Echo_UI_Toastr_Dialogs {

	/**
	 * Dialog text fields that markup and PHP may set.
	 */
	const TEXT_KEYS = array( 'title', 'eyebrow', 'body', 'action', 'cancel' );

	/**
	 * Main plugin.
	 *
	 * @var Echo_UI_Toastr_Plugin
	 */
	private $plugin;

	/**
	 * Wire WordPress hooks.
	 *
	 * @param Echo_UI_Toastr_Plugin $plugin Main plugin.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;

		add_shortcode( 'echo_ui_confirm', array( $this, 'shortcode' ) );
	}

	/**
	 * Dialog tones and labels.
	 *
	 * @return array<string,string>
	 */
	public static function tones() {
		return array(
			'default' => __( 'Neutral', 'echo-ui-toasts' ),
			'warn'    => __( 'Warning', 'echo-ui-toasts' ),
			'danger'  => __( 'Danger', 'echo-ui-toasts' ),
		);
	}

	/**
	 * How often the site dialog comes back.
	 *
	 * @return array<string,string>
	 */
	public static function repeats() {
		return array(
			'once'    => __( 'Once per browser', 'echo-ui-toasts' ),
			'month'   => __( 'Every 30 days', 'echo-ui-toasts' ),
			'week'    => __( 'Every 7 days', 'echo-ui-toasts' ),
			'session' => __( 'Once per visit', 'echo-ui-toasts' ),
			'always'  => __( 'On every page view', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Who sees the site dialog.
	 *
	 * @return array<string,string>
	 */
	public static function audiences() {
		return array(
			'everyone' => __( 'Everyone', 'echo-ui-toasts' ),
			'guests'   => __( 'Logged-out visitors', 'echo-ui-toasts' ),
			'members'  => __( 'Logged-in users', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Where the site dialog shows.
	 *
	 * @return array<string,string>
	 */
	public static function places() {
		return array(
			'all'      => __( 'Every page', 'echo-ui-toasts' ),
			'front'    => __( 'Homepage only', 'echo-ui-toasts' ),
			'selected' => __( 'Selected pages or posts', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Default text for every dialog, translated.
	 *
	 * @return array<string,string>
	 */
	public function defaults() {
		$options = $this->plugin->get_options();

		return array(
			'title'      => '' !== $options['dialog_title'] ? $options['dialog_title'] : __( 'Please confirm', 'echo-ui-toasts' ),
			'eyebrow'    => __( 'Confirm', 'echo-ui-toasts' ),
			'action'     => '' !== $options['dialog_action'] ? $options['dialog_action'] : __( 'Continue', 'echo-ui-toasts' ),
			'cancel'     => '' !== $options['dialog_cancel'] ? $options['dialog_cancel'] : __( 'Cancel', 'echo-ui-toasts' ),
			'processing' => __( 'Working…', 'echo-ui-toasts' ),
			'success'    => __( 'Done', 'echo-ui-toasts' ),
			'error'      => __( 'That did not go through. Try again.', 'echo-ui-toasts' ),
		);
	}

	/**
	 * Escaped data-echo-confirm attribute for a link, button, or form.
	 *
	 * @param array<string,string> $args Dialog text (title, eyebrow, body, action, cancel) and tone.
	 * @return string
	 */
	public function attribute( $args ) {
		$data = array();

		foreach ( self::TEXT_KEYS as $key ) {
			if ( isset( $args[ $key ] ) && '' !== trim( (string) $args[ $key ] ) ) {
				$data[ $key ] = wp_strip_all_tags( (string) $args[ $key ] );
			}
		}

		if ( isset( $args['tone'] ) && array_key_exists( $args['tone'], self::tones() ) ) {
			$data['tone'] = $args['tone'];
		}

		// An empty list would encode as [], which the script would show as text.
		return 'data-echo-confirm="' . esc_attr( wp_json_encode( (object) $data ) ) . '"';
	}

	/**
	 * Shortcode handler: a link that asks before it is followed.
	 *
	 * [echo_ui_confirm url="/leave" label="Leave group" title="Leave this group?" body="You can rejoin later." action="Leave" tone="danger"]
	 *
	 * @param array<string,string> $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'url'    => '',
				'label'  => '',
				'title'  => '',
				'body'   => '',
				'action' => '',
				'cancel' => '',
				'tone'   => 'default',
				'class'  => '',
			),
			$atts,
			'echo_ui_confirm'
		);
		$url  = esc_url( $atts['url'] );

		if ( '' === $url || '' === trim( $atts['label'] ) ) {
			return '';
		}

		// With the frontend switched off the link still works, it just does not ask.
		$this->plugin->enqueue_assets( is_admin() ? 'admin' : 'frontend' );

		return sprintf(
			'<a href="%1$s" class="%2$s" %3$s>%4$s</a>',
			$url,
			esc_attr( Echo_UI_Toastr_Plugin::class_names( 'echo-ui-confirm-link ' . $atts['class'] ) ),
			$this->attribute( $atts ),
			esc_html( $atts['label'] )
		);
	}

	/**
	 * Site dialog data for the current page, or null when it should not show.
	 *
	 * @return array<string,mixed>|null
	 */
	public function site_dialog() {
		$options = $this->plugin->get_options();
		$show    = ! is_admin() && ! empty( $options['site_dialog'] ) && '' !== $options['site_dialog_title'] && $this->matches_request( $options );

		/**
		 * Filters whether the site dialog shows on this request.
		 *
		 * @param bool $show Whether to show it.
		 */
		if ( ! apply_filters( 'echo_ui_toasts_show_site_dialog', $show ) ) {
			return null;
		}

		$dialog = array(
			'eyebrow'    => get_bloginfo( 'name', 'display' ),
			'title'      => $options['site_dialog_title'],
			'body'       => $options['site_dialog_body'],
			'accept'     => '' !== $options['site_dialog_accept'] ? $options['site_dialog_accept'] : __( 'Accept', 'echo-ui-toasts' ),
			'decline'    => $options['site_dialog_decline'],
			'declineUrl' => $options['site_dialog_decline_url'],
			'tone'       => $options['site_dialog_tone'],
			'link'       => array(
				'label' => $options['site_dialog_link_label'],
				'url'   => $options['site_dialog_link_url'],
			),
		);

		// WordPress returns the name HTML-encoded; the script prints it as text.
		$dialog['eyebrow'] = html_entity_decode( $dialog['eyebrow'], ENT_QUOTES, 'UTF-8' );

		// Changing the wording or the terms link asks everyone again.
		$dialog['key']    = 'echo-ui:site-dialog:' . substr( md5( wp_json_encode( array( $dialog['title'], $dialog['body'], $dialog['link'] ) ) ), 0, 12 );
		$dialog['repeat'] = $options['site_dialog_repeat'];
		$dialog['delay']  = (int) $options['site_dialog_delay'];

		return $dialog;
	}

	/**
	 * Whether the current request is one the site dialog targets.
	 *
	 * @param array<string,mixed> $options Plugin options.
	 * @return bool
	 */
	private function matches_request( $options ) {
		if ( ! $this->matches_audience( $options['site_dialog_audience'] ) ) {
			return false;
		}

		// People must be able to read the terms, or the page they were sent to, without the dialog in the way.
		foreach ( array( 'site_dialog_link_url', 'site_dialog_decline_url' ) as $key ) {
			if ( '' !== $options[ $key ] && $this->is_current_url( $options[ $key ] ) ) {
				return false;
			}
		}

		return $this->matches_place( $options['site_dialog_place'], $options['site_dialog_ids'] );
	}

	/**
	 * Whether the current visitor belongs to an audience.
	 *
	 * @param string $audience Key from audiences().
	 * @return bool
	 */
	public function matches_audience( $audience ) {
		if ( 'everyone' === $audience ) {
			return true;
		}

		return is_user_logged_in() === ( 'members' === $audience );
	}

	/**
	 * Whether the current page is one of the chosen places.
	 *
	 * @param string $place Key from places().
	 * @param string $ids   Comma-separated post IDs for "selected".
	 * @return bool
	 */
	public function matches_place( $place, $ids ) {
		if ( 'front' === $place ) {
			return is_front_page();
		}

		if ( 'selected' === $place ) {
			$ids = wp_parse_id_list( $ids );

			return $ids && is_singular() && in_array( get_queried_object_id(), $ids, true );
		}

		return true;
	}

	/**
	 * Whether a URL points at the page being viewed. Query strings are ignored
	 * unless the URL has one, so plain permalinks (?page_id=3) work too.
	 *
	 * @param string $url URL to compare.
	 * @return bool
	 */
	private function is_current_url( $url ) {
		$target  = wp_parse_url( $url );
		$request = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : array();

		if ( ! is_array( $target ) || ! is_array( $request ) ) {
			return false;
		}

		if ( isset( $target['host'] ) && wp_parse_url( home_url(), PHP_URL_HOST ) !== $target['host'] ) {
			return false;
		}

		if ( rtrim( $target['path'] ?? '', '/' ) !== rtrim( $request['path'] ?? '', '/' ) ) {
			return false;
		}

		return empty( $target['query'] ) || ( $request['query'] ?? '' ) === $target['query'];
	}
}
