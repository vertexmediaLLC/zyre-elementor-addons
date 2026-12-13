<?php

namespace VertexMediaLLC\ZyreElementorAddons\Modules\ThemeBuilder;

defined( 'ABSPATH' ) || die();

use Exception;

class Conditions_Manager {
	public static $instance = null;

	private $cache;
	private $location_cache = [];

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function __construct() {
		$this->cache = new Conditions_Cache();

		add_action( 'wp_ajax_zyreladdons_condition_autocomplete', [ $this, 'condition_autocomplete' ] );
		add_action( 'wp_ajax_zyreladdons_condition_update', [ $this, 'condition_update' ] );
		add_action( 'wp_ajax_zyreladdons_condition_template_type', [ $this, 'get_template_type' ] );
		add_action( 'wp_ajax_zyreladdons_condition_current', [ $this, 'get_current_condition' ] );

		// Silent defaults on Elementor document save — never open the conditions modal from save.
		add_action( 'elementor/document/after_save', [ $this, 'on_document_after_save' ], 10, 2 );
	}

	/**
	 * Default display-condition string for a Theme Builder template type.
	 *
	 * Applied only for the first template of a type (no other header, footer, single,
	 * or archive of that type already has display conditions). Later templates stay
	 * empty until the user sets conditions, so the default is not stamped again.
	 * An empty save on the sole template of a type still restores that default.
	 * Existing non-empty conditions are never overwritten. loop-template is excluded.
	 *
	 * @param string $template_type Template type from zyreladdons_library_type.
	 * @return string|null Condition string (e.g. include/general) or null when N/A.
	 */
	public static function get_default_condition( $template_type ) {
		$defaults = [
			'header'  => 'include/general',
			'footer'  => 'include/general',
			'archive' => 'include/archive',
			'single'  => 'include/singular',
		];

		return isset( $defaults[ $template_type ] ) ? $defaults[ $template_type ] : null;
	}

	/**
	 * Whether saved display conditions are effectively empty.
	 *
	 * @param mixed $conditions Post meta value.
	 * @return bool
	 */
	private function conditions_are_empty( $conditions ) {
		if ( empty( $conditions ) || ! is_array( $conditions ) ) {
			return true;
		}

		$filtered = array_filter(
			$conditions,
			static function ( $value ) {
				return is_string( $value ) && '' !== trim( $value );
			}
		);

		return empty( $filtered );
	}

	/**
	 * Apply type defaults when a Theme Builder document is saved with no conditions.
	 *
	 * @param \Elementor\Core\Base\Document $document Document instance.
	 * @param array                          $data     Saved data (unused).
	 */
	public function on_document_after_save( $document, $data ) {
		unset( $data );

		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
			return;
		}

