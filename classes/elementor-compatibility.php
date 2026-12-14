<?php
/**
 * Elementor editor/control compatibility patches.
 *
 * @package ZyreAddons
 * @since 2.2.0
 */

namespace VertexMediaLLC\ZyreElementorAddons;

defined( 'ABSPATH' ) || die();

/**
 * Elementor_Compatibility class
 *
 * Small, targeted fixes for Elementor core control UX issues that affect
 * saved Elementor documents without changing Elementor itself.
 *
 * @since 2.2.0
 */
class Elementor_Compatibility {

	/**
	 * Bind hooks.
	 *
	 * @since 2.2.0
	 * @return void
	 */
	public static function init() {
		// Container + Section: Blend Mode / CSS Filters hide when overlay uses a Global Color.
		// See https://github.com/elementor/elementor/issues/31200
		add_action(
			'elementor/element/container/section_background_overlay/before_section_end',
			array( __CLASS__, 'patch_background_overlay_controls' )
		);
		add_action(
			'elementor/element/section/section_background_overlay/before_section_end',
			array( __CLASS__, 'patch_background_overlay_controls' )
		);
	}

	/**
	 * Show Blend Mode (and CSS Filters) when a Background image exists and the
	 * overlay has a color — either a manual color or a Global Color.
	 *
	 * Elementor gates these on `background_overlay_color !== ''` only, but Global
	 * Colors live under `__globals__` and leave that control empty.
	 *
	 * Runs in Elementor edit mode only (panel UX). Plural `conditions` that name
	 * `__globals__` / `background_overlay_color` make Elementor\Conditions::check()
	 * read missing keys without isset, which floods PHP warnings on the frontend.
	 *
	 * @since 2.2.0
	 * @param \Elementor\Controls_Stack $element Element stack (container or section).
	 * @return void
	 */
	public static function patch_background_overlay_controls( $element ) {
		// Panel UX only — do not replace frontend control conditions.
		if ( ! zyreladdons_elementor()->editor->is_edit_mode() ) {
			return;
		}

		if ( ! is_object( $element ) || ! method_exists( $element, 'update_control' ) ) {
			return;
		}

		$conditions = self::get_overlay_blend_conditions();

		$element->update_control(
			'overlay_blend_mode',
			array(
				'conditions' => $conditions,
			)
		);

		$controls = method_exists( $element, 'get_controls' ) ? $element->get_controls() : array();
		if ( empty( $controls ) || ! is_array( $controls ) ) {
			return;
		}

		foreach ( $controls as $control_id => $control ) {
			if ( 0 !== strpos( $control_id, 'css_filters_' ) ) {
				continue;
			}
			if ( empty( $control['conditions'] ) ) {
				continue;
			}

			$element->update_control(
				$control_id,
				array(
					'conditions' => $conditions,
				)
			);
		}
	}

	/**
	 * Blend Mode visibility:
	 * - Style → Background has an image, and
	 * - Style → Background Overlay has a classic color (manual or Global).
	 *
	 * `__globals__[background_overlay_color]` is how Elementor stores Global Colors
	 * (see Elementor\Conditions name parsing: `field[sub]`).
	 *
	 * @since 2.2.0
	 * @return array
	 */
	private static function get_overlay_blend_conditions() {
		return array(
			'relation' => 'and',
			'terms'    => array(
				array(
					'name'     => 'background_image[url]',
					'operator' => '!==',
					'value'    => '',
				),
				array(
					'relation' => 'or',
					'terms'    => array(
						array(
							'name'     => 'background_overlay_color',
							'operator' => '!==',
							'value'    => '',
						),
						array(
							'name'     => '__globals__[background_overlay_color]',
							'operator' => '!==',
							'value'    => '',
						),
					),
				),
			),
		);
	}
}

Elementor_Compatibility::init();
