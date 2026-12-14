<?php
/**
 * Elementor widget: tour dates.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tour dates widget. Uses the same output as the block, so it follows Laminate's design settings.
 */
class LAMTD_Widget_Tour_Dates extends \Elementor\Widget_Base {

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'laminate-tour-dates';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Laminate tour dates', 'laminate-tour-dates' );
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
		return array( 'laminate' );
	}

	/**
	 * Search keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'tour', 'gigs', 'shows', 'concerts', 'events', 'laminate' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$tours = array( '' => __( 'Everything', 'laminate-tour-dates' ) );
		$terms = get_terms(
			array(
				'taxonomy'   => LAMTD_Post_Types::TOUR,
				'hide_empty' => false,
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$tours[ $t->slug ] = $t->name;
			}
		}
		$tours['festivals'] = __( 'Festivals only', 'laminate-tour-dates' );

		$this->start_controls_section( 'content', array( 'label' => __( 'Tour dates', 'laminate-tour-dates' ) ) );
		$this->add_control(
			'when',
			array(
				'label'   => __( 'Show', 'laminate-tour-dates' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'upcoming',
				'options' => array(
					'upcoming' => __( 'Upcoming shows', 'laminate-tour-dates' ),
					'past'     => __( 'Past shows', 'laminate-tour-dates' ),
				),
			)
		);
		$this->add_control(
			'tour',
			array(
				'label'   => __( 'Tour', 'laminate-tour-dates' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => $tours,
			)
		);
		$this->add_control(
			'limit',
			array(
				'label'   => __( 'How many (0 = all)', 'laminate-tour-dates' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 0,
				'min'     => 0,
				'max'     => 100,
			)
		);
		$this->add_control(
			'chips',
			array(
				'label'        => __( 'Tour buttons', 'laminate-tour-dates' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'filters',
			array(
				'label'        => __( 'Filters', 'laminate-tour-dates' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'look',
			array(
				'label'   => __( 'Style', 'laminate-tour-dates' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => LAMTD_Styles::choices(),
			)
		);
		$this->add_control(
			'design_note',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Colours, fonts and buttons come from Laminate > Settings. Pick a saved style above to give this list a different look.', 'laminate-tour-dates' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Output.
	 */
	protected function render() {
		$s    = $this->get_settings_for_display();
		$html = LAMTD_Styles::wrap(
			isset( $s['look'] ) ? (string) $s['look'] : '',
			function () use ( $s ) {
				return LAMTD_Render::tour_list(
					array(
						'tour'    => sanitize_title( $s['tour'] ),
						'when'    => 'past' === $s['when'] ? 'past' : 'upcoming',
						'limit'   => absint( $s['limit'] ),
						'filters' => 'yes' === $s['filters'],
						'chips'   => 'yes' === $s['chips'],
					)
				);
			}
		);
		LAMTD_Kses::out( $html );
	}
}
