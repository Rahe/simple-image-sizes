<?php
/**
 * Integration tests for the registered image-size option.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes\Tests;

use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/** Test Settings API registration, sanitization and REST permissions. */
class SettingsTest extends WP_UnitTestCase {

	public function tear_down(): void {
		delete_option( SIS_OPTION );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function request( string $method, ?array $sizes = null ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/wp/v2/settings' );
		if ( null !== $sizes ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( [ SIS_OPTION => $sizes ] ) );
		}
		return rest_do_request( $request );
	}

	public function test_registers_object_option_with_schema_and_default(): void {
		$settings = get_registered_settings();
		$this->assertArrayHasKey( SIS_OPTION, $settings );
		$setting = $settings[ SIS_OPTION ];
		$this->assertSame( 'media', $setting['group'] );
		$this->assertSame( 'object', $setting['type'] );
		$this->assertSame( [], $setting['default'] );
		$this->assertIsCallable( $setting['sanitize_callback'] );
		$this->assertSame( [], get_option( SIS_OPTION ) );
		$schema = $setting['show_in_rest']['schema'];
		$this->assertSame( 'object', $schema['type'] );
		$this->assertSame( 'object', $schema['additionalProperties']['type'] );
		$this->assertSame( [ 'w', 'h' ], $schema['additionalProperties']['required'] );
		$this->assertFalse( $schema['additionalProperties']['additionalProperties'] );
		foreach ( [ 'w', 'h', 'c', 's', 'n', 'custom', 'theme' ] as $field ) {
			$this->assertArrayHasKey( $field, $schema['additionalProperties']['properties'] );
		}
	}

	public function test_normalizes_values_from_the_existing_media_form(): void {
		update_option( SIS_OPTION, [ 'card' => [ 'w' => '640', 'h' => '480', 'c' => 'left_top', 'n' => '<b>Card</b>', 's' => '1', 'custom' => '1' ] ] );
		$size = get_option( SIS_OPTION )['card'];
		$this->assertSame( 640, $size['w'] );
		$this->assertSame( 480, $size['h'] );
		$this->assertSame( 'left_top', $size['c'] );
		$this->assertSame( 'Card', $size['n'] );
		$this->assertSame( 1, $size['s'] );
		$this->assertSame( 1, $size['custom'] );
	}

	public function test_invalid_option_does_not_replace_saved_sizes(): void {
		$valid = [ 'card' => [ 'w' => 640, 'h' => 480 ] ];
		update_option( SIS_OPTION, $valid );
		update_option( SIS_OPTION, 'invalid' );
		$this->assertSame( $valid, get_option( SIS_OPTION ) );
	}

	public function test_normalizes_legacy_crop_and_flags_and_removes_extra_fields(): void {
		update_option( SIS_OPTION, [ 'card' => [ 'w' => 640, 'h' => 480, 'c' => '1', 's' => '0', 'theme' => '1', 'extra' => 'keep' ] ] );
		$size = get_option( SIS_OPTION )['card'];
		$this->assertTrue( $size['c'] );
		$this->assertSame( 0, $size['s'] );
		$this->assertSame( 1, $size['theme'] );
		$this->assertArrayNotHasKey( 'extra', $size );
	}

	public function test_filters_unknown_fields_without_losing_valid_definitions(): void {
		update_option( SIS_OPTION, [
			'card' => [ 'w' => 640, 'h' => 480, 'custom' => 1, 'unexpected' => [ 'nested' => true ] ],
			'hero' => [ 'w' => 1200, 'h' => 0, 'theme' => 1 ],
			'obsolete' => [ 'unexpected' => 'remove' ],
		] );
		$expected = [
			'card' => [ 'w' => 640, 'h' => 480, 'custom' => 1 ],
			'hero' => [ 'w' => 1200, 'h' => 0, 'theme' => 1 ],
		];
		$this->assertSame( $expected, get_option( SIS_OPTION ) );
		// Sanitizing the canonical value again must be a no-op.
		$this->assertFalse( update_option( SIS_OPTION, $expected ) );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertSame( $expected, $this->request( 'GET' )->get_data()[ SIS_OPTION ] );
	}

	public function test_administrator_can_read_and_replace_sizes_through_rest(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$sizes = [ 'card' => [ 'w' => 640, 'h' => 480, 'c' => 'right_bottom', 'custom' => 1 ] ];
		$response = $this->request( 'POST', $sizes );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertArrayHasKey( SIS_OPTION, $response->get_data() );
		$this->assertSame( $sizes, get_option( SIS_OPTION ) );
		$response = $this->request( 'GET' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $sizes, $response->get_data()[ SIS_OPTION ] );
		$this->assertSame( 200, $this->request( 'POST', [] )->get_status() );
		$this->assertSame( [], get_option( SIS_OPTION ) );
	}

	public function test_rest_rejects_invalid_size_fields_before_saving(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		foreach ( [
			[ 'w' => -1, 'h' => 480 ],
			[ 'w' => 640 ],
			[ 'w' => 640, 'h' => 480, 'c' => 'invalid' ],
			[ 'w' => 640, 'h' => 480, 'unexpected' => true ],
			[ 'w' => 640, 'h' => 480, 'custom' => 'invalid' ],
		] as $size ) {
			$this->assertSame( 400, $this->request( 'POST', [ 'card' => $size ] )->get_status() );
			$this->assertSame( [], get_option( SIS_OPTION ) );
		}
	}

	public function test_rest_denies_read_and_write_without_manage_options(): void {
		$sizes = [ 'card' => [ 'w' => 640, 'h' => 480 ] ];
		update_option( SIS_OPTION, $sizes );
		foreach ( [ 0, self::factory()->user->create( [ 'role' => 'editor' ] ) ] as $user_id ) {
			wp_set_current_user( $user_id );
			$status = 0 === $user_id ? 401 : 403;
			$this->assertSame( $status, $this->request( 'GET' )->get_status() );
			$this->assertSame( $status, $this->request( 'POST', [] )->get_status() );
			$this->assertSame( $sizes, get_option( SIS_OPTION ) );
		}
	}
}
