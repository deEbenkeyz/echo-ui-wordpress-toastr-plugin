<?php
/**
 * Confirmation dialogs and the site dialog.
 *
 * @package Echo_UI_Toasts
 */

namespace Echo_UI_Toasts\Tests\Unit;

use Brain\Monkey\Functions;
use Echo_UI_Toasts\Tests\TestCase;

/**
 * Tests Echo_UI_Toastr_Dialogs.
 */
class DialogsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		$this->options = array(
			'site_dialog'       => 1,
			'site_dialog_title' => 'Accept our terms',
		);

		$_SERVER['REQUEST_URI'] = '/shop/?a=1';
	}

	public function test_attribute_keeps_known_text_and_tone_only() {
		$this->assertSame(
			'data-echo-confirm="{&quot;title&quot;:&quot;Delete?&quot;,&quot;tone&quot;:&quot;danger&quot;}"',
			$this->plugin->dialogs()->attribute(
				array(
					'title'    => '<i>Delete?</i>',
					'tone'     => 'danger',
					'onAccept' => 'x',
				)
			)
		);
	}

	public function test_attribute_without_text_is_an_object() {
		$this->assertSame( 'data-echo-confirm="{}"', $this->plugin->dialogs()->attribute( array( 'tone' => 'loud' ) ) );
	}

	public function test_site_dialog_shows_on_matching_pages() {
		$this->assertSame( 'Accept our terms', $this->plugin->dialogs()->site_dialog()['title'] );

		$this->options['site_dialog'] = 0;
		$this->assertNull( $this->plugin->dialogs()->site_dialog() );
	}

	public function test_site_dialog_stays_off_the_page_it_links_to() {
		$this->options['site_dialog_link_url'] = 'https://example.test/shop';
		$this->assertNull( $this->plugin->dialogs()->site_dialog() );

		$this->options['site_dialog_link_url'] = 'https://example.test/terms/';
		$this->assertNotNull( $this->plugin->dialogs()->site_dialog() );

		$this->options['site_dialog_link_url'] = 'https://other.test/shop/';
		$this->assertNotNull( $this->plugin->dialogs()->site_dialog() );
	}

	public function test_site_dialog_audience_and_selected_pages() {
		$this->options['site_dialog_audience'] = 'members';
		$this->assertNull( $this->plugin->dialogs()->site_dialog() );

		$this->user_id = 3;
		$this->assertNotNull( $this->plugin->dialogs()->site_dialog() );

		Functions\when( 'is_singular' )->justReturn( true );
		Functions\when( 'get_queried_object_id' )->justReturn( 48 );
		$this->options['site_dialog_place'] = 'selected';
		$this->options['site_dialog_ids']   = '12, 48';
		$this->assertNotNull( $this->plugin->dialogs()->site_dialog() );

		$this->options['site_dialog_ids'] = '12';
		$this->assertNull( $this->plugin->dialogs()->site_dialog() );
	}

	public function test_new_wording_asks_again() {
		$before = $this->plugin->dialogs()->site_dialog()['key'];

		$this->options['site_dialog_body'] = 'Updated in January.';
		$this->assertNotSame( $before, $this->plugin->dialogs()->site_dialog()['key'] );
	}

	public function test_class_names_are_kept_apart() {
		$this->assertSame( 'one two', \Echo_UI_Toastr_Plugin::class_names( 'one  two "' ) );
	}
}
