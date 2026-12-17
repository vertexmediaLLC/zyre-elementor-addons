<?php
/**
 * Extra Google Fonts for the Elementor Typography control.
 *
 * @package ZyreAddons
 * @since 3.0.0
 */

namespace VertexMediaLLC\ZyreElementorAddons;

defined( 'ABSPATH' ) || die();

/**
 * Google_Fonts class
 *
 * Registers Google Fonts families that Elementor's hardcoded font list lacks,
 * typed as Elementor Google fonts so Elementor handles editor preview,
 * CDN / local loading and font-display on its own.
 *
 * @since 3.0.0
 */
class Google_Fonts {

	/**
	 * Bind hooks.
	 *
	 * @since 3.0.0
	 * @return void
	 */
	public static function init() {
		add_filter( 'elementor/fonts/additional_fonts', array( __CLASS__, 'add_fonts' ) );
	}

	/**
	 * Add missing Google Fonts without overriding fonts already registered by other add-ons.
	 *
	 * @since 3.0.0
	 * @param array $additional_fonts Additional Elementor fonts, `[ family => type ]`.
	 * @return array
	 */
	public static function add_fonts( $additional_fonts ) {
		if ( ! is_array( $additional_fonts ) ) {
			$additional_fonts = array();
		}

		if ( ! class_exists( '\Elementor\Fonts' ) || ! \Elementor\Fonts::is_google_fonts_enabled() ) {
			return $additional_fonts;
		}

		/**
		 * Filters the Google Fonts families Zyre adds to Elementor.
		 *
		 * Return an empty array to disable.
		 *
		 * @since 3.0.0
		 * @param string[] $families Google Fonts family names.
		 */
		$families = apply_filters( 'zyreladdons_google_fonts', include ZYRELADDONS_DIR_PATH . 'includes/data/google-fonts.php' );

		if ( empty( $families ) || ! is_array( $families ) ) {
			return $additional_fonts;
		}

		// `+` keeps existing keys, so fonts from Elementor Pro or other add-ons win.
		return $additional_fonts + array_fill_keys( $families, \Elementor\Fonts::GOOGLE );
	}
}

Google_Fonts::init();
