<?php
/**
 * Pro parts in Laminate's "Show or hide anything" switchboard (Laminate > Settings).
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pro element switches.
 */
class LAMTDP_Elements {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'lamtd_elements', array( __CLASS__, 'add' ) );
	}

	/**
	 * Add the Pro elements.
	 *
	 * @param array $list Elements.
	 * @return array
	 */
	public static function add( $list ) {
		$map   = __( 'Tour map (Pro)', 'laminate-tour-dates-pro' );
		$fans  = __( 'Fan features (Pro)', 'laminate-tour-dates-pro' );
		$pages = __( 'Pro pages and tabs', 'laminate-tour-dates-pro' );
		$sb    = __( 'Songbook (Pro)', 'laminate-tour-dates-pro' );
		$more  = array(
			'map'           => array( $map, __( 'Tour map', 'laminate-tour-dates-pro' ), '.lamtdp-map' ),
			'map_stats'     => array( $map, __( 'Big numbers beside the map', 'laminate-tour-dates-pro' ), '.lamtdp-map__stats' ),
			'map_play'      => array( $map, __( 'Play the tour button', 'laminate-tour-dates-pro' ), '.lamtdp-map__play' ),
			'map_zoom'      => array( $map, __( 'Zoom buttons', 'laminate-tour-dates-pro' ), '.lamtdp-map__zoom' ),
			'map_rows'      => array( $map, __( 'Map button on each date', 'laminate-tour-dates-pro' ), '.lamtdp-rowmap-btn' ),
			'map_top'       => array( $map, __( 'Back to top button', 'laminate-tour-dates-pro' ), '.lamtdp-top' ),
			'show_map'      => array( $map, __( 'Street map on upcoming show pages', 'laminate-tour-dates-pro' ), '.lamtdp-street' ),
			'show_map_zoom' => array( $map, __( 'Street map: zoom buttons', 'laminate-tour-dates-pro' ), '.lamtdp-street__zoom' ),
			'social_from'   => array( $fans, __( 'Social wall: city on posts from other shows', 'laminate-tour-dates-pro' ), '.lamtdp-wl__from' ),
			'near'          => array( $fans, __( 'Near me filter', 'laminate-tour-dates-pro' ), '.lamtdp-near' ),
			'mine'          => array( $fans, __( 'My shows filter', 'laminate-tour-dates-pro' ), '.lamtdp-mine' ),
			'alerts'        => array( $fans, __( 'Tour alerts sign-up', 'laminate-tour-dates-pro' ), '.lamtdp-alerts-wrap, .lamtdp-alerts' ),
			'waitlist'      => array( $fans, __( 'Waitlist link on sold out dates', 'laminate-tour-dates-pro' ), '.lamtdp-wait-link' ),
			'club'          => array( $fans, __( 'Fan club box', 'laminate-tour-dates-pro' ), '.lamtdp-club-wrap' ),
			'city_votes'    => array( $fans, __( 'Bring us to your city votes', 'laminate-tour-dates-pro' ), '.lamtdp-votes-wrap' ),
			'setlist_vote'  => array( $fans, __( 'Set list voting on show pages', 'laminate-tour-dates-pro' ), '.lamtdp-sv' ),
			'presale'       => array( $fans, __( 'Fan presale box', 'laminate-tour-dates-pro' ), '.lamtdp-presale' ),
			'vip'           => array( $fans, __( 'VIP packages', 'laminate-tour-dates-pro' ), '.lamtdp-vip, .lamtdp-vip-link' ),
			'showday'       => array( $fans, __( 'Show day card', 'laminate-tour-dates-pro' ), '.lamtdp-tonight__card, .lamtdp-tonight__pill' ),
			'there'         => array( $fans, __( '"I was there" and fan photo uploads', 'laminate-tour-dates-pro' ), '.lamtdp-fans' ),
			'memories'      => array( $fans, __( 'Fan memories', 'laminate-tour-dates-pro' ), '.lamtdp-memories' ),
			'social'        => array( $fans, __( 'Social wall', 'laminate-tour-dates-pro' ), '.lamtdp-sw' ),
			'squad_btn'     => array( $fans, __( 'Squad up on show pages', 'laminate-tour-dates-pro' ), '.lamtdp-sq:not(.lamtdp-sq--page)' ),
			'teaser'        => array( $fans, __( '"What they\'ve been playing" on show pages', 'laminate-tour-dates-pro' ), '.lamtdp-up' ),
			'page_songbook' => array( $pages, __( 'Songbook page', 'laminate-tour-dates-pro' ), '.lamtdp-sb' ),
			'page_give'     => array( $pages, __( 'Giveaways page', 'laminate-tour-dates-pro' ), '.lamtdp-gv' ),
			'page_squads'   => array( $pages, __( 'Squads page', 'laminate-tour-dates-pro' ), '.lamtdp-sq--page' ),
			'page_profile'  => array( $pages, __( 'Fan profile page', 'laminate-tour-dates-pro' ), '.lamtdp-me' ),
			'sb_tabs'       => array( $pages, __( 'Songbook filter tabs', 'laminate-tour-dates-pro' ), '.lamtdp-sb__chips' ),
			'sb_search'     => array( $pages, __( 'Songbook search and sort', 'laminate-tour-dates-pro' ), '.lamtdp-sb__search, .lamtdp-sb__sort' ),
			'sb_stats'      => array( $sb, __( 'Numbers at the top', 'laminate-tour-dates-pro' ), '.lamtdp-sb__stats' ),
			'sb_cover'      => array( $sb, __( 'Artwork on each song', 'laminate-tour-dates-pro' ), '.lamtdp-sb__cover' ),
			'sb_from'       => array( $sb, __( '"From the album" line', 'laminate-tour-dates-pro' ), '.lamtdp-sb__from' ),
			'sb_tag'        => array( $sb, __( 'Song badges (Rare, Every night)', 'laminate-tour-dates-pro' ), '.lamtdp-sb__tag' ),
			'sb_meter'      => array( $sb, __( 'Plays bar', 'laminate-tour-dates-pro' ), '.lamtdp-sb__meter' ),
			'sb_timeline'   => array( $sb, __( 'Show by show', 'laminate-tour-dates-pro' ), '.lamtdp-sb__shows' ),
			'sb_next'       => array( $sb, __( 'Your next chances', 'laminate-tour-dates-pro' ), '.lamtdp-sb__next' ),
			'sb_vote'       => array( $sb, __( 'Vote for it button', 'laminate-tour-dates-pro' ), '.lamtdp-sb__vote' ),
			'sb_listen'     => array( $sb, __( 'Streaming links (Spotify, Apple Music and others)', 'laminate-tour-dates-pro' ), '.lamtdp-sb__listen' ),
		);
		return array_merge( (array) $list, $more );
	}
}
