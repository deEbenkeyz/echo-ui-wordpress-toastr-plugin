<?php
/**
 * No-code rules.
 *
 * @package Echo_UI_Toasts
 */

namespace Echo_UI_Toasts\Tests\Unit;

use Brain\Monkey\Functions;
use Echo_UI_Toastr_Rules;
use Echo_UI_Toasts\Tests\TestCase;

/**
 * Tests Echo_UI_Toastr_Rules.
 */
class RulesTest extends TestCase {

	/**
	 * Rules for a fresh request.
	 *
	 * @param array<string,mixed> ...$rules Saved rules.
	 * @return array<int,array<string,mixed>>
	 */
	private function request( ...$rules ) {
		$this->rules = array_map(
			static function ( $rule ) {
				return $rule + array(
					'id'      => 'abc',
					'enabled' => 1,
					'title'   => 'Hello',
				);
			},
			$rules
		);

		return ( new Echo_UI_Toastr_Rules( $this->plugin ) )->for_request();
	}

	private function sanitize( $rule ) {
		return ( new Echo_UI_Toastr_Rules( $this->plugin ) )->sanitize_rule( $rule );
	}

	public function test_sanitize_drops_unknown_choices_and_unsafe_values() {
		$rule = $this->sanitize(
			array(
				'id'      => 'A b<1>',
				'trigger' => 'explode',
				'show'    => 'popup',
				'type'    => 'loading',
				'title'   => '<b>Hi</b>',
				'body'    => array( 'nested' ),
				'url'     => 'javascript:alert(1)',
				'ids'     => '12, x, 48',
				'extra'   => 'x',
			)
		);

		$this->assertSame( 'ab1', $rule['id'] );
		$this->assertSame( 'page', $rule['trigger'] );
		$this->assertSame( 'toast', $rule['show'] );
		$this->assertSame( 'info', $rule['type'] );
		$this->assertSame( 'Hi', $rule['title'] );
		$this->assertSame( '', $rule['body'] );
		$this->assertSame( '', $rule['url'] );
		$this->assertSame( '12, 48', $rule['ids'] );
		$this->assertSame( 0, $rule['enabled'] );
		$this->assertArrayNotHasKey( 'extra', $rule );
	}

	public function test_value_is_clamped_to_the_trigger() {
		$this->assertSame(
			100,
			$this->sanitize(
				array(
					'trigger' => 'scroll',
					'value'   => '500',
				)
			)['value']
		);
		$this->assertSame(
			5,
			$this->sanitize(
				array(
					'trigger' => 'idle',
					'value'   => '0',
				)
			)['value']
		);
		$this->assertSame(
			3,
			$this->sanitize(
				array(
					'trigger' => 'page',
					'value'   => '',
				)
			)['value']
		);
		$this->assertSame(
			0,
			$this->sanitize(
				array(
					'trigger' => 'exit',
					'value'   => '9',
				)
			)['value']
		);
	}

	public function test_new_rules_get_their_own_id_and_an_empty_list_can_be_saved() {
		$rules = new Echo_UI_Toastr_Rules( $this->plugin );
		$saved = $rules->sanitize(
			array(
				4 => array( 'title' => 'A' ),
				2 => array( 'title' => 'B' ),
				9 => 'junk',
			)
		);

		$this->assertSame( array( 'A', 'B' ), array_column( $saved, 'title' ) );
		$this->assertNotSame( $saved[0]['id'], $saved[1]['id'] );
		$this->assertSame( array(), $rules->sanitize( '' ) );
	}

	public function test_off_untitled_and_incomplete_rules_do_not_run() {
		$this->assertCount( 1, $this->request( array() ) );
		$this->assertSame(
			array(),
			$this->request( array( 'enabled' => 0 ), array( 'title' => '' ), array( 'trigger' => 'click' ), array( 'trigger' => 'event' ) )
		);
	}

	public function test_audience_and_place() {
		$this->assertSame( array(), $this->request( array( 'audience' => 'members' ) ) );
		$this->assertCount( 1, $this->request( array( 'audience' => 'guests' ) ) );

		Functions\when( 'is_front_page' )->justReturn( false );
		$this->assertSame( array(), $this->request( array( 'place' => 'front' ) ) );

		$this->is_admin = true;
		$this->assertSame( array(), $this->request( array() ) );
	}

	public function test_login_rule_shows_once_after_login() {
		$this->user_id = 3;
		$user          = (object) array(
			'ID'           => 3,
			'display_name' => 'Ama & Co',
		);
		Functions\when( 'wp_get_current_user' )->justReturn( $user );
		$rule = array(
			'trigger' => 'login',
			'title'   => 'Hi {name}',
		);

		$this->assertSame( array(), $this->request( $rule ) );

		( new Echo_UI_Toastr_Rules( $this->plugin ) )->remember_login( 'ama', $user );
		$shown = $this->request( $rule );
		$this->assertSame( 'Hi Ama & Co', $shown[0]['title'] );
		$this->assertSame( 'now', $shown[0]['trigger'] );
		$this->assertSame( array(), $this->request( $rule ) );

		$this->user_meta = time() - Echo_UI_Toastr_Rules::LOGIN_TTL - 1;
		$this->assertSame( array(), $this->request( $rule ) );
	}

	public function test_login_is_not_recorded_without_a_login_rule() {
		( new Echo_UI_Toastr_Rules( $this->plugin ) )->remember_login( 'ama', (object) array( 'ID' => 3 ) );
		$this->assertSame( '', $this->user_meta );
	}

	public function test_low_stock_rule() {
		$product = new class() {
			/**
			 * Number left.
			 *
			 * @var int
			 */
			public $stock = 3;

			public function managing_stock() {
				return true;
			}

			public function is_in_stock() {
				return $this->stock > 0;
			}

			public function get_stock_quantity() {
				return $this->stock;
			}

			public function get_id() {
				return 7;
			}

			public function get_name() {
				return 'Hoodie';
			}
		};
		Functions\when( 'is_product' )->justReturn( true );
		Functions\when( 'get_queried_object_id' )->justReturn( 7 );
		Functions\when( 'wc_get_product' )->justReturn( $product );
		$rule = array(
			'trigger' => 'stock',
			'value'   => 5,
			'title'   => 'Only {stock} left',
			'body'    => '{product}',
		);

		$shown = $this->request( $rule )[0];
		$this->assertSame( 'Only 3 left', $shown['title'] );
		$this->assertSame( 'Hoodie', $shown['body'] );
		$this->assertStringEndsWith( ':product-7', $shown['key'] );

		$product->stock = 6;
		$this->assertSame( array(), $this->request( $rule ) );
		$product->stock = 0;
		$this->assertSame( array(), $this->request( $rule ) );
	}

	public function test_new_wording_shows_the_rule_again() {
		$this->assertNotSame( $this->request( array() )[0]['key'], $this->request( array( 'body' => 'New' ) )[0]['key'] );
	}
}
