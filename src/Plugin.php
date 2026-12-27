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
use PressWOW\SocialImage\Options\Settings_Repository;

/**
 * Plugin singleton class.
 */
final class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Services container.
	 *
	 * @var array<string, object>
	 */
	private array $services = array();

	/**
	 * Guard against duplicate initialization.
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Post IDs queued for coalesced automatic generation in this request.
	 *
	 * @var array<int, bool>
	 */
	private array $pending_auto_generate_posts = array();

	/**
	 * Get plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor for singleton.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$this->init_shared_services();
		$this->register_shared_hooks();
		$this->register_deferred_audiences();

		if ( is_admin() ) {
			$this->init_admin_services();
			$this->register_admin_hooks();
		}
	}

	/**
	 * Initialize services with manual dependency injection.
	 *
	 * @return void
	 */
	private function init_shared_services(): void {
		$this->services['settings_repository'] = new Settings_Repository();
		$this->services['template_post_type']  = new Template_Post_Type();
		$this->services['template_service']    = new Template_Service( $this->services['settings_repository'] );
		$this->services['editor_integration']  = new Editor_Integration_Service( $this->services['template_service'] );
		$this->services['sidebar_panel']       = new Sidebar_Panel( $this->services['editor_integration'], $this->services['settings_repository'] );
	}

	/** Compose the font resolver once for administrator or REST consumers. */
	private function init_font_service(): void {
		if ( ! isset( $this->services['font_resolver'] ) ) {
			$this->services['font_resolver'] = new Font_Resolver( $this->services['settings_repository'] );
			$this->services['font_resolver']->register_hooks();
		}
	}

	/** Compose the expensive rendering graph only when generation can run. */
	private function init_generation_services(): void {
		if ( isset( $this->services['image_generator'] ) ) {
			return;
		}

		$this->init_font_service();
		$this->services['text_renderer']   = new Text_Renderer( $this->services['font_resolver'] );
		$this->services['shape_renderer']  = new Shape_Renderer();
		$this->services['hash_service']    = new Hash_Service( $this->services['settings_repository'] );
		$this->services['image_generator'] = new Image_Generator(
			$this->services['text_renderer'],
			$this->services['shape_renderer'],
			$this->services['hash_service'],
			$this->services['template_service'],
			$this->services['settings_repository']
		);
	}

	/** Compose administrator-only editor and template services. */
	private function init_admin_services(): void {
		$this->init_font_service();
		$this->services['settings_page']           = new Settings_Page( $this->services['settings_repository'] );
		$this->services['template_admin']          = new Template_Admin( $this->services['template_service'], $this->services['settings_repository'] );
		$this->services['asset_loader']            = new Asset_Loader( $this->services['settings_repository'], $this->services['font_resolver'], $this->services['editor_integration'] );
		$this->services['generated_media_guard'] ??= new Generated_Media_Guard();
	}

	/** Compose lightweight frontend metadata services. */
	private function init_frontend_services(): void {
		if ( isset( $this->services['meta_tags'] ) ) {
			return;
		}

		$this->services['image_data_resolver'] = new Image_Data_Resolver();
		$this->services['feed_tags']           = new Feed_Tags( $this->services['image_data_resolver'] );
		$this->services['meta_tags']           = new Meta_Tags(
			$this->services['settings_repository'],
			$this->services['image_data_resolver']
		);
	}

	/** Compose REST controllers and their rendering dependencies. */
	private function init_rest_services(): void {
		if ( isset( $this->services['template_controller'] ) ) {
			return;
		}

		$this->init_generation_services();
		$this->services['generated_media_guard'] ??= new Generated_Media_Guard();
		$this->services['template_controller']     = new Template_Controller( $this->services['template_service'], $this->services['font_resolver'] );
		$this->services['preview_controller']      = new Preview_Controller(
			$this->services['image_generator']
		);
		$this->services['regenerate_controller']   = new Regenerate_Controller(
			$this->services['image_generator'],
			$this->services['template_service'],
			$this->services['settings_repository']
		);
	}

	/** Compose lazy Abilities API registrar. */
	private function init_abilities_service(): void {
		$this->init_generation_services();
		$this->services['abilities_registrar'] ??= new Abilities_Registrar(
			$this->services['template_service'],
			$this->services['image_generator']
		);
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	private function register_shared_hooks(): void {
		$this->services['settings_repository']->register_hooks();
		$this->services['template_post_type']->register_hooks();
		$this->services['editor_integration']->register_hooks();
		$this->services['sidebar_panel']->register_hooks();

		add_filter( 'upload_mimes', array( $this, 'filter_upload_mimes' ), 10, 2 );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'filter_ttf_filetype_and_ext' ), 10, 5 );

		add_action( 'wp_after_insert_post', array( $this, 'maybe_generate_on_save' ), 20, 2 );
		add_action( 'added_post_meta', array( $this, 'maybe_generate_on_thumbnail_change' ), 20, 4 );
		add_action( 'updated_post_meta', array( $this, 'maybe_generate_on_thumbnail_change' ), 20, 4 );
		add_action( 'added_post_meta', array( $this, 'maybe_generate_on_social_image_meta_change' ), 20, 4 );
		add_action( 'updated_post_meta', array( $this, 'maybe_generate_on_social_image_meta_change' ), 20, 4 );
		add_action( 'deleted_post_meta', array( $this, 'maybe_generate_on_social_image_meta_change' ), 20, 4 );
	}

	/** Register administrator-only hooks. */
	private function register_admin_hooks(): void {
		$this->services['settings_page']->register_hooks();
		$this->services['template_admin']->register_hooks();
		$this->services['asset_loader']->register_hooks();
		$this->services['generated_media_guard']->register_admin_hooks();
	}

	/** Register lazy request audiences. */
	private function register_deferred_audiences(): void {
		add_action( 'rest_api_init', array( $this, 'register_rest_hooks' ), 5 );
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_ability_categories' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );

		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_action( 'wp', array( $this, 'register_frontend_hooks' ), 0 );
		}
	}

	/** Compose REST services and register their routes. */
	public function register_rest_hooks(): void {
		$this->init_rest_services();
		$this->services['template_controller']->register_routes();
		$this->services['preview_controller']->register_routes();
		$this->services['regenerate_controller']->register_routes();
		$this->services['generated_media_guard']->register_rest_hooks();
	}

	/** Register PressWOW Social Image ability categories lazily. */
	public function register_ability_categories(): void {
		Abilities_Registrar::register_categories();
	}

	/** Register PressWOW Social Image abilities lazily. */
	public function register_abilities(): void {
		$this->init_abilities_service();
		$this->services['abilities_registrar']->register_abilities();
	}

	/** Compose frontend tags after WordPress resolves a public query. */
	public function register_frontend_hooks(): void {
		$this->init_frontend_services();
		$this->services['image_data_resolver']->register_hooks();
		$this->services['feed_tags']->register_hooks();
		$this->services['meta_tags']->register_hooks();
	}

	/**
	 * Allow TTF font uploads only for administrators (`manage_options`).
	 *
	 * @param mixed $mimes Allowed MIME types.
	 * @param mixed $user  User ID, WP_User object, or null for the current user.
	 * @return mixed Modified MIME types when permitted.
	 */
	public function filter_upload_mimes( mixed $mimes, mixed $user = null ): mixed {
		if ( ! is_array( $mimes ) ) {
			return $mimes;
		}

		$can_manage = ( $user instanceof \WP_User || ( is_int( $user ) && $user > 0 ) )
		? user_can( $user, 'manage_options' )
		: current_user_can( 'manage_options' );

		if ( ! $can_manage ) {
			return $mimes;
		}

		if ( ! isset( $mimes['ttf'] ) ) {
			$mimes['ttf'] = 'font/sfnt';
		}

		return $mimes;
	}

	/**
	 * Validate `.ttf` uploads against administrator capability and SFNT magic headers.
	 *
	 * @param mixed $data      File data array.
	 * @param mixed $file      Full path to the temporary file.
	 * @param mixed $filename  Uploaded filename.
	 * @param mixed $mimes     Allowed MIME types.
	 * @param mixed $real_mime Detected MIME type.
	 * @return mixed Verified file data array.
	 */
	public function filter_ttf_filetype_and_ext( mixed $data, mixed $file, mixed $filename, mixed $mimes = null, mixed $real_mime = false ): mixed {
		unset( $mimes, $real_mime );

		if ( ! is_array( $data ) || ! is_string( $file ) || ! is_string( $filename ) ) {
			return $data;
		}

		if ( ! str_ends_with( strtolower( $filename ), '.ttf' ) ) {
			return $data;
		}

		if ( ! current_user_can( 'manage_options' ) || ! self::has_valid_sfnt_header( $file ) ) {
			$data['ext']  = false;
			$data['type'] = false;
			return $data;
		}

		$data['ext']  = 'ttf';
		$data['type'] = 'font/sfnt';

		return $data;
	}

	/**
	 * Verify the 4-byte SFNT/TrueType magic header on an uploaded font file.
	 *
	 * @param string $file Absolute path to the candidate font file.
	 * @return bool True when the file starts with a recognized SFNT header.
	 */
	public static function has_valid_sfnt_header( string $file ): bool {
		if ( '' === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads 4-byte SFNT magic header from a local temporary upload file.
		$header = file_get_contents( $file, false, null, 0, 4 );
		if ( ! is_string( $header ) || 4 !== strlen( $header ) ) {
			return false;
		}

		return in_array( $header, array( "\x00\x01\x00\x00", 'true', 'OTTO' ), true );
	}

	/**
	 * Lazily delegate post-save generation without loading GD services at boot.
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $post    Post object.
	 * @return void
	 */
	public function maybe_generate_on_save( mixed $post_id, mixed $post ): void {
		if ( ! is_numeric( $post_id ) || ! $post instanceof \WP_Post ) {
			return;
		}

		$id = (int) $post_id;
		unset( $this->pending_auto_generate_posts[ $id ] );

		if ( Image_Generator::is_auto_generation_suppressed( $id ) ) {
			return;
		}

		$this->init_generation_services();
		$this->services['image_generator']->maybe_generate_on_save( $id, $post );
	}

	/**
	 * Coalesce featured-image changes until request shutdown.
	 *
	 * @param mixed $meta_id    Meta ID.
	 * @param mixed $post_id    Post ID.
	 * @param mixed $meta_key   Meta key.
	 * @param mixed $meta_value Meta value.
	 * @return void
	 */
	public function maybe_generate_on_thumbnail_change( mixed $meta_id, mixed $post_id, mixed $meta_key, mixed $meta_value ): void {
		unset( $meta_id, $meta_value );

		if ( '_thumbnail_id' !== $meta_key || ! is_numeric( $post_id ) ) {
			return;
		}

		$id = (int) $post_id;
		if ( $id <= 0 || Image_Generator::is_auto_generation_suppressed( $id ) ) {
			return;
		}

		$this->queue_auto_generation( $id );
	}

	/**
	 * Coalesce social-image meta changes until request shutdown.
	 *
	 * @param mixed $meta_id    Metadata identifier or identifiers.
	 * @param mixed $post_id    Post ID.
	 * @param mixed $meta_key   Meta key.
	 * @param mixed $meta_value Meta value.
	 * @return void
	 */
	public function maybe_generate_on_social_image_meta_change( mixed $meta_id, mixed $post_id, mixed $meta_key, mixed $meta_value ): void {
		unset( $meta_id, $meta_value );

		if ( ! is_string( $meta_key ) || ! in_array( $meta_key, array( '_pwsocimg_headline', '_pwsocimg_template_id' ), true ) || ! is_numeric( $post_id ) ) {
			return;
		}

		$id = (int) $post_id;
		if ( $id <= 0 || Image_Generator::is_auto_generation_suppressed( $id ) ) {
			return;
		}

		$this->queue_auto_generation( $id );
	}

	/**
	 * Flush coalesced automatic generation requests once per post ID.
	 *
	 * @return void
	 */
	public function flush_pending_auto_generations(): void {
		if ( array() === $this->pending_auto_generate_posts ) {
			return;
		}

		$post_ids                          = array_keys( $this->pending_auto_generate_posts );
		$this->pending_auto_generate_posts = array();

		$this->init_generation_services();

		foreach ( $post_ids as $post_id ) {
			if ( ! Image_Generator::is_auto_generation_suppressed( $post_id ) ) {
				$this->services['image_generator']->maybe_generate_for_post_id( $post_id );
			}
		}
	}

	/**
	 * Clear pending coalesced generation requests (used for test isolation).
	 *
	 * @return void
	 */
	public function clear_pending_auto_generations(): void {
		$this->pending_auto_generate_posts = array();
	}

	/**
	 * Queue a post ID for coalesced generation on shutdown without loading GD eagerly.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function queue_auto_generation( int $post_id ): void {
		$this->pending_auto_generate_posts[ $post_id ] = true;
		if ( false === has_action( 'shutdown', array( $this, 'flush_pending_auto_generations' ) ) ) {
			add_action( 'shutdown', array( $this, 'flush_pending_auto_generations' ) );
		}
	}

	/**
	 * Get a service from the container.
	 *
	 * @param string $name Service name.
	 * @return object|null
	 */
	public function get_service( string $name ): ?object {
		return $this->services[ $name ] ?? null;
	}
}
