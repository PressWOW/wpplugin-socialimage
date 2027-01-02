<?php
/**
 * Main plugin orchestrator.
 *
 * @package PressWOW\SocialImage
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage;

use PressWOW\SocialImage\Abilities\Abilities_Registrar;
use PressWOW\SocialImage\Admin\Asset_Loader;
use PressWOW\SocialImage\Admin\Settings_Page;
use PressWOW\SocialImage\Admin\Template_Admin;
use PressWOW\SocialImage\Editor\Sidebar_Panel;
use PressWOW\SocialImage\Frontend\Feed_Tags;
use PressWOW\SocialImage\Frontend\Image_Data_Resolver;
use PressWOW\SocialImage\Frontend\Meta_Tags;
use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\PostTypes\Template_Post_Type;
use PressWOW\SocialImage\REST\Preview_Controller;
use PressWOW\SocialImage\REST\Regenerate_Controller;
use PressWOW\SocialImage\REST\Template_Controller;
use PressWOW\SocialImage\Services\Editor_Integration_Service;
use PressWOW\SocialImage\Services\Font_Resolver;
use PressWOW\SocialImage\Services\Generated_Media_Guard;
use PressWOW\SocialImage\Services\Hash_Service;
use PressWOW\SocialImage\Services\Image_Generator;
use PressWOW\SocialImage\Services\Shape_Renderer;
use PressWOW\SocialImage\Services\Template_Service;
use PressWOW\SocialImage\Services\Text_Renderer;

/**
 * Plugin singleton with request-audience service composition.
 */
final class Plugin {

	private static ?Plugin $instance = null;

	/** @var array<string, object> */
	private array $services = array();

	private bool $initialized = false;

	/** @var array<int, true> */
	private static array $pending_auto_generate_posts = array();

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {}

	private function __clone() {}

	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$settings           = $this->settings_repository();
		$template_service   = $this->template_service();
		$editor_integration = $this->service( 'editor_integration', static fn(): Editor_Integration_Service => new Editor_Integration_Service( $template_service ) );

		$settings->register_hooks();
		$this->service( 'template_post_type', static fn(): Template_Post_Type => new Template_Post_Type() )->register_hooks();
		$editor_integration->register_hooks();
		$this->service( 'sidebar_panel', static fn(): Sidebar_Panel => new Sidebar_Panel( $editor_integration, $settings ) )->register_hooks();