		$this->maybe_apply_default_conditions( (int) $document->get_main_id() );
	}

	/**
	 * Persist default conditions when meta is empty and this is the first
	 * template of its type. Later templates are left empty. Fails soft on conflicts.
	 *
	 * @param int $template_id Template post ID.
	 * @return bool True when defaults were written.
	 */
	public function maybe_apply_default_conditions( $template_id ) {
		$template_id = absint( $template_id );

		if ( ! $template_id || Module::POST_TYPE !== get_post_type( $template_id ) ) {
			return false;
		}

		if ( ! current_user_can( 'edit_post', $template_id ) ) {
			return false;
		}

		if ( wp_is_post_revision( $template_id ) || wp_is_post_autosave( $template_id ) ) {
			return false;
		}

		$template_type = get_post_meta( $template_id, 'zyreladdons_library_type', true );
		$default       = self::get_default_condition( $template_type );

		if ( ! $default ) {
			return false;
		}

		$existing = get_post_meta( $template_id, 'zyreladdons_display_cond', true );

		if ( ! $this->conditions_are_empty( $existing ) ) {
			return false;
		}

		if ( ! $this->should_apply_default_condition( $template_id ) ) {
			return false;
		}

		$request_conditions = [ $default ];

		if ( $this->would_duplicate_conditions( $template_type, $request_conditions, $template_id ) ) {
			// Same condition already saved on another template of this type.
			return false;
		}

		update_post_meta( $template_id, 'zyreladdons_display_cond', array_unique( $request_conditions ) );
		$this->cache->regenerate();

		return true;
	}

	/**
	 * Whether an empty condition list should receive the type default.
	 *
	 * True only when this template has no conditions yet and no other template
	 * of the same type already has display conditions.
	 *
	 * @param int $template_id Template post ID.
	 * @return bool
	 */
	public function should_apply_default_condition( $template_id ) {
		$template_id = absint( $template_id );

		if ( ! $template_id || Module::POST_TYPE !== get_post_type( $template_id ) ) {
			return false;
		}

		$template_type = get_post_meta( $template_id, 'zyreladdons_library_type', true );

		if ( ! self::get_default_condition( $template_type ) ) {
			return false;
		}

		if ( $this->template_has_display_conditions( $template_id ) ) {
			return false;
		}

		return ! $this->sibling_has_saved_conditions( $template_id, $template_type );
	}

	/**
	 * Whether this template already has display conditions saved.
	 *
	 * @param int $template_id Template post ID.
	 * @return bool
	 */
	public function template_has_display_conditions( $template_id ) {
		$template_id = absint( $template_id );

		if ( ! $template_id ) {
			return false;
		}

		return ! $this->conditions_are_empty( get_post_meta( $template_id, 'zyreladdons_display_cond', true ) );
	}

	/**
	 * Whether another template of this type already has display conditions.
	 *
	 * @param int    $template_id   Template to exclude.
	 * @param string $template_type Library type (header, footer, single, archive).
	 * @return bool
	 */
	private function sibling_has_saved_conditions( $template_id, $template_type ) {
		$query = new \WP_Query(
			[
				'post_type'              => Module::POST_TYPE,
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'post__not_in'           => [ absint( $template_id ) ],
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => [
					[
						'key'   => 'zyreladdons_library_type',
						'value' => $template_type,
					],
				],
			]
		);

		if ( empty( $query->posts ) ) {
			return false;
		}

		foreach ( $query->posts as $post_id ) {
			$saved = get_post_meta( $post_id, 'zyreladdons_display_cond', true );
			if ( ! $this->conditions_are_empty( $saved ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Conflict check shared by AJAX update and silent defaults.
	 *
	 * Same template: one location cannot be listed twice, including include
	 * and exclude of that same location. Other templates of this type: the
	 * full condition string must be unique, so include/singular/front_page
	 * does not conflict with exclude/singular/front_page.
	 *
	 * @param string $template_type      Template type.
	 * @param array  $request_conditions Incoming conditions.
	 * @param int    $template_id        Template being saved. Omitted from the cross-template check.
	 * @return string|false `internal`, `duplicate`, or false when save may proceed.
	 */
	private function would_duplicate_conditions( $template_type, $request_conditions, $template_id = 0 ) {
		if ( $this->request_conditions_conflict( $request_conditions ) ) {
			return 'internal';
		}

		if ( $this->request_conflicts_with_other_templates( $template_type, $request_conditions, $template_id ) ) {
			return 'duplicate';
		}

		return false;
	}

	/**
	 * Location key without the include/exclude prefix.
	 *
	 * @param string $condition Condition string.
	 * @return string
	 */
	private function condition_location_key( $condition ) {
		if ( ! is_string( $condition ) || '' === $condition ) {
			return '';
		}

		$slash = strstr( $condition, '/' );
		if ( false === $slash ) {
			return $condition;
		}

		return substr( $slash, strlen( '/' ) );
	}

	/**
	 * Whether this request lists the same location more than once.
	 *
	 * @param array $request_conditions Incoming conditions.
	 * @return bool
	 */
	private function request_conditions_conflict( $request_conditions ) {
		if ( ! is_array( $request_conditions ) ) {
			return false;
		}

		$seen = [];

		foreach ( $request_conditions as $condition ) {
			$key = $this->condition_location_key( $condition );
			if ( '' === $key ) {
				continue;
			}

			if ( isset( $seen[ $key ] ) ) {
				return true;
			}

			$seen[ $key ] = true;
		}

		return false;
	}

	/**
	 * Whether another template of this type already stores one of these conditions.
	 *
	 * @param string $template_type      Template type.
	 * @param array  $request_conditions Incoming conditions.
	 * @param int    $template_id        Template being saved.
	 * @return bool
	 */
	private function request_conflicts_with_other_templates( $template_type, $request_conditions, $template_id ) {
		if ( ! is_array( $request_conditions ) || ! $template_type ) {
			return false;
		}

		$all_existing = $this->get_all_conditions( $template_id );
		$existing     = isset( $all_existing[ $template_type ] ) ? $all_existing[ $template_type ] : [];

		if ( empty( $existing ) ) {
			return false;
		}

		foreach ( $request_conditions as $condition ) {
			if ( ! is_string( $condition ) || '' === $condition ) {
				continue;
			}

			if ( in_array( $condition, $existing, true ) ) {
				return true;
			}
		}

		return false;
	}

	protected function parse_condition( $condition ) {
		list( $type, $name, $sub_name, $sub_id ) = array_pad( explode( '/', $condition ), 4, '' );

		return compact( 'type', 'name', 'sub_name', 'sub_id' );
	}

	private function get_condition( $cond_name ) {
		$all_conds = $this->process_conditions();
		return $all_conds[ $cond_name ];
	}

	private function check_name( $name ) {
		$conds = $this->get_condition( 'name' );
		if ( 'general' === $name ) {
			return in_array( $name, $conds );
		}
		return in_array( $name, $conds ) && $this->check_wp_page( $name );
	}

	private function check_sub_name( $sub_name ) {
		return $this->check_wp_page( $sub_name );
	}

	private function check_sub_id( $sub_name, $sub_id ) {
		return $this->check_wp_page( $sub_name, $sub_id );
	}

	private function check_wp_page( $name, $sub_id = '' ) {

		if ( 'archive' === $name ) {
			return is_archive() || is_home() || is_search();
			// If installed then let WooCommerce handle it.
			if ( class_exists( 'woocommerce' ) && \is_woocommerce() ) {
				return false;
			}
		}

		if ( 'singular' === $name ) {
			return ( is_singular() && ! is_embed() ) || is_404();
		}

		if ( 'front_page' === $name ) {
			return is_front_page();
		}

		return apply_filters( 'zyreladdons/conditions/check_wp_page', false, $name, $sub_id );
	}

	private function get_priority_by_key( $key ) {
		$priority = 100;
		switch ( $key ) {
			case 'archive':
				return 80;
				break;
			case 'author':
			case 'date':
			case 'search':
			case 'post_archive':
				return 70;
				break;
			case 'singular':
				return 60;
				break;
			case 'post':
			case 'in_category':
			case 'in_category_children':
			case 'in_post_tag':
			case 'post_by_author':
			case 'page':
			case 'page_by_author':
			case 'child_of':
			case 'any_child_of':
			case 'by_author':
				return 40;
				break;
			case 'front_page':
				return 30;
				break;
			case 'not_found404':
				return 20;
				break;
		}

		return $priority;
	}

	private function get_condition_priority( $name, $sub_name, $sub_id ) {
		$priority = 100;
		if ( 'general' !== $name ) {
			$priority = $this->get_priority_by_key( $name );

			if ( 'all' !== $sub_name ) {
				$sub_priority = $this->get_priority_by_key( $sub_name );
				if ( $sub_priority < $priority ) {
					$priority = $sub_priority;
				}

				$priority -= 10;

				if ( $sub_id ) {
					$priority -= 10;
				}
			}
		}

		return $priority;
	}

	public function get_theme_templates_ids( $location ) {
		$templates = $this->get_location_templates( $location );
		return $templates;
	}

	public function get_location_templates( $location ) {
		$tpl_priority = [];

		$conditions_groups = $this->cache->get_by_location( $location );

		if ( empty( $conditions_groups ) ) {
			return $tpl_priority;
		}

		$excludes = [];
		foreach ( $conditions_groups as $template_id => $conditions ) {

			foreach ( $conditions as $condition ) {
				$parsed_condition = $this->parse_condition( $condition );

				$include = $parsed_condition['type'];
				$name = $parsed_condition['name'];
				$sub_name = $parsed_condition['sub_name'];
				$sub_id = $parsed_condition['sub_id'];

				$is_include = 'include' === $include;

				$condition_pass = $this->check_name( $name );

				if ( $condition_pass && $sub_name ) {
					$condition_pass = $this->check_sub_name( $sub_name );
					if ( $sub_id ) {
						$condition_pass = $this->check_sub_id( $sub_name, $sub_id );
					}
				}

				if ( $condition_pass ) {

					$post_status = get_post_status( $template_id );

					if ( 'publish' !== $post_status ) {
						continue;
					}

					if ( $is_include ) {
						$tpl_priority[ $template_id ] = $this->get_condition_priority( $name, $sub_name, $sub_id );
					} else {
						$excludes[] = $template_id;
					}
				}
			}
		}

		foreach ( $excludes as $exclude_id ) {
			unset( $tpl_priority[ $exclude_id ] );
		}

		asort( $tpl_priority );

		return $tpl_priority;
	}

	public function get_documents_for_location( $location ) {
		if ( isset( $this->location_cache[ $location ] ) ) {
			return $this->location_cache[ $location ];
		}

		$theme_templates_ids = $this->get_theme_templates_ids( $location );

		$documents = [];

		foreach ( $theme_templates_ids as $theme_template_id => $priority ) {
			$documents[] = $theme_template_id;
		}

		$this->location_cache[ $location ] = $documents;

		return $documents;
	}

	public function get_name( $cond ) {
		$all_conds_list = self::process_conditions_list();
		return $all_conds_list[ $cond ]['title'] ?? '';
	}

	public function get_all_name( $cond ) {
		$all_conds_list = self::process_conditions_list();
		return $all_conds_list[ $cond ]['all_label'] ?? '';
	}

	public function get_conditions_by_type( $type = 'initial' ) {
		$conditions = [];

		switch ( $type ) {
			case 'initial':
				$conditions = self::initial_conditions();
				break;
			case 'archive':
				$conditions = self::archive_conditions();
				break;
			case 'singular':
				$conditions = self::singular_conditions();
				break;
		}

		return $conditions;
	}

	private static function initial_conditions() {
		$conditions_default = [
			'general' => [
				'title' => __( 'Entire Site', 'zyre-elementor-addons' ),
				'all_label' => __( 'Entire Site', 'zyre-elementor-addons' ),
			],
			'archive' => [
				'title' => __( 'Archives', 'zyre-elementor-addons' ),
				'all_label' => __( 'All Archives', 'zyre-elementor-addons' ),
			],
			'singular' => [
				'title' => __( 'Singular', 'zyre-elementor-addons' ),
				'all_label' => __( 'All Singular', 'zyre-elementor-addons' ),
			],
		];

		$conditions = apply_filters( 'zyreladdons/conditions/initial', $conditions_default );
		return $conditions;
	}

	private static function get_archive_conditions() {
		$conditions = [
			'' => [
				'title' => __( 'All Archives', 'zyre-elementor-addons' ),
				'all_label' => __( 'All Archives', 'zyre-elementor-addons' ),
			],
		];

		return apply_filters( 'zyreladdons/conditions/archive', $conditions );
	}

	private function process_conditions() {
		$conditions = array(
			'name' => array_keys( self::initial_conditions() ),
			'sub_name' => array(
				'archive' => array_keys( self::archive_conditions() ),
				'singular' => $this->flatten_singular_array( self::singular_conditions() ),
			),
		);

		return $conditions;
	}

	public static function get_conditions_list() {
		return self::process_conditions_list();
	}

	private static function process_conditions_list() {
		$tmp_singular = self::singular_conditions();
		$all_cond_list = self::initial_conditions() + self::archive_conditions() + $tmp_singular;
		$all_cond_list = apply_filters( 'zyreladdons/conditions/all_conditions_list', $all_cond_list );

		unset( $all_cond_list[''] );

		foreach ( $all_cond_list as $key => $item ) {
			if ( isset( $item['conditions'] ) && is_array( $item['conditions'] ) ) {
				$all_cond_list += $item['conditions'];
				unset( $all_cond_list[ $key ] );
			}
		}

		return $all_cond_list;
	}

	protected function flatten_singular_array( $arr ) {
		$post_sub_cond = [];
		$page_sub_cond = [];

		if ( isset( $arr['post_group']['conditions'] ) ) {
			$post_sub_cond = array_keys( $arr['post_group']['conditions'] );
			unset( $arr['post_group'] );
		}

		if ( isset( $arr['page_group']['conditions'] ) ) {
			$page_sub_cond = array_keys( $arr['page_group']['conditions'] );
			unset( $arr['page_group'] );
		}

		$keys = array_keys( $arr );
		$keys = array_merge( $keys, $post_sub_cond, $page_sub_cond );

		return $keys;
	}

	public static function is_the_same_author( $post_id ) {
		$author_id = get_post_field( 'post_author', $post_id );
		return ( get_current_user_id() == $author_id );
	}

	protected function validate_reqeust( $nonce = '' ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new Exception( esc_html__( 'Unauthorized request', 'zyre-elementor-addons' ) );
		}

		$nonce = sanitize_text_field( wp_unslash( $nonce ? $nonce : $_GET['nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'zyreladdons_editor_nonce' ) ) {
			throw new Exception( esc_html__( 'Invalid request', 'zyre-elementor-addons' ) );
		}
	}

	public function condition_autocomplete() {
		try {
			$this->validate_reqeust();

			$object_type = ! empty( $_GET['object_type'] ) ? sanitize_text_field( wp_unslash( $_GET['object_type'] ) ) : '';

			$object_types = [ 'post', 'singular', 'tax', 'archive', 'author' ];
			$object_types = apply_filters( 'zyreladdons/conditions/autocomplete/object_types', $object_types );

			if ( ! in_array( $object_type, $object_types, true ) ) {
				throw new Exception( esc_html__( 'Invalid object type', 'zyre-elementor-addons' ) );
			}

			$response = [];

			if ( 'post' === $object_type ) {
				$response = $this->process_post();
			}

			if ( 'singular' === $object_type ) {
				$response = self::singular_conditions();
			}

			if ( 'tax' === $object_type ) {
				$response = $this->process_term();
			}

			if ( 'archive' === $object_type ) {
				$response = self::archive_conditions();
			}

			if ( 'author' === $object_type ) {
				$response = $this->process_author();
			}

			$response = apply_filters( 'zyreladdons/conditions/autocomplete', $response, $object_type );

			wp_send_json_success( $response );
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage() );
		}
	}

	private function process_post() {
		$post_type  = sanitize_text_field( wp_unslash( $_GET['object_term'] ?? 'any' ) );
		$query_term = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );

		$args = [
			'post_type'        => $post_type,
			'suppress_filters' => false,
			'posts_per_page'   => -1,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'post_status'      => 'publish',
		];

		if ( $query_term ) {
			$args['s'] = $query_term;
		}

		$posts = get_posts( $args );

		if ( empty( $posts ) ) {
			return [];
		}

		$out = [];

		foreach ( $posts as $post ) {
			$out[ (string) $post->ID ] = esc_html( $post->post_title );
		}

		return $out;
	}

	private static function singular_conditions() {
		$conditions = [
			'' => [
				'title' => __( 'All Singular', 'zyre-elementor-addons' ),
				'all_label' => __( 'All Singular', 'zyre-elementor-addons' ),
			],
			'front_page' => [
				'title' => __( 'Front Page', 'zyre-elementor-addons' ),
				'all_label' => __( 'Front Page', 'zyre-elementor-addons' ),
			],
		];

		return apply_filters( 'zyreladdons/conditions/singular', $conditions );
	}

	public function process_term() {
		$term_taxonomy = sanitize_text_field( wp_unslash( $_GET['object_term'] ?? '' ) );
		$query_term    = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );

		if ( empty( $term_taxonomy ) ) {
			throw new Exception( esc_html__( 'Invalid taxonomy', 'zyre-elementor-addons' ) );
		}

		$taxonomy = $term_taxonomy;

		if ( strpos( $term_taxonomy, 'child_of_' ) === 0 ) {
			$taxonomy = substr( $term_taxonomy, strlen( 'child_of_' ) );
		} elseif ( strpos( $term_taxonomy, 'any_child_of_' ) === 0 ) {
			$taxonomy = substr( $term_taxonomy, strlen( 'any_child_of_' ) );
		} elseif ( strpos( $term_taxonomy, 'in_' ) === 0 ) {
			$taxonomy = substr( $term_taxonomy, strlen( 'in_' ) );
		}

		// remove prefixes
		foreach ( [ 'child_of_', 'any_child_of_', 'in_' ] as $prefix ) {
			if ( strpos( $taxonomy, $prefix ) === 0 ) {
				$taxonomy = substr( $taxonomy, strlen( $prefix ) );
				break;
			}
		}

		// remove suffix
		if ( str_ends_with( $taxonomy, '_children' ) ) {
			$taxonomy = substr( $taxonomy, 0, -strlen( '_children' ) );
		}

		$args = [
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
			'number'     => -1,
		];

		if ( $query_term ) {
			$args['search'] = $query_term;
		}

		$terms = get_terms( $args );

		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return [];
		}

		$out = [];
		foreach ( $terms as $term ) {
			$out[ (string) $term->term_id ] = $term->name;
		}

		return $out;
	}

	private static function archive_conditions() {
		return self::get_archive_conditions();
	}

	public function process_author() {
		$query_term = ! empty( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';

		$args = [
			'who' => 'authors',
			'orderby' => 'display_name',
			'order' => 'ASC',
			'number' => -1,
		];

		if ( $query_term ) {
			$args['search'] = "*{$query_term}*";
			$args['search_columns'] = [ 'user_nicename', 'user_login', 'display_name' ];
		}

		$authors = get_users( $args );

		if ( empty( $authors ) ) {
			return [];
		}

		$out = [];

		foreach ( $authors as $author ) {
			$out[ "{$author->ID}" ] = esc_html( $author->display_name );
		}

		return $out;
	}

	public function get_all_conditions( $exclude_template_id = 0 ) {
		$exclude_template_id = absint( $exclude_template_id );
		$conditions          = [];

		// WP_Query arguments
		$args = array(
			'post_type'              => array( 'zyreladdons_library' ),
			'post_status'            => array( 'publish' ),
			'posts_per_page'         => -1,
			'order'                  => 'DESC',
			'orderby'                => 'date',
			'meta_query'             => array(
				array(
					'key' => 'zyreladdons_display_cond',
					'compare' => 'EXISTS',
				),
			),
		);

		// The Query
		$query = new \WP_Query( $args );

		// The Loop
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();

				if ( $exclude_template_id && (int) get_the_ID() === $exclude_template_id ) {
					continue;
				}

				$saved_conditions = get_post_meta( get_the_ID(), 'zyreladdons_display_cond', true );
				$tpl_type = get_post_meta( get_the_ID(), 'zyreladdons_library_type', true );

				if ( is_array( $saved_conditions ) ) {
					foreach ( $saved_conditions as $condition ) {
						$conditions[ $tpl_type ][] = $condition;
					}
				}
			}
		}

		// Restore original Post Data
		wp_reset_postdata();

		return $conditions;
	}

	public function condition_update() {
		try {
			$this->validate_reqeust( $_POST['nonce'] );

			$template_id = isset( $_POST['template_id'] ) ? absint( $_POST['template_id'] ) : null;

			$post_status = get_post_status( $template_id );
			$same_author = self::is_the_same_author( $template_id );

			if ( ( 'private' === $post_status || 'draft' === $post_status ) && ! $same_author ) {
				throw new Exception( esc_html__( 'Unauthorized request', 'zyre-elementor-addons' ) );
			}

			if ( post_password_required( $template_id ) && ! $same_author ) {
				throw new Exception( esc_html__( 'Unauthorized request', 'zyre-elementor-addons' ) );
			}

			$request_conditions = isset( $_POST['conds'] ) ? zyreladdons_sanitize_array_recursively( wp_unslash( $_POST['conds'] ) ) : [];

			if ( $template_id ) {
				$template_type = get_post_meta( $template_id, 'zyreladdons_library_type', true );

				// Empty list on the sole template of a type restores the default.
				// A later template of that type keeps the empty list.
				if ( $this->conditions_are_empty( $request_conditions ) && $this->should_apply_default_condition( $template_id ) ) {
					$default = self::get_default_condition( $template_type );
					if ( $default ) {
						$request_conditions = [ $default ];
					}
				}

				if ( $this->conditions_are_empty( $request_conditions ) ) {
					update_post_meta( $template_id, 'zyreladdons_display_cond', [] );
					$this->cache->regenerate();
					wp_send_json_success( [] );
				}

				$conflict = $this->would_duplicate_conditions( $template_type, $request_conditions, $template_id );

				if ( ! $conflict ) {
					$cond    = update_post_meta( $template_id, 'zyreladdons_display_cond', array_unique( $request_conditions ) );
					$updates = get_post_meta( $template_id, 'zyreladdons_display_cond' );

					if ( null !== $cond ) {
						$this->cache->regenerate();
						wp_send_json_success( $updates );
					} else {
						wp_send_json_error();
					}
				} else {
					if ( 'internal' === $conflict ) {
						$message = esc_html__( 'Unable to save, as conflicting include and exclude conditions were detected. Please adjust the conditions accordingly.', 'zyre-elementor-addons' );
					} else {
						$message = esc_html__( 'Unable to save, as another template of this type already uses the same condition. Please adjust the conditions accordingly.', 'zyre-elementor-addons' );
					}
					wp_send_json_error( [ 'msg' => $message ] );
				}
			} else {
				wp_send_json_error();
			}
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage() );
		}
	}

	public function get_template_type() {
		try {
			self::validate_reqeust();

			$id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : null;
			if ( $id ) {
				$tpl_type = get_post_meta( $id, 'zyreladdons_library_type', true );
				wp_send_json_success( $tpl_type );
			} else {
				wp_send_json_error();
			}
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage() );
		}
	}

	public function get_current_condition() {
		try {
			self::validate_reqeust();

			$template_id = isset( $_GET['template_id'] ) ? absint( $_GET['template_id'] ) : null;
			if ( $template_id ) {
				$cond = get_post_meta( $template_id, 'zyreladdons_display_cond', true );

				// Prefill the modal only for the first template of this type.
				if ( $this->conditions_are_empty( $cond ) ) {
					if ( $this->should_apply_default_condition( $template_id ) ) {
						$template_type = get_post_meta( $template_id, 'zyreladdons_library_type', true );
						$default       = self::get_default_condition( $template_type );
						$cond          = $default ? [ $default ] : [];
					} else {
						wp_send_json_success(
							[
								'empty' => true,
								'html'  => '',
							]
						);
					}
				}

				if ( ! empty( $cond ) ) {
					ob_start();
					$this->cond_to_html( $cond );
					$html = ob_get_contents();
					ob_end_clean();
					wp_send_json_success( $html );
				} else {
					wp_send_json_error();
				}
			} else {
				wp_send_json_error();
			}
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage() );
		}
	}

	private function cond_to_html( $cond ) {

		$all_conds_list = self::process_conditions_list();

		foreach ( $cond as $condition ) {
			$parsed_condition = $this->parse_condition( $condition );

			$include  = $parsed_condition['type'];
			$name     = $parsed_condition['name'];
			$sub_name = $parsed_condition['sub_name'];
			$sub_id   = $parsed_condition['sub_id'];

			$title = Module::get_condition_title( $sub_name, $sub_id );

			$uuid = uniqid();

			$sub_name_html = $sub_name
				? '<option value="' . esc_attr( $sub_name ) . '" selected="selected">' . esc_html( $all_conds_list[ $sub_name ]['title'] ) . '</option>'
				: '';

			$sub_id_html = $sub_id
				? '<option value="' . esc_attr( $sub_id ) . '" selected="selected">' . esc_html( $title ) . '</option>'
				: '';

			$icon = zyreladdons_get_svg_icon( 'trash-can' );

			ob_start();
			?>
			<div id="zyre-template-condition-item-<?php echo esc_attr( $uuid ); ?>" class="zyre-template-condition-item">
				<div class="zyre-template-condition-item-row">

					<div class="zyre-tce-type">
						<select
							id="type-<?php echo esc_attr( $uuid ); ?>"
							data-id="type-<?php echo esc_attr( $uuid ); ?>"
							data-parent="<?php echo esc_attr( $uuid ); ?>"
							data-setting="type"
							data-selected="<?php echo esc_attr( $include ); ?>"
							class="modal__form-select">
							<option value="include" <?php selected( $include, 'include' ); ?>>Include</option>
							<option value="exclude" <?php selected( $include, 'exclude' ); ?>>Exclude</option>
						</select>
					</div>

					<div class="zyre-tce-name">
						<select
							id="name-<?php echo esc_attr( $uuid ); ?>"
							data-id="name-<?php echo esc_attr( $uuid ); ?>"
							data-parent="<?php echo esc_attr( $uuid ); ?>"
							data-setting="name"
							data-selected="<?php echo esc_attr( $name ); ?>"
							class="modal__form-select">
							<?php if ( ! empty( $this->get_conditions_by_type() ) ) : ?>
							<optgroup label="General">
								<?php foreach ( $this->get_conditions_by_type() as $key => $cond ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $name, $key ); ?>><?php echo esc_html( $cond['title'] ); ?></option>
								<?php endforeach; ?>
							</optgroup>
							<?php endif; ?>
						</select>
					</div>

					<div class="zyre-tce-sub_name<?php echo $sub_name ? '' : ' zyre-d-none'; ?>">
						<select
							id="sub_name-<?php echo esc_attr( $uuid ); ?>"
							data-id="sub_name-<?php echo esc_attr( $uuid ); ?>"
							data-parent="<?php echo esc_attr( $uuid ); ?>"
							data-setting="sub_name"
							data-selected="<?php echo esc_attr( $sub_name ); ?>"
							class="modal__form-select">
							<?php
							echo wp_kses(
								$sub_name_html,
								[
									'option'   => [
										'value'    => [],
										'selected' => [],
									],
									'optgroup' => [
										'label' => [],
									],
								]
							);
							?>
						</select>
					</div>

					<div class="zyre-tce-sub_id<?php echo $sub_id ? '' : ' zyre-d-none'; ?>">
						<select
							id="sub_id-<?php echo esc_attr( $uuid ); ?>"
							data-id="sub_id-<?php echo esc_attr( $uuid ); ?>"
							data-parent="<?php echo esc_attr( $uuid ); ?>"
							data-setting="sub_id"
							data-selected="<?php echo esc_attr( $sub_id ); ?>"
							class="modal__form-select">
							<?php
							echo wp_kses(
								$sub_id_html,
								[
									'option'   => [
										'value'    => [],
										'selected' => [],
									],
									'optgroup' => [
										'label' => [],
									],
								]
							);
							?>
						</select>
					</div>

				</div>

				<div class="zyre-template-condition-remove">
					<?php echo wp_kses( $icon, zyreladdons_allowed_icon_html() ); ?>
					<span class="elementor-screen-only"><?php esc_html_e( 'Remove this item', 'zyre-elementor-addons' ); ?></span>
				</div>
			</div>
			<?php
			echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}

Conditions_Manager::instance();
