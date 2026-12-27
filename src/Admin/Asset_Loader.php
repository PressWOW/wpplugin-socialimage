<?php
/**
 * Admin asset loader.
 *
 * @package PressWOW\SocialImage\Admin
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Admin;

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Editor_Integration_Service;
use PressWOW\SocialImage\Services\Font_Resolver;

/**
 * Conditionally enqueues admin JS/CSS for the template editor and sidebar panel.
 */
class Asset_Loader {

	/**
	 * Constructor.
	 *
	 * @param Settings_Repository        $settings           Settings repository.
	 * @param Font_Resolver              $font_resolver      Font resolver service.
	 * @param Editor_Integration_Service $editor_integration Editor integration service.
	 */
	public function __construct(
		private Settings_Repository $settings,
		private Font_Resolver $font_resolver,
		private Editor_Integration_Service $editor_integration
	) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_sidebar_assets' ) );
	}

	/**
	 * Enqueue template editor assets on the editor admin page.
	 *
	 * @param mixed $hook Admin page hook suffix.
	 * @return void
	 */
	public function enqueue_editor_assets( mixed $hook ): void {
		// Only on our template editor page.
		if ( ! is_string( $hook ) || 'admin_page_pwsocimg-template-editor' !== $hook ) {
			return;
		}

		$asset_file = PWSOCIMG_PATH . 'build/template-editor/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			'pwsocimg-template-editor',
			PWSOCIMG_URL . 'build/template-editor/index.js',
			$asset['dependencies'],
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		if ( file_exists( PWSOCIMG_PATH . 'build/template-editor/index.css' ) ) {
			wp_enqueue_style(
				'pwsocimg-template-editor',
				PWSOCIMG_URL . 'build/template-editor/index.css',
				array( 'wp-components', 'wp-theme' ),
				$asset['version']
			);
		}

		// Enqueue WP media library.
		wp_enqueue_media();

		// Inject @font-face declarations for bundled and custom fonts.
		add_action( 'admin_head', array( $this, 'print_font_faces' ) );

		$template_id = 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only template editor selection.
		if ( isset( $_GET['template_id'] ) && is_scalar( $_GET['template_id'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only template editor selection.
			$template_id = absint( wp_unslash( (string) $_GET['template_id'] ) );
		}

		wp_localize_script(
			'pwsocimg-template-editor',
			'pwsocimgSettings',
			array(
				'restUrl'      => rest_url( 'pwsocimg/v1/' ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'templateId'   => $template_id,
				'templatesUrl' => admin_url( 'options-general.php?page=pwsocimg-templates' ),
				'imageSizes'   => $this->get_image_sizes(),
				'i18n'         => array(
					'save'            => __( 'Save Template', 'presswow-socialimage' ),
					'saving'          => __( 'Saving...', 'presswow-socialimage' ),
					'saved'           => __( 'Template saved.', 'presswow-socialimage' ),
					'error'           => __( 'An error occurred.', 'presswow-socialimage' ),
					'addText'         => __( 'Add Text', 'presswow-socialimage' ),
					'addShape'        => __( 'Add Shape', 'presswow-socialimage' ),
					'addImage'        => __( 'Add Image', 'presswow-socialimage' ),
					'layers'          => __( 'Layers', 'presswow-socialimage' ),
					'deleteLayer'     => __( 'Delete Layer', 'presswow-socialimage' ),
					'changeImage'     => __( 'Change Image', 'presswow-socialimage' ),
					'fillColor'       => __( 'Fill Color', 'presswow-socialimage' ),
					'strokeColor'     => __( 'Stroke Color', 'presswow-socialimage' ),
					'strokeWidth'     => __( 'Stroke Width', 'presswow-socialimage' ),
					'opacity'         => __( 'Opacity', 'presswow-socialimage' ),
					'rectangle'       => __( 'Rectangle', 'presswow-socialimage' ),
					'circle'          => __( 'Circle', 'presswow-socialimage' ),
					'line'            => __( 'Line', 'presswow-socialimage' ),
					'title'           => __( 'Title', 'presswow-socialimage' ),
					'date'            => __( 'Date', 'presswow-socialimage' ),
					'author'          => __( 'Author', 'presswow-socialimage' ),
					'categories'      => __( 'Categories', 'presswow-socialimage' ),
					'tags'            => __( 'Tags', 'presswow-socialimage' ),
					'imageHeadline'   => __( 'Image Headline', 'presswow-socialimage' ),
					'templateName'    => __( 'Template Name', 'presswow-socialimage' ),
					'postTypes'       => __( 'Assign to Post Types', 'presswow-socialimage' ),
					'fontFamily'      => __( 'Font Family', 'presswow-socialimage' ),
					'fontSize'        => __( 'Font Size', 'presswow-socialimage' ),
					'fontWeight'      => __( 'Font Weight', 'presswow-socialimage' ),
					'fontStyle'       => __( 'Font Style', 'presswow-socialimage' ),
					'textDecoration'  => __( 'Text Decoration', 'presswow-socialimage' ),
					'color'           => __( 'Color', 'presswow-socialimage' ),
					'textAlign'       => __( 'Text Align', 'presswow-socialimage' ),
					'lineHeight'      => __( 'Line Height', 'presswow-socialimage' ),
					'addTitle'        => __( 'Add title', 'presswow-socialimage' ),
					'backToTemplates' => __( 'Back to Templates', 'presswow-socialimage' ),
				),
			)
		);
	}

	/**
	 * Get registered image sizes with dimensions.
	 *
	 * @return array<array{slug: string, label: string, width: int, height: int}>
	 */
	private function get_image_sizes(): array {
		$sizes  = wp_get_registered_image_subsizes();
		$result = array();

		foreach ( $sizes as $slug => $data ) {
			$width  = (int) $data['width'];
			$height = (int) $data['height'];

			// Skip sizes without both dimensions (can't compute aspect ratio).
			if ( $width <= 0 || $height <= 0 ) {
				continue;
			}

			$result[] = array(
				'slug'   => $slug,
				'label'  => sprintf( '%s (%d × %d)', $slug, $width, $height ),
				'width'  => $width,
				'height' => $height,
			);
		}

		return $result;
	}

	/**
	 * Print @font-face CSS for all available fonts (bundled + custom).
	 *
	 * @return void
	 */
	public function print_font_faces(): void {
		$fonts = $this->font_resolver->get_available_fonts();

		echo '<style id="pwsocimg-font-faces">' . "\n";

		foreach ( $fonts as $font ) {
			$safe_family = $this->sanitize_css_font_family( (string) ( $font['family'] ?? '' ) );
			if ( '' === $safe_family ) {
				continue;
			}

			$variants = is_array( $font['variants'] ?? null ) ? $font['variants'] : array();

			foreach ( $variants as $variant ) {
				if ( ! is_array( $variant ) ) {
					continue;
				}

				$safe_url = $this->sanitize_css_font_url( (string) ( $variant['url'] ?? '' ) );
				if ( '' === $safe_url ) {
					continue;
				}

				$safe_weight = absint( $variant['weight'] ?? 400 );
				if ( $safe_weight < 100 || $safe_weight > 900 ) {
					$safe_weight = 400;
				}

				$safe_style = in_array( $variant['style'] ?? 'normal', array( 'normal', 'italic' ), true )
				? (string) $variant['style']
				: 'normal';

				printf(
					"@font-face { font-family: '%s'; src: url('%s') format('truetype'); font-weight: %d; font-style: %s; font-display: swap; }\n",
					$safe_family, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized for single-quoted CSS font-family string above.
					$safe_url, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized for single-quoted CSS url(...) above without HTML entity encoding.
					absint( $safe_weight ),
					$safe_style // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Strictly allowlisted to 'normal' or 'italic' above.
				);
			}
		}

		echo '</style>' . "\n";
	}

	/**
	 * Sanitize a font family name for safe interpolation inside single-quoted CSS strings.
	 *
	 * @param string $family Raw font family name.
	 * @return string Safe CSS font family name, or empty string when invalid.
	 */
	private function sanitize_css_font_family( string $family ): string {
		$family = sanitize_text_field( $family );
		$family = (string) preg_replace( '/[^\p{L}\p{N}\s\-_.&+]/u', '', $family );
		$family = (string) preg_replace( '/\s+/', ' ', $family );

		return trim( $family );
	}

	/**
	 * Sanitize a font URL for safe interpolation inside single-quoted CSS url('...').
	 *
	 * @param string $url Raw font URL.
	 * @return string Sanitized http(s) URL without unescaped CSS breakout characters.
	 */
	private function sanitize_css_font_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		$clean = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( '' === $clean || 1 === preg_match( '/[\x00-\x1f\x7f\s]/', $clean ) ) {
			return '';
		}

		return strtr(
			$clean,
			array(
				"'"  => '%27',
				'"'  => '%22',
				'\\' => '%5C',
				'('  => '%28',
				')'  => '%29',
				'<'  => '%3C',
				'>'  => '%3E',
				'{'  => '%7B',
				'}'  => '%7D',
				';'  => '%3B',
			)
		);
	}

	/**
	 * Enqueue sidebar panel assets in the block editor.
	 *
	 * @return void
	 */
	public function enqueue_sidebar_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}

		// Only load on post types that support featured images and are active in settings.
		if ( ! post_type_supports( $screen->post_type, 'thumbnail' ) || ! $this->settings->is_post_type_active( $screen->post_type ) ) {
			return;
		}

		$asset_file = PWSOCIMG_PATH . 'build/sidebar-panel/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		// Guarantee pwai-gutenberg is evaluated before the sidebar script so that
		// window.pwai is populated when SocialImageSidebar.js captures it at module scope.
		$deps = $asset['dependencies'];
		if ( wp_script_is( 'pwai-gutenberg', 'registered' ) && ! in_array( 'pwai-gutenberg', $deps, true ) ) {
			$deps[] = 'pwai-gutenberg';
		}

		wp_enqueue_script(
			'pwsocimg-sidebar-panel',
			PWSOCIMG_URL . 'build/sidebar-panel/index.js',
			$deps,
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		if ( file_exists( PWSOCIMG_PATH . 'build/sidebar-panel/index.css' ) ) {
			wp_enqueue_style(
				'pwsocimg-sidebar-panel',
				PWSOCIMG_URL . 'build/sidebar-panel/index.css',
				array( 'wp-components', 'wp-theme' ),
				$asset['version']
			);
		}

		$ai_available  = wp_script_is( 'pwai-gutenberg', 'registered' ) || wp_script_is( 'pwai-gutenberg', 'enqueued' );
		$auto_generate = $this->settings->is_auto_generate_enabled( $screen->post_type );

		wp_localize_script(
			'pwsocimg-sidebar-panel',
			'pwsocimgSidebar',
			array(
				'restUrl'           => rest_url( 'pwsocimg/v1/' ),
				'nonce'             => wp_create_nonce( 'wp_rest' ),
				'postType'          => $screen->post_type,
				'defaultTemplateId' => $this->settings->default_template( $screen->post_type ),
				'aiTemplatePath'    => $this->editor_integration->get_headline_ai_template_path(),
				'i18n'              => array(
					'panelTitle'      => __( 'Social Image', 'presswow-socialimage' ),
					'template'        => __( 'Template', 'presswow-socialimage' ),
					'noTemplate'      => __( 'Use default', 'presswow-socialimage' ),
					'headline'        => __( 'Image Headline', 'presswow-socialimage' ),
					'regenerate'      => __( 'Regenerate', 'presswow-socialimage' ),
					'regenerating'    => __( 'Regenerating...', 'presswow-socialimage' ),
					'generate'        => __( 'Generate', 'presswow-socialimage' ),
					'preview'         => __( 'Preview', 'presswow-socialimage' ),
					'noImage'         => __( 'Social image will be generated on publish.', 'presswow-socialimage' ),
					'noImageManual'   => __( 'Automatic generation is disabled for this post type. Click Generate to create a social image.', 'presswow-socialimage' ),
					'noFeaturedImage' => __( 'The default social image will be used. To generate a post-specific image, set a featured image.', 'presswow-socialimage' ),
					'noTemplates'     => __( 'No templates assigned to this post type. Configure templates in Settings > Social Image.', 'presswow-socialimage' ),
				),
			)
		);

		// wp_localize_script() stringifies scalars; patch the booleans separately.
		wp_add_inline_script(
			'pwsocimg-sidebar-panel',
			'pwsocimgSidebar.aiAvailable = ' . ( $ai_available ? 'true' : 'false' ) . ';',
			'before'
		);
		wp_add_inline_script(
			'pwsocimg-sidebar-panel',
			'pwsocimgSidebar.autoGenerate = ' . ( $auto_generate ? 'true' : 'false' ) . ';',
			'before'
		);
	}
}
