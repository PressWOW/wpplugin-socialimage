<?php
/**
 * Template admin pages.
 *
 * @package PressWOW\SocialImage\Admin
 */

declare( strict_types=1 );

namespace PressWOW\SocialImage\Admin;

use PressWOW\SocialImage\Options\Settings_Repository;
use PressWOW\SocialImage\Services\Template_Service;

/**
 * Admin menu pages for managing social image templates.
 */
class Template_Admin {

	/**
	 * Constructor.
	 *
	 * @param Template_Service    $template_service Template service.
	 * @param Settings_Repository $settings         Settings repository.
	 */
	public function __construct(
		private Template_Service $template_service,
		private Settings_Repository $settings = new Settings_Repository()
	) {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_menu', array( $this, 'hide_settings_submenu' ), 999 );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'admin_title', array( $this, 'set_admin_title' ), 10, 2 );
	}

	/**
	 * Register admin menu pages.
	 *
	 * @return void
	 */
	public function register_admin_menu(): void {
		// Settings > Social Image.
		add_options_page(
			__( 'Social Image Templates', 'presswow-socialimage' ),
			__( 'Social Image', 'presswow-socialimage' ),
			'manage_options',
			'pwsocimg-templates',
			array( $this, 'render_templates_page' )
		);

		// Add/Edit template page (hidden from menu).
		add_submenu_page(
			'',
			__( 'Edit Template', 'presswow-socialimage' ),
			'',
			'manage_options',
			'pwsocimg-template-editor',
			array( $this, 'render_editor_page' )
		);

		// Regenerate page (hidden from menu, accessed via tab).
		add_submenu_page(
			'',
			__( 'Regenerate Social Images', 'presswow-socialimage' ),
			'',
			'manage_options',
			'pwsocimg-regenerate',
			array( $this, 'render_regenerate_page' )
		);
	}

	/**
	 * Hide the settings submenu so only one "Social Image" entry appears.
	 *
	 * @return void
	 */
	public function hide_settings_submenu(): void {
		remove_submenu_page( 'options-general.php', 'pwsocimg-settings' );
	}

	/**
	 * Enqueue styles and scripts for template, settings, and regeneration admin pages.
	 *
	 * @param mixed $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( mixed $hook_suffix ): void {
		if ( ! is_string( $hook_suffix ) || ! in_array( $hook_suffix, array( 'settings_page_pwsocimg-templates', 'settings_page_pwsocimg-settings', 'admin_page_pwsocimg-regenerate' ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'pwsocimg-template-admin',
			PWSOCIMG_URL . 'assets/css/template-admin.css',
			array( 'wp-theme' ),
			PWSOCIMG_VERSION
		);

		if ( 'admin_page_pwsocimg-regenerate' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'pwsocimg-regenerate',
			PWSOCIMG_URL . 'assets/js/regenerate-page.js',
			array(),
			PWSOCIMG_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'pwsocimg-regenerate',
			'pwsocimgRegenerate',
			array(
				'restUrl' => rest_url( 'pwsocimg/v1/regenerate' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'generated'          => __( 'Generated', 'presswow-socialimage' ),
					'skipped'            => __( 'Skipped', 'presswow-socialimage' ),
					'error'              => __( 'Error', 'presswow-socialimage' ),
					'edit'               => __( 'Edit', 'presswow-socialimage' ),
					'view'               => __( 'View', 'presswow-socialimage' ),
					'requestFailed'      => __( 'Request failed', 'presswow-socialimage' ),
					'unexpectedResponse' => __( 'Unexpected response from server.', 'presswow-socialimage' ),
					'postsProcessed'     => __( 'posts processed', 'presswow-socialimage' ),
					'errorPrefix'        => __( 'Error:', 'presswow-socialimage' ),
				),
			)
		);
	}

	/**
	 * Set browser tab title for plugin admin pages.
	 *
	 * Hidden submenu pages (parent = null) are not in WordPress's menu arrays,
	 * so get_admin_page_title() returns empty and the tab shows only the blog name.
	 *
	 * @param mixed $admin_title The full admin title (page < blog -- WordPress).
	 * @param mixed $title       The page-specific title portion.
	 * @return string Modified admin title.
	 */
	public function set_admin_title( mixed $admin_title, mixed $title ): string {
		$safe_admin_title = is_string( $admin_title ) ? $admin_title : '';
		if ( ! empty( $title ) ) {
			return $safe_admin_title;
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return $safe_admin_title;
		}

		$titles = array(
			'settings_page_pwsocimg-templates'    => __( 'Social Image Templates', 'presswow-socialimage' ),
			'settings_page_pwsocimg-settings'     => __( 'Social Image Settings', 'presswow-socialimage' ),
			'admin_page_pwsocimg-template-editor' => __( 'Edit Template', 'presswow-socialimage' ),
			'admin_page_pwsocimg-regenerate'      => __( 'Regenerate Social Images', 'presswow-socialimage' ),
		);

		$page_title = $titles[ $screen->id ] ?? '';
		if ( '' === $page_title ) {
			return $safe_admin_title;
		}

		/* translators: 1: page title, 2: blog name */
		return sprintf( __( '%1$s &lsaquo; %2$s &#8212; WordPress', 'presswow-socialimage' ), $page_title, get_bloginfo( 'name' ) );
	}

