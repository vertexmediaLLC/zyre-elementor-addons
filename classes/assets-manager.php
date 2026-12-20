<?php

namespace VertexMediaLLC\ZyreElementorAddons;

use Elementor\Core\Files\CSS\Post as Post_CSS;
use Elementor\Core\Settings\Manager as SettingsManager;

defined( 'ABSPATH' ) || die();

/**
 * Assets_Manager class
 *
 * @since 1.0.0
 */
class Assets_Manager {

	public static $suffix;

	/**
	 * Bind hook and run internal methods here
	 */
	public static function init() {
		self::$suffix = zyreladdons_is_script_debug_enabled() ? '.' : '.min.';

		add_action( 'wp_head', array( __CLASS__, 'enqueue_initial_css' ), 1 );

		// Frontend scripts.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'frontend_register' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'frontend_enqueue' ), 100 );
		add_action( 'elementor/css-file/post/enqueue', array( __CLASS__, 'frontend_elementor_post_enqueue' ) );

		// Edit and enqueue in Elementor preview mode.
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'enqueue_elementor_preview_styles' ) );

		// Enqueue Elementor editor scripts.
		add_action( 'elementor/editor/after_enqueue_scripts', array( __CLASS__, 'elementor_editor_enqueue' ) );

		// Registers the paragraph toolbar for Elementor editor.
		add_filter( 'elementor/editor/localize_settings', array( __CLASS__, 'add_inline_editing_intermediate_toolbar' ) );
	}

	/**
	 * Print some initial CSS,
	 * preventing a broken/unstyled flash before the Plugin's CSS loads.
	 *
	 * @since 2.1.0
	 *
	 * @return void
	 */
	public static function enqueue_initial_css() {
		?>
		<style id="zyreladdons-initial-css">
			.zyre-nav-menu:not(.initialized),
			.zyre-mega-menu:not(.initialized) {
				display: none
			}
			/* Hide Off Canvas before widget CSS/JS run (avoids load flash). */
			.zyre-offcanvas-content {
				visibility: hidden !important
			}
			.zyre-offcanvas-content.zyre-offcanvas-content-visible {
				visibility: visible !important
			}
			/*
			 * Constrain Off Canvas icon SVGs early. Elementor SVGs ship without
			 * width/height attrs (large viewBox), so they FOUC as huge black icons
			 * until global/widget CSS loads. Also hide the close toggle until open.
			 */
			.zyre-offcanvas-toggle-icon svg,
			.zyre-offcanvas-close-bar-icon svg {
				width: 1em !important;
				height: 1em !important
			}
			.zyre-offcanvas-toggle-icon-close {
				display: none !important
			}
			.zyre-offcanvas-toggle.zyre-is-active .zyre-offcanvas-toggle-icon-close {
				display: inline-flex !important
			}
			.zyre-offcanvas-toggle.zyre-is-active .zyre-offcanvas-toggle-icon-open {
				display: none !important
			}
		</style>
		<?php
	}

	/**
	 * Registers the inline editing paragraph toolbar configuration.
	 *
	 * @since 1.0.0
	 * @param array $config The current Elementor editor settings.
	 * @return array
	 */
	public static function add_inline_editing_intermediate_toolbar( $config ) {
		if ( ! isset( $config['inlineEditing'] ) ) {
			return $config;
		}

		$tools = array(
			'bold',
			'underline',
			'italic',
			'createlink',
		);

		if ( isset( $config['inlineEditing']['toolbar'] ) ) {
			$config['inlineEditing']['toolbar']['intermediate'] = $tools;
		} else {
			$config['inlineEditing'] = array(
				'toolbar' => array(
					'intermediate' => $tools,
				),
			);
		}

		return $config;
	}

	/**
	 * Registers frontend assets.
	 *
	 * This function handles the registration of frontend assets used in widgets maps to load widget assets on demand.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function frontend_register() {

		wp_register_style(
			'zyreladdons-icons',
			ZYRELADDONS_ASSETS . 'fonts/zyre-icons/zyre-icons' . self::$suffix . 'css',
			[],
			ZYRELADDONS_VERSION
		);

		wp_register_style(
			'zyreladdons-icons-bold',
			ZYRELADDONS_ASSETS . 'fonts/zyre-icons/zyre-icons-b.css',
			[],
			ZYRELADDONS_VERSION
		);

		wp_register_style(
			'zyreladdons-global-vars',
			ZYRELADDONS_ASSETS . 'css/global-vars' . self::$suffix . 'css',
			[],
			ZYRELADDONS_VERSION
		);

		wp_register_style(
			'zyreladdons-global',
			ZYRELADDONS_ASSETS . 'css/global' . self::$suffix . 'css',
			[ 'zyreladdons-global-vars' ],
			ZYRELADDONS_VERSION
		);

		wp_register_style(
			'zyreladdons-widgets',
			ZYRELADDONS_ASSETS . 'css/widgets-editor.min.css',
			[ 'zyreladdons-global' ],
			ZYRELADDONS_VERSION
		);

		wp_register_style(
			'zyreladdons-nav-menu',
			ZYRELADDONS_ASSETS . 'css/menu' . self::$suffix . 'css',
			[ 'zyreladdons-global' ],
			ZYRELADDONS_VERSION
		);

		wp_register_style(
			'zyreladdons-mega-menu',
			ZYRELADDONS_ASSETS . 'css/mega-menu' . self::$suffix . 'css',
			[ 'zyreladdons-global' ],
			ZYRELADDONS_VERSION
		);

		// Sharer JS
		wp_register_script(
			'zyreladdons-sharer',
			ZYRELADDONS_ASSETS . 'js/sharer' . self::$suffix . 'js',
			[ 'jquery' ],
			ZYRELADDONS_VERSION,
			true
		);

		// Alert Handler
		wp_register_script(
			'zyreladdons-alert-handler',
			ZYRELADDONS_ASSETS . 'js/alert' . self::$suffix . 'js',
			[ 'jquery' ],
			ZYRELADDONS_VERSION,
			true
		);

		// Number animation
		wp_register_script(
			'zyreladdons-numerator',
			ZYRELADDONS_ASSETS . 'libs/jquery-numerator/jquery-numerator.min.js',
			[ 'jquery' ],
			ZYRELADDONS_VERSION,
			true
		);

		// Typed JS
		wp_register_script(
			'zyreladdons-typed',
			ZYRELADDONS_ASSETS . 'js/typed.min.js',
			[],
			ZYRELADDONS_VERSION,
			true
		);

		// vTicker JS
		wp_register_script(
			'zyreladdons-vticker',
			ZYRELADDONS_ASSETS . 'js/jquery.vticker.min.js',
			[],
			ZYRELADDONS_VERSION,
			true
		);

		// Animated Text JS
		wp_register_script(
			'zyreladdons-animated-text',
			ZYRELADDONS_ASSETS . 'js/animated-text' . self::$suffix . 'js',
			[ 'jquery', 'zyreladdons-typed', 'zyreladdons-vticker' ],
			ZYRELADDONS_VERSION,
			true
		);

		// View PDF JS
		wp_register_script(
			'zyreladdons-pdfobject',
			ZYRELADDONS_ASSETS . 'js/pdfobject.min.js',
			[],
			ZYRELADDONS_VERSION,
			true
		);

		// Lottie
		wp_register_script(
			'zyreladdons-lottie',
			ZYRELADDONS_ASSETS . 'js/lottie.min.js',
			[],
			ZYRELADDONS_VERSION,
			true
		);

		// jQuery DownCount.
		wp_register_script(
			'zyreladdons-downcount',
			ZYRELADDONS_ASSETS . 'js/jquery-downcount' . self::$suffix . 'js',
			[ 'jquery' ],
			ZYRELADDONS_VERSION,
			true
		);

		// Isotope
		wp_register_script(
			'zyreladdons-isotope',
			ZYRELADDONS_ASSETS . 'js/isotope.pkgd.min.js',
			[ 'jquery' ],
			ZYRELADDONS_VERSION,
			true
		);

		// Zyre addons script.
		wp_register_script(
			'zyreladdons',
			ZYRELADDONS_ASSETS . 'js/zyre-addons' . self::$suffix . 'js',
			[ 'jquery' ],
			ZYRELADDONS_VERSION,
			true
		);

		self::register_widget_styles();

		// Localize scripts.
		wp_localize_script(
			'zyreladdons',
			'ZyreLocalize',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'zyreladdons_nonce' ),
			)
		);
	}

	/**
	 * This method checks if the given CSS file is for the current queried post, it enqueues the assets for the specified post.
	 *
	 * @since 1.0.0
	 * @param Post_CSS $file The CSS file to enqueue.
	 * @return void
	 */
	public static function frontend_elementor_post_enqueue( Post_CSS $file ) {
		$post_id = $file->get_post_id();

		if ( get_queried_object_id() === $post_id ) {
			return;
		}

		$template_type = get_post_meta( $post_id, '_elementor_template_type', true );

		if ( 'kit' === $template_type ) {
			return;
		}

		self::enqueue( $post_id );
	}

	/**
	 * Enqueues frontend assets.
	 *
	 * This method enqueues frontend assets, but only if the current page is a singular post or page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function frontend_enqueue() {
		if ( ! is_singular() ) {
			return;
		}

		self::enqueue( get_the_ID() );
	}

	/**
	 * Just enqueue the assets
	 *
	 * It just processes the assets from cache if avilable otherwise raw assets
	 *
	 * @since 1.0.0
	 * @param int $post_id the ID of Post.
	 * @return void
	 */
	public static function enqueue( $post_id ) {
		if ( Cache_Manager::should_enqueue( $post_id ) ) {
			Cache_Manager::enqueue( $post_id );
		}

		// Editor, preview, unpublished, or on-demand cache disabled.
		// Widget CSS and third-party libraries are enqueued by Elementor from
		// get_style_depends() / get_script_depends() for widgets on the document.
		if ( Cache_Manager::should_enqueue_raw( $post_id ) ) {
			wp_enqueue_style( 'zyreladdons-global-vars' );
			wp_enqueue_style( 'zyreladdons-global' );
			wp_enqueue_script( 'zyreladdons' );
		}
	}

	/**
	 * Register per-widget styles so Elementor can enqueue them on demand.
	 *
	 * Handles match the combined-cache filenames. Published frontend pages keep
	 * using the combined file and do not enqueue these handles.
	 *
	 * @since 2.1.7
	 * @return void
	 */
	public static function register_widget_styles() {
		$widgets_map = Widgets_Manager::get_active_widgets();

		foreach ( $widgets_map as $widget_key => $data ) {
			if ( empty( $data['css'] ) || ! is_array( $data['css'] ) ) {
				continue;
			}

			foreach ( $data['css'] as $stylesheet ) {
				$handle = 'zyreladdons-' . $stylesheet;
				$file_path = ZYRELADDONS_DIR_PATH . "assets/css/widgets/{$widget_key}/{$stylesheet}" . self::$suffix . 'css';
				$file_path = apply_filters( 'zyreladdons_get_styles_file_path', $file_path, $stylesheet, $widget_key );

				if ( ! is_readable( $file_path ) ) {
					continue;
				}

				$file_url = ZYRELADDONS_ASSETS . "css/widgets/{$widget_key}/{$stylesheet}" . self::$suffix . 'css';
				$file_url = apply_filters( 'zyreladdons_get_styles_file_url', $file_url, $stylesheet, $widget_key );

				wp_register_style(
					$handle,
					$file_url,
					[ 'zyreladdons-global-vars', 'zyreladdons-global' ],
					ZYRELADDONS_VERSION
				);
			}
		}
	}

	/**
	 * Get the URL of the dark stylesheet.
	 *
	 * @return string The URL of the dark stylesheet.
	 */
	public static function get_dark_stylesheet_url() {
		return ZYRELADDONS_ASSETS . 'admin/css/editor-dark' . self::$suffix . 'css';
	}

	/**
	 * Enqueues the dark stylesheet for the Elementor editor based on the user's UI theme preference.
	 *
	 * @since 1.0.0
	 */
	public static function enqueue_dark_stylesheet() {
		$theme = SettingsManager::get_settings_managers( 'editorPreferences' )->get_model()->get_settings( 'ui_theme' );

		if ( 'light' !== $theme ) {
			$media_queries = 'all';

			if ( 'auto' === $theme ) {
				$media_queries = '(prefers-color-scheme: dark)';
			}

			wp_enqueue_style(
				'zyreladdons-editor-dark',
				self::get_dark_stylesheet_url(),
				array(
					'elementor-editor',
				),
				ZYRELADDONS_VERSION,
				$media_queries
			);
		}
	}

	/**
	 * Enqueue Elementor editor assets
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function elementor_editor_enqueue() {

		wp_enqueue_style(
			'zyreladdons-icons',
			ZYRELADDONS_ASSETS . 'fonts/zyre-icons/zyre-icons' . self::$suffix . 'css',
			null,
			ZYRELADDONS_VERSION
		);

		wp_enqueue_style(
			'zyreladdons-editor',
			ZYRELADDONS_ASSETS . 'admin/css/editor' . self::$suffix . 'css',
			null,
			ZYRELADDONS_VERSION
		);

		wp_enqueue_script(
			'zyreladdons-editor',
			ZYRELADDONS_ASSETS . 'admin/js/editor' . self::$suffix . 'js',
			array( 'elementor-editor', 'jquery' ),
			ZYRELADDONS_VERSION,
			true
		);

		wp_enqueue_script(
			'zyreladdons-editor-requests',
			ZYRELADDONS_ASSETS . 'admin/js/editor-requests' . self::$suffix . 'js',
			array( 'jquery', 'underscore', 'media-models', 'elementor-editor' ),
			ZYRELADDONS_VERSION,
			true
		);

		Library_Manager::enqueue_scripts();

		// Ensures that the dark stylesheet is enqueued at the end otherwise it may not work.
		self::enqueue_dark_stylesheet();

		$localize_data = [
			'editor_nonce'        => wp_create_nonce( 'zyreladdons_editor_nonce' ),
			'dark_stylesheet_url' => self::get_dark_stylesheet_url(),
			'promotion_widgets'   => [],
			'hasPro'              => false,
			'i18n'                => [
				'promotionDialogTitle'      => esc_html( '%s Widget' ),
				/* translators: %s is the widget name */
				'promotionDialogMessage'    => esc_html__( 'Use %s widget and dozens more pro widgets with pro features to extend your toolbox and build sites faster and better.', 'zyre-elementor-addons' ),
				'promotionDialogBtnText'    => esc_html__( 'Upgrade Zyre Addons', 'zyre-elementor-addons' ),
				'templatesEmptyTitle'       => esc_html__( 'No Templates Found', 'zyre-elementor-addons' ),
				'templatesEmptyMessage'     => esc_html__( 'Try different category or sync for new templates.', 'zyre-elementor-addons' ),
				'templatesNoResultsTitle'   => esc_html__( 'No Results Found', 'zyre-elementor-addons' ),
				'templatesNoResultsMessage' => esc_html__( 'Please make sure your search is spelled correctly or try a different words.', 'zyre-elementor-addons' ),
				'NoResultsMessage'          => esc_html__( 'No results found.', 'zyre-elementor-addons' ),
			],
		];

		wp_localize_script(
			'zyreladdons-editor',
			'ZyreAddonsEditor',
			$localize_data
		);
	}

	/**
	 * Enqueues stylesheets specifically for the Elementor preview window during editing.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function enqueue_elementor_preview_styles() {

		$data = '
		.elementor-add-section[data-view=choose-action] .elementor-add-new-section {
			display: inline-flex !important;
			flex-wrap: wrap;
			align-items: center;
			justify-content: center;
		}
		.elementor-add-section-drag-title{
			flex-basis: 100%;
		}
		.elementor-add-new-section .elementor-add-zyre-button {
			margin-left: 5px;
			font-size: 20px;
			color: #fff;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 0 !important;
			background-color: transparent !important;
		}
		.elementor-add-new-section .elementor-add-zyre-button img {
			transition: filter 0.2s;
		}
		.elementor-add-new-section .elementor-add-zyre-button:hover img {
			filter: grayscale(0.7);
		';
		wp_add_inline_style( 'zyreladdons-global', $data );
	}
}

Assets_Manager::init();