		add_filter( 'upload_mimes', array( $this, 'filter_upload_mimes' ), 10, 2 );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'filter_ttf_filetype_and_ext' ), 10, 5 );
		add_action( 'wp_after_insert_post', array( $this, 'maybe_generate_on_save' ), 20, 2 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'maybe_generate_on_meta_change' ), 20, 4 );
		}

		add_action( 'rest_api_init', array( $this, 'register_rest_hooks' ), 5 );
		add_action( 'wp_abilities_api_categories_init', array( Abilities_Registrar::class, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );

		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_action( 'wp', array( $this, 'register_frontend_hooks' ), 0 );
		}

		if ( is_admin() ) {
			$this->service( 'settings_page', static fn(): Settings_Page => new Settings_Page( $settings, $template_service ) )->register_hooks();
			$this->service( 'template_admin', static fn(): Template_Admin => new Template_Admin( $template_service, $settings ) )->register_hooks();
			$this->service( 'asset_loader', fn(): Asset_Loader => new Asset_Loader( $settings, $this->font_resolver(), $editor_integration ) )->register_hooks();
			$this->service( 'generated_media_guard', static fn(): Generated_Media_Guard => new Generated_Media_Guard() )->register_admin_hooks();
		}
	}

	public function register_rest_hooks(): void {
		$generator = $this->image_generator();
		$settings  = $this->settings_repository();
		$templates = $this->template_service();

		$this->service( 'template_controller', fn(): Template_Controller => new Template_Controller( $templates, $this->font_resolver() ) )->register_routes();
		$this->service( 'preview_controller', static fn(): Preview_Controller => new Preview_Controller( $generator ) )->register_routes();
		$this->service( 'regenerate_controller', static fn(): Regenerate_Controller => new Regenerate_Controller( $generator, $templates, $settings ) )->register_routes();
		$this->service( 'generated_media_guard', static fn(): Generated_Media_Guard => new Generated_Media_Guard() )->register_rest_hooks();
		$this->meta_tags()->register_oembed_hooks();
	}

	public function register_abilities(): void {
		$this->service( 'abilities_registrar', fn(): Abilities_Registrar => new Abilities_Registrar( $this->template_service(), $this->image_generator() ) )->register_abilities();
	}

	public function register_frontend_hooks(): void {
		$resolver = $this->image_data_resolver();
		$resolver->register_hooks();
		$this->service( 'feed_tags', static fn(): Feed_Tags => new Feed_Tags( $resolver ) )->register_hooks();
		$this->meta_tags()->register_hooks();
	}

	/** Allow TTF font uploads only for administrators (`manage_options`). */
	public function filter_upload_mimes( mixed $mimes, mixed $user = null ): mixed {
		if ( ! is_array( $mimes ) ) {
			return $mimes;
		}

		$can_manage = ( $user instanceof \WP_User || ( is_int( $user ) && $user > 0 ) )
		? user_can( $user, 'manage_options' )
		: current_user_can( 'manage_options' );

		if ( $can_manage && ! isset( $mimes['ttf'] ) ) {
			$mimes['ttf'] = 'font/sfnt';
		}

		return $mimes;
	}

	/** Validate `.ttf` uploads against administrator capability and SFNT magic headers. */
	public function filter_ttf_filetype_and_ext( mixed $data, mixed $file, mixed $filename, mixed $mimes = null, mixed $real_mime = false ): mixed {
		unset( $mimes, $real_mime );

		if ( ! is_array( $data ) || ! is_string( $file ) || ! is_string( $filename ) || ! str_ends_with( strtolower( $filename ), '.ttf' ) ) {
			return $data;
		}

		$valid        = current_user_can( 'manage_options' ) && self::has_valid_sfnt_header( $file );
		$data['ext']  = $valid ? 'ttf' : false;
		$data['type'] = $valid ? 'font/sfnt' : false;

		return $data;
	}

	/** Verify the 4-byte SFNT/TrueType magic header on an uploaded font file. */
	public static function has_valid_sfnt_header( string $file ): bool {
		if ( '' === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads 4-byte SFNT magic header from a local temporary upload file.
		$header = file_get_contents( $file, false, null, 0, 4 );

		return is_string( $header ) && in_array( $header, array( "\x00\x01\x00\x00", 'true', 'OTTO' ), true );
	}

	/** Lazily delegate post-save generation without loading GD services at boot. */
	public function maybe_generate_on_save( mixed $post_id, mixed $post ): void {
		if ( ! is_numeric( $post_id ) || ! $post instanceof \WP_Post ) {
			return;
		}

		$id = (int) $post_id;
		unset( self::$pending_auto_generate_posts[ $id ] );
		if ( ! Image_Generator::is_auto_generation_suppressed( $id ) ) {
			$this->image_generator()->maybe_generate_on_save( $id, $post );
		}
	}

	/** Coalesce featured-image and social-image meta changes until request shutdown. */
	public function maybe_generate_on_meta_change( mixed $meta_id, mixed $post_id, mixed $meta_key, mixed $meta_value ): void {
		unset( $meta_id, $meta_value );

		if ( ! is_string( $meta_key ) || ! is_numeric( $post_id ) ) {
			return;
		}

		$watched = 'deleted_post_meta' === current_filter()
		? array( '_pwsocimg_headline', '_pwsocimg_template_id' )
		: array( '_thumbnail_id', '_pwsocimg_headline', '_pwsocimg_template_id' );

		$id = (int) $post_id;
		if ( $id <= 0 || ! in_array( $meta_key, $watched, true ) || Image_Generator::is_auto_generation_suppressed( $id ) ) {
			return;
		}

		self::$pending_auto_generate_posts[ $id ] = true;
		if ( false === has_action( 'shutdown', array( $this, 'flush_pending_auto_generations' ) ) ) {
			add_action( 'shutdown', array( $this, 'flush_pending_auto_generations' ) );
		}
	}

	/** Flush coalesced automatic generation requests once per post ID. */
	public function flush_pending_auto_generations(): void {
		if ( array() === self::$pending_auto_generate_posts ) {
			return;
		}

		$post_ids                          = array_keys( self::$pending_auto_generate_posts );
		self::$pending_auto_generate_posts = array();
		$generator                         = $this->image_generator();

		foreach ( $post_ids as $post_id ) {
			if ( ! Image_Generator::is_auto_generation_suppressed( $post_id ) ) {
				$generator->maybe_generate_for_post_id( $post_id );
			}
		}
	}

	/** Cancel a queued coalesced generation for a post ID (e.g. during explicit regeneration). */
	public static function cancel_pending_auto_generation( int $post_id ): void {
		unset( self::$pending_auto_generate_posts[ $post_id ] );
	}

	/** Clear pending coalesced generation requests (used for test isolation). */
	public function clear_pending_auto_generations(): void {
		self::$pending_auto_generate_posts = array();
	}

	public function get_service( string $name ): ?object {
		return $this->services[ $name ] ?? null;
	}

	/**
	 * @template T of object
	 * @param callable(): T $factory Service factory.
	 * @return T
	 */
	private function service( string $name, callable $factory ): object {
		/** @var T */
		return $this->services[ $name ] ??= $factory();
	}

	private function settings_repository(): Settings_Repository {
		return $this->service( 'settings_repository', static fn(): Settings_Repository => new Settings_Repository() );
	}

	private function template_service(): Template_Service {
		return $this->service( 'template_service', fn(): Template_Service => new Template_Service( $this->settings_repository() ) );
	}

	private function font_resolver(): Font_Resolver {
		return $this->service( 'font_resolver', fn(): Font_Resolver => new Font_Resolver( $this->settings_repository() ) );
	}

	private function image_data_resolver(): Image_Data_Resolver {
		return $this->service( 'image_data_resolver', static fn(): Image_Data_Resolver => new Image_Data_Resolver() );
	}

	private function meta_tags(): Meta_Tags {
		return $this->service( 'meta_tags', fn(): Meta_Tags => new Meta_Tags( $this->settings_repository(), $this->image_data_resolver() ) );
	}

	private function image_generator(): Image_Generator {
		return $this->service(
			'image_generator',
			fn(): Image_Generator => new Image_Generator(
				$this->service( 'text_renderer', fn(): Text_Renderer => new Text_Renderer( $this->font_resolver() ) ),
				$this->service( 'shape_renderer', static fn(): Shape_Renderer => new Shape_Renderer() ),
				$this->service( 'hash_service', fn(): Hash_Service => new Hash_Service( $this->settings_repository() ) ),
				$this->template_service(),
				$this->settings_repository()
			)
		);
	}
}