	/**
	 * Handle admin actions (create/delete/clone templates).
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ( isset( $_GET['pwsocimg_delete'] ) || isset( $_GET['pwsocimg_create'] ) || isset( $_GET['pwsocimg_clone'] ) ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'presswow-socialimage' ), '', array( 'response' => 403 ) );
		}

		// Handle delete action with template-bound nonce.
		if ( isset( $_GET['pwsocimg_delete'], $_GET['_wpnonce'] ) ) {
			$template_id = is_scalar( $_GET['pwsocimg_delete'] )
			? absint( wp_unslash( (string) $_GET['pwsocimg_delete'] ) )
			: 0;
			$nonce       = is_string( $_GET['_wpnonce'] )
			? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) )
			: '';

			if ( $template_id <= 0 || '' === $nonce || ! wp_verify_nonce( $nonce, 'pwsocimg_delete_template_' . $template_id ) ) {
				wp_die( esc_html__( 'Security check failed.', 'presswow-socialimage' ) );
			}

			$this->template_service->delete_template( $template_id );

			wp_safe_redirect( admin_url( 'options-general.php?page=pwsocimg-templates&deleted=1' ) );
			exit;
		}

		// Handle create action.
		if ( isset( $_GET['pwsocimg_create'], $_GET['_wpnonce'] ) ) {
			$nonce = is_string( $_GET['_wpnonce'] )
			? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) )
			: '';

			if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'pwsocimg_create_template' ) ) {
				wp_die( esc_html__( 'Security check failed.', 'presswow-socialimage' ) );
			}

			$template_id = $this->template_service->create_template(
				__( 'Untitled Template', 'presswow-socialimage' )
			);

			if ( $template_id ) {
				wp_safe_redirect( admin_url( 'admin.php?page=pwsocimg-template-editor&template_id=' . $template_id ) );
				exit;
			}
		}

		// Handle clone action.
		if ( isset( $_GET['pwsocimg_clone'], $_GET['_wpnonce'] ) ) {
			$source_id = is_scalar( $_GET['pwsocimg_clone'] )
			? absint( wp_unslash( (string) $_GET['pwsocimg_clone'] ) )
			: 0;
			$nonce     = is_string( $_GET['_wpnonce'] )
			? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) )
			: '';

			if ( $source_id <= 0 || '' === $nonce || ! wp_verify_nonce( $nonce, 'pwsocimg_clone_template_' . $source_id ) ) {
				wp_die( esc_html__( 'Security check failed.', 'presswow-socialimage' ) );
			}

			$source = $this->template_service->get_template( $source_id );
			if ( $source ) {
				/* translators: %s: original template title */
				$title  = sprintf( __( 'Copy of %s', 'presswow-socialimage' ), $source['title'] );
				$new_id = $this->template_service->create_template( $title, $source['config'], $source['post_types'] );

