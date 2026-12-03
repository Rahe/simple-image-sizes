<?php
namespace Rahe\Simple_Image_Sizes\Admin;

use Rahe\Simple_Image_Sizes\ImageSizeDefinition;

class Main {

	private ImageSizeDefinition $definition;

	/**
	 * @param ImageSizeDefinition $definition Shared image-size rules.
	 */
	public function __construct( ImageSizeDefinition $definition ) {
		$this->definition = $definition;
		add_action( 'admin_init', [ $this, 'register_assets' ] );
	}

	/**
	 * Register all the assets for the admin
	 */
	public function register_assets(): void {
		// Add javascript.
		wp_register_script(
			'sis_js',
			SIS_URL . 'assets/dist/index.js',
			[
				'jquery',
				'jquery-ui-button',
				'jquery-ui-progressbar',
				'underscore',
			],
			SIS_VERSION
		);

		// Add javascript translations.
		wp_localize_script( 'sis_js', 'sis', $this->localize_vars() );

		// Add CSS.
		wp_enqueue_style( 'sis_css', SIS_URL . 'assets/dist/index.css', [], SIS_VERSION );
	}


	/**
	 * Localize the var for javascript
	 *
	 * @access public
	 * @return array
	 * @author Nicolas Juen
	 */
	public function localize_vars(): array {
		return array(
			'reading'            => __( 'Reading attachments...', 'simple-image-sizes' ),
			'maximumWidth'       => __( 'Maximum width', 'simple-image-sizes' ),
			'maximumHeight'      => __( 'Maximum height', 'simple-image-sizes' ),
			'crop'               => __( 'Crop', 'simple-image-sizes' ),
			'tr'                 => __( 'yes', 'simple-image-sizes' ),
			'fl'                 => __( 'no', 'simple-image-sizes' ),
			'show'               => __( 'Show in post insertion?', 'simple-image-sizes' ),
			'of'                 => __( ' of ', 'simple-image-sizes' ),
			'or'                 => __( ' or ', 'simple-image-sizes' ),
			'beforeEnd'          => __( ' before the end.', 'simple-image-sizes' ),
			'deleteImage'        => __( 'Delete', 'simple-image-sizes' ),
			'noMedia'            => __( 'No media on your site to regenerate!', 'simple-image-sizes' ),
			'regenerating'       => __( 'Regenerating ', 'simple-image-sizes' ),
			'regenerate'         => __( 'Regenerate ', 'simple-image-sizes' ),
			'validate'           => __( 'Validate image size name', 'simple-image-sizes' ),
			'done'               => __( 'Done.', 'simple-image-sizes' ),
			'size'               => __( 'Size', 'simple-image-sizes' ),
			'notOriginal'        => __( 'Don\'t use the basic WordPress thumbnail size name, use the form above to edit them', 'simple-image-sizes' ),
			'alreadyPresent'     => __( 'This size is already registered, edit it instead of recreating it.', 'simple-image-sizes' ),
			'confirmDelete'      => __( 'Do you really want to delete this size?', 'simple-image-sizes' ),
			'update'             => __( 'Update', 'simple-image-sizes' ),
			'ajaxErrorHandler'   => __( 'Error requesting page', 'simple-image-sizes' ),
			'messageRegenerated' => __( 'images have been regenerated!', 'simple-image-sizes' ),
			'validateButton'     => __( 'Validate', 'simple-image-sizes' ),
			'startedAt'          => __( ' started at', 'simple-image-sizes' ),
			'customName'         => __( 'Public name', 'simple-image-sizes' ),
			'finishedAt'         => __( ' finished at:', 'simple-image-sizes' ),
			'phpError'           => __( 'Error during PHP processing; make sure there are no PHP errors on the page', 'simple-image-sizes' ),
			'notSaved'           => __( 'All the sizes you have modified are not saved, continue anyway?', 'simple-image-sizes' ),

			/*
			 * translators: %s is the number of seconds for the image generation.
			 */
			'soloRegenerated'    => __( 'This image has been regenerated in %s seconds', 'simple-image-sizes' ),
			'crop_positions'     => $this->get_available_crop(),
			'regen_one'          => wp_create_nonce( 'regen' ),
		);
	}

