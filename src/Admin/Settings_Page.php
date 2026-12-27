<?php
/**
 * Native settings page.
 *
 * @package PressWOW\SocialImage\Admin
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Admin;

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\PostTypes\Template_Post_Type;

/**
 * Plugin settings page using the WordPress Settings API.
 */
class Settings_Page {

	public const OPTION_NAME  = Settings_Repository::OPTION;
	public const OPTION_GROUP = 'pwsocimg_settings';
	public const MENU_SLUG    = 'pwsocimg-settings';

	/**
	 * Setting defaults configuration.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = Settings_Repository::DEFAULTS;

	public function __construct(
		private readonly Settings_Repository $settings = new Settings_Repository()
	) {}

	/**
	 * Get all public post types, excluding 'attachment' and filtered slugs.
	 *
	 * @return array<string, \WP_Post_Type> Keyed by post type name.
	 */
	public static function get_public_post_types(): array {
		$post_types = get_post_types( array( 'public' => true ), 'objects' );

		/**
		 * Filter post type slugs excluded from Social Image settings and regeneration.
		 *
		 * @param array<int, string> $excluded Post type slugs.
		 */
		$excluded = apply_filters( 'pwsocimg_excluded_post_types', array( 'attachment' ) );

		if ( is_array( $excluded ) ) {
			foreach ( $excluded as $slug ) {
				if ( is_string( $slug ) ) {
					unset( $post_types[ $slug ] );
				}
			}
		}

		return $post_types;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'maybe_migrate_from_acf' ), 5 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'register_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the settings submenu page.
	 *
	 * @return void
	 */
	public function register_menu_page(): void {
		add_options_page(
			__( 'Social Image Settings', 'presswow-socialimage' ),
			__( 'Social Image Settings', 'presswow-socialimage' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the native settings option.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'description'       => __( 'PressWOW Social Image settings.', 'presswow-socialimage' ),
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::DEFAULTS,
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Enqueue assets for the settings page.
	 *
	 * @param mixed $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( mixed $hook ): void {
		if ( ! is_string( $hook ) || 'settings_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style(
			'pwsocimg-settings',
			PWSOCIMG_URL . 'assets/css/settings-page.css',
			array( 'wp-theme' ),
			PWSOCIMG_VERSION
		);
		wp_enqueue_script(
			'pwsocimg-settings',
			PWSOCIMG_URL . 'assets/js/settings-page.js',
			array( 'media-editor' ),
			PWSOCIMG_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'pwsocimg-settings',
			'pwsocimgSettings',
			array(
				'selectFontFile' => __( 'Select font file', 'presswow-socialimage' ),
				'useFontFile'    => __( 'Use this file', 'presswow-socialimage' ),
			)
		);
	}

	/**
	 * Migrate existing ACF option values into the native option array once.
	 *
	 * @return void
	 */
	public function maybe_migrate_from_acf(): void {
		$this->settings->migrate_legacy();
	}

	/**
	 * Sanitize the settings option.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array<string, mixed> Sanitized settings.
	 */
	public function sanitize( mixed $input ): array {
		return $this->settings->sanitize( $input );
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'presswow-socialimage' ) );
		}

		$settings = $this->settings->all();
		?>
		<div class="wrap pwsocimg-settings">
			<h1><?php esc_html_e( 'Social Image', 'presswow-socialimage' ); ?></h1>
		<?php $this->render_tabs(); ?>
			<hr class="wp-header-end" />

			<div class="pwsocimg-tab-content">
				<h2><?php esc_html_e( 'Settings', 'presswow-socialimage' ); ?></h2>
		<?php settings_errors( self::OPTION_NAME ); ?>
				<form method="post" action="options.php">
		<?php settings_fields( self::OPTION_GROUP ); ?>
		<?php $this->render_general_section( $settings ); ?>
		<?php $this->render_post_types_section(); ?>
		<?php $this->render_custom_fonts_section( $settings ); ?>
		<?php submit_button( __( 'Save Settings', 'presswow-socialimage' ) ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Render tab navigation.
	 *
	 * @return void
	 */
	private function render_tabs(): void {
		$tabs = array(
			'templates'  => array(
				'label' => __( 'Templates', 'presswow-socialimage' ),
				'url'   => admin_url( 'options-general.php?page=pwsocimg-templates' ),
			),
			'settings'   => array(
				'label' => __( 'Settings', 'presswow-socialimage' ),
				'url'   => admin_url( 'options-general.php?page=' . self::MENU_SLUG ),
			),
			'regenerate' => array(
				'label' => __( 'Regenerate', 'presswow-socialimage' ),
				'url'   => admin_url( 'admin.php?page=pwsocimg-regenerate' ),
			),
		);

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $slug => $tab ) {
			$is_active = ( 'settings' === $slug );
			$class     = $is_active ? 'nav-tab nav-tab-active' : 'nav-tab';
			printf(
				'<a href="%s" class="%s"%s>%s</a>',
				esc_url( $tab['url'] ),
				esc_attr( $class ),
				$is_active ? ' aria-current="page"' : '',
				esc_html( $tab['label'] )
			);
		}
		echo '</nav>';
	}

	/**
	 * Render general settings.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	private function render_general_section( array $settings ): void {
		?>
		<h3><?php esc_html_e( 'General', 'presswow-socialimage' ); ?></h3>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="pwsocimg-jpeg-quality"><?php esc_html_e( 'JPEG quality', 'presswow-socialimage' ); ?></label>
					</th>
					<td>
						<input
							type="number"
							id="pwsocimg-jpeg-quality"
							name="<?php echo esc_attr( self::OPTION_NAME ); ?>[jpeg_quality]"
							value="<?php echo esc_attr( (string) $settings['jpeg_quality'] ); ?>"
							min="10"
							max="100"
							step="5"
							class="small-text"
						/>
						<span class="pwsocimg-field-suffix">%</span>
						<p class="description"><?php esc_html_e( 'Quality of generated social images. Higher values produce larger files.', 'presswow-socialimage' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="pwsocimg-twitter-card"><?php esc_html_e( 'Twitter card', 'presswow-socialimage' ); ?></label>
					</th>
					<td>
						<select id="pwsocimg-twitter-card" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[twitter_card]">
							<option value="summary_large_image" <?php selected( $settings['twitter_card'], 'summary_large_image' ); ?>>
		<?php esc_html_e( 'Summary with Large Image', 'presswow-socialimage' ); ?>
							</option>
							<option value="summary" <?php selected( $settings['twitter_card'], 'summary' ); ?>>
		<?php esc_html_e( 'Summary', 'presswow-socialimage' ); ?>
							</option>
						</select>
						<p class="description"><?php esc_html_e( 'The twitter:card meta tag value.', 'presswow-socialimage' ); ?></p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render unified post type settings table.
	 *
	 * @return void
	 */
	private function render_post_types_section(): void {
		$templates = $this->get_published_templates();
		?>
		<h3><?php esc_html_e( 'Post Types', 'presswow-socialimage' ); ?></h3>
		<input type="hidden" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[_post_types_form]" value="1" />
		<table class="widefat striped pwsocimg-settings-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Post Type', 'presswow-socialimage' ); ?></th>
					<th class="pwsocimg-settings-table__check-col"><?php esc_html_e( 'Active', 'presswow-socialimage' ); ?></th>
					<th class="pwsocimg-settings-table__check-col"><?php esc_html_e( 'Generate Automatically', 'presswow-socialimage' ); ?></th>
					<th><?php esc_html_e( 'Default Template', 'presswow-socialimage' ); ?></th>
				</tr>
			</thead>
			<tbody>
		<?php
		foreach ( self::get_public_post_types() as $post_type ) :
			$is_active        = $this->settings->is_post_type_active( $post_type->name );
			$is_auto_generate = $is_active && $this->settings->is_auto_generate_enabled( $post_type->name );
			$default_template = $this->settings->default_template( $post_type->name );
			/* translators: %s: post type label */
			$active_label = sprintf( __( 'Activate social images for %s', 'presswow-socialimage' ), $post_type->label );
			/* translators: %s: post type label */
			$auto_label = sprintf( __( 'Generate social images automatically for %s', 'presswow-socialimage' ), $post_type->label );
			/* translators: %s: post type label */
			$template_label = sprintf( __( 'Default template for %s', 'presswow-socialimage' ), $post_type->label );
			?>
					<tr class="<?php echo esc_attr( $is_active ? 'pwsocimg-post-type-row' : 'pwsocimg-post-type-row is-inactive' ); ?>">
						<td><?php echo esc_html( $post_type->label ); ?></td>
						<td class="pwsocimg-settings-table__check-col">
							<input
								type="checkbox"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[active_post_types][]"
								value="<?php echo esc_attr( $post_type->name ); ?>"
								data-pwsocimg-active-toggle
								aria-label="<?php echo esc_attr( $active_label ); ?>"
			<?php checked( $is_active ); ?>
							/>
						</td>
						<td class="pwsocimg-settings-table__check-col">
							<input
								type="checkbox"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enabled_post_types][]"
								value="<?php echo esc_attr( $post_type->name ); ?>"
								data-pwsocimg-auto-generate
								aria-label="<?php echo esc_attr( $auto_label ); ?>"
			<?php checked( $is_auto_generate ); ?>
			<?php disabled( ! $is_active ); ?>
							/>
						</td>
						<td>
							<select
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[default_templates][<?php echo esc_attr( $post_type->name ); ?>]"
								aria-label="<?php echo esc_attr( $template_label ); ?>"
							>
								<option value="0"><?php esc_html_e( 'No default template', 'presswow-socialimage' ); ?></option>
			<?php foreach ( $templates as $template ) : ?>
									<option value="<?php echo esc_attr( (string) $template->ID ); ?>" <?php selected( $default_template, $template->ID ); ?>>
				<?php echo esc_html( get_the_title( $template ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'Choose which post types use social images, whether images are generated automatically on publish or triggered manually in the editor, and the default template for each post type.', 'presswow-socialimage' ); ?></p>
		<?php
	}

	/**
	 * Fetch published social image templates in bounded batches ordered by title.
	 *
	 * @return array<int, \WP_Post>
	 */
	private function get_published_templates(): array {
		$templates  = array();
		$page       = 1;
		$batch_size = 100;

		do {
			$batch = get_posts(
				array(
					'post_type'              => Template_Post_Type::POST_TYPE,
					'post_status'            => 'publish',
					'posts_per_page'         => $batch_size,
					'paged'                  => $page,
					'orderby'                => array(
						'title' => 'ASC',
						'ID'    => 'ASC',
					),
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $batch as $template ) {
				$templates[] = $template;
			}

			$batch_count = count( $batch );
			++$page;
		} while ( $batch_count === $batch_size );

		return $templates;
	}

	/**
	 * Render custom font settings.
	 *
	 * @param array<string, mixed> $settings Settings array.
	 * @return void
	 */
	private function render_custom_fonts_section( array $settings ): void {
		$fonts = is_array( $settings['custom_fonts'] ) ? $settings['custom_fonts'] : array();
		?>
		<h3><?php esc_html_e( 'Custom Fonts', 'presswow-socialimage' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Add TTF font files that should be available in the social image template editor.', 'presswow-socialimage' ); ?></p>

		<div class="pwsocimg-font-families" data-next-family="<?php echo esc_attr( (string) count( $fonts ) ); ?>">
		<?php foreach ( $fonts as $family_index => $family ) : ?>
			<?php $this->render_font_family_row( (int) $family_index, is_array( $family ) ? $family : array() ); ?>
			<?php endforeach; ?>
		</div>

		<p>
			<button type="button" class="button button-secondary" data-pwsocimg-add-family>
		<?php esc_html_e( 'Add Font Family', 'presswow-socialimage' ); ?>
			</button>
		</p>

		<?php $this->render_font_templates(); ?>
		<?php
	}

	/**
	 * Render a font family row.
	 *
	 * @param int                  $family_index Font family index.
	 * @param array<string, mixed> $family       Font family config.
	 * @return void
	 */
	private function render_font_family_row( int $family_index, array $family ): void {
		$variants = $family['variants'] ?? array();
		$variants = is_array( $variants ) ? $variants : array();
		?>
		<div class="pwsocimg-font-family" data-family-index="<?php echo esc_attr( (string) $family_index ); ?>" data-next-variant="<?php echo esc_attr( (string) count( $variants ) ); ?>">
			<div class="pwsocimg-font-family__header">
				<label>
					<span><?php esc_html_e( 'Family name', 'presswow-socialimage' ); ?></span>
					<input
						type="text"
						name="<?php echo esc_attr( self::OPTION_NAME ); ?>[custom_fonts][<?php echo esc_attr( (string) $family_index ); ?>][family_name]"
						value="<?php echo esc_attr( (string) ( $family['family_name'] ?? '' ) ); ?>"
						class="regular-text"
					/>
				</label>
				<button type="button" class="button-link button-link-delete" data-pwsocimg-remove-family><?php esc_html_e( 'Remove', 'presswow-socialimage' ); ?></button>
			</div>
			<table class="widefat striped pwsocimg-font-variants">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Weight', 'presswow-socialimage' ); ?></th>
						<th><?php esc_html_e( 'Style', 'presswow-socialimage' ); ?></th>
						<th><?php esc_html_e( 'File', 'presswow-socialimage' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'presswow-socialimage' ); ?></th>
					</tr>
				</thead>
				<tbody>
		<?php foreach ( $variants as $variant_index => $variant ) : ?>
			<?php $this->render_font_variant_row( $family_index, (int) $variant_index, is_array( $variant ) ? $variant : array() ); ?>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<button type="button" class="button button-secondary" data-pwsocimg-add-variant>
		<?php esc_html_e( 'Add Variant', 'presswow-socialimage' ); ?>
				</button>
			</p>
		</div>
		<?php
	}

	/**
	 * Render a font variant row.
	 *
	 * @param int                  $family_index  Font family index.
	 * @param int                  $variant_index Font variant index.
	 * @param array<string, mixed> $variant       Font variant config.
	 * @return void
	 */
	private function render_font_variant_row( int $family_index, int $variant_index, array $variant ): void {
		$name_prefix = self::OPTION_NAME . '[custom_fonts][' . $family_index . '][variants][' . $variant_index . ']';
		?>
		<tr>
			<td>
				<select name="<?php echo esc_attr( $name_prefix ); ?>[weight]">
		<?php foreach ( array( '300', '400', '500', '600', '700', '900' ) as $weight ) : ?>
						<option value="<?php echo esc_attr( $weight ); ?>" <?php selected( (string) ( $variant['weight'] ?? '400' ), $weight ); ?>>
			<?php echo esc_html( $weight ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
			<td>
				<select name="<?php echo esc_attr( $name_prefix ); ?>[style]">
					<option value="normal" <?php selected( (string) ( $variant['style'] ?? 'normal' ), 'normal' ); ?>><?php esc_html_e( 'Normal', 'presswow-socialimage' ); ?></option>
					<option value="italic" <?php selected( (string) ( $variant['style'] ?? 'normal' ), 'italic' ); ?>><?php esc_html_e( 'Italic', 'presswow-socialimage' ); ?></option>
				</select>
			</td>
			<td>
				<div class="pwsocimg-font-file-row">
					<input
						type="url"
						name="<?php echo esc_attr( $name_prefix ); ?>[file]"
						value="<?php echo esc_attr( (string) ( $variant['file'] ?? '' ) ); ?>"
						class="regular-text pwsocimg-font-file"
					/>
					<button type="button" class="button" data-pwsocimg-select-file><?php esc_html_e( 'Select', 'presswow-socialimage' ); ?></button>
				</div>
			</td>
			<td>
				<button type="button" class="button-link button-link-delete" data-pwsocimg-remove-variant><?php esc_html_e( 'Remove', 'presswow-socialimage' ); ?></button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render repeatable row templates.
	 *
	 * @return void
	 */
	private function render_font_templates(): void {
		?>
		<template id="pwsocimg-font-family-template">
		<?php $this->render_font_family_row( -1, array() ); ?>
		</template>
		<template id="pwsocimg-font-variant-template">
		<?php $this->render_font_variant_row( -1, -1, array() ); ?>
		</template>
		<?php
	}
}
