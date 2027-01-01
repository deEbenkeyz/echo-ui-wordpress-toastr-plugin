<?php
/**
 * Toasts that survive a redirect.
 *
 * @package Echo_UI_Toasts
 */

namespace Echo_UI_Toasts\Tests\Unit;

use Echo_UI_Toasts\Tests\TestCase;

/**
 * Tests flash storage and redirect handling.
 */
class FlashToastTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->user_id = 7;
	}

	public function test_queued_toasts_move_to_the_next_page_on_redirect() {
		$this->plugin->add_toast( 'success', 'Saved', array( 'context' => 'frontend' ) );

		$this->assertSame( '/next', $this->plugin->keep_toasts_on_redirect( '/next' ) );
		$this->assertSame( array(), $this->queued_toasts() );

		$this->plugin->queue_flashed_toasts();

		$this->assertSame( 'Saved', $this->queued_toasts()[0]['title'] );
		$this->assertSame( '', $this->user_meta, 'Shown once only.' );
	}

	public function test_a_toast_for_the_other_side_waits() {
		$this->plugin->add_toast(
			'info',
			'For admins',
			array(
				'flash'   => true,
				'context' => 'admin',
			)
		);
		$this->plugin->queue_flashed_toasts();
		$this->assertSame( array(), $this->queued_toasts() );

		$this->is_admin = true;
		$this->plugin->queue_flashed_toasts();
		$this->assertSame( 'For admins', $this->queued_toasts()[0]['title'] );
	}

	public function test_expired_toasts_are_dropped() {
		$this->plugin->add_toast( 'info', 'Old', array( 'flash' => true ) );
		$this->user_meta['expires'] = time() - 1;

		$this->plugin->queue_flashed_toasts();

		$this->assertSame( array(), $this->queued_toasts() );
	}

	public function test_guests_keep_their_queue_because_nothing_can_be_saved() {
		$this->user_id = 0;
		$this->plugin->add_toast( 'info', 'Hi', array( 'context' => 'frontend' ) );
		$this->plugin->keep_toasts_on_redirect( '/next' );

		$this->assertCount( 1, $this->queued_toasts() );
		$this->assertSame( '', $this->plugin->add_toast( 'info', 'Hi', array( 'flash' => true ) ) );
	}
}
