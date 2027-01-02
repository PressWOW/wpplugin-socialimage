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
 * Conditionally enqueues admin JS/CSS for the template editor and Gutenberg sidebar panel.
 */
class Asset_Loader {

	public function __construct(
		private Settings_Repository $settings,
		private Font_Resolver $font_resolver,
		private Editor_Integration_Service $editor_integration
	) {}

	public function register_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_sidebar_assets' ) );
	}

	public function enqueue_editor_assets( mixed $hook ): void {
		if ( 'admin_page_pwsocimg-template-editor' !== $hook || ! $this->enqueue_built_bundle( 'pwsocimg-template-editor', 'template-editor' ) ) {
			return;
		}

		wp_enqueue_media();
		add_action( 'admin_head', array( $this, 'print_font_faces' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only template editor selection.
		$raw_id      = $_GET['template_id'] ?? null;
		$template_id = is_scalar( $raw_id ) ? absint( wp_unslash( (string) $raw_id ) ) : 0;

		$this->attach_inline_config(
			'pwsocimg-template-editor',
			'pwsocimgSettings',
			array(
				'templateId'   => $template_id,
				'templatesUrl' => admin_url( 'options-general.php?page=pwsocimg-templates' ),
				'imageSizes'   => $this->get_image_sizes(),
				'fonts'        => $this->font_resolver->get_available_fonts(),
				'postTypes'    => Settings_Page::get_public_post_type_options(),
			)
		);
	}

	public function print_font_faces(): void {
		echo '<style id="pwsocimg-font-faces">' . "\n";

		foreach ( $this->font_resolver->get_available_fonts() as $font ) {
			$safe_family = $this->sanitize_css_font_family( (string) ( $font['family'] ?? '' ) );
			if ( '' === $safe_family ) {
				continue;
			}

			foreach ( $font['variants'] as $variant ) {
				$safe_url = $this->sanitize_css_font_url( $variant['url'] );
				if ( '' === $safe_url ) {
					continue;
				}

				$weight     = absint( $variant['weight'] );
				$weight     = ( $weight >= 100 && $weight <= 900 ) ? $weight : 400;
				$safe_style = in_array( $variant['style'], array( 'normal', 'italic' ), true ) ? $variant['style'] : 'normal';

				printf(
					"@font-face { font-family: '%s'; src: url('%s') format('truetype'); font-weight: %d; font-style: %s; font-display: swap; }\n",
					$safe_family, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized for single-quoted CSS font-family string above.
					$safe_url, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized for single-quoted CSS url(...) above without HTML entity encoding.
					absint( $weight ),
					$safe_style // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Strictly allowlisted to 'normal' or 'italic' above.
				);
			}
		}

		echo '</style>' . "\n";
	}

	public function enqueue_sidebar_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || ! post_type_supports( $screen->post_type, 'thumbnail' ) || ! $this->settings->is_post_type_active( $screen->post_type ) ) {
			return;
		}

		$ai_available = wp_script_is( 'pwai-gutenberg', 'enqueued' );
		if ( $ai_available && function_exists( 'pwai_is_available' ) ) {
			$ai_available = (bool) pwai_is_available();
		}
		if ( ! $this->enqueue_built_bundle( 'pwsocimg-sidebar-panel', 'sidebar-panel', $ai_available ? array( 'pwai-gutenberg' ) : array() ) ) {
			return;
		}

		$this->attach_inline_config(
			'pwsocimg-sidebar-panel',
			'pwsocimgSidebar',
			array(
				'postType'          => $screen->post_type,
				'defaultTemplateId' => $this->settings->default_template( $screen->post_type ),
				'promptFile'        => $this->editor_integration->get_headline_ai_prompt_file(),
				'aiAvailable'       => $ai_available,
				'autoGenerate'      => $this->settings->is_auto_generate_enabled( $screen->post_type ),
			)
		);
	}

	/** @param array<int, string> $extra_deps Additional script dependencies. */
	private function enqueue_built_bundle( string $handle, string $bundle_dir, array $extra_deps = array() ): bool {
		$base_path  = PWSOCIMG_PATH . 'build/' . $bundle_dir . '/';
		$asset_file = $base_path . 'index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return false;
		}

		$asset = require $asset_file;
		wp_enqueue_script(
			$handle,
			PWSOCIMG_URL . 'build/' . $bundle_dir . '/index.js',
			array_values( array_unique( array_merge( $asset['dependencies'], $extra_deps ) ) ),
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_set_script_translations( $handle, 'presswow-socialimage', PWSOCIMG_PATH . 'languages' );

		if ( file_exists( $base_path . 'index.css' ) ) {
			wp_enqueue_style( $handle, PWSOCIMG_URL . 'build/' . $bundle_dir . '/index.css', array( 'wp-components', 'wp-theme' ), $asset['version'] );
		}

		return true;
	}

	/** @param array<string, mixed> $config JSON-serializable config object. */
	private function attach_inline_config( string $handle, string $global_name, array $config ): void {
		$json = wp_json_encode( $config, JSON_HEX_TAG );
		if ( false !== $json ) {
			wp_add_inline_script( $handle, sprintf( 'window.%s = %s;', $global_name, $json ), 'before' );
		}
	}

	/** @return array<int, array{slug: string, label: string, width: int, height: int}> */
	private function get_image_sizes(): array {
		$result = array();
		foreach ( wp_get_registered_image_subsizes() as $slug => $data ) {
			$width  = (int) $data['width'];
			$height = (int) $data['height'];
			if ( $width > 0 && $height > 0 ) {
				$result[] = array(
					'slug'   => $slug,
					'label'  => sprintf( '%s (%d × %d)', $slug, $width, $height ),
					'width'  => $width,
					'height' => $height,
				);
			}
		}

		return $result;
	}

	private function sanitize_css_font_family( string $family ): string {
		$family = (string) preg_replace( '/[^\p{L}\p{N}\s\-_.&+]/u', '', sanitize_text_field( $family ) );

		return trim( (string) preg_replace( '/\s+/', ' ', $family ) );
	}

	private function sanitize_css_font_url( string $url ): string {
		$clean = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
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
}
