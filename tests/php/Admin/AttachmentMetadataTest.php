<?php
/**
 * Tests for attachment metadata regeneration.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes\Tests\Admin;

use Rahe\Simple_Image_Sizes\Admin\Main;
use WP_UnitTestCase;

/**
 * Test attachment metadata preservation.
 */
class AttachmentMetadataTest extends WP_UnitTestCase {

	public function test_unsupported_media_returns_unmodified_metadata_without_generation_filter(): void {
		$attachment_id = $this->create_image_attachment();
		$original = [
			'file' => 'canola.jpg',
			'sizes' => [ 'keep' => [ 'file' => 'canola-kept.jpg', 'width' => 100, 'height' => 100 ] ],
		];
		wp_update_attachment_metadata( $attachment_id, $original );
		$calls = 0;
		$filter = static function ( array $metadata ) use ( &$calls ): array {
			++$calls;
			$metadata['generated'] = true;
			return $metadata;
		};
		add_filter( 'wp_generate_attachment_metadata', $filter );
		try {
			// An image attachment whose supplied file cannot be processed.
			$this->assertSame( $original, Main::wp_generate_attachment_metadata_custom( $attachment_id, __FILE__ ) );
			// A non-image attachment, even if its supplied file is a valid image.
			wp_update_post( [ 'ID' => $attachment_id, 'post_mime_type' => 'application/pdf' ] );
			$this->assertSame( $original, Main::wp_generate_attachment_metadata_custom( $attachment_id, get_attached_file( $attachment_id ) ) );
			$this->assertSame( 0, $calls );
		} finally {
			remove_filter( 'wp_generate_attachment_metadata', $filter );
		}
	}

	public function test_regeneration_recognizes_imported_images_by_their_file_type(): void {
		$attachment_id = $this->create_image_attachment();
		wp_update_post( [ 'ID' => $attachment_id, 'post_mime_type' => 'import' ] );
		add_filter( 'intermediate_image_sizes', '__return_empty_array' );
		$file = get_attached_file( $attachment_id );
		$dimensions = wp_getimagesize( $file );
		$result = Main::wp_generate_attachment_metadata_custom( $attachment_id, $file, [] );
		$this->assertArrayHasKey( 'width', $result );
		$this->assertSame( $dimensions[0], $result['width'] );
		$this->assertSame( $dimensions[1], $result['height'] );
	}

	public function test_regeneration_passes_positioned_crop_to_the_size_filter(): void {
		$attachment_id = $this->create_image_attachment();
		add_image_size( 'sis-test-position', 200, 100, [ 'left', 'top' ] );
		$captured = [];
		$capture = static function ( array $sizes ) use ( &$captured ): array {
			$captured = $sizes;
			return [];
		};
		add_filter( 'intermediate_image_sizes_advanced', $capture );
		try {
			Main::wp_generate_attachment_metadata_custom( $attachment_id, get_attached_file( $attachment_id ) );
			$this->assertSame( [ 'left', 'top' ], $captured['sis-test-position']['crop'] );
		} finally {
			remove_filter( 'intermediate_image_sizes_advanced', $capture );
			remove_image_size( 'sis-test-position' );
		}
	}

	/**
	 * Remove filters installed by tests.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'intermediate_image_sizes' );
		parent::tear_down();
	}

	/**
	 * Full regeneration replaces sizes while preserving attachment-level data.
	 *
	 * @return void
	 */
	public function test_full_regeneration_preserves_attachment_level_metadata() {
		$attachment_id = $this->create_image_attachment();
		$metadata      = [
			'file'           => '2026/08/canola.jpg',
			'width'          => 640,
			'height'         => 480,
			'filesize'       => 123456,
			'original_image' => 'canola-original.jpg',
			'sizes'          => [
				'old-size' => [ 'file' => 'canola-old.jpg', 'width' => 100, 'height' => 100 ],
			],
		];
		wp_update_attachment_metadata( $attachment_id, $metadata );
		add_filter( 'intermediate_image_sizes', '__return_empty_array' );

		$result = Main::wp_generate_attachment_metadata_custom(
			$attachment_id,
			get_attached_file( $attachment_id )
		);

		$this->assertSame( 123456, $result['filesize'] );
		$this->assertSame( 'canola-original.jpg', $result['original_image'] );
		$this->assertArrayNotHasKey( 'sizes', $result );
	}

	/**
	 * Selective regeneration keeps sizes that were not requested.
	 *
	 * @return void
	 */
	public function test_selective_regeneration_keeps_existing_sizes() {
		$attachment_id = $this->create_image_attachment();
		$existing_sizes = [
			'keep-me' => [ 'file' => 'canola-kept.jpg', 'width' => 100, 'height' => 100 ],
		];
		wp_update_attachment_metadata(
			$attachment_id,
			[
				'file'  => '2026/08/canola.jpg',
				'sizes' => $existing_sizes,
			]
		);
		add_filter( 'intermediate_image_sizes', '__return_empty_array' );

		$result = Main::wp_generate_attachment_metadata_custom(
			$attachment_id,
			get_attached_file( $attachment_id ),
			[]
		);

		$this->assertSame( $existing_sizes, $result['sizes'] );
	}

	/**
	 * Create an attachment backed by a WordPress test image.
	 *
	 * @return int
	 */
	private function create_image_attachment() {
		$file = DIR_TESTDATA . '/images/canola.jpg';
		$id   = wp_insert_attachment(
			[
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Canola',
				'post_status'    => 'inherit',
			],
			$file
		);

		$this->assertIsInt( $id );
		$this->assertGreaterThan( 0, $id );

		return $id;
	}
}
