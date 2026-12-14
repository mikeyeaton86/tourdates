<?php
/**
 * Elementor widget: merch.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Merch widget.
 */
class LAMTD_Widget_Merch extends \Elementor\Widget_Base {

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'laminate-merch';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Laminate merch', 'laminate-tour-dates' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-products';
	}

	/**
	 * Widget categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'laminate' );
	}

	/**
	 * Search keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'merch', 'shop', 'store', 'products', 'laminate' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Merch', 'laminate-tour-dates' ) ) );
		$this->add_control(
			'title',
			array(
				'label'   => __( 'Heading', 'laminate-tour-dates' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);
		$this->add_control(
			'limit',
			array(
				'label'   => __( 'How many (0 = all)', 'laminate-tour-dates' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 0,
				'min'     => 0,
				'max'     => 24,
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Output.
	 */
	protected function render() {
		$s    = $this->get_settings_for_display();
		$html = LAMTD_Merch::grid(
			array(
				'limit' => absint( $s['limit'] ),
				'title' => sanitize_text_field( $s['title'] ),
			)
		);
		LAMTD_Kses::out( $html );
	}
}
