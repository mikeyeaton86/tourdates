<?php
/**
 * Pro parts in Gobo's "Show or hide anything" switchboard (Gobo > Settings).
 *
 * @package GoboTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pro element switches.
 */
class GOBOTDP_Elements {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'gobotd_elements', array( __CLASS__, 'add' ) );
	}

	/**
	 * Add the Pro elements.
	 *
	 * @param array $list Elements.
	 * @return array
	 */
	public static function add( $list ) {
		$map   = __( 'Tour map (Pro)', 'gobo-tour-dates-pro' );
		$fans  = __( 'Fan features (Pro)', 'gobo-tour-dates-pro' );
		$pages = __( 'Pro pages and tabs', 'gobo-tour-dates-pro' );
		$sb    = __( 'Songbook (Pro)', 'gobo-tour-dates-pro' );
		$more  = array(
			'map'           => array( $map, __( 'Tour map', 'gobo-tour-dates-pro' ), '.gobotdp-map' ),
			'map_stats'     => array( $map, __( 'Big numbers beside the map', 'gobo-tour-dates-pro' ), '.gobotdp-map__stats' ),
			'map_play'      => array( $map, __( 'Play the tour button', 'gobo-tour-dates-pro' ), '.gobotdp-map__play' ),
			'map_zoom'      => array( $map, __( 'Zoom buttons', 'gobo-tour-dates-pro' ), '.gobotdp-map__zoom' ),
			'map_rows'      => array( $map, __( 'Map button on each date', 'gobo-tour-dates-pro' ), '.gobotdp-rowmap-btn' ),
			'map_top'       => array( $map, __( 'Back to top button', 'gobo-tour-dates-pro' ), '.gobotdp-top' ),
			'near'          => array( $fans, __( 'Near me filter', 'gobo-tour-dates-pro' ), '.gobotdp-near' ),
			'mine'          => array( $fans, __( 'My shows filter', 'gobo-tour-dates-pro' ), '.gobotdp-mine' ),
			'alerts'        => array( $fans, __( 'Tour alerts sign-up', 'gobo-tour-dates-pro' ), '.gobotdp-alerts-wrap, .gobotdp-alerts' ),
			'waitlist'      => array( $fans, __( 'Waitlist link on sold out dates', 'gobo-tour-dates-pro' ), '.gobotdp-wait-link' ),
			'club'          => array( $fans, __( 'Fan club box', 'gobo-tour-dates-pro' ), '.gobotdp-club-wrap' ),
			'city_votes'    => array( $fans, __( 'Bring us to your city votes', 'gobo-tour-dates-pro' ), '.gobotdp-votes-wrap' ),
			'setlist_vote'  => array( $fans, __( 'Set list voting on show pages', 'gobo-tour-dates-pro' ), '.gobotdp-sv' ),
			'presale'       => array( $fans, __( 'Fan presale box', 'gobo-tour-dates-pro' ), '.gobotdp-presale' ),
			'vip'           => array( $fans, __( 'VIP packages', 'gobo-tour-dates-pro' ), '.gobotdp-vip, .gobotdp-vip-link' ),
			'showday'       => array( $fans, __( 'Show day card', 'gobo-tour-dates-pro' ), '.gobotdp-tonight__card, .gobotdp-tonight__pill' ),
			'there'         => array( $fans, __( '"I was there" and fan photo uploads', 'gobo-tour-dates-pro' ), '.gobotdp-fans' ),
			'memories'      => array( $fans, __( 'Fan memories', 'gobo-tour-dates-pro' ), '.gobotdp-memories' ),
			'social'        => array( $fans, __( 'Social wall', 'gobo-tour-dates-pro' ), '.gobotdp-sw' ),
			'squad_btn'     => array( $fans, __( 'Squad up on show pages', 'gobo-tour-dates-pro' ), '.gobotdp-sq:not(.gobotdp-sq--page)' ),
			'teaser'        => array( $fans, __( '"What they\'ve been playing" on show pages', 'gobo-tour-dates-pro' ), '.gobotdp-up' ),
			'page_songbook' => array( $pages, __( 'Songbook page', 'gobo-tour-dates-pro' ), '.gobotdp-sb' ),
			'page_give'     => array( $pages, __( 'Giveaways page', 'gobo-tour-dates-pro' ), '.gobotdp-gv' ),
			'page_squads'   => array( $pages, __( 'Squads page', 'gobo-tour-dates-pro' ), '.gobotdp-sq--page' ),
			'page_profile'  => array( $pages, __( 'Fan profile page', 'gobo-tour-dates-pro' ), '.gobotdp-me' ),
			'sb_tabs'       => array( $pages, __( 'Songbook filter tabs', 'gobo-tour-dates-pro' ), '.gobotdp-sb__chips' ),
			'sb_search'     => array( $pages, __( 'Songbook search and sort', 'gobo-tour-dates-pro' ), '.gobotdp-sb__search, .gobotdp-sb__sort' ),
			'sb_stats'      => array( $sb, __( 'Numbers at the top', 'gobo-tour-dates-pro' ), '.gobotdp-sb__stats' ),
			'sb_cover'      => array( $sb, __( 'Artwork on each song', 'gobo-tour-dates-pro' ), '.gobotdp-sb__cover' ),
			'sb_from'       => array( $sb, __( '"From the album" line', 'gobo-tour-dates-pro' ), '.gobotdp-sb__from' ),
			'sb_tag'        => array( $sb, __( 'Song badges (Rare, Every night)', 'gobo-tour-dates-pro' ), '.gobotdp-sb__tag' ),
			'sb_meter'      => array( $sb, __( 'Plays bar', 'gobo-tour-dates-pro' ), '.gobotdp-sb__meter' ),
			'sb_timeline'   => array( $sb, __( 'Show by show', 'gobo-tour-dates-pro' ), '.gobotdp-sb__shows' ),
			'sb_next'       => array( $sb, __( 'Your next chances', 'gobo-tour-dates-pro' ), '.gobotdp-sb__next' ),
			'sb_vote'       => array( $sb, __( 'Vote for it button', 'gobo-tour-dates-pro' ), '.gobotdp-sb__vote' ),
			'sb_listen'     => array( $sb, __( 'Listen button', 'gobo-tour-dates-pro' ), '.gobotdp-sb__listen' ),
		);
		return array_merge( (array) $list, $more );
	}
}
