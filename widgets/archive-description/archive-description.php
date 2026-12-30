<?php

namespace VertexMediaLLC\ZyreElementorAddons\Widget;

use Elementor\Controls_Manager;
use Elementor\Utils;

defined( 'ABSPATH' ) || die();

class Archive_Description extends Base {

	public function get_title() {
		return esc_html__( 'Archive Description', 'zyre-elementor-addons' );
	}

	public function get_icon() {
		return 'zy-fonticon zy-Archive-Description';
	}

	public function get_keywords() {
		return [ 'archive description', 'description', 'archive', 'archive info', 'archive details', 'archive category', 'tag description', 'tag info', 'tag details' ];
	}

	public function get_categories() {
        return [ 'zyreladdons_category', 'zyreladdons_theme_builder' ];
    }

	public function get_custom_help_url() {
		return $this->set_help_url();
	}

	/**
	 * Register widget content controls
	 */
	protected function register_content_controls() {
		$this->start_controls_section(
			'section_archive_desc_content',
			[
				'label' => esc_html__( 'Archive Description', 'zyre-elementor-addons' ),
			]
		);

		// Pre-styles
		$this->set_prestyle_controls();

		$this->add_control(
			'show_separator',
			[
				'label'        => esc_html__( 'Show Separator', 'zyre-elementor-addons' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'zyre-elementor-addons' ),
				'label_off'    => esc_html__( 'Hide', 'zyre-elementor-addons' ),
				'return_value' => 'yes',
			]
		);

		$this->add_control(
			'show_separator_position',
			[
				'label'                => esc_html__( 'Separator Position', 'zyre-elementor-addons' ),
				'type'                 => Controls_Manager::SELECT,
				'options'              => [
					'right' => esc_html__( 'Right', 'zyre-elementor-addons' ),
					'left'  => esc_html__( 'Left', 'zyre-elementor-addons' ),
				],
				'default'              => 'right',
				'selectors_dictionary' => [
					'right' => 'flex-direction: row;',
					'left'  => 'flex-direction: row-reverse;',
				],
				'selectors'            => [
					'{{WRAPPER}} .zyre-archive-desc-wrap' => '{{VALUE}};',
				],
				'condition'            => [
					'show_separator' => 'yes',
				],
			]
		);

		$this->add_control(
			'show_placeholder',
			[
				'label'        => esc_html__( 'Placeholder Text', 'zyre-elementor-addons' ),
				'description'  => esc_html__( 'Enabling this option will replace the real archive description with placeholder text.', 'zyre-elementor-addons' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'zyre-elementor-addons' ),
				'label_off'    => esc_html__( 'Hide', 'zyre-elementor-addons' ),
				'return_value' => 'yes',
			]
		);

		$this->add_control(
			'tag',
			[
				'label'   => esc_html__( 'HTML Tag', 'zyre-elementor-addons' ),
				'type'    => Controls_Manager::SELECT,
				'options' => [
					'h1'   => [
						'title' => esc_html__( 'H1', 'zyre-elementor-addons' ),
					],
					'h2'   => [
						'title' => esc_html__( 'H2', 'zyre-elementor-addons' ),
					],
					'h3'   => [
						'title' => esc_html__( 'H3', 'zyre-elementor-addons' ),
					],
					'h4'   => [
						'title' => esc_html__( 'H4', 'zyre-elementor-addons' ),
					],
					'h5'   => [
						'title' => esc_html__( 'H5', 'zyre-elementor-addons' ),
					],
					'h6'   => [
						'title' => esc_html__( 'H6', 'zyre-elementor-addons' ),
					],
					'p'    => [
						'title' => esc_html__( 'P', 'zyre-elementor-addons' ),
					],
					'span' => [
						'title' => esc_html__( 'Span', 'zyre-elementor-addons' ),
					],
					'div'  => [
						'title' => esc_html__( 'Div', 'zyre-elementor-addons' ),
					],
				],
				'default' => 'p',
			]
		);

		$this->add_control(
			'align',
			[
				'label'     => esc_html__( 'Alignment', 'zyre-elementor-addons' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => [
					'left'    => [
						'title' => esc_html__( 'Left', 'zyre-elementor-addons' ),
						'icon'  => 'eicon-text-align-left',
					],
					'center'  => [
						'title' => esc_html__( 'Center', 'zyre-elementor-addons' ),
						'icon'  => 'eicon-text-align-center',
					],
					'right'   => [
						'title' => esc_html__( 'Right', 'zyre-elementor-addons' ),
						'icon'  => 'eicon-text-align-right',
					],
					'justify' => [
						'title' => esc_html__( 'Justify', 'zyre-elementor-addons' ),
						'icon'  => 'eicon-text-align-justify',
					],
				],
				'default'   => is_rtl() ? 'right' : 'left',
				'toggle'    => true,
				'selectors' => [
					'{{WRAPPER}} .zyre-archive-desc' => 'text-align: {{VALUE}};',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Register styles related controls
	 */
	protected function register_style_controls() {
		$this->start_controls_section(
			'section_archive_desc_style',
			[
				'label' => esc_html__( 'Archive Description', 'zyre-elementor-addons' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->set_style_controls(
			'text',
			[
				'selector' => '{{WRAPPER}} .zyre-archive-desc',
				'controls' => [
					'typography' => [],
					'color'      => [],
					'shadow'     => [],
					'margin'     => [],
				],
			],
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_archive_separator_style',
			[
				'label'     => esc_html__( 'Archive Separator', 'zyre-elementor-addons' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => [
					'show_separator' => 'yes',
				],
			]
		);

		$this->set_style_controls(
			'separator',
			[
				'selector' => '{{WRAPPER}} .zyre-archive-desc-separator',
				'controls' => [
					'width'    => [],
					'height'   => [],
					'bg_color' => [],
				],
			],
		);

		$this->end_controls_section();
	}

	/**
	 * Register render display controls
	 */
	protected function render() {
		$settings               = $this->get_settings_for_display();
		$archive_desc           = get_the_archive_description();
		$archive_desc_separator = '';
		$archive_desc           = preg_replace( '#^<p>(.*?)</p>$#is', '$1', trim( $archive_desc ) );

		$this->add_render_attribute( 'archive_desc', 'class', 'zyre-archive-desc zy-m-0' );

		if ( 'yes' === $settings['show_separator'] ) {
			$archive_desc_separator = '<span class="zyre-archive-desc-separator"></span>';
		}
		if ( 'yes' === $settings['show_placeholder'] ) {
			$archive_desc = __( 'This is placeholder text. To display the real description for the archive pages, add or fill the archive\'s "Description" field in the WordPress admin.', 'zyre-elementor-addons' );
		}

		if ( ! empty( $archive_desc ) ) {
			?>
			<div class="zyre-archive-desc-wrap zy-flex zy-align-center zy-justify-between">
				<<?php Utils::print_validated_html_tag( $settings ['tag'] ); ?> <?php $this->print_render_attribute_string( 'archive_desc' ); ?>>
					<?php echo esc_html( $archive_desc ); ?>
				</<?php Utils::print_validated_html_tag( $settings ['tag'] ); ?>>
				<?php echo wp_kses( $archive_desc_separator, zyreladdons_get_allowed_html() ); ?>
			</div>
			<?php
		}
	}
}
