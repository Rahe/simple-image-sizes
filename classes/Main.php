<?php
namespace Rahe\Simple_Image_Sizes;

class Main {
	public const MEDIAPAPA_NOTICE_META_KEY = 'sis_mediapapa_notice_dismissed_version';

	private ImageSizeDefinition $definition;

	/**
	 * @param ImageSizeDefinition $definition Shared image-size rules.
	 */
	public function __construct( ImageSizeDefinition $definition ) {
		$this->definition = $definition;
		// Make new image sizes.
		add_action( 'init', [ $this, 'after_setup_theme' ], 1 );

		// Add translation.
		add_action( 'init', [ $this, 'init_translation' ], 2 );

		// Register plugin metadata.
		add_action( 'init', [ $this, 'register_notice_meta' ], 3 );
	}

	/**
	 * Register the per-user notice dismissal state.
	 *
	 * @return void
	 */
	public function register_notice_meta(): void {
		register_meta(
			'user',
			self::MEDIAPAPA_NOTICE_META_KEY,
			[
				'type'              => 'string',
				'description'       => 'Simple Image Sizes version for which the notice was dismissed.',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => false,
			]
		);
	}

	/**
	 * Override the images by the plugin images
	 *
	 * @access public
	 * @return void
	 * @author Nicolas Juen
	 */
	public function after_setup_theme(): void {
		// Get initial options.
		$sizes = get_option( SIS_OPTION, [] );

		// Return false if empty.
		if ( empty( $sizes ) || ! is_array( $sizes ) ) {
			return;
		}

		// Set the new sizes.
		foreach ( $sizes as $name => $size ) {
			if ( ! isset( $size['w'], $size['h'] ) || empty( $size ) ) {
				continue;
			}

			$crop = $this->definition->to_wordpress_crop( $size['c'] ?? false );

			// Add the images sizes.
			add_image_size( $name, $size['w'], $size['h'], $crop );
		}
	}

	/**
	 * Load the plugin text domain
	 *
	 * @return void
	 * @author Nicolas Juen
	 */
	public function init_translation(): void {
		load_plugin_textdomain( 'simple-image-sizes', false, basename( rtrim( SIS_DIR, '/' ) ) . '/languages' );
	}
}
