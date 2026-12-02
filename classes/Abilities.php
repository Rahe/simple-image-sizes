<?php
/**
 * Optional WordPress Abilities API integration.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes;

use WP_Error;

/**
 * Manage image-size definitions without regenerating or deleting image files.
 */
class Abilities {

	/** @var ImageSizeDefinition Shared field definitions and normalization. */
	private ImageSizeDefinition $definition;

	/**
	 * Register lazy hooks, harmless when the Abilities API is unavailable.
	 *
	 * @param ImageSizeDefinition $definition Shared size definition.
	 */
	public function __construct( ImageSizeDefinition $definition ) {
		$this->definition = $definition;
		add_action( 'wp_abilities_api_categories_init', [ $this, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $this, 'register_abilities' ] );
	}

	/** Register the plugin's ability category. */
	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'simple-image-sizes',
			[
				'label'       => __( 'Image sizes', 'simple-image-sizes' ),
				'description' => __( 'Inspect and manage image-size definitions with Simple Image Sizes.', 'simple-image-sizes' ),
			]
		);
	}

	/** Register the four abilities and their input/output contracts. */
	public function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$properties = $this->definition->ability_properties();
		$output     = [
			'type'                 => 'object',
			'properties'           => array_merge(
				$properties,
				[
					// Existing registered names need not follow our creation rules.
					'name'   => [ 'type' => 'string' ],
					'source' => [
						'type' => 'string',
						'enum' => [ 'core', 'registered', 'custom', 'override' ],
					],
				]
			),
			'required'             => [ 'name', 'width', 'height', 'crop', 'label', 'show_in_editor', 'source' ],
			'additionalProperties' => false,
		];
		$actions    = [
			'list-sizes'  => [
				'label'       => __( 'List image sizes', 'simple-image-sizes' ),
				'description' => __( 'List native, registered and configured image sizes and their settings.', 'simple-image-sizes' ),
				'callback'    => 'list_sizes',
			],
			'create-size' => [
				'label'       => __( 'Create image size', 'simple-image-sizes' ),
				'description' => __( 'Create a custom image size. At least one dimension must be positive. Existing images are not regenerated.', 'simple-image-sizes' ),
				'callback'    => 'create_size',
			],
			'update-size' => [
				'label'       => __( 'Update image size', 'simple-image-sizes' ),
				'description' => __( 'Update supplied settings of a custom size or override a theme/plugin size. Native sizes are protected. Existing images are not regenerated.', 'simple-image-sizes' ),
				'callback'    => 'update_size',
			],
			'delete-size' => [
				'label'       => __( 'Delete image size', 'simple-image-sizes' ),
				'description' => __( 'Delete a custom size definition. Native sizes, theme/plugin overrides and existing image files are preserved.', 'simple-image-sizes' ),
				'callback'    => 'delete_size',
			],
		];

		foreach ( $actions as $action => $details ) {
			$is_list   = 'list-sizes' === $action;
			$is_delete = 'delete-size' === $action;
			$args      = [
				'label'               => $details['label'],
				'description'         => $details['description'],
				'category'            => 'simple-image-sizes',
				'execute_callback'    => [ $this, $details['callback'] ],
				'permission_callback' => [ $this, 'can_manage' ],
				'output_schema'       => $is_list ? [
					'type'  => 'array',
					'items' => $output,
				] : $output,
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [
						'readonly'    => $is_list,
						'destructive' => $is_delete,
						'idempotent'  => 'create-size' !== $action,
					],
				],
			];
			if ( ! $is_list ) {
				$args['input_schema'] = [
					'type'                 => 'object',
					'properties'           => $is_delete ? [ 'name' => $properties['name'] ] : $properties,
					'required'             => 'create-size' === $action ? [ 'name', 'width', 'height' ] : [ 'name' ],
					'additionalProperties' => false,
				];
			}
			if ( $is_delete ) {
				$args['output_schema'] = [
					'type'                 => 'object',
					'properties'           => [
						'name'    => [ 'type' => 'string' ],
						'deleted' => [ 'type' => 'boolean' ],
					],
					'required'             => [ 'name', 'deleted' ],
					'additionalProperties' => false,
				];
			}
			wp_register_ability( 'simple-image-sizes/' . $action, $args );
		}
	}

	/** @return bool Whether the current user may manage site settings. */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/** @return array Configured sizes, using the existing plugin storage. */
	private function configured_sizes(): array {
		$sizes = get_option( SIS_OPTION, [] );
		return is_array( $sizes ) ? $sizes : [];
	}

	/** @return array[] All image sizes with normalized public fields. */
	public function list_sizes(): array {
		$registered = wp_get_registered_image_subsizes();
		$configured = $this->configured_sizes();
		$result     = [];

		foreach ( array_unique( array_merge( array_keys( $registered ), array_keys( $configured ) ) ) as $name ) {
			$base = $registered[ $name ] ?? [];
			$size = $configured[ $name ] ?? [];
			if ( ! is_array( $size ) || ! is_array( $base ) ) {
				continue;
			}
			$crop   = $this->definition->normalize_crop( $size['c'] ?? $base['crop'] ?? false );
			$source = empty( $size['custom'] ) || ! empty( $size['theme'] ) ? 'override' : 'custom';
			if ( empty( $size ) ) {
				$source = 'registered';
			}
			if ( in_array( $name, ImageSizeDefinition::CORE_SIZES, true ) ) {
				$source = 'core';
			}
			$result[] = [
				'name'           => (string) $name,
				'width'          => absint( $size['w'] ?? $base['width'] ?? 0 ),
				'height'         => absint( $size['h'] ?? $base['height'] ?? 0 ),
				'crop'           => $crop,
				'label'          => (string) ( $size['n'] ?? $name ),
				'show_in_editor' => ! empty( $size['s'] ),
				'source'         => $source,
			];
		}
		return $result;
	}

	/**
	 * Create a new definition without replacing any registered size.
	 *
	 * @param array $input Validated ability input.
	 * @return array|WP_Error
	 */
	public function create_size( array $input ): array|WP_Error {
		return $this->save_size( $input, true );
	}

	/**
	 * Update only supplied fields of an existing definition.
	 *
	 * @param array $input Validated ability input.
	 * @return array|WP_Error
	 */
	public function update_size( array $input ): array|WP_Error {
		return $this->save_size( $input, false );
	}

	/**
	 * Persist definitions in the same format as Settings > Media.
	 *
	 * @param array $input  Validated ability input.
	 * @param bool  $create Whether a new size is required.
	 * @return array|WP_Error
	 */
	private function save_size( array $input, bool $create ): array|WP_Error {
		$name = $input['name'];
		if ( in_array( $name, ImageSizeDefinition::CORE_SIZES, true ) ) {
			return new WP_Error( 'sis_protected_size', __( 'Native image sizes cannot be changed through this ability.', 'simple-image-sizes' ) );
		}
		$known   = array_column( $this->list_sizes(), null, 'name' );
		$current = $known[ $name ] ?? null;
		if ( $create && null !== $current ) {
			return new WP_Error( 'sis_size_exists', __( 'This image size already exists.', 'simple-image-sizes' ) );
		}
		if ( ! $create && null === $current ) {
			return new WP_Error( 'sis_size_not_found', __( 'This image size does not exist.', 'simple-image-sizes' ) );
		}
		$values = array_merge(
			[
				'width'          => 0,
				'height'         => 0,
				'crop'           => false,
				'label'          => $name,
				'show_in_editor' => false,
			],
			$current ?? [],
			$input
		);
		// JSON Schema also accepts integer-valued strings in WordPress.
		$values['width']  = (int) $values['width'];
		$values['height'] = (int) $values['height'];
		if ( 0 === $values['width'] && 0 === $values['height'] ) {
			return new WP_Error( 'sis_invalid_dimensions', __( 'At least one dimension must be greater than zero.', 'simple-image-sizes' ) );
		}
		$sizes = $this->configured_sizes();
		$old   = $sizes;
		$size  = array_merge(
			$sizes[ $name ] ?? [],
			[
				'w' => $values['width'],
				'h' => $values['height'],
				'c' => $values['crop'],
				'n' => sanitize_text_field( $values['label'] ),
				's' => $values['show_in_editor'],
			]
		);
		if ( $create ) {
			$size['custom'] = 1;
		} elseif ( 'registered' === $current['source'] ) {
			$size['theme'] = 1;
		}
		$sizes[ $name ] = $size;
		// Compare canonical values: option sanitization may normalize booleans to flags.
		$sizes = sanitize_option( SIS_OPTION, $sizes );
		if ( $old !== $sizes && ! update_option( SIS_OPTION, $sizes ) ) {
			return new WP_Error( 'sis_save_failed', __( 'The image-size settings could not be saved.', 'simple-image-sizes' ) );
		}
		$crop = $this->definition->to_wordpress_crop( $size['c'] );
		add_image_size( $name, $size['w'], $size['h'], $crop );
		return array_column( $this->list_sizes(), null, 'name' )[ $name ];
	}

	/**
	 * Remove only a custom definition, never image files or theme overrides.
	 *
	 * @param array $input Validated ability input.
	 * @return array|WP_Error
	 */
	public function delete_size( array $input ): array|WP_Error {
		$name  = $input['name'];
		$known = array_column( $this->list_sizes(), null, 'name' );
		if ( ! isset( $known[ $name ] ) ) {
			return new WP_Error( 'sis_size_not_found', __( 'This image size does not exist.', 'simple-image-sizes' ) );
		}
		if ( 'custom' !== $known[ $name ]['source'] ) {
			return new WP_Error( 'sis_protected_size', __( 'Only custom image sizes can be deleted.', 'simple-image-sizes' ) );
		}
		$sizes = $this->configured_sizes();
		unset( $sizes[ $name ] );
		if ( ! update_option( SIS_OPTION, $sizes ) ) {
			return new WP_Error( 'sis_save_failed', __( 'The image-size settings could not be saved.', 'simple-image-sizes' ) );
		}
		remove_image_size( $name );
		return [
			'name'    => $name,
			'deleted' => true,
		];
	}
}
