<?php
/**
 * Shared image-size fields, schemas and storage normalization.
 *
 * @package Simple_Image_Sizes
 */

namespace Rahe\Simple_Image_Sizes;

/** Describe a size once and adapt it to the option and ability contracts. */
class ImageSizeDefinition {

	/** @var string[] Native sizes edited through WordPress's original media fields. */
	public const ORIGINAL_SIZES = [ 'thumbnail', 'medium', 'large' ];

	/** @var string[] Native names protected from ability mutations. */
	public const CORE_SIZES = [ ...self::ORIGINAL_SIZES, 'medium_large', 'full' ];

	/** @var array<string, string> Public field names mapped to existing option keys. */
	private const STORAGE_KEYS = [
		'width'          => 'w',
		'height'         => 'h',
		'crop'           => 'c',
		'label'          => 'n',
		'show_in_editor' => 's',
		'custom'         => 'custom',
		'theme'          => 'theme',
	];

	/** @var string[] Crop positions supported by WordPress. */
	private const CROP_POSITIONS = [ 'left_top', 'left_center', 'left_bottom', 'center_top', 'center_center', 'center_bottom', 'right_top', 'right_center', 'right_bottom' ];

	/** @return array The common definitions, including internal ownership flags. */
	private function properties(): array {
		$dimension = [
			'type'    => 'integer',
			'minimum' => 0,
		];
		return [
			'width'          => $dimension,
			'height'         => $dimension,
			'crop'           => [
				'type' => [ 'boolean', 'string' ],
				'enum' => array_merge( [ false, true ], self::CROP_POSITIONS ),
			],
			'label'          => [ 'type' => 'string' ],
			'show_in_editor' => [ 'type' => 'boolean' ],
			'custom'         => [ 'type' => 'boolean' ],
			'theme'          => [ 'type' => 'boolean' ],
		];
	}

	/** @return array Ability input fields; ownership flags are never client inputs. */
	public function ability_properties(): array {
		return array_merge(
			[
				'name' => [
					'type'      => 'string',
					'pattern'   => '^[a-z][a-z0-9_-]*$',
					'maxLength' => 64,
				],
			],
			array_diff_key(
				$this->properties(),
				[
					'custom' => true,
					'theme'  => true,
				]
			)
		);
	}

	/** @return array Option map schema, allowing legacy 0/1 flag representations. */
	public function option_schema(): array {
		$properties = [];
		$flag       = [
			'type' => [ 'integer', 'boolean', 'string' ],
			'enum' => [ false, true, 0, 1, '0', '1' ],
		];
		foreach ( $this->properties() as $name => $schema ) {
			if ( 'boolean' === $schema['type'] ) {
				$schema = $flag;
			} elseif ( 'crop' === $name ) {
				$schema['type'] = [ 'boolean', 'integer', 'string' ];
				$schema['enum'] = array_merge( $flag['enum'], self::CROP_POSITIONS );
			}
			$properties[ self::STORAGE_KEYS[ $name ] ] = $schema;
		}
		return [
			'type'                 => 'object',
			'additionalProperties' => [
				'type'                 => 'object',
				'properties'           => $properties,
				'required'             => [ self::STORAGE_KEYS['width'], self::STORAGE_KEYS['height'] ],
				'additionalProperties' => false,
			],
		];
	}

	/**
	 * Keep only declared storage fields and normalize their values.
	 *
	 * @param array $size A stored or submitted image-size definition.
	 * @return array The known fields, preserving omitted fields for legacy rows.
	 */
	public function sanitize( array $size ): array {
		$size = array_intersect_key( $size, $this->option_schema()['additionalProperties']['properties'] );
		foreach ( $this->properties() as $name => $schema ) {
			$key = self::STORAGE_KEYS[ $name ];
			if ( ! array_key_exists( $key, $size ) ) {
				continue;
			}
			if ( 'crop' === $name ) {
				$size[ $key ] = $this->normalize_crop( $size[ $key ] );
			} elseif ( 'integer' === $schema['type'] ) {
				$size[ $key ] = is_scalar( $size[ $key ] ) ? absint( $size[ $key ] ) : 0;
			} elseif ( 'boolean' === $schema['type'] ) {
				$size[ $key ] = (int) in_array( $size[ $key ], [ true, 1, '1' ], true );
			} elseif ( 'string' === $schema['type'] ) {
				$size[ $key ] = is_scalar( $size[ $key ] ) ? sanitize_text_field( (string) $size[ $key ] ) : '';
			}
		}
		return $size;
	}

	/**
	 * Normalize legacy flags and WordPress position arrays to the common crop type.
	 *
	 * @param mixed $crop A crop setting from the option or WordPress registry.
	 * @return bool|string A boolean crop mode or a supported position.
	 */
	public function normalize_crop( mixed $crop ): bool|string {
		if ( is_array( $crop ) && 2 === count( $crop ) && is_string( reset( $crop ) ) && is_string( end( $crop ) ) ) {
			$crop = implode( '_', $crop );
		}
		return in_array( $crop, self::CROP_POSITIONS, true ) ? $crop : in_array( $crop, [ true, 1, '1' ], true );
	}

	/** @return array<int|string, string> Translated labels for the supported crops. */
	public function crop_choices(): array {
		$horizontal = [
			'left'   => __( 'Left', 'simple-image-sizes' ),
			'center' => __( 'Center', 'simple-image-sizes' ),
			'right'  => __( 'Right', 'simple-image-sizes' ),
		];
		$vertical   = [
			'top'    => __( 'top', 'simple-image-sizes' ),
			'center' => __( 'center', 'simple-image-sizes' ),
			'bottom' => __( 'bottom', 'simple-image-sizes' ),
		];
		$choices    = [
			0 => __( 'No', 'simple-image-sizes' ),
			1 => __( 'Yes', 'simple-image-sizes' ),
		];
		foreach ( self::CROP_POSITIONS as $position ) {
			[ $x, $y ]            = explode( '_', $position );
			$choices[ $position ] = $horizontal[ $x ] . ' ' . $vertical[ $y ];
		}
		return $choices;
	}

	/**
	 * Get a crop label for UI rendering.
	 *
	 * @param mixed $crop A registry crop array, boolean, flag or position string.
	 * @return string A translated label, or an empty string for unknown values.
	 */
	public function crop_label( mixed $crop ): string {
		if ( is_array( $crop ) ) {
			$crop = $this->normalize_crop( $crop );
		}
		if ( is_bool( $crop ) ) {
			$crop = (int) $crop;
		}
		return is_int( $crop ) || is_string( $crop ) ? ( $this->crop_choices()[ $crop ] ?? '' ) : '';
	}

	/**
	 * Convert a stored crop into the value expected by add_image_size().
	 *
	 * @param mixed $crop A legacy or canonical crop value.
	 * @return bool|array A boolean or WordPress's horizontal/vertical position pair.
	 */
	public function to_wordpress_crop( mixed $crop ): bool|array {
		$crop = $this->normalize_crop( $crop );
		return is_string( $crop ) ? explode( '_', $crop ) : $crop;
	}
}