				if ( $new_id ) {
					wp_safe_redirect( admin_url( 'admin.php?page=pwsocimg-template-editor&template_id=' . $new_id ) );
					exit;
				}
			}

			wp_safe_redirect( admin_url( 'options-general.php?page=pwsocimg-templates' ) );
			exit;
		}
	}

	/**
	 * Render tab navigation.
	 *
	 * @param string $active Active tab slug ('templates' or 'settings').
	 * @return void
	 */
	private function render_tabs( string $active ): void {
		$tabs = array(
			'templates'  => array(
				'label' => __( 'Templates', 'presswow-socialimage' ),
				'url'   => admin_url( 'options-general.php?page=pwsocimg-templates' ),
			),
			'settings'   => array(
				'label' => __( 'Settings', 'presswow-socialimage' ),
				'url'   => admin_url( 'options-general.php?page=pwsocimg-settings' ),
			),
			'regenerate' => array(
				'label' => __( 'Regenerate', 'presswow-socialimage' ),
				'url'   => admin_url( 'admin.php?page=pwsocimg-regenerate' ),
			),
		);

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $slug => $tab ) {
			$is_active = ( $active === $slug );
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
	 * Render the templates list page.
	 *
	 * @return void
	 */
	public function render_templates_page(): void {
		$templates = $this->template_service->get_templates();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Social Image', 'presswow-socialimage' ); ?></h1>
		<?php $this->render_tabs( 'templates' ); ?>
			<hr class="wp-header-end" />

			<div class="pwsocimg-tab-content">
				<div class="pwsocimg-tab-header">
					<h2 class="wp-heading-inline"><?php esc_html_e( 'Templates', 'presswow-socialimage' ); ?></h2>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'options-general.php?page=pwsocimg-templates&pwsocimg_create=1' ), 'pwsocimg_create_template' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'presswow-socialimage' ); ?></a>
				</div>

				<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice flag. ?>
		<?php if ( isset( $_GET['deleted'] ) ) : ?>
					<div class="notice notice-success is-dismissible">
						<p><?php esc_html_e( 'Template deleted.', 'presswow-socialimage' ); ?></p>
					</div>
				<?php endif; ?>

		<?php if ( empty( $templates ) ) : ?>
					<p><?php esc_html_e( 'No templates yet. Create your first template above.', 'presswow-socialimage' ); ?></p>
				<?php else : ?>
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th class="column-primary"><?php esc_html_e( 'Template Name', 'presswow-socialimage' ); ?></th>
								<th><?php esc_html_e( 'Post Types', 'presswow-socialimage' ); ?></th>
								<th><?php esc_html_e( 'Layers', 'presswow-socialimage' ); ?></th>
							</tr>
						</thead>
						<tbody>
					<?php
					/**
					 * Filter whether the template list shows the Clone row action.
					 *
					 * @param bool $show Whether to display the Clone action.
					 */
					$clone_active = (bool) apply_filters( 'pwsocimg_show_clone_action', true );
					?>
					<?php
					foreach ( $templates as $template ) :
						$edit_url   = admin_url( 'admin.php?page=pwsocimg-template-editor&template_id=' . $template['id'] );
						$delete_url = wp_nonce_url( admin_url( 'options-general.php?page=pwsocimg-templates&pwsocimg_delete=' . $template['id'] ), 'pwsocimg_delete_template_' . $template['id'] );
						$clone_url  = wp_nonce_url( admin_url( 'options-general.php?page=pwsocimg-templates&pwsocimg_clone=' . $template['id'] ), 'pwsocimg_clone_template_' . $template['id'] );
						?>
								<tr>
									<td class="column-primary">
										<strong>
											<a class="row-title" href="<?php echo esc_url( $edit_url ); ?>">
						<?php echo esc_html( $template['title'] ); ?>
											</a>
										</strong>
										<div class="row-actions">
											<span class="edit">
												<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'presswow-socialimage' ); ?></a> | </span>
						<?php
						if ( $clone_active ) :
							?>
													<span class="clone">
												<a href="<?php echo esc_url( $clone_url ); ?>"><?php esc_html_e( 'Clone', 'presswow-socialimage' ); ?></a> | </span><?php endif; ?><span class="trash">
												<a href="<?php echo esc_url( $delete_url ); ?>" class="submitdelete" onclick="return confirm('<?php esc_attr_e( 'Delete this template?', 'presswow-socialimage' ); ?>');"><?php esc_html_e( 'Delete', 'presswow-socialimage' ); ?></a>
											</span>
										</div>
									</td>
									<td>
						<?php
						$pt_labels = array();
						foreach ( $template['post_types'] as $pt ) {
							$pt_obj      = get_post_type_object( $pt );
							$pt_labels[] = $pt_obj ? $pt_obj->label : $pt;
						}
						$post_type_labels = implode( ', ', $pt_labels );
						echo esc_html( '' !== $post_type_labels ? $post_type_labels : '—' );
						?>
									</td>
									<td>
						<?php echo esc_html( (string) count( $template['config']['layers'] ?? array() ) ); ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the regenerate page.
	 *
	 * @return void
	 */
	public function render_regenerate_page(): void {
		$post_types = Settings_Page::get_public_post_types();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Social Image', 'presswow-socialimage' ); ?></h1>
		<?php $this->render_tabs( 'regenerate' ); ?>
			<hr class="wp-header-end" />

			<div class="pwsocimg-tab-content">
				<h2><?php esc_html_e( 'Regenerate Social Images', 'presswow-socialimage' ); ?></h2>
				<p><?php esc_html_e( 'Select the post types you want to regenerate social images for. This will regenerate all images for published posts of the selected types.', 'presswow-socialimage' ); ?></p>

				<fieldset id="pwsocimg-regen-post-types">
		<?php
		$has_published_posts = false;
		foreach ( $post_types as $pt ) :
			if ( ! $this->settings->is_post_type_active( $pt->name ) ) {
				continue;
			}
			$count = (int) ( wp_count_posts( $pt->name )->publish ?? 0 );
			if ( 0 === $count ) {
				continue;
			}
			$has_published_posts = true;
			?>
						<label class="pwsocimg-regen-label">
							<input type="checkbox" name="post_type" value="<?php echo esc_attr( $pt->name ); ?>" />
			<?php echo esc_html( $pt->label ); ?>
							<span class="pwsocimg-regen-count">(<?php echo esc_html( (string) $count ); ?>)</span>
						</label>
					<?php endforeach; ?>
		<?php if ( ! $has_published_posts ) : ?>
						<p class="pwsocimg-regen-empty"><?php esc_html_e( 'No published posts found for supported post types.', 'presswow-socialimage' ); ?></p>
					<?php endif; ?>
				</fieldset>

				<p class="pwsocimg-regen-actions">
					<button type="button" id="pwsocimg-regen-start" class="button button-primary" disabled>
		<?php esc_html_e( 'Regenerate', 'presswow-socialimage' ); ?>
					</button>
				</p>

				<div id="pwsocimg-regen-progress" class="pwsocimg-regen-progress">
					<div class="pwsocimg-regen-progress-track">
						<div id="pwsocimg-regen-bar" class="pwsocimg-regen-progress-bar"></div>
					</div>
					<p id="pwsocimg-regen-status" class="pwsocimg-regen-progress-status"></p>
				</div>

				<div id="pwsocimg-regen-log" class="pwsocimg-regen-log">
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th class="pwsocimg-regen-col-post"><?php esc_html_e( 'Post', 'presswow-socialimage' ); ?></th>
								<th class="pwsocimg-regen-col-status"><?php esc_html_e( 'Status', 'presswow-socialimage' ); ?></th>
								<th class="pwsocimg-regen-col-details"><?php esc_html_e( 'Details', 'presswow-socialimage' ); ?></th>
							</tr>
						</thead>
						<tbody id="pwsocimg-regen-log-body"></tbody>
					</table>
				</div>

				<div id="pwsocimg-regen-done" class="notice notice-success pwsocimg-regen-done">
					<p><?php esc_html_e( 'Regeneration complete!', 'presswow-socialimage' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the template editor page (React mount point).
	 *
	 * @return void
	 */
	public function render_editor_page(): void {
		$template_id = 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only template editor selection.
		if ( isset( $_GET['template_id'] ) && is_scalar( $_GET['template_id'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only template editor selection.
			$template_id = absint( wp_unslash( (string) $_GET['template_id'] ) );
		}
		?>
		<div class="wrap">
			<div id="pwsocimg-template-editor" data-template-id="<?php echo esc_attr( (string) $template_id ); ?>"></div>
		</div>
		<?php
	}
}
