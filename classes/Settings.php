<?php
/**
 * Registration and sanitization of the image-size option.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes;

/** Register the option for both the media form and the core REST settings API. */
class Settings {

	/** @var ImageSizeDefinition Shared field definitions and normalization. */
	private ImageSizeDefinition $definition;

	/**
	 * Register before image-size initialization and REST route registration.
	 *
	 * @param ImageSizeDefinition $definition Shared size definition.
	 */
	public function __construct( ImageSizeDefinition $definition ) {
		$this->definition = $definition;
		add_action( 'init', [ $this, 'register' ], 0 );
	}

	/**
	 * Register with the media settings group.
	 *
	 * Core requires manage_options for options.php's media group and for reading
	 * or writing /wp/v2/settings. register_setting has no auth_callback argument.
	 */
	public function register(): void {
		register_setting(
			'media',
			SIS_OPTION,
			[
				'type'              => 'object',
				'description'       => __( 'Image-size definitions configured with Simple Image Sizes, keyed by size name.', 'simple-image-sizes' ),
				'default'           => [],
				'sanitize_callback' => [ $this, 'sanitize' ],
				'show_in_rest'      => [ 'schema' => $this->definition->option_schema() ],
			]
		);
	}

	/**
	 * Normalize form and PHP values without silently clearing invalid payloads.
	 *
	 * Existing partial rows remain supported; undeclared fields are removed.
	 * REST requests must pass the complete, stricter schema before reaching here.
	 * Permissions belong at entry points, not in this update_option filter.
	 *
	 * @param mixed $value Untrusted option value from WordPress.
	 * @return array Sanitized definitions, or the previous value on invalid input.
	 */
	public function sanitize( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return $this->reject();
		}
		foreach ( $value as $name => $size ) {
			if ( ! is_string( $name ) || '' === $name || ! is_array( $size ) ) {
				return $this->reject();
			}
			$size = $this->definition->sanitize( $size );
			if ( [] === $size ) {
				unset( $value[ $name ] );
				continue;
			}
			$value[ $name ] = $size;
		}
		return $value;
	}

	/** @return array The previous definitions when a payload cannot be saved. */
	private function reject(): array {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( SIS_OPTION, 'sis_invalid_sizes', __( 'Invalid image-size definitions. The previous settings were preserved.', 'simple-image-sizes' ) );
		}
		$previous = get_option( SIS_OPTION, [] );
		return is_array( $previous ) ? $previous : [];
	}
}
