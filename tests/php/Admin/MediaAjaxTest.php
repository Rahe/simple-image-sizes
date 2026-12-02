<?php
/**
 * Tests for image-size AJAX export and saving.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes\Tests\Admin;

use Rahe\Simple_Image_Sizes\Admin\Media;
use Rahe\Simple_Image_Sizes\ImageSizeDefinition;
use WP_Ajax_UnitTestCase;
use WPAjaxDieContinueException;
use WPAjaxDieStopException;

class MediaAjaxTest extends WP_Ajax_UnitTestCase {

	private array $original_sizes = [];

	public function set_up(): void {
		parent::set_up();
		$this->original_sizes = wp_get_additional_image_sizes();
		$definition = new ImageSizeDefinition();
		new Media( $definition );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		$GLOBALS['_wp_additional_image_sizes'] = $this->original_sizes;
		delete_option( SIS_OPTION );
		parent::tear_down();
	}

	private function request( string $action ): string {
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $exception ) {
			// WordPress's test handler captures output before stopping the request.
		}
		return $this->_last_response;
	}

	public function test_export_returns_html_escaped_copyable_php(): void {
		add_image_size( 'sis-export', 400, 300, [ 'left', 'top' ] );
		$output = $this->request( 'sis_get_sizes' );
		$this->assertStringContainsString( esc_html( "add_image_size( 'sis-export', 400, 300, [\"left\",\"top\"] );" ), $output );
		$this->assertStringContainsString( '<br', $output );
		$this->assertStringNotContainsString( "add_image_size( 'thumbnail',", html_entity_decode( $output, ENT_QUOTES ) );
	}

	public function test_export_denies_users_without_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->expectException( WPAjaxDieStopException::class );
		$this->expectExceptionMessage( '0' );
		$this->request( 'sis_get_sizes' );
	}

	public function test_ajax_save_preserves_the_selected_crop_position(): void {
		$_POST = [
			'nonce' => wp_create_nonce( 'add_size' ),
			'name' => 'sis-export',
			'width' => 400,
			'height' => 300,
			'crop' => 'left_top',
		];
		$this->assertSame( '1', $this->request( 'sis_add_size' ) );
		$this->assertSame( 'left_top', get_option( SIS_OPTION )['sis-export']['c'] );
	}

	public function test_ajax_save_accepts_the_nonce_from_the_request(): void {
		$_POST = [ 'name' => 'sis-export', 'width' => 400, 'height' => 300 ];
		$_GET = [ 'nonce' => wp_create_nonce( 'add_size' ) ];
		$this->assertSame( '1', $this->request( 'sis_add_size' ) );
		$this->assertArrayHasKey( 'sis-export', get_option( SIS_OPTION ) );
	}
	public function test_exports_dimensions_and_boolean_or_positioned_crops(): void {
		add_image_size( 'sis-soft', 640, 0, false );
		add_image_size( 'sis-hard', 320, 240, true );
		add_image_size( 'sis-positioned', 400, 300, [ 'left', 'top' ] );
		$code = html_entity_decode( strip_tags( $this->request( 'sis_get_sizes' ) ), ENT_QUOTES, 'UTF-8' );
		$this->assertStringContainsString( "add_image_size( 'sis-soft', 640, 0, false );", $code );
		$this->assertStringContainsString( "add_image_size( 'sis-hard', 320, 240, true );", $code );
		$this->assertStringContainsString( "add_image_size( 'sis-positioned', 400, 300, [\"left\",\"top\"] );", $code );
		$this->assertStringNotContainsString( "add_image_size( 'thumbnail',", $code );
		$this->assertStringNotContainsString( "add_image_size( 'medium',", $code );
		$this->assertStringNotContainsString( "add_image_size( 'large',", $code );
		$this->assertStringContainsString( "add_image_size( 'medium_large',", $code );
	}

	public function test_omits_sizes_disabled_by_zero_dimensions(): void {
		add_image_size( 'sis-disabled', 0, 0 );
		$this->assertStringNotContainsString( 'sis-disabled', html_entity_decode( strip_tags( $this->request( 'sis_get_sizes' ) ), ENT_QUOTES, 'UTF-8' ) );
	}
}
