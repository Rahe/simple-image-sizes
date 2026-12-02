<?php
/**
 * Tests for post and attachment integrations.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes\Tests\Admin;

use Rahe\Simple_Image_Sizes\Admin\Post;
use WP_UnitTestCase;

/**
 * Test post editor integration.
 */
class PostTest extends WP_UnitTestCase {

	private Post $post;

	public function set_up(): void {
		parent::set_up();
		$this->post = new Post();
	}

	public function test_custom_size_labels_read_the_option_only_once(): void {
		update_option( SIS_OPTION, [ 'hero' => [ 's' => 1, 'n' => 'Hero' ], 'card' => [ 's' => 1, 'n' => 'Card' ] ] );
		$reads = 0;
		$count_reads = static function ( mixed $value ) use ( &$reads ): mixed {
			++$reads;
			return $value;
		};
		add_filter( 'option_' . SIS_OPTION, $count_reads );
		try {
			$result = ( new Post() )->add_thumbnail_name( [] );
			$this->assertSame( [ 'hero' => 'Hero', 'card' => 'Card' ], $result );
			$this->assertSame( 1, $reads );
		} finally {
			remove_filter( 'option_' . SIS_OPTION, $count_reads );
		}
	}

	public function test_imported_image_gets_regeneration_controls(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$id = wp_insert_attachment( [ 'post_mime_type' => 'import', 'post_title' => 'Imported image' ], DIR_TESTDATA . '/images/canola.jpg' );
		$fields = ( new Post() )->add_field_regenerate( [], get_post( $id ) );
		$this->assertArrayHasKey( 'sis-regenerate', $fields );
	}

	public function test_featured_image_controls_use_the_supplied_post_instead_of_the_global_post(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$post_id = self::factory()->post->create();
		$supported = post_type_supports( 'post', 'thumbnail' );
		add_post_type_support( 'post', 'thumbnail' );
		$previous_post = $GLOBALS['post'] ?? null;
		try {
			$GLOBALS['post'] = null;
			$this->assertStringContainsString( 'sis_featured_regenerate', ( new Post() )->admin_post_thumbnail_html( 'Original', $post_id ) );
		} finally {
			$GLOBALS['post'] = $previous_post;
			if ( ! $supported ) {
				remove_post_type_support( 'post', 'thumbnail' );
			}
		}
	}

	public function test_featured_image_controls_are_hidden_without_post_edit_permission(): void {
		$post_id = self::factory()->post->create();
		$supported = post_type_supports( 'post', 'thumbnail' );
		add_post_type_support( 'post', 'thumbnail' );
		$previous_post = $GLOBALS['post'] ?? null;
		try {
			$GLOBALS['post'] = get_post( $post_id );
			wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
			$this->assertSame( 'Original', ( new Post() )->admin_post_thumbnail_html( 'Original', $post_id ) );
		} finally {
			$GLOBALS['post'] = $previous_post;
			if ( ! $supported ) {
				remove_post_type_support( 'post', 'thumbnail' );
			}
		}
	}

	/**
	 * Remove options created by tests.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		delete_option( SIS_OPTION );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Only image sizes explicitly enabled for insertion are added.
	 *
	 * @return void
	 */
	public function test_add_thumbnail_name_adds_visible_custom_sizes(): void {
		update_option(
			SIS_OPTION,
			[
				'hero'    => [ 's' => 1, 'n' => 'Hero image' ],
				'card'    => [ 's' => '1' ],
				'private' => [ 's' => 0, 'n' => 'Private image' ],
			]
		);

		$result = apply_filters( 'image_size_names_choose', [ 'thumbnail' => 'Thumbnail' ] );

		$this->assertSame( 'Thumbnail', $result['thumbnail'] );
		$this->assertSame( 'Hero image', $result['hero'] );
		$this->assertSame( 'card', $result['card'] );
		$this->assertArrayNotHasKey( 'private', $result );
	}

	/**
	 * Existing size names are unchanged when no custom option exists.
	 *
	 * @return void
	 */
	public function test_add_thumbnail_name_preserves_existing_sizes_without_options(): void {
		$sizes = [ 'large' => 'Large' ];

		$this->assertSame( $sizes, $this->post->add_thumbnail_name( $sizes ) );
	}
}
