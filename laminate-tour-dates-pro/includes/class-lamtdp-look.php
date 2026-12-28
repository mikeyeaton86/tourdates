<?php
/**
 * Pro's parts of the pages, for the Look screen: where they go, what they're called and their switches.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pro on the Look screen.
 */
class LAMTDP_Look {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'lamtd_layout_parts', array( __CLASS__, 'parts' ) );
		add_filter( 'lamtd_layout_sections', array( __CLASS__, 'sections' ) );
		add_filter( 'lamtd_look_scopes', array( __CLASS__, 'scopes' ) );
		add_filter( 'lamtd_look_links', array( __CLASS__, 'links' ) );
	}

	/**
	 * A heading in the artist's own words, or the usual one.
	 *
	 * @param string $id      Part.
	 * @param string $default Usual heading.
	 * @return string
	 */
	public static function name( $id, $default ) {
		return class_exists( 'LAMTD_Layout' ) ? LAMTD_Layout::name( $id, $default ) : $default;
	}

	/**
	 * Put a part on the tour page where the artist wants it.
	 *
	 * @param string $page HTML of the tour list.
	 * @param string $id   Part.
	 * @param string $html The part.
	 * @return string
	 */
	public static function place( $page, $id, $html ) {
		return class_exists( 'LAMTD_Layout' ) ? LAMTD_Layout::place( $page, $id, $html ) : $page . $html;
	}

	/**
	 * Pro's parts of the tour page. Until the artist moves something, they are where they always were.
	 *
	 * @param array $pages Pages.
	 * @return array
	 */
	public static function parts( $pages ) {
		$map  = array(
			'map' => array(
				'label'  => __( 'Tour map', 'laminate-tour-dates-pro' ),
				'outer'  => true,
				'on'     => array( 'pro.map', 'parts.map' ),
				'bits'   => array( 'map_stats', 'map_play', 'map_zoom', 'map_rows', 'map_top' ),
				'fields' => array(
					array(
						'scope'   => 'pro',
						'key'     => 'map_pos',
						'type'    => 'choice',
						'label'   => __( 'On wide screens', 'laminate-tour-dates-pro' ),
						'choices' => LAMTD_Customize::pairs(
							array(
								'above' => __( 'In its place in this list', 'laminate-tour-dates-pro' ),
								'side'  => __( 'Beside the dates', 'laminate-tour-dates-pro' ),
							)
						),
					),
				),
			),
		);
		$rest = array(
			'votes'  => array(
				'label' => __( 'City votes', 'laminate-tour-dates-pro' ),
				'name'  => __( 'Bring us to your city', 'laminate-tour-dates-pro' ),
				'outer' => true,
				'on'    => array( 'pro.votes', 'parts.city_votes' ),
			),
			'alerts' => array(
				'label'  => __( 'Tour alerts sign-up', 'laminate-tour-dates-pro' ),
				'name'   => __( 'Never miss a show near you', 'laminate-tour-dates-pro' ),
				'outer'  => true,
				'on'     => array( 'pro.alerts_list', 'pro.alerts', 'parts.alerts' ),
				'fields' => array(
					array(
						'scope'   => 'pro',
						'key'     => 'alerts_look',
						'type'    => 'choice',
						'label'   => __( 'How it opens', 'laminate-tour-dates-pro' ),
						'choices' => LAMTD_Customize::pairs(
							array(
								'popup' => __( 'A button that opens a pop-up', 'laminate-tour-dates-pro' ),
								'box'   => __( 'The form, right on the page', 'laminate-tour-dates-pro' ),
							)
						),
					),
				),
			),
			'club'   => array(
				'label' => __( 'Fan club', 'laminate-tour-dates-pro' ),
				'name'  => __( 'Become a super-fan', 'laminate-tour-dates-pro' ),
				'outer' => true,
				'on'    => array( 'pro.club', 'pro.alerts', 'parts.club' ),
			),
		);
		$tour = $pages['tour'];
		if ( 'below' === LAMTDP_Map::settings()['map_pos'] ) {
			$tour = array_merge( $tour, $map, $rest );
		} else {
			$tour = array_merge( $map, $tour, $rest );
		}
		$tour['filters']['bits'] = array_merge( $tour['filters']['bits'], array( 'near', 'mine' ) );
		$tour['dates']['bits'][] = 'waitlist';
		$pages['tour']           = $tour;
		return $pages;
	}

	/**
	 * What Pro's sections on show pages are called and made of.
	 *
	 * @param array $known id => part.
	 * @return array
	 */
	public static function sections( $known ) {
		$up = array( 'show' );
		return array_merge(
			$known,
			array(
				'showday'  => array(
					'label' => __( 'Show day panel', 'laminate-tour-dates-pro' ),
					'on'    => array( 'parts.showday' ),
					'pages' => $up,
				),
				'presale'  => array(
					'label' => __( 'Fan presale code', 'laminate-tour-dates-pro' ),
					'on'    => array( 'parts.presale' ),
					'pages' => $up,
				),
				'vip'      => array(
					'label' => __( 'VIP packages', 'laminate-tour-dates-pro' ),
					'name'  => __( 'VIP packages', 'laminate-tour-dates-pro' ),
					'on'    => array( 'parts.vip' ),
					'pages' => $up,
				),
				'giveaway' => array(
					'label' => __( 'Giveaways', 'laminate-tour-dates-pro' ),
					'pages' => $up,
				),
				'songvote' => array(
					'label' => __( 'Pick the songs', 'laminate-tour-dates-pro' ),
					'name'  => __( 'Pick the songs', 'laminate-tour-dates-pro' ),
					'on'    => array( 'parts.setlist_vote' ),
					'pages' => $up,
				),
				'squad'    => array(
					'label' => __( 'Squad up', 'laminate-tour-dates-pro' ),
					'name'  => __( 'Squad up', 'laminate-tour-dates-pro' ),
					'on'    => array( 'parts.squad_btn' ),
					'pages' => $up,
				),
				'alerts'   => array(
					'label' => __( 'Alerts and waitlist', 'laminate-tour-dates-pro' ),
					'on'    => array( 'parts.alerts' ),
					'pages' => $up,
				),
				'songbook' => array(
					'label' => __( 'Songs you might hear', 'laminate-tour-dates-pro' ),
					'name'  => __( 'Songs you might hear', 'laminate-tour-dates-pro' ),
					'on'    => array( 'parts.teaser' ),
					'pages' => $up,
				),
				'social'   => array(
					'label' => __( 'Social wall', 'laminate-tour-dates-pro' ),
					'name'  => __( 'From the night', 'laminate-tour-dates-pro' ),
					'on'    => array( 'parts.social' ),
				),
				'fans'     => array(
					'label' => __( 'Fan photos and memories', 'laminate-tour-dates-pro' ),
					'name'  => __( 'Were you there?', 'laminate-tour-dates-pro' ),
					'on'    => array( 'parts.there' ),
					'bits'  => array( 'memories' ),
				),
			)
		);
	}

	/**
	 * Pro's own switches for whole parts, and how the map sits.
	 *
	 * @param array $scopes Scopes.
	 * @return array
	 */
	public static function scopes( $scopes ) {
		$set  = LAMTDP_Alerts::settings();
		$map  = LAMTDP_Map::settings();
		$club = LAMTDP_Club::settings();
		if ( isset( $scopes['map'] ) ) {
			$scopes['map']['preview'] = array( 'LAMTDP_Map', 'customize_preview' );
		}
		$scopes['pro'] = array(
			'label'   => __( 'Pro features', 'laminate-tour-dates-pro' ),
			'values'  => array(
				'map'         => $map['map'] ? '1' : '0',
				'map_pos'     => 'side' === $map['map_pos'] ? 'side' : 'above',
				'votes'       => $set['votes'] ? '1' : '0',
				'alerts'      => $set['alerts'] ? '1' : '0',
				'alerts_list' => $set['alerts_list'] ? '1' : '0',
				'alerts_look' => 'popup' === $set['alerts_look'] ? 'popup' : 'box',
				'club'        => $club['on'] ? '1' : '0',
			),
			'save'    => static function ( $changes ) {
				update_option( LAMTDP_Map::OPTION, self::apply( $changes ) );
			},
			'preview' => static function ( $changes ) {
				self::pretend( self::apply( $changes ) );
			},
		);
		return $scopes;
	}

	/**
	 * Put changed switches into the stored Pro settings.
	 *
	 * @param array $changes Values.
	 * @return array
	 */
	private static function apply( $changes ) {
		$all = get_option( LAMTDP_Map::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		foreach ( $changes as $k => $v ) {
			if ( in_array( $k, array( 'map', 'votes', 'alerts', 'alerts_list' ), true ) ) {
				$all[ $k ] = $v ? 1 : 0;
			} elseif ( 'map_pos' === $k ) {
				$all['map_pos'] = 'side' === $v ? 'side' : 'above';
			} elseif ( 'alerts_look' === $k ) {
				$all['alerts_look'] = 'popup' === $v ? 'popup' : 'box';
			} elseif ( 'club' === $k ) {
				$all['club']       = LAMTDP_Club::settings();
				$all['club']['on'] = $v ? 1 : 0;
			}
		}
		return $all;
	}

	/**
	 * Use these Pro settings for the rest of this page view, without saving them.
	 *
	 * @param array $all Settings.
	 */
	public static function pretend( $all ) {
		remove_all_filters( 'pre_option_' . LAMTDP_Map::OPTION );
		add_filter(
			'pre_option_' . LAMTDP_Map::OPTION,
			static function () use ( $all ) {
				return $all;
			}
		);
	}

	/**
	 * Pro screens that belong with the look.
	 *
	 * @param array $links List of [ label, url ].
	 * @return array
	 */
	public static function links( $links ) {
		$base    = 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=';
		$links[] = array( __( 'Map settings', 'laminate-tour-dates-pro' ), admin_url( $base . 'lamtdp-map' ) );
		$links[] = array( __( 'A/B tests', 'laminate-tour-dates-pro' ), admin_url( $base . 'lamtdp-ab' ) );
		return $links;
	}
}
