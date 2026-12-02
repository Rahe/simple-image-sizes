<?php
namespace Rahe\Simple_Image_Sizes\Admin;

use JetBrains\PhpStorm\NoReturn;
use Rahe\Simple_Image_Sizes\ImageSizeDefinition;
use Rahe\Simple_Image_Sizes\Admin\Main;

class Media {

	/**
	 * Original WordPress sizes.
	 *
	 * @var array
	 */
	public static array $original = ImageSizeDefinition::ORIGINAL_SIZES;

	private ImageSizeDefinition $definition;

	/**
	 * @param ImageSizeDefinition $definition Shared image-size rules.
	 */
	public function __construct( ImageSizeDefinition $definition ) {
		$this->definition = $definition;
		// Init.
		add_action( 'admin_menu', [ $this, 'init' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ], 11 );

		// Add ajax action.
		add_action( 'wp_ajax_sis_get_list', [ __CLASS__, 'a_get_list' ] );
		add_action( 'wp_ajax_sis_rebuild_images', [ __CLASS__, 'a_thumbnails_rebuild' ] );
		add_action( 'wp_ajax_sis_get_sizes', [ $this, 'a_get_sizes' ] );
		add_action( 'wp_ajax_sis_add_size', [ $this, 'a_add_size' ] );
		add_action( 'wp_ajax_sis_remove_size', [ __CLASS__, 'a_remove_size' ] );
		add_action( 'wp_ajax_sis_dismiss_mediapapa_notice', [ __CLASS__, 'a_dismiss_mediapapa_notice' ] );

		// Add link in plugins list.
		add_filter( 'plugin_action_links', [ __CLASS__, 'add_settings_link' ], 10, 2 );
		add_action( 'admin_notices', [ __CLASS__, 'render_mediapapa_notice' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_notice_dismiss' ], 20 );
	}

	/**
	 * Register javascripts and css.
	 *
	 * @access public
	 *
	 * @param string $hook_suffix
	 *
	 * @author Nicolas Juen
	 */
	public function enqueue_assets( string $hook_suffix = '' ): void {
		if ( empty( $hook_suffix ) ) {
			return;
		}

		$suffixes = [ 'options-media.php', 'settings_page_media' ];
		if ( ! in_array( $hook_suffix, $suffixes, true ) ) {
			return;
		}

		// Add javascript.
		wp_enqueue_script( 'sis_js' );

		// Add CSS.
		wp_enqueue_style( 'sis_css' );

		// Add underscore template.
		add_action( 'admin_footer', [ Main::class, 'add_template' ] );
		// Add section for the thumbnail regeneration.
		add_settings_section(
			'thumbnail_regenerate',
			__( 'Thumbnail regeneration', 'simple-image-sizes' ),
			[
				$this,
				'thumbnailRegenerate',
			],
			'media'
		);

	}

	/**
	 * Enqueue the notice dismissal request.
	 *
	 * @param string $hook_suffix Current admin page.
	 *
	 * @return void
	 */
	public static function enqueue_notice_dismiss( string $hook_suffix = '' ): void {
		if ( 'plugins.php' !== $hook_suffix || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_register_script( 'sis_mediapapa_notice', false, [ 'jquery' ], SIS_VERSION, true );
		wp_enqueue_script( 'sis_mediapapa_notice' );
		wp_add_inline_script(
			'sis_mediapapa_notice',
			sprintf(
				'jQuery(function($){$(document).on("click","#sis-mediapapa-notice .notice-dismiss",function(){$.post(%1$s,{action:%2$s,nonce:%3$s});});});',
				wp_json_encode( admin_url( 'admin-ajax.php' ) ),
				wp_json_encode( 'sis_dismiss_mediapapa_notice' ),
				wp_json_encode( wp_create_nonce( 'sis_dismiss_mediapapa_notice' ) )
			)
		);
	}

	/**
	 * Display the Mediapapa notice until it is dismissed for the current version.
	 *
	 * @return void
	 */
	public static function render_mediapapa_notice(): void {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id || self::is_mediapapa_family_active() ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}

		$dismissed_version = (string) get_user_meta( $user_id, \Rahe\Simple_Image_Sizes\Main::MEDIAPAPA_NOTICE_META_KEY, true );
		if ( SIS_VERSION === $dismissed_version ) {
			return;
		}

		$cta_url = apply_filters( 'sis_mediapapa_notice_cta_url', SIS_MEDIAPAPA_CTA_URL );
		if ( ! is_string( $cta_url ) || '' === $cta_url ) {
			return;
		}

		$link = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( $cta_url ),
			esc_html__( 'Mediapapa on WordPress.org', 'simple-image-sizes' )
		);
		$message = sprintf(
			/* translators: %s: HTML link to Mediapapa. */
			__( 'Hi &mdash; I\'m Nicolas Juen, the author of Simple Image Sizes. The plugin remains <strong>free</strong>, and I continue maintaining it with <strong>The Mediapapa Team</strong>. We also ship <strong>Mediapapa</strong>, a <strong>free</strong> plugin to better understand and organize your WordPress media library &mdash; if that sounds useful: %s Thank you for your trust.', 'simple-image-sizes' ),
			$link
		);

		echo '<div id="sis-mediapapa-notice" class="notice notice-info is-dismissible"><p>';
		echo wp_kses(
			$message,
			[
				'strong' => [],
				'a'      => [
					'href'   => [],
					'target' => [],
					'rel'    => [],
				],
			]
		);
		echo '</p></div>';
	}

	/**
	 * Whether Mediapapa (free or Pro) is active.
	 *
	 * @return bool
	 */
	private static function is_mediapapa_family_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) || ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugin_files = apply_filters(
			'sis_mediapapa_plugin_bootstrap_paths',
			[
				'mediapapa/mediapapa.php',
				'mediapapa-pro/mediapapa.php'
			]
		);

