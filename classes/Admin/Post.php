<?php
namespace Rahe\Simple_Image_Sizes\Admin;

use WP_Post;
use Rahe\Simple_Image_Sizes\Admin\Main;

class Post {
	public function __construct() {

		add_filter( 'image_size_names_choose', [ $this, 'add_thumbnail_name' ] );

		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ], 11 );

		// Rebuilt the image.
		add_action( 'wp_ajax_sis_rebuild_image', [ $this, 'a_thumbnail_rebuild' ] );

		// Rebuild featured.
		add_action( 'wp_ajax_sis_rebuild_featured', [ $this, 'a_featured_rebuild' ] );

		// Add action in media row quick actions.
		add_filter( 'media_row_actions', [ $this, 'add_actions_list' ], 10, 2 );

		// Add filter for the Media single.
		add_filter( 'attachment_fields_to_edit', [ $this, 'add_field_regenerate' ], 9, 2 );

		// Media regenerate on admin featured.
		add_filter( 'admin_post_thumbnail_html', [ $this, 'admin_post_thumbnail_html' ], 10, 2 );
	}

	/**
	 * Generate HTML on the featured image size.
	 *
	 * @param string $content : the content of the post_thumbnail view.
	 * @param int    $ID : the ID of the content concerned.
	 *
	 * @return string
	 */
	public function admin_post_thumbnail_html( string $content, int $ID ): string {
		/**
		 * Allow to not display the regenerate image link
		 */
		if ( false === apply_filters( 'SIS/Admin/Post/Display_Thumbnail_Regenerate', true ) ) {
			return $content;
		}

		/**
		 * Do not display if post_Type does not support it
		 */
		if ( ! current_user_can( 'edit_post', $ID ) || ! post_type_supports( get_post_type( $ID ), 'thumbnail' ) ) {
			return $content;
		}

		$attachment_id = (int) get_post_thumbnail_id( $ID );
		if ( $attachment_id && ( ! wp_attachment_is( 'image', $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) ) ) {
			return $content;
		}

		$content .= '<span class="spinner"></span>';
		$content .= sprintf(
			"<a id='sis_featured_regenerate' data-nonce='%s' href='#' >%s</a>",
			wp_create_nonce( 'sis-regenerate-featured-' . $ID ),
			esc_html__( 'Regenerate image sizes', 'simple-image-sizes' )
		);
		$content .= '<div class="sis_message"></div>';

		return $content;
	}

	/**
	 * Rebuild the image size of a content featured image
	 */
	public function a_featured_rebuild(): void {

		// Get the thumbnails.
		$id = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		// Check the nonce and capability on the post.
		if ( ! $id || ! check_ajax_referer( 'sis-regenerate-featured-' . $id, 'nonce', false ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json( [ 'error' => __( 'Trying to cheat?', 'simple-image-sizes' ) ] );
		}

		$attachment_id = (int) get_post_thumbnail_id( $id );

		if ( ! $attachment_id || ! wp_attachment_is( 'image', $attachment_id ) ) {
			wp_send_json( [ 'error' => __( 'There is no media attached to this content.', 'simple-image-sizes' ) ] );
		}

		if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
			wp_send_json( [ 'error' => __( 'Trying to cheat?', 'simple-image-sizes' ) ] );
		}

		wp_send_json( Main::thumbnail_rebuild( $attachment_id ) );
	}

	/**
	 * Register javascripts and css.
	 *
	 * @access public
	 *
	 * @param string $hook_suffix : the hook for the current page.
	 *
	 * @author Nicolas Juen
	 */
	public function enqueue_assets( string $hook_suffix = '' ): void {
		if ( '' === $hook_suffix ) {
			return;
		}

		/**
		 * Enqueue the assets for the featured image only on the edit pages and the post types that supports it
		 */
		if ( in_array(
			$hook_suffix,
			[
				'post-new.php',
				'post.php',
			],
			true
		) && post_type_supports( get_post_type( get_post() ), 'thumbnail' ) ) {
				// Add javascript.
				wp_enqueue_script( 'sis_js' );
		}

		if ( 'upload.php' === $hook_suffix || ( 'post.php' === $hook_suffix && isset( $_GET['post'] ) && isset( $_GET['action'] ) && 'edit' === $_GET['action'] ) ) {
			// Add javascript.
			wp_enqueue_script( 'sis_js' );

			// Add underscore template.
			add_action( 'admin_footer', [ Main::class, 'add_template' ] );
		}
	}

	/**
	 * Rebuild the image
	 *
	 * @access public
	 * @return void
	 * @author Nicolas Juen
	 */
	public function a_thumbnail_rebuild(): void {

		// Get the thumbnails.
		$thumbnails = $_POST['thumbnails'] ?? null;

		// Check the nonce.
		if ( ! check_ajax_referer( 'regen', 'nonce', false ) ) {
			wp_send_json( [ 'error' => __( 'Trying to cheat?', 'simple-image-sizes' ) ] );
		}

		// Get the id.
		$id = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || ! wp_attachment_is( 'image', $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json( [ 'error' => __( 'Trying to cheat?', 'simple-image-sizes' ) ] );
		}
		if ( null !== $thumbnails && ! is_array( $thumbnails ) ) {
			wp_send_json( [ 'error' => __( 'Invalid image-size selection.', 'simple-image-sizes' ) ] );
		}
		wp_send_json( Main::thumbnail_rebuild( $id, $thumbnails ) );
	}

	/**
	 * Add the thumbnail name in the post insertion, based on new WP filter
	 *
	 * @access public
	 *
	 * @param array $sizes : the sizes.
	 *
	 * @return array
	 * @since 2.3
	 * @author Nicolas Juen
	 * @author radeno based on this post : http://www.wpmayor.com/wordpress-hacks/how-to-add-custom-image-sizes-to-wordpress-uploader/
	 */
	public function add_thumbnail_name( array $sizes ): array {
		$sizes_custom = get_option( SIS_OPTION, [] );
		if ( ! is_array( $sizes_custom ) ) {
			return $sizes;
		}
		foreach ( $sizes_custom as $name => $size ) {
			if ( ! is_array( $size ) || 1 !== (int) ( $size['s'] ?? 0 ) ) {
				continue;
			}
			$sizes[ $name ] = ! empty( $size['n'] ) && is_string( $size['n'] ) ? $size['n'] : (string) $name;
		}
		return $sizes;
	}


	/**
	 * Add action in media row
	 *
	 * @since 2.2
	 * @access public
	 *
	 * @param array    $actions : array of actions and content to display.
	 * @param \WP_Post $object : the WordPress object for the actions.
	 *
	 * @return array  $actions
	 * @author Nicolas Juen
	 */
	public function add_actions_list( array $actions, WP_Post $object ): array {
		if ( ! wp_attachment_is( 'image', $object ) || ! current_user_can( 'edit_post', $object->ID ) ) {
			return $actions;
		}

		// Add action for regeneration.
		$actions['sis-regenerate'] = sprintf( "<a href='#' data-id='%s' class='sis-regenerate-one'>%s</a>", esc_attr( $object->ID ), esc_html__( 'Regenerate thumbnails', 'simple-image-sizes' ) );

		// Return actions.
		return $actions;
	}


	/**
	 * Get a thumbnail name from its slug
	 *
	 * @access public
	 *
	 * @param array    $fields : the fields of the media.
	 * @param \WP_Post $post : the post object.
	 *
	 * @return array
	 * @since 2.3.1
	 * @author Nicolas Juen
	 */
	public function add_field_regenerate( array $fields, WP_Post $post ): array {
		// Check this is an image.
		if ( ! wp_attachment_is( 'image', $post ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $fields;
		}

		$fields['sis-regenerate'] = [
			'label'         => __( 'Regenerate Thumbnails', 'simple-image-sizes' ),
			'input'         => 'html',
			'html'          => sprintf(
				'
			<input type="button" data-id="%s" class="button title sis-regenerate-one" value="%s" />
			<span class="spinner"></span>
			<span class="title"><em></em></span>
			<input type="hidden" class="regen" value="%s" />',
				esc_attr( $post->ID ),
				esc_attr__( 'Regenerate Thumbnails', 'simple-image-sizes' ),
				wp_create_nonce( 'regen' )
			),
			'show_in_edit'  => true,
			'show_in_modal' => false,
		];

		return $fields;
	}
}
