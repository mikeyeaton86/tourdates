<?php
/**
 * Elementor widget: tour dates.
 *
 * @package ArcTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tour dates widget. Uses the same output as the block, so it follows Arc's design settings.
 */
class ARCTD_Widget_Tour_Dates extends \Elementor\Widget_Base {

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'arc-tour-dates';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Arc tour dates', 'arc-tour-dates' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-calendar';
	}

	/**
	 * Widget categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'arc' );
	}

	/**
	 * Search keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'tour', 'gigs', 'shows', 'concerts', 'events', 'arc' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$tours = array( '' => __( 'Everything', 'arc-tour-dates' ) );
		$terms = get_terms(
			array(
				'taxonomy'   => ARCTD_Post_Types::TOUR,
				'hide_empty' => false,
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$tours[ $t->slug ] = $t->name;
			}
		}
		$tours['festivals'] = __( 'Festivals only', 'arc-tour-dates' );

		$this->start_controls_section( 'content', array( 'label' => __( 'Tour dates', 'arc-tour-dates' ) ) );
		$this->add_control(
			'when',
			array(
				'label'   => __( 'Show', 'arc-tour-dates' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'upcoming',
				'options' => array(
					'upcoming' => __( 'Upcoming shows', 'arc-tour-dates' ),
					'past'     => __( 'Past shows', 'arc-tour-dates' ),
				),
			)
		);
		$this->add_control(
			'tour',
			array(
				'label'   => __( 'Tour', 'arc-tour-dates' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => $tours,
			)
		);
		$this->add_control(
			'limit',
			array(
				'label'   => __( 'How many (0 = all)', 'arc-tour-dates' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 0,
				'min'     => 0,
				'max'     => 100,
			)
		);
		$this->add_control(
			'chips',
			array(
				'label'        => __( 'Tour buttons', 'arc-tour-dates' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'filters',
			array(
				'label'        => __( 'Filters', 'arc-tour-dates' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'design_note',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Colours, fonts and buttons are set once in Arc > Settings, so every list and show page matches.', 'arc-tour-dates' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Output.
	 */
	protected function render() {
		$s = $this->get_settings_for_display();
		$html = ARCTD_Render::tour_list(
			array(
				'tour'    => sanitize_title( $s['tour'] ),
				'when'    => 'past' === $s['when'] ? 'past' : 'upcoming',
				'limit'   => absint( $s['limit'] ),
				'filters' => 'yes' === $s['filters'],
				'chips'   => 'yes' === $s['chips'],
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building.
	}
}
