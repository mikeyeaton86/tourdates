<?php
/**
 * Songbook: every song from the tour's set lists, how often it is played, and the
 * chance of hearing it at the next shows.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Songbook.
 */
class LAMTDP_Songbook {

	const OPTION = 'lamtdp_songbook';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'laminate_songbook', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_lamtdp_songbook', array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'flush' ) );
		add_action( 'save_post_page', array( __CLASS__, 'flush_page' ) );
		add_filter( 'lamtd_single_sections', array( __CLASS__, 'link_setlist' ), 20, 2 );
		self::section();
	}

	/**
	 * Song details the artist added: key => { album, year, cover, links, story, hide }.
	 *
	 * @return array
	 */
	public static function meta() {
		$o = get_option( self::OPTION, array() );
		return is_array( $o ) && isset( $o['songs'] ) && is_array( $o['songs'] ) ? $o['songs'] : array();
	}

	/**
	 * Options.
	 *
	 * @return array
	 */
	public static function settings() {
		$o = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $o ) ? $o : array(),
			array(
				'on'         => 1,
				'teaser'     => 1,
				'links'      => 1,
				'link_look'  => 'line',
				'link_text'  => '',
				'link_line'  => '',
				'link_hover' => '',
				'page'       => 0,
				'extra'      => '',
				'thumb'      => 'art',
				'shape'      => 'square',
				'stream'     => 1,
				'svc_off'    => array(),
				'svc_first'  => 'spotify',
				'svc_look'   => 'chips',
				'svc_shape'  => 'soft',
				'svc_show'   => 'both',
				'svc_tone'   => 'auto',
				'svc_img'    => array(),
				'svc_text'   => '',
				'svc_bg'     => '',
				'svc_hover'  => '',
				'svc_label'  => '',
			)
		);
	}

	/**
	 * Albums, EPs and singles the artist added: id => { name, type, year, cover, links }.
	 *
	 * @return array
	 */
	public static function releases() {
		$o = get_option( self::OPTION, array() );
		return is_array( $o ) && isset( $o['releases'] ) && is_array( $o['releases'] ) ? $o['releases'] : array();
	}

	/**
	 * "From City of Echoes (2024)" for a song row, or "Single (2026)".
	 *
	 * @param array $x Song.
	 * @return string
	 */
	public static function from( $x ) {
		if ( '' === $x['album'] ) {
			return $x['year'] ? $x['year'] : '';
		}
		$y = $x['year'] ? ' (' . $x['year'] . ')' : '';
		if ( 'single' === $x['type'] ) {
			/* translators: %s: year in brackets, or nothing */
			return sprintf( __( 'Single%s', 'laminate-tour-dates-pro' ), $y );
		}
		if ( 'ep' === $x['type'] ) {
			/* translators: 1: EP title, 2: year in brackets, or nothing */
			return sprintf( __( 'From the EP %1$s%2$s', 'laminate-tour-dates-pro' ), $x['album'], $y );
		}
		/* translators: 1: album title, 2: year in brackets, or nothing */
		return sprintf( __( 'From %1$s%2$s', 'laminate-tour-dates-pro' ), $x['album'], $y );
	}

	/**
	 * Release types.
	 *
	 * @return array
	 */
	public static function release_types() {
		return array(
			'album'  => __( 'Album', 'laminate-tour-dates-pro' ),
			'ep'     => __( 'EP', 'laminate-tour-dates-pro' ),
			'single' => __( 'Single', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * A song's key (the same one set list voting uses).
	 *
	 * @param string $name Song.
	 * @return string
	 */
	public static function key( $name ) {
		return substr( md5( strtolower( trim( $name ) ) ), 0, 10 );
	}

	/**
	 * Clear the cached numbers when a show changes.
	 */
	public static function flush() {
		delete_transient( 'lamtdp_songbook' );
		delete_transient( 'lamtdp_songbook_open' );
	}

	/**
	 * Look for the Songbook page again after a page is saved.
	 */
	public static function flush_page() {
		delete_transient( 'lamtdp_songbook_page' );
	}

	/**
	 * Everything the Songbook shows.
	 *
	 * @return array { shows, songs, tours, next }
	 */
	public static function data() {
		// Fans with the passcode see secret shows too, so their numbers are kept apart from everyone else's.
		$store  = LAMTD_Show::unlocked() ? 'lamtdp_songbook_open' : 'lamtdp_songbook';
		$cached = get_transient( $store );
		if ( is_array( $cached ) && isset( $cached['v'] ) && 3 === $cached['v'] ) {
			return self::odds( $cached );
		}
		$ids    = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'post_status'    => 'publish',
				'posts_per_page' => 800,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_lamtd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
			)
		);
		$played = array();
		$next   = array();
		foreach ( $ids as $id ) {
			$s = LAMTD_Show::get( $id );
			if ( $s['secret'] && ! LAMTD_Show::unlocked() ) {
				continue;
			}
			if ( $s['past'] && trim( (string) $s['setlist'] ) ) {
				$played[] = $s;
			} elseif ( ! $s['past'] && 'cancelled' !== $s['status'] && count( $next ) < 6 ) {
				$next[] = $s;
			}
		}
		$meta  = self::meta();
		$rels  = self::releases();
		$songs = array();
		$add   = function ( $name ) use ( &$songs, $meta, $rels ) {
			$name = trim( $name );
			$k    = self::key( $name );
			if ( '' === $name || isset( $songs[ $k ] ) ) {
				return $k;
			}
			$m = isset( $meta[ $k ] ) ? $meta[ $k ] : array();
			// A song takes its release's name, year, artwork and streaming links unless it has its own.
			$r           = ! empty( $m['release'] ) && isset( $rels[ $m['release'] ] ) ? $rels[ $m['release'] ] : array();
			$cid         = ! empty( $m['cover'] ) ? (int) $m['cover'] : ( ! empty( $r['cover'] ) ? (int) $r['cover'] : 0 );
			$songs[ $k ] = array(
				'key'    => $k,
				'name'   => $name,
				'album'  => ! empty( $m['album'] ) ? (string) $m['album'] : ( isset( $r['name'] ) ? (string) $r['name'] : '' ),
				'type'   => isset( $r['type'] ) ? (string) $r['type'] : '',
				'year'   => ! empty( $m['year'] ) ? (string) $m['year'] : ( isset( $r['year'] ) ? (string) $r['year'] : '' ),
				'cover'  => $cid ? (string) wp_get_attachment_image_url( $cid, 'medium' ) : '',
				'links'  => LAMTDP_Streaming::saved( $m ) + LAMTDP_Streaming::saved( $r ),
				'story'  => isset( $m['story'] ) ? (string) $m['story'] : '',
				'hide'   => ! empty( $m['hide'] ),
				'plays'  => array(),
				'opener' => 0,
				'closer' => 0,
				'encore' => 0,
			);
			return $k;
		};
		$shows = array();
		$tours = array();
		foreach ( $played as $i => $s ) {
			$set   = LAMTD_Show::setlist( $s['setlist'] );
			$all   = array_merge( $set['main'], $set['encore'] );
			$tslug = $s['tour'] ? $s['tour']['slug'] : '';
			if ( $tslug && ! isset( $tours[ $tslug ] ) ) {
				$tours[ $tslug ] = $s['tour']['name'];
			}
			$shows[] = array(
				'id'   => $s['id'],
				'city' => $s['city'],
				'name' => $s['title'],
				'date' => $s['date'],
				'url'  => $s['url'],
				'tour' => $tslug,
				'n'    => count( $all ),
			);
			foreach ( $all as $pos => $name ) {
				$k                      = $add( $name );
				$enc                    = $pos >= count( $set['main'] );
				$songs[ $k ]['plays'][] = array( $i, $pos + 1, $enc ? 1 : 0 );
				$songs[ $k ]['opener'] += 0 === $pos ? 1 : 0;
				$songs[ $k ]['closer'] += count( $all ) - 1 === $pos ? 1 : 0;
				$songs[ $k ]['encore'] += $enc ? 1 : 0;
			}
		}
		// Songs that are in the voting list or added by hand but not played yet.
		foreach ( array_merge( array_values( class_exists( 'LAMTDP_Setlist' ) ? LAMTDP_Setlist::songs( 0 ) : array() ), preg_split( '/\r\n|\r|\n/', (string) self::settings()['extra'] ) ) as $name ) {
			$add( $name );
		}
		$songs = array_values(
			array_filter(
				$songs,
				function ( $x ) {
					return ! $x['hide'];
				}
			)
		);
		$out   = array(
			'v'     => 3,
			'shows' => $shows,
			'songs' => $songs,
			'tours' => $tours,
			'next'  => array_map(
				function ( $s ) {
					return array(
						'id'   => $s['id'],
						'city' => $s['city'],
						'name' => $s['title'],
						'date' => $s['date'],
						'url'  => $s['url'],
					);
				},
				$next
			),
		);
		set_transient( $store, $out, HOUR_IN_SECONDS );
		return self::odds( $out );
	}

	/**
	 * The chance of hearing each song at the next shows. Recent shows count for more,
	 * and fans' set list votes for a show nudge a song's chance there.
	 *
	 * @param array $d Data.
	 * @return array
	 */
	private static function odds( $d ) {
		$n     = count( $d['shows'] );
		$votes = array();
		foreach ( $d['next'] as $j => $s ) {
			$votes[ $j ] = array();
			if ( class_exists( 'LAMTDP_Setlist' ) && method_exists( 'LAMTDP_Setlist', 'results' ) ) {
				$r = LAMTDP_Setlist::results( $s['id'] );
				foreach ( $r['list'] as $row ) {
					$votes[ $j ][ $row['key'] ] = $row['pct'] / 100;
				}
			}
		}
		foreach ( $d['songs'] as &$song ) {
			$w   = 0;
			$sum = 0;
			$hit = array();
			foreach ( $song['plays'] as $p ) {
				$hit[ $p[0] ] = 1;
			}
			for ( $i = $n - 1, $age = 0; $i >= 0; $i--, $age++ ) {
				$wt   = pow( 0.86, $age );
				$w   += $wt;
				$sum += isset( $hit[ $i ] ) ? $wt : 0;
			}
			$base          = $w ? ( $sum + 0.15 ) / ( $w + 0.3 ) : 0.5;
			$base          = $song['plays'] ? $base : 0.04;
			$song['odds']  = array();
			$song['voted'] = array();
			foreach ( $d['next'] as $j => $s ) {
				$share           = isset( $votes[ $j ][ $song['key'] ] ) ? $votes[ $j ][ $song['key'] ] : 0;
				$song['odds'][]  = (int) round( 100 * min( 0.97, $base + ( 1 - $base ) * 0.6 * $share ) );
				$song['voted'][] = (int) round( 100 * $share );
			}
			$song['pct'] = $n ? (int) round( 100 * count( $song['plays'] ) / $n ) : 0;
			$song['tag'] = self::tag( $song, $n );
		}
		unset( $song );
		return $d;
	}

	/**
	 * The badge on a song.
	 *
	 * @param array $song Song.
	 * @param int   $n    Shows played.
	 * @return string staple, often, rare, once, new, unplayed or ''.
	 */
	private static function tag( $song, $n ) {
		$c = count( $song['plays'] );
		if ( ! $c ) {
			return 'unplayed';
		}
		if ( $n > 2 && 1 === $c && $song['plays'][0][0] === $n - 1 ) {
			return 'new';
		}
		if ( 1 === $c ) {
			return 'once';
		}
		$p = $c / max( 1, $n );
		if ( $p >= 0.9 ) {
			return 'staple';
		}
		if ( $p <= 0.3 ) {
			return 'rare';
		}
		return $p >= 0.6 ? 'often' : '';
	}

	/**
	 * Words for the badges.
	 *
	 * @return array
	 */
	public static function tags() {
		return array(
			'staple'   => __( 'Every night', 'laminate-tour-dates-pro' ),
			'often'    => __( 'Most nights', 'laminate-tour-dates-pro' ),
			'rare'     => __( 'Rarity', 'laminate-tour-dates-pro' ),
			'once'     => __( 'Played once', 'laminate-tour-dates-pro' ),
			'new'      => __( 'Just debuted', 'laminate-tour-dates-pro' ),
			'unplayed' => __( 'Not played yet', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-songbook', LAMTDP_URL . 'assets/css/songbook.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-songbook', LAMTDP_URL . 'assets/js/songbook.js', array(), LAMTDP_VERSION, true );
		wp_localize_script(
			'lamtdp-songbook',
			'LAMTDP_SB',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/' ) ),
				'i18n' => array(
					'voted'  => __( 'You voted for it', 'laminate-tour-dates-pro' ),
					/* translators: %d: percent of fans */
					'share'  => __( '%d%% of fans voted for it here', 'laminate-tour-dates-pro' ),
					'failed' => __( 'That didn\'t go through. Please try again.', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * Show pages of upcoming dates get a short "what they've been playing" teaser.
	 */
	public static function section() {
		if ( class_exists( 'LAMTDP_Sections' ) ) {
			LAMTDP_Sections::add( 'songbook', __( 'Songs you might hear, from the Songbook (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'teaser' ), 'end', 6 );
		}
	}

	/**
	 * Teaser on an upcoming show page: the songs most likely tonight, and the rarities.
	 *
	 * @param string $html Unused.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function teaser( $html, $s ) {
		$set = self::settings();
		if ( ! $set['on'] || ! $set['teaser'] || $s['past'] ) {
			return '';
		}
		$d = self::data();
		$j = array_search( (int) $s['id'], array_map( 'intval', wp_list_pluck( $d['next'], 'id' ) ), true );
		if ( false === $j || ! $d['shows'] ) {
			return '';
		}
		$songs = $d['songs'];
		usort(
			$songs,
			function ( $a, $b ) use ( $j ) {
				return $b['odds'][ $j ] - $a['odds'][ $j ];
			}
		);
		$wild = array_values(
			array_filter(
				$songs,
				function ( $x ) use ( $j ) {
					return $x['odds'][ $j ] < 45 && $x['plays'];
				}
			)
		);
		wp_enqueue_style( 'lamtdp-songbook' );
		$page = self::page_url();
		$o    = '<section class="lamtdp-sbt" aria-labelledby="lamtdp-sbt-h">';
		$o   .= '<h2 id="lamtdp-sbt-h" class="lamtdp-sbt__title">' . esc_html( LAMTDP_Look::name( 'songbook', __( 'Songs you might hear', 'laminate-tour-dates-pro' ) ) ) . '</h2>';
		/* translators: %d: shows */
		$o .= '<p class="lamtdp-sbt__sub">' . esc_html( sprintf( _n( 'Based on the last %d show.', 'Based on the last %d shows.', count( $d['shows'] ), 'laminate-tour-dates-pro' ), count( $d['shows'] ) ) ) . '</p><ol class="lamtdp-sbt__list">';
		foreach ( array_merge( array_slice( $songs, 0, 5 ), array_slice( $wild, 0, 2 ) ) as $i => $x ) {
			$o .= '<li class="lamtdp-sbt__song' . ( $i >= 5 ? ' is-wild' : '' ) . '"><span class="lamtdp-sbt__name">' . esc_html( $x['name'] ) . '</span><span class="lamtdp-sbt__bar"><i style="--p:' . (int) $x['odds'][ $j ] . '%"></i></span><b class="lamtdp-sbt__pct">' . (int) $x['odds'][ $j ] . '%</b>' . ( $i >= 5 ? '<em class="lamtdp-sbt__tag">' . esc_html__( 'Wildcard', 'laminate-tour-dates-pro' ) . '</em>' : '' ) . '</li>';
		}
		$o .= '</ol>';
		if ( $page ) {
			$o .= '<a class="lamtd-btn lamtd-btn--line lamtdp-sbt__more" href="' . esc_url( $page ) . '">' . esc_html__( 'Open the Songbook', 'laminate-tour-dates-pro' ) . '</a>';
		}
		return $o . '</section>';
	}

	/**
	 * How set list links can look: key => label.
	 *
	 * @return array
	 */
	public static function link_looks() {
		return array(
			'line'  => __( 'Underlined', 'laminate-tour-dates-pro' ),
			'hover' => __( 'Underlined on hover', 'laminate-tour-dates-pro' ),
			'plain' => __( 'No underline', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * The colours of set list links: key => label. Empty means "use my design colours".
	 *
	 * @return array
	 */
	public static function link_colours() {
		return array(
			'link_text'  => __( 'Song', 'laminate-tour-dates-pro' ),
			'link_line'  => __( 'Underline', 'laminate-tour-dates-pro' ),
			'link_hover' => __( 'Song on hover', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * Link each song in a show page's set list to its place in the Songbook. Songs that
	 * aren't in the Songbook (hidden ones, for example) stay plain text.
	 *
	 * @param array $parts Show page sections: id => HTML.
	 * @param array $s     Show.
	 * @return array
	 */
	public static function link_setlist( $parts, $s ) {
		$set = self::settings();
		if ( empty( $parts['setlist'] ) || ! $set['on'] || ! $set['links'] || ( class_exists( 'LAMTD_Elements' ) && ! LAMTD_Elements::on( 'page_songbook' ) ) ) {
			return $parts;
		}
		$page = self::page_url();
		if ( ! $page ) {
			return $parts;
		}
		$known = array_flip( wp_list_pluck( self::data()['songs'], 'key' ) );
		$list  = LAMTD_Show::setlist( $s['setlist'] );
		$names = array_merge( $list['main'], $list['encore'] );
		$i     = 0;
		$n     = 0;
		$html  = preg_replace_callback(
			'#(<span class="lamtd-sl__t">)(.*?)(</span>)#s',
			function ( $m ) use ( $names, $known, $page, &$i, &$n ) {
				$name = isset( $names[ $i ] ) ? $names[ $i ] : '';
				++$i;
				$key = self::key( $name );
				if ( '' === $name || ! isset( $known[ $key ] ) ) {
					return $m[0];
				}
				++$n;
				return $m[1] . '<a class="lamtdp-songlink" href="' . esc_url( $page . '#song-' . $key ) . '">' . $m[2] . '</a>' . $m[3];
			},
			$parts['setlist']
		);
		if ( ! $n || null === $html ) {
			return $parts;
		}
		$look = isset( self::link_looks()[ $set['link_look'] ] ) ? $set['link_look'] : 'line';
		$vars = '';
		foreach ( array_keys( self::link_colours() ) as $k ) {
			$c     = LAMTDP_Map::clean_colour( $set[ $k ] );
			$vars .= $c ? '--' . str_replace( '_', '-', $k ) . ':' . $c . ';' : '';
		}
		wp_enqueue_style( 'lamtdp-songbook' );
		$parts['setlist'] = '<div class="lamtdp-songlinks lamtdp-songlinks--' . esc_attr( $look ) . '"' . ( $vars ? ' style="' . esc_attr( $vars ) . '"' : '' ) . '>' . $html . '</div>';
		return $parts;
	}

	/**
	 * The page holding [laminate_songbook], for artists who added it to a page themselves.
	 *
	 * @return int Page ID or 0.
	 */
	private static function find_page() {
		$id = get_transient( 'lamtdp_songbook_page' );
		if ( false !== $id ) {
			return (int) $id;
		}
		$id    = 0;
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				's'              => 'laminate_songbook',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		foreach ( $pages as $p ) {
			// Skip pages that only write about the shortcode, such as "[[laminate_songbook]]".
			if ( has_shortcode( $p->post_content, 'laminate_songbook' ) && false === strpos( $p->post_content, '[[laminate_songbook' ) && '' === $p->post_password ) {
				$id = (int) $p->ID;
				break;
			}
		}
		set_transient( 'lamtdp_songbook_page', $id, DAY_IN_SECONDS );
		return $id;
	}

	/**
	 * The Songbook page's address: the page the artist picked, or the one holding the shortcode.
	 *
	 * @return string
	 */
	public static function page_url() {
		$id = (int) self::settings()['page'];
		$id = $id && 'publish' === get_post_status( $id ) ? $id : self::find_page();
		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * [laminate_songbook style=""].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'style' => '',
				'title' => __( 'Songbook', 'laminate-tour-dates-pro' ),
			),
			$atts,
			'laminate_songbook'
		);
		if ( ! self::settings()['on'] ) {
			return '';
		}
		return LAMTD_Styles::wrap(
			$atts['style'],
			function () use ( $atts ) {
				return self::render( sanitize_text_field( $atts['title'] ) );
			}
		);
	}

	/**
	 * Format a date for fans.
	 *
	 * @param string $d Y-m-d.
	 * @return string
	 */
	private static function when( $d ) {
		return $d ? lamtdp_date( $d, 'j M' ) : '';
	}

	/**
	 * The page.
	 *
	 * @param string $title Heading.
	 * @return string
	 */
	public static function render( $title ) {
		LAMTD_Render::enqueue();
		wp_enqueue_style( 'lamtdp-songbook' );
		wp_enqueue_script( 'lamtdp-songbook' );
		$d     = self::data();
		$n     = count( $d['shows'] );
		$tags  = self::tags();
		$songs = $d['songs'];
		usort(
			$songs,
			function ( $a, $b ) {
				$n = count( $b['plays'] ) - count( $a['plays'] );
				return $n ? $n : strcasecmp( $a['name'], $b['name'] );
			}
		);
		$played = array_filter(
			$songs,
			function ( $x ) {
				return (bool) $x['plays'];
			}
		);
		$top    = $played ? reset( $played ) : null;
		$rare   = $played ? end( $played ) : null;
		$set    = self::settings();
		$o      = '<div class="lamtd lamtdp-sb lamtdp-sb--thumb-' . esc_attr( $set['thumb'] ) . ' lamtdp-sb--shape-' . esc_attr( $set['shape'] ) . ' ' . esc_attr( LAMTD_Settings::style_classes() ) . '" data-lamtdp-songbook>';
		$o     .= '<header class="lamtdp-sb__head"><h2 class="lamtdp-sb__title">' . esc_html( $title ) . '</h2>';
		$o     .= '<p class="lamtdp-sb__lede">' . esc_html__( 'Every song from the tour: how often it gets played, when it last came out, and your chances of hearing it next.', 'laminate-tour-dates-pro' ) . '</p>';
		$o     .= '<dl class="lamtdp-sb__stats">';
		$o     .= '<div><dt>' . esc_html__( 'Songs played', 'laminate-tour-dates-pro' ) . '</dt><dd data-count="' . count( $played ) . '">' . count( $played ) . '</dd></div>';
		$o     .= '<div><dt>' . esc_html__( 'Shows', 'laminate-tour-dates-pro' ) . '</dt><dd data-count="' . $n . '">' . $n . '</dd></div>';
		if ( $top ) {
			$o .= '<div><dt>' . esc_html__( 'Most played', 'laminate-tour-dates-pro' ) . '</dt><dd class="is-text">' . esc_html( $top['name'] ) . '</dd></div>';
		}
		if ( $rare && $rare !== $top ) {
			$o .= '<div><dt>' . esc_html__( 'Rarest', 'laminate-tour-dates-pro' ) . '</dt><dd class="is-text">' . esc_html( $rare['name'] ) . '</dd></div>';
		}
		$o .= '</dl></header>';
		if ( ! $n && ! $songs ) {
			return $o . '<p class="lamtd-empty">' . esc_html__( 'The Songbook fills up once set lists are added to past shows.', 'laminate-tour-dates-pro' ) . '</p></div>';
		}
		$o .= '<div class="lamtdp-sb__bar">';
		$o .= '<div class="lamtdp-sb__chips" role="group" aria-label="' . esc_attr__( 'Show', 'laminate-tour-dates-pro' ) . '">';
		foreach ( array(
			''         => __( 'All songs', 'laminate-tour-dates-pro' ),
			'staple'   => __( 'Every night', 'laminate-tour-dates-pro' ),
			'rare'     => __( 'Rarities', 'laminate-tour-dates-pro' ),
			'unplayed' => __( 'Not played yet', 'laminate-tour-dates-pro' ),
		) as $k => $label ) {
			$o .= '<button type="button" class="lamtd-chip' . ( '' === $k ? ' is-on' : '' ) . '" data-sb-filter="' . esc_attr( $k ) . '" aria-pressed="' . ( '' === $k ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
		}
		$o .= '</div><label class="lamtdp-sb__search"><span class="screen-reader-text">' . esc_html__( 'Find a song', 'laminate-tour-dates-pro' ) . '</span><svg viewBox="0 0 16 16" width="15" height="15" aria-hidden="true"><circle cx="7" cy="7" r="4.8" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="m10.6 10.6 3.4 3.4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg><input type="search" placeholder="' . esc_attr__( 'Find a song', 'laminate-tour-dates-pro' ) . '" data-sb-search></label>';
		$o .= '<label class="lamtdp-sb__sort"><span class="screen-reader-text">' . esc_html__( 'Sort', 'laminate-tour-dates-pro' ) . '</span><select data-sb-sort><option value="plays">' . esc_html__( 'Most played', 'laminate-tour-dates-pro' ) . '</option><option value="rare">' . esc_html__( 'Rarest first', 'laminate-tour-dates-pro' ) . '</option><option value="recent">' . esc_html__( 'Recently played', 'laminate-tour-dates-pro' ) . '</option><option value="az">' . esc_html__( 'A to Z', 'laminate-tour-dates-pro' ) . '</option></select></label>';
		$o .= '</div><ol class="lamtdp-sb__list">';
		foreach ( $songs as $rank => $x ) {
			$c    = count( $x['plays'] );
			$last = $c ? $d['shows'][ end( $x['plays'] )[0] ] : null;
			$hit  = array();
			foreach ( $x['plays'] as $p ) {
				$hit[ $p[0] ] = $p;
			}
			$o   .= '<li class="lamtdp-sb__song" data-key="' . esc_attr( $x['key'] ) . '" data-tag="' . esc_attr( $x['tag'] ) . '" data-plays="' . (int) $c . '" data-last="' . ( $c ? (int) end( $x['plays'] )[0] : -1 ) . '" data-name="' . esc_attr( strtolower( $x['name'] ) ) . '">';
			$o   .= '<button type="button" class="lamtdp-sb__row" aria-expanded="false">';
			$o   .= '<span class="lamtdp-sb__rank">' . ( $c ? (int) ( $rank + 1 ) : '·' ) . '</span>';
			$o   .= $x['cover'] && 'art' === $set['thumb'] ? '<img class="lamtdp-sb__cover" src="' . esc_url( $x['cover'] ) . '" alt="" loading="lazy">' : '<span class="lamtdp-sb__cover is-blank" aria-hidden="true">' . esc_html( function_exists( 'mb_substr' ) ? mb_substr( $x['name'], 0, 1 ) : substr( $x['name'], 0, 1 ) ) . '</span>';
			$o   .= '<span class="lamtdp-sb__name"><b>' . esc_html( $x['name'] ) . '</b>';
			$from = self::from( $x );
			if ( $from ) {
				$o .= '<span class="lamtdp-sb__from">' . esc_html( $from ) . '</span>';
			}
			if ( $last ) {
				/* translators: 1: city, 2: date */
				$o .= '<small>' . esc_html( sprintf( __( 'Last played %1$s, %2$s', 'laminate-tour-dates-pro' ), $last['city'], self::when( $last['date'] ) ) ) . '</small>';
			}
			$o .= '</span>';
			$o .= '<span class="lamtdp-sb__strip" aria-hidden="true">';
			for ( $i = max( 0, $n - 16 ); $i < $n; $i++ ) {
				$o .= '<i class="' . ( isset( $hit[ $i ] ) ? ( $hit[ $i ][2] ? 'is-on is-enc' : 'is-on' ) : '' ) . '"></i>';
			}
			$o .= '</span>';
			/* translators: 1: times played, 2: shows */
			$o .= '<span class="lamtdp-sb__pct" aria-label="' . esc_attr( sprintf( __( 'Played at %1$d of %2$d shows', 'laminate-tour-dates-pro' ), $c, $n ) ) . '"><b>' . (int) $x['pct'] . '<small>%</small></b><span class="lamtdp-sb__meter"><i style="--p:' . (int) $x['pct'] . '%"></i></span></span>';
			$o .= $x['tag'] ? '<em class="lamtdp-sb__tag is-' . esc_attr( $x['tag'] ) . '">' . esc_html( $tags[ $x['tag'] ] ) . '</em>' : '<em class="lamtdp-sb__tag is-none"></em>';
			$o .= '<svg class="lamtdp-sb__chev" viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="m4 6 4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			$o .= '</button>';
			$o .= '<div class="lamtdp-sb__more"><div class="lamtdp-sb__in">';
			$o .= self::detail( $x, $d, $hit );
			$o .= '</div></div></li>';
		}
		$o .= '</ol></div>';
		return $o;
	}

	/**
	 * The panel that opens under a song.
	 *
	 * @param array $x   Song.
	 * @param array $d   Data.
	 * @param array $hit Plays by show index.
	 * @return string
	 */
	private static function detail( $x, $d, $hit ) {
		$n = count( $d['shows'] );
		$c = count( $x['plays'] );
		$o = '<div class="lamtdp-sb__detail">';
		if ( self::settings()['stream'] ) {
			$o .= LAMTDP_Streaming::buttons( $x['links'], $x['name'] );
		}
		$o .= '<div class="lamtdp-sb__about">';
		if ( $x['album'] ) {
			$types = self::release_types();
			$o    .= '<div class="lamtdp-sb__rel">';
			if ( $x['cover'] ) {
				$o .= '<img src="' . esc_url( $x['cover'] ) . '" alt="" loading="lazy">';
			}
			$o .= '<span><small>' . esc_html( $x['type'] && isset( $types[ $x['type'] ] ) ? $types[ $x['type'] ] : __( 'From', 'laminate-tour-dates-pro' ) ) . '</small><b>' . esc_html( $x['album'] ) . '</b>' . ( $x['year'] ? '<em>' . esc_html( $x['year'] ) . '</em>' : '' ) . '</span></div>';
		}
		if ( $x['story'] ) {
			$o .= '<p class="lamtdp-sb__story">' . esc_html( $x['story'] ) . '</p>';
		}
		$o .= '<dl class="lamtdp-sb__facts">';
		/* translators: 1: plays, 2: shows */
		$o .= '<div><dt>' . esc_html__( 'Played', 'laminate-tour-dates-pro' ) . '</dt><dd>' . esc_html( sprintf( __( '%1$d of %2$d shows', 'laminate-tour-dates-pro' ), $c, $n ) ) . '</dd></div>';
		if ( $x['opener'] ) {
			/* translators: %d: times */
			$o .= '<div><dt>' . esc_html__( 'Opened the show', 'laminate-tour-dates-pro' ) . '</dt><dd>' . esc_html( sprintf( _n( '%d time', '%d times', $x['opener'], 'laminate-tour-dates-pro' ), $x['opener'] ) ) . '</dd></div>';
		}
		if ( $x['encore'] ) {
			/* translators: %d: times */
			$o .= '<div><dt>' . esc_html__( 'In the encore', 'laminate-tour-dates-pro' ) . '</dt><dd>' . esc_html( sprintf( _n( '%d time', '%d times', $x['encore'], 'laminate-tour-dates-pro' ), $x['encore'] ) ) . '</dd></div>';
		}
		if ( $c ) {
			$first = $d['shows'][ $x['plays'][0][0] ];
			$o    .= '<div><dt>' . esc_html__( 'First played', 'laminate-tour-dates-pro' ) . '</dt><dd>' . esc_html( $first['city'] . ', ' . self::when( $first['date'] ) ) . '</dd></div>';
			$avg   = array_sum( wp_list_pluck( $x['plays'], 1 ) ) / $c;
			/* translators: %d: position in the set */
			$o .= '<div><dt>' . esc_html__( 'Usually comes', 'laminate-tour-dates-pro' ) . '</dt><dd>' . esc_html( sprintf( __( 'Song %d of the night', 'laminate-tour-dates-pro' ), (int) round( $avg ) ) ) . '</dd></div>';
		}
		$o .= '</dl>';
		$o .= '</div>';
		if ( $n ) {
			$o .= '<div class="lamtdp-sb__shows"><h3>' . esc_html__( 'Show by show', 'laminate-tour-dates-pro' ) . '</h3><p class="lamtdp-sb__tlnote">' . esc_html__( 'Where it came in each night\'s set.', 'laminate-tour-dates-pro' ) . '</p><ol class="lamtdp-sb__tl">';
			foreach ( $d['shows'] as $i => $s ) {
				$p  = isset( $hit[ $i ] ) ? $hit[ $i ] : null;
				$o .= '<li class="' . ( $p ? 'is-on' . ( $p[2] ? ' is-enc' : '' ) : '' ) . '"><a href="' . esc_url( $s['url'] ) . '" title="' . esc_attr( $s['name'] . ', ' . $s['city'] . ', ' . self::when( $s['date'] ) ) . '"><i></i><span>' . esc_html( $s['city'] ) . '</span><small>' . esc_html( $p ? ( $p[2] ? __( 'Encore', 'laminate-tour-dates-pro' ) : sprintf( /* translators: 1: position in the set, 2: songs in the set */ __( 'Song %1$d of %2$d', 'laminate-tour-dates-pro' ), $p[1], isset( $s['n'] ) ? $s['n'] : $p[1] ) ) : __( 'Not played', 'laminate-tour-dates-pro' ) ) . '</small></a></li>';
			}
			$o .= '</ol></div>';
		}
		if ( $d['next'] ) {
			$o .= '<div class="lamtdp-sb__next"><h3>' . esc_html__( 'Your next chances', 'laminate-tour-dates-pro' ) . '</h3><ul>';
			foreach ( array_slice( $d['next'], 0, 4 ) as $j => $s ) {
				$pc = (int) $x['odds'][ $j ];
				$o .= '<li><a href="' . esc_url( $s['url'] ) . '"><span class="lamtdp-sb__ring" style="--p:' . $pc . '"><svg viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="17" pathLength="100"/><circle class="is-fill" cx="20" cy="20" r="17" pathLength="100"/></svg><b>' . $pc . '%</b></span><span class="lamtdp-sb__where"><b>' . esc_html( $s['city'] ) . '</b><small>' . esc_html( self::when( $s['date'] ) ) . '</small>';
				if ( $x['voted'][ $j ] ) {
					/* translators: %d: percent of votes */
					$o .= '<em>' . esc_html( sprintf( __( '%d%% of fans voted for it here', 'laminate-tour-dates-pro' ), $x['voted'][ $j ] ) ) . '</em>';
				}
				$o .= '</span></a>';
				$vk = class_exists( 'LAMTDP_Setlist' ) && method_exists( 'LAMTDP_Setlist', 'votable' ) ? LAMTDP_Setlist::votable( $s, $x['name'] ) : '';
				if ( $vk ) {
					$o .= '<button type="button" class="lamtdp-sb__vote" data-sb-vote data-show="' . esc_attr( (int) $s['id'] ) . '" data-song="' . esc_attr( $vk ) . '" aria-pressed="false"><i aria-hidden="true"><svg viewBox="0 0 16 16" width="13" height="13"><path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></i><span>' . esc_html__( 'Vote for it here', 'laminate-tour-dates-pro' ) . '</span></button>';
				}
				$o .= '</li>';
			}
			$o .= '</ul></div>';
		}
		return $o . '</div>';
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'Songbook', 'laminate-tour-dates-pro' ), __( 'Songbook', 'laminate-tour-dates-pro' ), 'edit_posts', 'lamtdp-songbook', array( __CLASS__, 'page' ) );
	}

	/**
	 * Admin files.
	 *
	 * @param string $hook Screen.
	 */
	public static function admin_assets( $hook ) {
		if ( false === strpos( $hook, 'lamtdp-songbook' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'lamtdp-songbook-admin', LAMTDP_URL . 'assets/css/songbook.css', array(), LAMTDP_VERSION );
		wp_enqueue_script( 'lamtdp-songbook-admin', LAMTDP_URL . 'assets/js/songbook-admin.js', array( 'lamtd-shell' ), LAMTDP_VERSION, true );
		wp_localize_script( 'lamtdp-songbook-admin', 'LAMTDP_SBA', LAMTDP_Streaming::admin_data() );
	}

	/**
	 * Names of every song and release, for matching pasted links. Hidden songs count too.
	 *
	 * @return array { song: key => name, rel: id => name }
	 */
	public static function names() {
		$songs = wp_list_pluck( self::data()['songs'], 'name', 'key' );
		foreach ( self::meta() as $k => $m ) {
			if ( ! isset( $songs[ $k ] ) && ! empty( $m['hide'] ) && ! empty( $m['name'] ) ) {
				$songs[ $k ] = $m['name'];
			}
		}
		return array(
			'song' => $songs,
			'rel'  => wp_list_pluck( self::releases(), 'name' ),
		);
	}

	/**
	 * A box for a song's or release's streaming links.
	 *
	 * @param string $field Field name.
	 * @param string $id    "song:key" or "rel:id".
	 * @param string $name  Song or release.
	 * @param array  $links Service => link.
	 */
	private static function links_box( $field, $id, $name, $links ) {
		/* translators: %s: song or release */
		$aria = $name ? sprintf( __( 'Streaming links for %s, one per line', 'laminate-tour-dates-pro' ), $name ) : __( 'Streaming links, one per line', 'laminate-tour-dates-pro' );
		?>
		<div class="lamtdp-sba__svcbox"><textarea name="<?php echo esc_attr( $field ); ?>[links]" rows="2" class="large-text code" data-links="<?php echo esc_attr( $id ); ?>" data-name="<?php echo esc_attr( $name ); ?>" aria-label="<?php echo esc_attr( $aria ); ?>" placeholder="<?php esc_attr_e( 'Spotify, Apple Music or any link, one per line', 'laminate-tour-dates-pro' ); ?>"><?php echo esc_textarea( implode( "\n", $links ) ); ?></textarea><p data-links-names></p></div>
		<?php
	}

	/**
	 * Small artwork in a list, or the first letter on a tile.
	 *
	 * @param int    $id   Picture.
	 * @param string $name Song or release.
	 */
	private static function thumb( $id, $name ) {
		$img = $id ? wp_get_attachment_image( (int) $id, array( 56, 56 ) ) : '';
		echo '<i class="lamtdp-song__art" aria-hidden="true">' . ( $img ? wp_kses_post( $img ) : esc_html( '' === $name ? '+' : mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) ) . '</i>';
	}

	/**
	 * Pick or take away a cover.
	 *
	 * @param string $field Field name.
	 * @param int    $id    Picture.
	 * @param string $label Label.
	 */
	private static function cover_box( $field, $id, $label ) {
		?>
		<div class="lamtdp-song__cover" data-pickbox><b><?php echo esc_html( $label ); ?></b>
			<span data-preview><?php echo $id ? wp_get_attachment_image( $id, array( 64, 64 ) ) : ''; ?></span>
			<input type="hidden" name="<?php echo esc_attr( $field ); ?>[cover]" value="<?php echo (int) $id; ?>" data-cover>
			<button type="button" class="button button-small" data-pick><?php esc_html_e( 'Choose a picture', 'laminate-tour-dates-pro' ); ?></button>
			<button type="button" class="button-link button-link-delete" data-unpick><?php esc_html_e( 'Take it away', 'laminate-tour-dates-pro' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Admin screen: song details, page, switches.
	 */
	public static function page() {
		$set  = self::settings();
		$d    = self::data();
		$meta = self::meta();
		$n    = count( $d['shows'] );
		// Hidden songs are left out of data(); list them too so they can come back.
		$rows = $d['songs'];
		foreach ( $meta as $k => $m ) {
			if ( ! empty( $m['hide'] ) && ! empty( $m['name'] ) ) {
				$rows[] = array(
					'key'   => $k,
					'name'  => $m['name'],
					'plays' => array(),
					'tag'   => '',
				);
			}
		}
		$tags = self::tags();
		?>
		<div class="wrap lamtdp-wrap lamtdp-sba">
			<h1><?php esc_html_e( 'Songbook', 'laminate-tour-dates-pro' ); ?></h1>
			<p class="lamtdp-lede"><?php esc_html_e( 'Built from the set lists on your past shows. Add an album, cover, story and streaming links to any song. Fans see how often each song is played and their chances of hearing it at the next shows.', 'laminate-tour-dates-pro' ); ?></p>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			if ( isset( $_GET['saved'] ) ) :
				?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Saved.', 'laminate-tour-dates-pro' ); ?></p></div>
			<?php endif; ?>
			<form method="post" class="lamtdp-fanset" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lamtdp_songbook">
				<?php wp_nonce_field( 'lamtdp_songbook' ); ?>
				<?php
				$rels  = self::releases();
				$types = self::release_types();
				$blank = array(
					'name'  => '',
					'type'  => 'album',
					'year'  => '',
					'cover' => 0,
					'links' => array(),
				);
				$list  = $rels;
				for ( $i = 1; $i <= 3; $i++ ) {
					$list[ 'new' . $i ] = $blank;
				}
				?>
				<div data-lamtd-key="songs" data-lamtd-tab="<?php esc_attr_e( 'Songs', 'laminate-tour-dates-pro' ); ?>">
					<div class="lamtdp-song__bar">
						<h2>
							<?php
							/* translators: %d: songs */
							$count = sprintf( _n( '%d song', '%d songs', count( $rows ), 'laminate-tour-dates-pro' ), count( $rows ) );
							/* translators: 1: "12 songs", 2: shows */
							echo esc_html( sprintf( _n( '%1$s from %2$d show', '%1$s from %2$d shows', $n, 'laminate-tour-dates-pro' ), $count, $n ) );
							?>
						</h2>
						<input type="search" data-song-find placeholder="<?php esc_attr_e( 'Find a song', 'laminate-tour-dates-pro' ); ?>" aria-label="<?php esc_attr_e( 'Find a song', 'laminate-tour-dates-pro' ); ?>">
					</div>
					<?php if ( ! $rows ) : ?>
						<div class="lamtdp-card"><p><?php esc_html_e( 'Songs arrive here by themselves. Add a set list to a past show, or type songs you haven’t played yet below.', 'laminate-tour-dates-pro' ); ?></p></div>
					<?php endif; ?>
					<?php
					foreach ( $rows as $x ) :
						$k    = $x['key'];
						$m    = isset( $meta[ $k ] ) ? $meta[ $k ] : array();
						$f    = 'song[' . $k . ']';
						$rel  = isset( $m['release'], $rels[ $m['release'] ] ) ? $rels[ $m['release'] ] : null;
						$cid  = isset( $m['cover'] ) ? (int) $m['cover'] : 0;
						$have = count( array_filter( LAMTDP_Streaming::saved( $m ) ) );
						/* translators: 1: shows where a song was played, 2: all shows */
						$about = array( $x['plays'] ? sprintf( __( 'Played at %1$d of %2$d', 'laminate-tour-dates-pro' ), count( $x['plays'] ), $n ) : __( 'Not played yet', 'laminate-tour-dates-pro' ) );
						if ( $rel || ! empty( $m['album'] ) ) {
							$about[] = $rel ? $rel['name'] : $m['album'];
						}
						if ( $have ) {
							/* translators: %d: streaming links */
							$about[] = sprintf( _n( '%d link', '%d links', $have, 'laminate-tour-dates-pro' ), $have );
						}
						?>
						<details class="lamtdp-song" data-song="<?php echo esc_attr( mb_strtolower( $x['name'] ) ); ?>">
							<summary>
								<?php self::thumb( $cid ? $cid : ( $rel ? $rel['cover'] : 0 ), $x['name'] ); ?>
								<b><?php echo esc_html( $x['name'] ); ?></b>
								<span><?php echo esc_html( implode( ' · ', $about ) ); ?></span>
								<?php if ( ! empty( $m['hide'] ) ) : ?>
									<em><?php esc_html_e( 'Hidden', 'laminate-tour-dates-pro' ); ?></em>
								<?php elseif ( $x['tag'] ) : ?>
									<em class="is-<?php echo esc_attr( $x['tag'] ); ?>"><?php echo esc_html( $tags[ $x['tag'] ] ); ?></em>
								<?php endif; ?>
							</summary>
							<div class="lamtdp-song__in">
								<input type="hidden" name="<?php echo esc_attr( $f ); ?>[name]" value="<?php echo esc_attr( $x['name'] ); ?>">
								<div class="lamtdp-song__row">
									<label><b><?php esc_html_e( 'Release', 'laminate-tour-dates-pro' ); ?></b><select name="<?php echo esc_attr( $f ); ?>[release]" data-release>
										<option value=""><?php esc_html_e( 'None, or type one', 'laminate-tour-dates-pro' ); ?></option>
										<?php foreach ( $rels as $rid => $r ) : ?>
											<option value="<?php echo esc_attr( $rid ); ?>" <?php selected( isset( $m['release'] ) ? $m['release'] : '', $rid ); ?>><?php echo esc_html( $r['name'] . ' · ' . $types[ $r['type'] ] . ( $r['year'] ? ' · ' . $r['year'] : '' ) ); ?></option>
										<?php endforeach; ?>
									</select></label>
									<label data-typed><b><?php esc_html_e( 'Album', 'laminate-tour-dates-pro' ); ?></b><input type="text" name="<?php echo esc_attr( $f ); ?>[album]" value="<?php echo esc_attr( isset( $m['album'] ) ? $m['album'] : '' ); ?>"></label>
									<label data-typed><b><?php esc_html_e( 'Year', 'laminate-tour-dates-pro' ); ?></b><input type="text" inputmode="numeric" name="<?php echo esc_attr( $f ); ?>[year]" value="<?php echo esc_attr( isset( $m['year'] ) ? $m['year'] : '' ); ?>"></label>
								</div>
								<?php self::cover_box( $f, $cid, __( 'Its own cover', 'laminate-tour-dates-pro' ) ); ?>
								<div><b><?php esc_html_e( 'Streaming links', 'laminate-tour-dates-pro' ); ?></b><?php self::links_box( $f, 'song:' . $k, $x['name'], LAMTDP_Streaming::saved( $m ) ); ?></div>
								<label><b><?php esc_html_e( 'The story behind it (optional)', 'laminate-tour-dates-pro' ); ?></b><textarea name="<?php echo esc_attr( $f ); ?>[story]" rows="3"><?php echo esc_textarea( isset( $m['story'] ) ? $m['story'] : '' ); ?></textarea></label>
								<label><input type="checkbox" name="<?php echo esc_attr( $f ); ?>[hide]" value="1" <?php checked( ! empty( $m['hide'] ) ); ?>> <?php esc_html_e( 'Hide from the Songbook', 'laminate-tour-dates-pro' ); ?></label>
							</div>
						</details>
					<?php endforeach; ?>
					<div class="lamtdp-card">
						<label for="lamtdp-sb-extra"><b><?php esc_html_e( 'Songs not played yet', 'laminate-tour-dates-pro' ); ?></b></label>
						<textarea id="lamtdp-sb-extra" name="extra" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'One per line. They show as "Not played yet", so fans can hope.', 'laminate-tour-dates-pro' ); ?>"><?php echo esc_textarea( $set['extra'] ); ?></textarea>
					</div>
				</div>
				<div data-lamtd-key="albums" data-lamtd-tab="<?php esc_attr_e( 'Albums', 'laminate-tour-dates-pro' ); ?>">
					<p class="lamtdp-lede"><?php esc_html_e( 'Add a release once with its artwork, then pick it for each of its songs. A cover chosen on a song wins over its release.', 'laminate-tour-dates-pro' ); ?></p>
					<?php foreach ( $list as $rid => $r ) : ?>
						<?php
						$rf  = 'rel[' . $rid . ']';
						$new = 0 === strpos( (string) $rid, 'new' );
						?>
						<details class="lamtdp-song"<?php echo $new ? ' data-new' : ''; ?>>
							<summary>
								<?php self::thumb( $r['cover'], $r['name'] ); ?>
								<b><?php echo esc_html( $new ? __( 'Add a release', 'laminate-tour-dates-pro' ) : $r['name'] ); ?></b>
								<span><?php echo esc_html( $new ? __( 'Album, EP or single', 'laminate-tour-dates-pro' ) : $types[ $r['type'] ] . ( $r['year'] ? ' · ' . $r['year'] : '' ) ); ?></span>
							</summary>
							<div class="lamtdp-song__in">
								<div class="lamtdp-song__row">
									<label><b><?php esc_html_e( 'Title', 'laminate-tour-dates-pro' ); ?></b><input type="text" name="<?php echo esc_attr( $rf ); ?>[name]" value="<?php echo esc_attr( $r['name'] ); ?>"></label>
									<label><b><?php esc_html_e( 'Type', 'laminate-tour-dates-pro' ); ?></b><select name="<?php echo esc_attr( $rf ); ?>[type]">
										<?php foreach ( $types as $tv => $tl ) : ?>
											<option value="<?php echo esc_attr( $tv ); ?>" <?php selected( $r['type'], $tv ); ?>><?php echo esc_html( $tl ); ?></option>
										<?php endforeach; ?>
									</select></label>
									<label><b><?php esc_html_e( 'Year', 'laminate-tour-dates-pro' ); ?></b><input type="text" inputmode="numeric" name="<?php echo esc_attr( $rf ); ?>[year]" value="<?php echo esc_attr( $r['year'] ); ?>"></label>
								</div>
								<?php self::cover_box( $rf, (int) $r['cover'], __( 'Artwork', 'laminate-tour-dates-pro' ) ); ?>
								<div><b><?php esc_html_e( 'Streaming links', 'laminate-tour-dates-pro' ); ?></b><?php self::links_box( $rf, 'rel:' . $rid, $r['name'], LAMTDP_Streaming::saved( $r ) ); ?></div>
								<?php if ( ! $new ) : ?>
									<p class="description"><?php esc_html_e( 'To remove a release, clear its title and save.', 'laminate-tour-dates-pro' ); ?></p>
								<?php endif; ?>
							</div>
						</details>
					<?php endforeach; ?>
				</div>
				<?php LAMTDP_Streaming::paste_card(); ?>
				<div class="lamtdp-card" data-lamtd-key="page" data-lamtd-tab="<?php esc_attr_e( 'The page', 'laminate-tour-dates-pro' ); ?>">
					<h2><?php esc_html_e( 'The page', 'laminate-tour-dates-pro' ); ?></h2>
					<p><label><input type="checkbox" name="on" value="1" <?php checked( $set['on'] ); ?>> <?php esc_html_e( 'Show the Songbook', 'laminate-tour-dates-pro' ); ?></label>
					<label><input type="checkbox" name="teaser" value="1" <?php checked( $set['teaser'] ); ?>> <?php esc_html_e( 'Add "Songs you might hear" to upcoming show pages', 'laminate-tour-dates-pro' ); ?></label>
					<label><input type="checkbox" name="links" value="1" <?php checked( $set['links'] ); ?>> <?php esc_html_e( 'Link the songs in set lists to the Songbook', 'laminate-tour-dates-pro' ); ?></label></p>
					<?php $url = self::page_url(); ?>
					<p>
						<?php if ( $url ) : ?>
							<?php esc_html_e( 'Your Songbook page:', 'laminate-tour-dates-pro' ); ?> <a href="<?php echo esc_url( $url ); ?>" target="_blank"><?php echo esc_html( $url ); ?></a>
						<?php else : ?>
							<button type="submit" name="do" value="page" class="button"><?php esc_html_e( 'Create the Songbook page', 'laminate-tour-dates-pro' ); ?></button>
							<span class="description"><?php esc_html_e( 'Or put [laminate_songbook] on any page.', 'laminate-tour-dates-pro' ); ?></span>
						<?php endif; ?>
					</p>
					<p>
						<label><b><?php esc_html_e( 'Songbook page', 'laminate-tour-dates-pro' ); ?></b>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'page',
								'id'                => 'lamtdp-sb-page',
								'selected'          => (int) $set['page'],
								'show_option_none'  => esc_html__( 'Find it for me', 'laminate-tour-dates-pro' ),
								'option_none_value' => '0',
							)
						);
						?>
						</label>
					</p>
					<div>
						<label><b><?php esc_html_e( 'Set list links', 'laminate-tour-dates-pro' ); ?></b>
						<select name="link_look">
							<?php foreach ( self::link_looks() as $v => $l ) : ?>
								<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $set['link_look'], $v ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select></label>
						<?php foreach ( self::link_colours() as $k => $l ) : ?>
							<div class="lamtdp-sba__colour"><label for="lamtdp-sb-<?php echo esc_attr( $k ); ?>"><b><?php echo esc_html( $l ); ?></b></label> <input type="text" id="lamtdp-sb-<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $set[ $k ] ); ?>" data-colour></div>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Leave a colour empty to follow your design. Songs you hide from the Songbook are not linked.', 'laminate-tour-dates-pro' ); ?></p>
					</div>
					<p>
						<label><b><?php esc_html_e( 'Song thumbnails', 'laminate-tour-dates-pro' ); ?></b>
						<select name="thumb">
							<?php
							foreach ( array(
								'art'  => __( 'Artwork (letter tile when a song has none)', 'laminate-tour-dates-pro' ),
								'tile' => __( 'Letter tiles in my colours', 'laminate-tour-dates-pro' ),
								'none' => __( 'No thumbnails', 'laminate-tour-dates-pro' ),
							) as $v => $l ) :
								?>
								<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $set['thumb'], $v ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select></label></p><p>
						<label><b><?php esc_html_e( 'Shape', 'laminate-tour-dates-pro' ); ?></b>
						<select name="shape">
							<?php
							foreach ( array(
								'square' => __( 'Square, like a sleeve', 'laminate-tour-dates-pro' ),
								'round'  => __( 'Round, like a record', 'laminate-tour-dates-pro' ),
							) as $v => $l ) :
								?>
								<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $set['shape'], $v ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select></label>
					</p>
				</div>
				<div class="lamtdp-card" data-lamtd-key="listen" data-lamtd-tab="<?php esc_attr_e( 'Listen links', 'laminate-tour-dates-pro' ); ?>">
					<h2><?php esc_html_e( 'Streaming links', 'laminate-tour-dates-pro' ); ?></h2>
					<?php LAMTDP_Streaming::settings_fields( $set ); ?>
				</div>
				<div class="lamtdp-savebar"><?php submit_button( __( 'Save the Songbook', 'laminate-tour-dates-pro' ), 'primary', 'submit', false ); ?></div>
			</form>
		</div>
		<script>
		document.addEventListener( 'click', function ( e ) {
			var un = e.target.closest( '[data-unpick]' );
			if ( un ) {
				un.parentNode.querySelector( '[data-cover]' ).value = 0;
				un.parentNode.querySelector( '[data-preview]' ).replaceChildren();
				un.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				return;
			}
			var b = e.target.closest( '[data-pick]' );
			if ( ! b || ! window.wp || ! wp.media ) {
				return;
			}
			var td = b.closest( 'td, [data-pickbox]' ), f = wp.media( { library: { type: 'image' }, multiple: false } );
			f.on( 'select', function () {
				var a = f.state().get( 'selection' ).first().toJSON();
				td.querySelector( '[data-cover]' ).value = a.id;
				var im = document.createElement( 'img' );
				im.src = a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url;
				im.width = im.height = 64;
				im.alt = '';
				td.querySelector( '[data-preview]' ).replaceChildren( im );
				b.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
			f.open();
		} );
		</script>
		<?php
	}

	/**
	 * Save.
	 */
	public static function handle() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_songbook' );
		$set              = self::settings();
		$set['on']        = empty( $_POST['on'] ) ? 0 : 1;
		$set['teaser']    = empty( $_POST['teaser'] ) ? 0 : 1;
		$set['links']     = empty( $_POST['links'] ) ? 0 : 1;
		$look             = isset( $_POST['link_look'] ) ? sanitize_key( $_POST['link_look'] ) : '';
		$set['link_look'] = isset( self::link_looks()[ $look ] ) ? $look : 'line';
		foreach ( array_keys( self::link_colours() ) as $k ) {
			$set[ $k ] = isset( $_POST[ $k ] ) ? LAMTDP_Map::clean_colour( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : '';
		}
		$set['page']      = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : (int) $set['page'];
		$set['extra']     = isset( $_POST['extra'] ) ? sanitize_textarea_field( wp_unslash( $_POST['extra'] ) ) : '';
		$set['thumb']     = isset( $_POST['thumb'] ) && in_array( $_POST['thumb'], array( 'art', 'tile', 'none' ), true ) ? sanitize_key( $_POST['thumb'] ) : 'art';
		$set['shape']     = isset( $_POST['shape'] ) && 'round' === $_POST['shape'] ? 'round' : 'square';
		$svc              = isset( $_POST['svc'] ) && is_array( $_POST['svc'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['svc'] ) ) : array();
		$first            = isset( $_POST['svc_first'] ) ? sanitize_key( $_POST['svc_first'] ) : '';
		$set['stream']    = empty( $_POST['stream'] ) ? 0 : 1;
		$set['svc_off']   = array_values( array_diff( array_keys( LAMTDP_Streaming::services() ), $svc ) );
		$set['svc_first'] = isset( LAMTDP_Streaming::services()[ $first ] ) ? $first : 'spotify';
		$look             = isset( $_POST['svc_look'] ) ? sanitize_key( $_POST['svc_look'] ) : '';
		$set['svc_look']  = isset( LAMTDP_Streaming::looks()[ $look ] ) ? $look : 'chips';
		$shape            = isset( $_POST['svc_shape'] ) ? sanitize_key( $_POST['svc_shape'] ) : '';
		$set['svc_shape'] = isset( LAMTDP_Streaming::shapes()[ $shape ] ) ? $shape : 'soft';
		$show             = isset( $_POST['svc_show'] ) ? sanitize_key( $_POST['svc_show'] ) : '';
		$set['svc_show']  = isset( LAMTDP_Streaming::shows()[ $show ] ) ? $show : 'both';
		$tone             = isset( $_POST['svc_tone'] ) ? sanitize_key( $_POST['svc_tone'] ) : '';
		$set['svc_tone']  = isset( LAMTDP_Streaming::tones()[ $tone ] ) ? $tone : 'auto';
		$img              = isset( $_POST['svc_img'] ) && is_array( $_POST['svc_img'] ) ? array_map( 'absint', wp_unslash( $_POST['svc_img'] ) ) : array();
		$set['svc_img']   = array_filter( array_intersect_key( $img, LAMTDP_Streaming::services() ) );
		foreach ( array_keys( LAMTDP_Streaming::colours() ) as $k ) {
			$set[ $k ] = isset( $_POST[ $k ] ) ? LAMTDP_Map::clean_colour( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : '';
		}
		$rels = array();
		$rin  = isset( $_POST['rel'] ) && is_array( $_POST['rel'] ) ? wp_unslash( $_POST['rel'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized below.
		foreach ( $rin as $rid => $r ) {
			$name = is_array( $r ) ? sanitize_text_field( isset( $r['name'] ) ? $r['name'] : '' ) : '';
			if ( '' === $name ) {
				continue;
			}
			$rid          = 0 === strpos( (string) $rid, 'new' ) ? 'r' . substr( md5( $name . wp_rand() ), 0, 8 ) : sanitize_key( $rid );
			$type         = isset( $r['type'] ) ? sanitize_key( $r['type'] ) : 'album';
			$rels[ $rid ] = array(
				'name'  => $name,
				'type'  => isset( self::release_types()[ $type ] ) ? $type : 'album',
				'year'  => substr( preg_replace( '/[^0-9]/', '', isset( $r['year'] ) ? (string) $r['year'] : '' ), 0, 4 ),
				'cover' => absint( isset( $r['cover'] ) ? $r['cover'] : 0 ),
				'links' => LAMTDP_Streaming::parse( isset( $r['links'] ) ? sanitize_textarea_field( $r['links'] ) : '' ),
			);
		}
		$set['releases'] = $rels;
		// The screen sends only the songs that changed, so a long Songbook never runs into the server's field limit.
		$songs           = self::meta();
		$in              = isset( $_POST['song'] ) && is_array( $_POST['song'] ) ? wp_unslash( $_POST['song'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized below.
		foreach ( $in as $k => $m ) {
			$k = sanitize_key( $k );
			if ( ! is_array( $m ) || ! $k ) {
				continue;
			}
			$row = array(
				'name'  => sanitize_text_field( isset( $m['name'] ) ? $m['name'] : '' ),
				'album' => sanitize_text_field( isset( $m['album'] ) ? $m['album'] : '' ),
				'year'  => substr( preg_replace( '/[^0-9]/', '', isset( $m['year'] ) ? (string) $m['year'] : '' ), 0, 4 ),
				'cover' => absint( isset( $m['cover'] ) ? $m['cover'] : 0 ),
				'links' => LAMTDP_Streaming::parse( isset( $m['links'] ) ? sanitize_textarea_field( $m['links'] ) : '' ),
				'story' => sanitize_textarea_field( isset( $m['story'] ) ? $m['story'] : '' ),
				'hide'  => empty( $m['hide'] ) ? 0 : 1,
			);
			$rel = isset( $m['release'] ) ? sanitize_key( $m['release'] ) : '';
			if ( $rel && isset( $rels[ $rel ] ) ) {
				$row['release'] = $rel;
			}
			if ( ! empty( $row['release'] ) || $row['album'] || $row['year'] || $row['cover'] || $row['links'] || $row['story'] || $row['hide'] ) {
				$songs[ $k ] = $row;
			} else {
				unset( $songs[ $k ] );
			}
		}
		$set['songs'] = $songs;
		if ( isset( $_POST['do'] ) && 'page' === $_POST['do'] && ! self::page_url() ) {
			$id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => __( 'Songbook', 'laminate-tour-dates-pro' ),
					'post_content' => '<!-- wp:shortcode -->[laminate_songbook]<!-- /wp:shortcode -->',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				$set['page'] = (int) $id;
			}
		}
		update_option( self::OPTION, $set );
		self::flush();
		self::flush_page();
		wp_safe_redirect( add_query_arg( 'saved', 1, admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=lamtdp-songbook' ) ) );
		exit;
	}
}
