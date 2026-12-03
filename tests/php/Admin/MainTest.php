<?php
/**
 * Tests for admin image helpers.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes\Tests\Admin;

use Rahe\Simple_Image_Sizes\Admin\Main;
use Rahe\Simple_Image_Sizes\ImageSizeDefinition;
use WP_UnitTestCase;

/**
 * Test admin helpers.
 */
class MainTest extends WP_UnitTestCase {

	private Main $main;

	public function set_up(): void {
		parent::set_up();
		$this->main = new Main( new ImageSizeDefinition() );
	}

	public function test_uses_injected_crop_choices_in_localized_script_data(): void {
		$definition = $this->createMock( ImageSizeDefinition::class );
		$definition->expects( $this->once() )->method( 'crop_choices' )->willReturn( [ 0 => 'Injected crop label' ] );
		$main = new Main( $definition );
		$this->assertSame( [ 0 => 'Injected crop label' ], $main->localize_vars()['crop_positions'] );
	}

	/**
	 * All supported crop positions are exposed.
	 *
	 * @return void
	 */
	public function test_get_available_crop_returns_boolean_and_positioned_crops(): void {
		$crops = $this->main->get_available_crop();

		$this->assertCount( 11, $crops );
		$this->assertArrayHasKey( 0, $crops );
		$this->assertArrayHasKey( 1, $crops );
		$this->assertSame( 'Left top', $crops['left_top'] );
		$this->assertSame( 'Center center', $crops['center_center'] );
		$this->assertSame( 'Right bottom', $crops['right_bottom'] );
	}

	/**
	 * Crop-position validation accepts known values and booleans only.
	 *
	 * @return void
	 */
	public function test_is_crop_position_validates_crop_values(): void {
		$this->assertTrue( $this->main->is_crop_position( true ) );
		$this->assertFalse( $this->main->is_crop_position( false ) );
		$this->assertTrue( $this->main->is_crop_position( 'center_top' ) );
		$this->assertFalse( $this->main->is_crop_position( 'outside_middle' ) );
	}

	/**
	 * Unknown positions have no public label.
	 *
	 * @return void
	 */
	public function test_get_crop_position_label_returns_label_or_empty_string(): void {
		$this->assertSame( 'Right center', $this->main->get_crop_position_label( 'right_center' ) );
		$this->assertSame( '', $this->main->get_crop_position_label( 'unknown' ) );
	}

	/**
	 * Localized script data contains messages, crop positions, and a valid nonce.
	 *
	 * @return void
	 */
	public function test_localize_vars_returns_complete_script_configuration(): void {
		$vars = $this->main->localize_vars();

		$this->assertSame( 'Reading attachments...', $vars['reading'] );
		$this->assertSame( $this->main->get_available_crop(), $vars['crop_positions'] );
		$this->assertSame( 1, wp_verify_nonce( $vars['regen_one'], 'regen' ) );
	}
}