		foreach ( $plugin_files as $plugin_file ) {
			if ( ! is_string( $plugin_file ) || '' === $plugin_file ) {
				continue;
			}
			if ( is_plugin_active( $plugin_file ) || is_plugin_active_for_network( $plugin_file ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Persist the current user's dismissal for the current plugin version.
	 *
	 * @return void
	 */
	public static function a_dismiss_mediapapa_notice(): void {
		if ( ! check_ajax_referer( 'sis_dismiss_mediapapa_notice', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			wp_send_json_error( null, 400 );
		}

		update_user_meta( $user_id, \Rahe\Simple_Image_Sizes\Main::MEDIAPAPA_NOTICE_META_KEY, SIS_VERSION );
		wp_send_json_success();
	}

	/**
	 * Add a link to the setting option page
	 *
	 * @access public
	 *
	 * @param array  $links : the admin links.
	 * @param string $file  : the file concerned in the row.
	 *
	 * @return array
	 * @author Nicolas Juen
	 */
	public static function add_settings_link( array $links = [], string $file = '' ): array {
		if ( 'simple-image-sizes/simple_image_sizes.php' !== $file ) {
			return $links;
		}

		$settings_link = sprintf( '<a href="%s"> %s </a>', admin_url( 'options-media.php' ), __( 'Settings', 'simple-image-sizes' ) );
		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Init for the option page
	 *
	 * @access public
	 * @return void
	 * @author Nicolas Juen
	 */
	public function init(): void {
		// Check if admin.
		if ( ! is_admin() ) {
			return;
		}

		// Include disabled theme/plugin sizes so they can still be edited.
		$sizes = wp_get_registered_image_subsizes() + wp_get_additional_image_sizes();
		foreach ( $sizes as $s => $size ) {
			if ( in_array( $s, self::$original, true ) || is_int( $s ) ) {
				continue;
			}
			$crop = $this->definition->normalize_crop( $size['crop'] );
			$crop = is_bool( $crop ) ? (int) $crop : $crop;

			// Add the setting field for this size.
			add_settings_field(
				'image_size_' . $s,
				/* translators: %s is the image size slug. */
				sprintf( __( '%s size', 'simple-image-sizes' ), esc_html( $s ) ),
				[
					$this,
					'image_sizes',
				],
				'media',
				'default',
				[
					'name'   => $s,
					'width'  => $size['width'],
					'height' => $size['height'],
					'c'      => $crop,
				]
			);
		}

		// Register the setting for media option page.
		register_setting( 'media', SIS_OPTION );

		// Add the button.
		add_settings_field(
			'add_size_button',
			__( 'Add a new size', 'simple-image-sizes' ),
			[
				__CLASS__,
				'addSizeButton',
			],
			'media'
		);

		// Add php button.
		add_settings_field(
			'get_php_button',
			__( 'Get PHP for theme', 'simple-image-sizes' ),
			[
				__CLASS__,
				'getPhpButton',
			],
			'media'
		);

	}

	/**
	 * Display the row of the image size
	 *
	 * @access public
	 *
	 * @param mixed $args
	 *
	 * @return void
	 * @author Nicolas Juen
	 */
	public function image_sizes( array $args ): void {
		if ( is_int( $args['name'] ) ) {
			return;
		}

		// Get the options.
		$sizes = (array) get_option( SIS_OPTION, [] );

		// Get the vars.
		$height = $sizes[ $args['name'] ]['h'] ?? $args['height'];
		$width  = $sizes[ $args['name'] ]['w'] ?? $args['width'];
		$crop   = $this->definition->normalize_crop( $sizes[ $args['name'] ]['c'] ?? $args['c'] );
		$crop   = is_bool( $crop ) ? (int) $crop : $crop;
		$show   = ! empty( $sizes[ $args['name'] ]['s'] ) ? '1' : '0';
		$custom = ! empty( $sizes[ $args['name'] ]['custom'] ) ? '1' : '0';
		$name   = ! empty( $sizes[ $args['name'] ]['n'] ) ? esc_html( $sizes[ $args['name'] ]['n'] ) : esc_html( $args['name'] );
		?>
		<input type="hidden" value="<?php echo esc_attr( $args['name'] ); ?>" name="image_name"/>
		<?php if ( $custom ) : ?>
			<input name="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][custom]' ); ?>" type="hidden"
				   id="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][custom]' ); ?>" value="1"/>
		<?php else : ?>
			<input name="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][theme]' ); ?>" type="hidden"
				   id="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][theme]' ); ?>" value="1"/>
		<?php endif; ?>
		<label class="sis-label" for="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][w]' ); ?>">
			<?php _e( 'Maximum width', 'simple-image-sizes' ); ?>
			<input name="<?php esc_attr_e( 'custom_image_sizes[' . $args['name'] . '][w]' ); ?>" class='w small-text'
				   type="number" step='1' min='0'
				   id="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][w]' ); ?>"
				   base_w='<?php echo esc_attr( $width ); ?>' value="<?php echo esc_attr( $width ); ?>"/>
		</label>
		<label class="sis-label" for="<?php esc_attr_e( 'custom_image_sizes[' . $args['name'] . '][h]' ); ?>">
			<?php _e( 'Maximum height', 'simple-image-sizes' ); ?>
			<input name="<?php esc_attr_e( 'custom_image_sizes[' . $args['name'] . '][h]' ); ?>" class='h small-text'
				   type="number" step='1' min='0'
				   id="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][h]' ); ?>"
				   base_h='<?php echo esc_attr( $height ); ?>' value="<?php echo esc_attr( $height ); ?>"/>
		</label>
		<label class="sis-label" for="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][n]' ); ?>">
			<?php _e( 'Public name', 'simple-image-sizes' ); ?>
			<input name="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][n]' ); ?>" class='n'
				   type="text" id="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][n]' ); ?>"
				   base_n='<?php echo $name; ?>' value="<?php echo $name; ?>"/>
		</label>
		<span class="size_options">
			<label class="c"
				   for="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][c]' ); ?>"><?php _e( 'Cropping', 'simple-image-sizes' ); ?></label>
			<select id="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][c]' ); ?>" class="c crop"
					base_c='<?php echo esc_attr( $crop ); ?>'
					name="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][c]' ); ?>">

				<?php foreach ( $this->definition->crop_choices() as $crop_position => $label ) : ?>
					<option <?php selected( $crop_position, $crop ); ?>
							value="<?php echo esc_attr( $crop_position ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			
			<input type='checkbox'
				   id="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][s]' ); ?>" <?php checked( $show, 1 ); ?>
				   class="s show" base_s='<?php echo esc_attr( $show ); ?>'
				   name="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][s]' ); ?>" value="1"/>
			<label class="s"
				   for="<?php echo esc_attr( 'custom_image_sizes[' . $args['name'] . '][s]' ); ?>"><?php _e( 'Show in post insertion?', 'simple-image-sizes' ); ?></label>
		</span>
		<span class="delete_size  button-secondary"><?php _e( 'Delete', 'simple-image-sizes' ); ?></span>
		<span class="add_size validate_size button-primary"><?php _e( 'Update', 'simple-image-sizes' ); ?></span>

		<input type="hidden" class="deleteSize button-primary"
			   value='<?php echo wp_create_nonce( 'delete_' . $args['name'] ); ?>'/>
		<?php
	}

	/**
	 * Add the button to add a size
	 *
	 * @access public
	 * @return void
	 * @author Nicolas Juen
	 */
	public static function addSizeButton(): void {
		?>
		<input type="button" class="button-secondary action" id="add_size"
			   value="<?php esc_attr_e( 'Add a new size of thumbnail', 'simple-image-sizes' ); ?>"/>
		<?php
	}

	/**
	 * Add the button to get the PHP for the sizes
	 *
	 * @access public
	 * @return void
	 * @author Nicolas Juen
	 */
	public static function getPhpButton(): void {
		?>
		<input type="button" class="button-secondary action" id="get_php"
			   value="<?php esc_attr_e( 'Get the PHP for the theme', 'simple-image-sizes' ); ?>"/>
		<p> <?php _e( 'Copy and paste the code below into your theme\'s functions file if you want to save them and deactivate the plugin.', 'simple-image-sizes' ); ?> </p>
		<code id="sis_get_php"></code>
		<?php
	}

	/**
	 * Display the Table of sizes and post types for regenerating
	 *
	 * @access public
	 * @return void
	 * @author Nicolas Juen
	 */
	public function thumbnailRegenerate(): void {
		if ( is_file( SIS_DIR . '/templates/options-media.php' ) ) {
			$sis_size_definition = $this->definition;
			include SIS_DIR . '/templates/options-media.php';
		} else {
			esc_html_e( 'Admin option-media template missing', 'simple-image-sizes' );
		}
	}

	/**
	 * Add a size by Ajax
	 *
	 * @access public
	 * @return void
	 * @author Nicolas Juen
	 */
	public function a_add_size(): void {

		// Get old options
		$sizes = (array) get_option( SIS_OPTION, [] );

		// Check entries
		$name   = isset( $_POST['name'] ) ? sanitize_text_field( sanitize_title( $_POST['name'] ) ) : '';
		$height = ! isset( $_POST['height'] ) ? 0 : absint( $_POST['height'] );
		$width  = ! isset( $_POST['width'] ) ? 0 : absint( $_POST['width'] );
		$crop   = $this->definition->normalize_crop( $_POST['crop'] ?? false );
		$show   = ! ( isset( $_POST['show'] ) && $_POST['show'] == 'false' );
		$cn     = ! empty( $_POST['customName'] ) ? sanitize_text_field( $_POST['customName'] ) : $name;

		// Check the nonce
		if ( ! check_ajax_referer( 'add_size', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( '0' );
		}

		// If no name given do not save
		if ( empty( $name ) ) {
			wp_die( '0' );
		}

		// Make values
		$values = $this->definition->sanitize(
			[
				'custom' => 1,
				'w'      => $width,
				'h'      => $height,
				'c'      => $crop,
				's'      => $show,
				'n'      => $cn,
			]
		);

		// If the size have not changed return 2
		if ( isset( $sizes[ $name ] ) && $sizes[ $name ] === $values ) {
			wp_die( '2' );
		}

		// Put the new values
		$sizes[ $name ] = $values;

		// display update result
		echo (int) update_option( 'custom_image_sizes', $sizes );
		wp_die();
	}

	/**
	 * Remove a size by Ajax
	 *
	 * @access public
	 * @return void
	 * @author Nicolas Juen
	 */
	#[NoReturn]
	public static function a_remove_size(): void {

		// Get old options
		$sizes = (array) get_option( SIS_OPTION, [] );

		// Get the name
		$name = isset( $_POST['name'] ) ? sanitize_title( $_POST['name'] ) : '';

		// Check the nonce.
		if ( ! check_ajax_referer( 'delete_' . $name, 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			die( 0 );
		}

		// Remove the size
		unset( $sizes[ sanitize_title( $name ) ] );
		unset( $sizes[0] );

		// Display the results
		echo (int) update_option( SIS_OPTION, $sizes );
		die();
	}

	/**
	 * Display the add_image_size for the registered sizes
	 *
	 * @access public
	 * @return void
	 */
	public function a_get_sizes(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '0', '', [ 'response' => 403 ] );
		}

		foreach ( wp_get_registered_image_subsizes() as $name => $size ) {
			if ( in_array( $name, self::$original, true ) ) {
				continue;
			}
			$code = sprintf(
				'add_image_size( %s, %d, %d, %s );',
				var_export( $name, true ), // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generate a copyable PHP string literal.
				$size['width'],
				$size['height'],
				wp_json_encode( $this->definition->to_wordpress_crop( $size['crop'] ) )
			);
			echo esc_html( $code ) . "<br />\n";
		}
		wp_die();
	}

	/**
	 *
	 * Get the media list to regenerate
	 *
	 * @param : void
	 *
	 * @return void
	 */
	public static function a_get_list(): void {
		/**
		 * @var \wpdb $wpdb
		 */
		global $wpdb;

		// Check the nonce
		if ( ! check_ajax_referer( 'getList', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json( [] );
		}

		if ( ! empty( $_POST['post_types'] ) ) {
			foreach ( $_POST['post_types'] as $key => $type ) {
				if ( ! post_type_exists( $type ) ) {
					unset( $_POST['post_types'][ $key ] );
				}
			}

			if ( empty( $_POST['post_types'][ $key ] ) ) {
				wp_send_json( [] );
			}

			// Get image medias.
			$whichmimetype = wp_post_mime_type_where( 'image', $wpdb->posts );

			// Get all parent from post type.
			$attachments = $wpdb->get_var(
				"SELECT COUNT( ID )
				FROM $wpdb->posts 
				WHERE 1 = 1
				AND post_type = 'attachment'
				$whichmimetype
				AND post_parent IN (
					SELECT DISTINCT ID 
					FROM $wpdb->posts 
					WHERE post_type IN ('" . implode( "', '", $_POST['post_types'] ) . "')
				)"
			);
			// Return the Id's and Title of medias
			wp_send_json( [ 'total' => $attachments ] );
		}

		$attachments = get_children(
			[
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'numberposts'    => - 1,
				'post_status'    => null,
				'post_parent'    => null, // any parent
				'output'         => 'ids',
			]
		);
		// Return the Id's and Title of medias
		wp_send_json( [ 'total' => count( $attachments ) ] );
	}

	/**
	 * Regenerate the thumbnails ajax action
	 *
	 * @param void
	 *
	 * @author Nicolas Juen
	 */
	public static function a_thumbnails_rebuild(): void {
		/**
		 * @var $wpdb \wpdb
		 */
		global $wpdb;

		$offset     = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$post_types = $_POST['post_types'] ?? 'any';
		$thumbnails = $_POST['thumbnails'] ?? null;

		// Check the nonce.
		if ( ! check_ajax_referer( 'regen', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json( [ 'error' => __( 'Trying to cheat?', 'simple-image-sizes' ) ] );
		}

		if ( 'any' !== $post_types ) {
			foreach ( $_POST['post_types'] as $key => $type ) {
				if ( ! post_type_exists( $type ) ) {
					unset( $_POST['post_types'][ $key ] );
				}
			}

			if ( empty( $_POST['post_types'] ) ) {
				wp_send_json( [] );
			}

			// Get image medias
			$whichmimetype = wp_post_mime_type_where( 'image', $wpdb->posts );

			// Get all parent from post type
			$attachment = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID
				FROM $wpdb->posts 
				WHERE 1 = 1
				AND post_type = 'attachment'
				$whichmimetype
				AND post_parent IN (
					SELECT DISTINCT ID 
					FROM $wpdb->posts 
					WHERE post_type IN ('" . implode( "', '", $_POST['post_types'] ) . "')
				)
				LIMIT %d,1 
			",
					$offset
				)
			);
		} else {
			$attachment = get_posts(
				[
					'post_type'      => 'attachment',
					'post_mime_type' => 'image',
					'numberposts'    => 1,
					'post_status'    => 'any',
					'output'         => 'object',
					'offset'         => $offset,
				]
			);

			$attachment = ! empty( $attachment ) ? $attachment[0]->ID : 0;
		}

		if ( empty( $attachment ) ) {
			wp_send_json(
				[
					'message' => __( 'Regeneration ended', 'simple-image-sizes' ),
				]
			);
		}
		wp_send_json( Main::thumbnail_rebuild( $attachment, $thumbnails ) );
	}
}
