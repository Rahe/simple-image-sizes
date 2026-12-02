<?php
/**
 * Integration tests for image-size abilities.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes\Tests;

use Rahe\Simple_Image_Sizes\ImageSizeDefinition;
use WP_Ability;
use WP_Error;
use WP_UnitTestCase;

/**
 * Exercise the public Abilities API, including its validation and permissions.
 */
class AbilitiesTest extends WP_UnitTestCase {

	/** @var array Image sizes before each test. */
	private ?array $original_sizes = null;

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API is not available on this WordPress version.' );
		}

		$this->original_sizes = wp_get_additional_image_sizes();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		if ( null !== $this->original_sizes ) {
			$GLOBALS['_wp_additional_image_sizes'] = $this->original_sizes;
		}
		delete_option( SIS_OPTION );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/** Get an ability and fail clearly when it has not been registered. */
	private function ability( string $action ): WP_Ability {
		$ability = wp_get_ability( 'simple-image-sizes/' . $action );
		$this->assertNotNull( $ability, 'Missing ability: ' . $action );
		return $ability;
	}

	private function create_size( array $overrides = [] ): array|WP_Error {
		return $this->ability( 'create-size' )->execute(
			array_merge( [ 'name' => 'sis-test', 'width' => 640, 'height' => 480 ], $overrides )
		);
	}

	public function test_registers_four_discoverable_abilities(): void {
		foreach ( [ 'list-sizes', 'create-size', 'update-size', 'delete-size' ] as $action ) {
			$ability = $this->ability( $action );
			$this->assertTrue( $ability->get_meta()['show_in_rest'] );
		}
	}

	public function test_lists_core_and_theme_sizes(): void {
		add_image_size( 'sis-theme', 900, 400, [ 'right', 'bottom' ] );
		$result = $this->ability( 'list-sizes' )->execute();
		$this->assertIsArray( $result );
		$sizes = array_column( $result, null, 'name' );
		$this->assertSame( 'core', $sizes['thumbnail']['source'] );
		$this->assertSame( 'registered', $sizes['sis-theme']['source'] );
		$this->assertSame( 'right_bottom', $sizes['sis-theme']['crop'] );
	}

	public function test_creates_persistent_size_and_registers_it_immediately(): void {
		$result = $this->create_size( [ 'crop' => 'left_top', 'label' => 'Card', 'show_in_editor' => true ] );
		$this->assertIsArray( $result );
		$this->assertSame( 'custom', $result['source'] );
		$this->assertSame( 640, $result['width'] );
		$this->assertSame( 'Card', $result['label'] );
		$this->assertTrue( $result['show_in_editor'] );
		$this->assertSame( 'left_top', get_option( SIS_OPTION )['sis-test']['c'] );
		$this->assertSame( [ 'left', 'top' ], wp_get_additional_image_sizes()['sis-test']['crop'] );
		remove_image_size( 'sis-test' );
		( new \Rahe\Simple_Image_Sizes\Main( new ImageSizeDefinition() ) )->after_setup_theme();
		$this->assertSame( 640, wp_get_additional_image_sizes()['sis-test']['width'] );
	}

	public function test_accepts_one_unbounded_dimension_and_boolean_crop(): void {
		$result = $this->create_size( [ 'width' => 0, 'crop' => true ] );
		$this->assertIsArray( $result );
		$this->assertSame( 0, $result['width'] );
		$this->assertTrue( $result['crop'] );
	}

	public function test_rejects_collisions_without_changing_storage(): void {
		add_image_size( 'sis-test', 100, 100 );
		$this->assertWPError( $this->create_size() );
		$this->assertSame( [], get_option( SIS_OPTION ) );
	}

	public function test_partial_update_preserves_other_fields_and_other_sizes(): void {
		$this->create_size( [ 'crop' => 'right_bottom', 'label' => 'Card', 'show_in_editor' => true ] );
		$this->create_size( [ 'name' => 'sis-other' ] );
		$result = $this->ability( 'update-size' )->execute( [ 'name' => 'sis-test', 'width' => 800 ] );
		$this->assertIsArray( $result );
		$this->assertSame( 800, $result['width'] );
		$this->assertSame( 480, $result['height'] );
		$this->assertSame( 'right_bottom', $result['crop'] );
		$this->assertSame( 'Card', $result['label'] );
		$this->assertTrue( $result['show_in_editor'] );
		$this->assertArrayHasKey( 'sis-other', get_option( SIS_OPTION ) );
		$this->assertSame( $result, $this->ability( 'update-size' )->execute( [ 'name' => 'sis-test', 'width' => 800 ] ) );
	}

	public function test_updates_theme_size_as_override_but_refuses_deleting_it(): void {
		add_image_size( 'sis-theme', 900, 400, true );
		$result = $this->ability( 'update-size' )->execute( [ 'name' => 'sis-theme', 'height' => 600 ] );
		$this->assertIsArray( $result );
		$this->assertSame( 'override', $result['source'] );
		$this->assertSame( 900, $result['width'] );
		$this->assertSame( 600, $result['height'] );
		$this->assertWPError( $this->ability( 'delete-size' )->execute( [ 'name' => 'sis-theme' ] ) );
	}

	public function test_deletes_only_target_custom_definition(): void {
		$this->create_size();
		$this->create_size( [ 'name' => 'sis-other' ] );
		$result = $this->ability( 'delete-size' )->execute( [ 'name' => 'sis-test' ] );
		$this->assertSame( [ 'name' => 'sis-test', 'deleted' => true ], $result );
		$this->assertFalse( has_image_size( 'sis-test' ) );
		$this->assertArrayNotHasKey( 'sis-test', get_option( SIS_OPTION ) );
		$this->assertArrayHasKey( 'sis-other', get_option( SIS_OPTION ) );
	}

	public function test_refuses_missing_sizes_and_core_mutations(): void {
		foreach ( [ 'update-size', 'delete-size' ] as $action ) {
			foreach ( [ 'sis-missing', 'thumbnail', 'medium', 'medium_large', 'large', 'full' ] as $name ) {
				$input = [ 'name' => $name ];
				if ( 'update-size' === $action ) {
					$input['width'] = 200;
				}
				$this->assertWPError( $this->ability( $action )->execute( $input ) );
			}
		}
		$this->assertWPError( $this->create_size( [ 'name' => 'full' ] ) );
	}

	public function test_validates_inputs_before_writing(): void {
		foreach ( [
			[ 'name' => '' ],
			[ 'name' => 'Invalid Name' ],
			[ 'name' => '123' ],
			[ 'width' => -1 ],
			[ 'height' => 'bad' ],
			[ 'width' => 0, 'height' => 0 ],
			[ 'width' => '0', 'height' => '0' ],
			[ 'crop' => 'left_invalid' ],
			[ 'unexpected' => true ],
		] as $input ) {
			$this->assertWPError( $this->create_size( $input ) );
			$this->assertSame( [], get_option( SIS_OPTION ) );
		}
		$this->assertWPError( $this->ability( 'create-size' )->execute( [ 'name' => 'sis-test' ] ) );
	}

	public function test_rejects_zero_dimensions_after_partial_update(): void {
		$this->create_size( [ 'width' => 0 ] );
		$this->assertWPError( $this->ability( 'update-size' )->execute( [ 'name' => 'sis-test', 'height' => 0 ] ) );
		$this->assertSame( 480, get_option( SIS_OPTION )['sis-test']['h'] );
	}

	public function test_sanitizes_labels_and_removes_unknown_legacy_fields(): void {
		// Simulate an option stored before unknown fields were filtered.
		update_option( SIS_OPTION, [ 'sis-test' => [ 'custom' => 1, 'w' => 200, 'h' => 100 ] ] );
		$inject_legacy_field = static function ( mixed $value ): mixed {
			$value['sis-test']['extra'] = 'remove';
			return $value;
		};
		add_filter( 'pre_update_option_' . SIS_OPTION, $inject_legacy_field );
		try {
			update_option( SIS_OPTION, [ 'sis-test' => [ 'custom' => 1, 'w' => 200, 'h' => 100, 'c' => '1', 's' => '1', 'n' => 'Old' ] ] );
		} finally {
			remove_filter( 'pre_update_option_' . SIS_OPTION, $inject_legacy_field );
		}
		$this->assertSame( 'remove', get_option( SIS_OPTION )['sis-test']['extra'] );
		( new \Rahe\Simple_Image_Sizes\Main( new ImageSizeDefinition() ) )->after_setup_theme();
		$result = $this->ability( 'update-size' )->execute( [ 'name' => 'sis-test', 'label' => '<b>Card</b>' ] );
		$this->assertIsArray( $result );
		$this->assertSame( 'Card', $result['label'] );
		$this->assertTrue( $result['crop'] );
		$this->assertTrue( $result['show_in_editor'] );
		$this->assertArrayNotHasKey( 'extra', get_option( SIS_OPTION )['sis-test'] );
	}

	public function test_option_and_abilities_accept_the_same_crop_positions(): void {
		$option_schema = get_registered_settings()[ SIS_OPTION ]['show_in_rest']['schema'];
		$ability = $this->ability( 'create-size' );
		foreach ( [ false, true, 'left_top', 'left_center', 'left_bottom', 'center_top', 'center_center', 'center_bottom', 'right_top', 'right_center', 'right_bottom' ] as $crop ) {
			$this->assertTrue( rest_validate_value_from_schema( [ 'card' => [ 'w' => 640, 'h' => 480, 'c' => $crop ] ], $option_schema ) );
			$this->assertTrue( $ability->validate_input( [ 'name' => 'card', 'width' => 640, 'height' => 480, 'crop' => $crop ] ) );
		}
	}

	public function test_denies_anonymous_and_editor_for_every_ability(): void {
		$this->create_size();
		$before = get_option( SIS_OPTION );
		foreach ( [ 0, self::factory()->user->create( [ 'role' => 'editor' ] ) ] as $user_id ) {
			wp_set_current_user( $user_id );
			$this->assertWPError( $this->ability( 'list-sizes' )->execute() );
			$this->assertWPError( $this->create_size( [ 'name' => 'sis-denied' ] ) );
			$this->assertWPError( $this->ability( 'update-size' )->execute( [ 'name' => 'sis-test', 'width' => 200 ] ) );
			$this->assertWPError( $this->ability( 'delete-size' )->execute( [ 'name' => 'sis-test' ] ) );
			$this->assertSame( $before, get_option( SIS_OPTION ) );
		}
	}

	public function test_rest_execution_creates_size(): void {
		$request = new \WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/simple-image-sizes/create-size/run' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'input' => [ 'name' => 'sis-test', 'width' => 400, 'height' => 300 ] ] ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'sis-test', $response->get_data()['name'] );
	}

	public function test_rest_methods_for_listing_updating_and_deleting(): void {
		$this->create_size();
		foreach ( [
			[ 'GET', 'list-sizes', null ],
			[ 'POST', 'update-size', [ 'name' => 'sis-test', 'width' => 800 ] ],
			[ 'DELETE', 'delete-size', [ 'name' => 'sis-test' ] ],
		] as $case ) {
			$request = new \WP_REST_Request( $case[0], '/wp-abilities/v1/abilities/simple-image-sizes/' . $case[1] . '/run' );
			if ( 'DELETE' === $case[0] ) {
				$request->set_query_params( [ 'input' => $case[2] ] );
			} elseif ( null !== $case[2] ) {
				$request->set_header( 'content-type', 'application/json' );
				$request->set_body( wp_json_encode( [ 'input' => $case[2] ] ) );
			}
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		}
	}
}
