<?php
/**
 * Tests for attachment and featured-image regeneration requests.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes\Tests\Admin;

use Rahe\Simple_Image_Sizes\Admin\Post;
use WP_Ajax_UnitTestCase;
use WPAjaxDieContinueException;

class PostAjaxTest extends WP_Ajax_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		new Post();
		add_filter( 'intermediate_image_sizes', '__return_empty_array' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		remove_filter( 'intermediate_image_sizes', '__return_empty_array' );
		parent::tear_down();
	}

	private function request( string $action ): array {
		$this->_last_response = '';
		$buffer_level = ob_get_level();
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $exception ) {
			// WordPress's test handler captures the JSON before ending the request.
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
		}
		$result = json_decode( $this->_last_response, true );
		$this->assertIsArray( $result );
		return $result;
	}

	private function attachment( int $author_id ): int {
		return wp_insert_attachment( [ 'post_mime_type' => 'image/jpeg', 'post_title' => 'Test image', 'post_author' => $author_id ], DIR_TESTDATA . '/images/canola.jpg' );
	}

	public function test_featured_regeneration_requires_permission_on_the_attachment_too(): void {
		$author = self::factory()->user->create( [ 'role' => 'author' ] );
		$other_author = self::factory()->user->create( [ 'role' => 'author' ] );
		$post_id = self::factory()->post->create( [ 'post_author' => $author ] );
		$attachment_id = $this->attachment( $other_author );
		update_post_meta( $post_id, '_thumbnail_id', $attachment_id );
		wp_set_current_user( $author );
		$_POST = [ 'id' => $post_id, 'nonce' => wp_create_nonce( 'sis-regenerate-featured-' . $post_id ) ];
		$this->assertTrue( current_user_can( 'edit_post', $post_id ) );
		$this->assertFalse( current_user_can( 'edit_post', $attachment_id ) );
		$this->assertArrayHasKey( 'error', $this->request( 'sis_rebuild_featured' ) );
	}

	public function test_invalid_thumbnail_selection_returns_a_json_error(): void {
		$_POST = [ 'id' => $this->attachment( get_current_user_id() ), 'nonce' => wp_create_nonce( 'regen' ), 'thumbnails' => 'invalid' ];
		$this->assertArrayHasKey( 'error', $this->request( 'sis_rebuild_image' ) );
	}

	public function test_authorized_attachment_regeneration_returns_a_result(): void {
		$_POST = [ 'id' => $this->attachment( get_current_user_id() ), 'nonce' => wp_create_nonce( 'regen' ), 'thumbnails' => [] ];
		$result = $this->request( 'sis_rebuild_image' );
		$this->assertArrayNotHasKey( 'error', $result );
		$this->assertArrayHasKey( 'time', $result );
	}

	public function test_attachment_regeneration_accepts_the_nonce_from_the_request(): void {
		$_POST = [ 'id' => $this->attachment( get_current_user_id() ), 'thumbnails' => [] ];
		$_GET = [ 'nonce' => wp_create_nonce( 'regen' ) ];
		$result = $this->request( 'sis_rebuild_image' );
		$this->assertArrayNotHasKey( 'error', $result );
		$this->assertArrayHasKey( 'time', $result );
	}

	public function test_missing_or_invalid_nonce_still_denies_regeneration(): void {
		$id = $this->attachment( get_current_user_id() );
		foreach ( [ null, 'invalid', wp_create_nonce( 'another-action' ) ] as $nonce ) {
			$_POST = [ 'id' => $id, 'thumbnails' => [] ];
			$_GET = [];
			if ( null !== $nonce ) {
				$_POST['nonce'] = $nonce;
			}
			$this->assertArrayHasKey( 'error', $this->request( 'sis_rebuild_image' ) );
		}
	}
}