	/**
	 * Rebuild the given attribute with the given thumbnails
	 *
	 * @param int   $att_id : The attachment_id.
	 * @param array $thumbnails : the thumbnails to re-generate.
	 *
	 * @return array
	 * @author Nicolas Juen
	 */
	public static function thumbnail_rebuild( int $att_id, ?array $thumbnails = null ): array {
		// Time a the beginning.
		timer_start();

		// Check ID.
		if ( (int) $att_id <= 0 ) {
			return [
				'time'  => timer_stop( false, 4 ),
				'error' => __( 'No id given in POST datas.', 'simple-image-sizes' ),
			];
		}

		// Get the path.
		$fullsizepath = get_attached_file( $att_id );

		// Regen the attachment.
		if ( false !== $fullsizepath && file_exists( $fullsizepath ) ) {
			if ( false === wp_update_attachment_metadata( $att_id, self::wp_generate_attachment_metadata_custom( $att_id, $fullsizepath, $thumbnails ) ) ) {
				return [
					'src'     => wp_get_attachment_thumb_url( $att_id ),
					'time'    => timer_stop( false, 4 ),
					'message' => sprintf(
						/*
						 * Translators: First element is link to the attachment admin edit, second the title of the attachment
						 */
						__( 'This file already exists in this size and have not been regenerated:<br/><a target="_blank" href="%1$s" >%2$s</a>', 'simple-image-sizes' ),
						get_edit_post_link( $att_id ),
						get_the_title( $att_id )
					),
				];
			}
		} else {
			return [
				'src'   => wp_get_attachment_thumb_url( $att_id ),
				'time'  => timer_stop( false, 4 ),
				'error' => sprintf(
					/*
					* Translators: First element is link to the attachment admin edit, second the title of the attachment
					*/
					__( 'This file does not exist and has not been regenerated:<br/><a target="_blank" href="%1$s" >%2$s</a>', 'simple-image-sizes' ),
					get_edit_post_link( $att_id ),
					get_the_title( $att_id )
				),
			];
		}

		// Display the attachment url for feedback.
		return [
			'time'  => timer_stop( false, 4 ),
			'src'   => wp_get_attachment_thumb_url( $att_id ),
			'title' => get_the_title( $att_id ),
		];
	}

	/**
	 * Include the javascript template
	 *
	 * @return bool
	 */
	public static function add_template(): bool {
		global $pagenow;
		if ( 'options-media.php' !== $pagenow ) {
			return false;
		}

		if ( is_file( SIS_DIR . '/templates/admin-js.html' ) ) {
			include SIS_DIR . '/templates/admin-js.html';
		}

		return true;
	}

	/**
	 * Get all the available cropping
	 *
	 * @return array
	 *
	 * @author Nicolas Juen
	 */
	public function get_available_crop(): array {
		return $this->definition->crop_choices();
	}

	/**
	 * Check if the crop is available
	 *
	 * @param mixed $crop_position : the crop position slug.
	 *
	 * @return bool
	 * @author Nicolas Juen
	 */
	public function is_crop_position( mixed $crop_position ): bool {
		$crops = $this->get_available_crop();

		return is_bool( $crop_position ) ? $crop_position : ( ( is_string( $crop_position ) || is_int( $crop_position ) ) && isset( $crops[ $crop_position ] ) );
	}

	/**
	 * Return the crop position label from the slug
	 *
	 * @param mixed $crop_position : the crop position slug.
	 *
	 * @return string
	 * @author Nicolas Juen
	 */
	public function get_crop_position_label( mixed $crop_position ): string {
		return $this->is_crop_position( $crop_position ) ? $this->definition->crop_label( $crop_position ) : '';
	}

	/**
	 * Generate post thumbnail attachment meta data.
	 *
	 * @since 2.1.0
	 *
	 * @param int $attachment_id : Attachment Id to process.
	 * @param string $file : Filepath of the Attached image.
	 *
	 * @param null|array $thumbnails : thumbnails to regenerate, if null all
	 *
	 * @return array Metadata for attachment.
	 */
	public static function wp_generate_attachment_metadata_custom( int $attachment_id, string $file, ?array $thumbnails = null ): array {
		$meta_datas = wp_get_attachment_metadata( $attachment_id, true );
		$metadata   = is_array( $meta_datas ) ? $meta_datas : [];

		if ( ! wp_attachment_is( 'image', $attachment_id ) || ! file_is_displayable_image( $file ) ) {
			return $metadata;
		}

		// Preserve attachment-level metadata, including companion files introduced by WordPress 7.1.
		// A full rebuild should only replace the registered image sub-sizes.
		if ( ! is_array( $thumbnails ) ) {
			unset( $metadata['sizes'] );
		}

		$imagesize                  = getimagesize( $file );
		$metadata['width']          = $imagesize[0];
		$metadata['height']         = $imagesize[1];
		list( $uwidth, $uheight )   = wp_constrain_dimensions( $metadata['width'], $metadata['height'], 128, 96 );
		$metadata['hwstring_small'] = "height='$uheight' width='$uwidth'";

		// Make the file path relative to the upload dir.
		$metadata['file'] = _wp_relative_upload_path( $file );

		// Use WordPress's normalized dimensions and preserve positioned crops.
		$sizes = wp_get_registered_image_subsizes();

		$sizes = apply_filters( 'intermediate_image_sizes_advanced', $sizes );

		foreach ( $sizes as $size => $size_data ) {
			if ( isset( $thumbnails ) ) {
				if ( ! in_array( $size, $thumbnails ) ) {
					continue;
				}
			}

			$resized = image_make_intermediate_size( $file, $size_data['width'], $size_data['height'], $size_data['crop'] );

			if ( isset( $meta_datas['size'][ $size ] ) ) {
				// Remove the size from the orignal sizes for after work.
				unset( $meta_datas['size'][ $size ] );
			}

			if ( $resized ) {
				$metadata['sizes'][ $size ] = $resized;
			}
		}

		// fetch additional metadata from exif/iptc.
		$image_meta = wp_read_image_metadata( $file );
		if ( $image_meta ) {
			$metadata['image_meta'] = $image_meta;
		}

		return apply_filters( 'wp_generate_attachment_metadata', $metadata, $attachment_id, 'create' );
	}
}
