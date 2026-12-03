<?php
/**
 * Tests for shared crop behavior used by the admin UI and WordPress.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes\Tests;

use Rahe\Simple_Image_Sizes\ImageSizeDefinition;
use WP_UnitTestCase;

class ImageSizeDefinitionTest extends WP_UnitTestCase {

	public function test_crop_choices_are_labeled_and_accepted_by_the_schema(): void {
		$definition = new ImageSizeDefinition();
		$choices = $definition->crop_choices();
		$this->assertCount( 11, $choices );
		$this->assertSame( 'No', $choices[0] );
		$this->assertSame( 'Yes', $choices[1] );
		$this->assertSame( 'Right bottom', $choices['right_bottom'] );
		$schema = $definition->option_schema();
		foreach ( $choices as $crop => $label ) {
			$this->assertNotSame( '', $label );
			$this->assertTrue( rest_validate_value_from_schema( [ 'card' => [ 'w' => 100, 'h' => 100, 'c' => $crop ] ], $schema ) );
		}
	}

	public function test_crop_conversion_preserves_positions_and_normalizes_legacy_flags(): void {
		$definition = new ImageSizeDefinition();
		foreach ( [
			[ 'left_top', [ 'left', 'top' ] ],
			[ [ 'right', 'bottom' ], [ 'right', 'bottom' ] ],
			[ '1', true ], [ true, true ], [ '0', false ], [ false, false ],
			[ 'unknown', false ], [ [ 'outside', 'middle' ], false ],
		] as $case ) {
			$this->assertSame( $case[1], $definition->to_wordpress_crop( $case[0] ) );
		}
	}

	public function test_crop_labels_support_boolean_and_positioned_values(): void {
		$definition = new ImageSizeDefinition();
		$this->assertSame( 'No', $definition->crop_label( false ) );
		$this->assertSame( 'Yes', $definition->crop_label( true ) );
		$this->assertSame( 'Right bottom', $definition->crop_label( [ 'right', 'bottom' ] ) );
		$this->assertSame( 'Left top', $definition->crop_label( 'left_top' ) );
		$this->assertSame( '', $definition->crop_label( 'unknown' ) );
	}
}
