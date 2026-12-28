<?php
/**
 * Streaming links for the Songbook: which service a link belongs to, the buttons fans
 * see, and "Paste links", which matches a pile of links to the artist's songs.
 *
 * Only links: nothing is played or loaded from a streaming service on the artist's site.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Streaming links.
 */
class LAMTDP_Streaming {

	/** Most links looked up in one request. The screen sends longer lists in parts. */
	const BATCH = 10;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_lamtdp_stream_find', array( __CLASS__, 'ajax_find' ) );
	}

	/**
	 * Services, in the order fans see them: key => { name, hosts }.
	 *
	 * @return array
	 */
	public static function services() {
		return array(
			'spotify'    => array(
				'name'  => 'Spotify',
				'hosts' => array( 'spotify.com', 'spotify.link' ),
			),
			'apple'      => array(
				'name'  => 'Apple Music',
				'hosts' => array( 'music.apple.com', 'itunes.apple.com' ),
			),
			'ytmusic'    => array(
				'name'  => 'YouTube Music',
				'hosts' => array( 'music.youtube.com' ),
			),
			'youtube'    => array(
				'name'  => 'YouTube',
				'hosts' => array( 'youtube.com', 'youtu.be' ),
			),
			'amazon'     => array(
				'name'  => 'Amazon Music',
				'hosts' => array( 'music.amazon.com', 'music.amazon.ca', 'music.amazon.co.uk', 'music.amazon.de', 'music.amazon.fr', 'music.amazon.it', 'music.amazon.es', 'music.amazon.co.jp', 'music.amazon.in', 'music.amazon.com.au', 'music.amazon.com.br', 'music.amazon.com.mx' ),
			),
			'tidal'      => array(
				'name'  => 'TIDAL',
				'hosts' => array( 'tidal.com' ),
			),
			'deezer'     => array(
				'name'  => 'Deezer',
				'hosts' => array( 'deezer.com', 'deezer.page.link' ),
			),
			'soundcloud' => array(
				'name'  => 'SoundCloud',
				'hosts' => array( 'soundcloud.com' ),
			),
			'bandcamp'   => array(
				'name'  => 'Bandcamp',
				'hosts' => array( 'bandcamp.com' ),
			),
			'other'      => array(
				'name'  => __( 'Other link', 'laminate-tour-dates-pro' ),
				'hosts' => array(),
			),
		);
	}

	/**
	 * The service a link belongs to.
	 *
	 * @param string $url Link.
	 * @return string Service key, "other" for any other site, or '' when it isn't a web link.
	 */
	public static function service( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		foreach ( self::services() as $k => $s ) {
			foreach ( $s['hosts'] as $h ) {
				if ( $host === $h || substr( $host, -strlen( '.' . $h ) ) === '.' . $h ) {
					return $k;
				}
			}
		}
		return 'other';
	}

	/**
	 * Tidy a link: "spotify:track:ID" becomes a web link, and share trackers go.
	 *
	 * @param string $url Link.
	 * @return string
	 */
	public static function clean( $url ) {
		$url = trim( (string) $url );
		if ( preg_match( '/^spotify:(track|album|playlist|artist):([A-Za-z0-9]+)$/', $url, $m ) ) {
			$url = 'https://open.spotify.com/' . $m[1] . '/' . $m[2];
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		if ( false !== strpos( $url, '?' ) ) {
			$url = remove_query_arg( array( 'si', 'context', 'feature', 'utm_source', 'utm_medium', 'utm_campaign' ), $url );
		}
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Links from a text box, one per service. The last link for a service wins.
	 *
	 * @param string $text Links, one per line.
	 * @return array Service => link.
	 */
	public static function parse( $text ) {
		$out = array();
		foreach ( preg_split( '/\s+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $u ) {
			$u = self::clean( $u );
			$k = $u ? self::service( $u ) : '';
			if ( $k ) {
				$out[ $k ] = $u;
			}
		}
		return $out;
	}

	/**
	 * A song's or release's saved links. Versions before 0.1.17 kept one link in "link".
	 *
	 * @param array $m Saved song or release.
	 * @return array Service => link.
	 */
	public static function saved( $m ) {
		if ( isset( $m['links'] ) && is_array( $m['links'] ) ) {
			return array_intersect_key( array_map( 'strval', $m['links'] ), self::services() );
		}
		return self::parse( isset( $m['link'] ) ? $m['link'] : '' );
	}

	/**
	 * The links fans see, in order: switched-off services left out, the artist's pick first.
	 *
	 * @param array $links Service => link.
	 * @param array $set   Songbook settings.
	 * @return array Service => link.
	 */
	public static function shown( $links, $set ) {
		$out = array();
		$all = array_diff( array_keys( self::services() ), (array) $set['svc_off'] );
		if ( in_array( $set['svc_first'], $all, true ) ) {
			$all = array_merge( array( $set['svc_first'] ), array_diff( $all, array( $set['svc_first'] ) ) );
		}
		foreach ( $all as $k ) {
			if ( ! empty( $links[ $k ] ) ) {
				$out[ $k ] = $links[ $k ];
			}
		}
		return $out;
	}

	/**
	 * The buttons under a song.
	 *
	 * @param array  $links Service => link.
	 * @param string $name  Song.
	 * @return string
	 */
	public static function buttons( $links, $name ) {
		$set   = LAMTDP_Songbook::settings();
		$links = self::shown( $links, $set );
		if ( ! $links ) {
			return '';
		}
		$all   = self::services();
		$look  = isset( self::looks()[ $set['svc_look'] ] ) ? $set['svc_look'] : 'chips';
		$show  = isset( self::shows()[ $set['svc_show'] ] ) ? $set['svc_show'] : 'both';
		$shape = isset( self::shapes()[ $set['svc_shape'] ] ) ? $set['svc_shape'] : 'soft';
		$vars  = '';
		foreach ( array_keys( self::colours() ) as $k ) {
			$c     = LAMTDP_Map::clean_colour( $set[ $k ] );
			$vars .= $c ? '--' . str_replace( '_', '-', $k ) . ':' . $c . ';' : '';
		}
		$list = '<ul>';
		foreach ( $links as $k => $url ) {
			$label = 'other' === $k ? preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) : $all[ $k ]['name'];
			/* translators: 1: song, 2: streaming service */
			$aria  = sprintf( __( '%2$s: listen to %1$s (opens in a new tab)', 'laminate-tour-dates-pro' ), $name, $label );
			$class = 'lamtdp-sb__svc is-' . $k . ( 'pills' === $look ? ' lamtd-btn lamtd-btn--line' : '' );
			$logo  = 'text' === $show ? '' : self::logo( $k, $set );
			// A service without a logo keeps its name, and a logo that spells the name out isn't followed by it.
			$name_too = ! $logo || ( 'both' === $show && ( 'soundcloud' !== $k || ! empty( $set['svc_img'][ $k ] ) ) );
			$inner    = $logo . ( $name_too ? '<b>' . esc_html( $label ) . '</b>' : '' );
			$list    .= '<li><a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( $aria ) . '"><span>' . $inner . '</span></a></li>';
		}
		$list .= '</ul>';
		$open  = 'class="lamtdp-sb__listen is-' . esc_attr( $look . ' is-' . $shape . ( 'text' === $show ? '' : ' has-logos' ) ) . '"' . ( $vars ? ' style="' . esc_attr( $vars ) . '"' : '' );
		if ( 'menu' === $look ) {
			return '<details ' . $open . '><summary>' . esc_html__( 'Listen', 'laminate-tour-dates-pro' ) . '<svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true"><path d="m4 6 4 4 4-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></summary>' . $list . '</details>';
		}
		return '<div ' . $open . '><span class="lamtdp-sb__on">' . esc_html__( 'Listen on', 'laminate-tour-dates-pro' ) . '</span>' . $list . '</div>';
	}

	/**
	 * A service's logo. The files are the services' own artwork, only made smaller, so never
	 * recolour or redraw them. YouTube Music, Amazon Music and Deezer have none here because
	 * they publish no artwork that anyone may use.
	 *
	 * Each comes light or dark. When the artist hasn't picked one, both are printed and songbook.js picks the one that suits the
	 * page. Lazy loading means the hidden one is never downloaded.
	 *
	 * @param string $k   Service.
	 * @param array  $set Songbook settings.
	 * @return string
	 */
	public static function logo( $k, $set ) {
		$own = empty( $set['svc_img'][ $k ] ) ? '' : wp_get_attachment_image(
			(int) $set['svc_img'][ $k ],
			'medium',
			false,
			array(
				'class'   => 'is-own',
				'alt'     => '',
				'loading' => 'lazy',
			)
		);
		if ( $own ) {
			return '<i>' . $own . '</i>';
		}
		// Width and height on screen, and file type.
		$art = array(
			'spotify'    => array( 24, 23, 'svg' ),
			'apple'      => array( 22, 22, 'png' ),
			'youtube'    => array( 29, 20, 'svg' ),
			'tidal'      => array( 24, 16, 'png' ),
			'soundcloud' => array( 100, 12, 'png' ),
			'bandcamp'   => array( 44, 14, 'png' ),
		);
		if ( ! isset( $art[ $k ] ) ) {
			return '';
		}
		list( $w, $h, $ext ) = $art[ $k ];
		$files               = in_array( $set['svc_tone'], array( 'light', 'dark' ), true ) ? array( $set['svc_tone'] ) : array( 'dark', 'light' );
		$out                 = '';
		foreach ( $files as $f ) {
			$out .= '<img class="is-' . $f . '" src="' . esc_url( LAMTDP_URL . 'assets/logos/' . $k . '-' . $f . '.' . $ext ) . '" width="' . $w . '" height="' . $h . '" alt="" loading="lazy">';
		}
		return '<i>' . $out . '</i>';
	}

	/**
	 * What each link shows.
	 *
	 * @return array
	 */
	public static function shows() {
		return array(
			'both' => __( 'Logo and name', 'laminate-tour-dates-pro' ),
			'logo' => __( 'Logo only', 'laminate-tour-dates-pro' ),
			'text' => __( 'Name only', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * Corners of the chips and the Listen button.
	 *
	 * @return array
	 */
	public static function shapes() {
		return array(
			'soft'   => __( 'Soft', 'laminate-tour-dates-pro' ),
			'pill'   => __( 'Fully round', 'laminate-tour-dates-pro' ),
			'square' => __( 'Square', 'laminate-tour-dates-pro' ),
			'match'  => __( 'Same as my buttons', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * Light or dark logos.
	 *
	 * @return array
	 */
	public static function tones() {
		return array(
			'auto'  => __( 'Light or dark, whichever suits my design', 'laminate-tour-dates-pro' ),
			'light' => __( 'Light', 'laminate-tour-dates-pro' ),
			'dark'  => __( 'Dark', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * How the links look.
	 *
	 * @return array
	 */
	public static function looks() {
		return array(
			'chips' => __( 'Soft chips on one line', 'laminate-tour-dates-pro' ),
			'text'  => __( 'Text links on one line', 'laminate-tour-dates-pro' ),
			'menu'  => __( 'One Listen button that opens a list', 'laminate-tour-dates-pro' ),
			'pills' => __( 'Big buttons in my button style', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * The links' colours: key => label. Empty means "use my design colours".
	 *
	 * @return array
	 */
	public static function colours() {
		return array(
			'svc_text'  => __( 'Service names', 'laminate-tour-dates-pro' ),
			'svc_bg'    => __( 'Underline, chip or button', 'laminate-tour-dates-pro' ),
			'svc_hover' => __( 'Service names on hover', 'laminate-tour-dates-pro' ),
			'svc_label' => __( '"Listen on" label', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * A title boiled down for matching: no case, accents, punctuation, credits or
	 * "official video" and "remastered" notes. Live, acoustic and remix versions keep
	 * their note, so they are never taken for the studio song.
	 *
	 * @param string $t Title.
	 * @return string
	 */
	public static function norm( $t ) {
		$t = html_entity_decode( (string) $t, ENT_QUOTES, 'UTF-8' );
		$t = strtolower( remove_accents( $t ) );
		$t = preg_replace( '/[\(\[][^\)\]]*\b(official|video|audio|visuali[sz]er|lyrics?|remaster(ed)?|feat\.?|ft\.?|featuring|with|explicit|hd|4k|deluxe|expanded|edition|bonus tracks?)\b[^\)\]]*[\)\]]/', ' ', $t );
		$t = preg_replace( '/\s[-\x{2013}\x{2014}]\s(\d{4}\s)?(digital(ly)?\s)?remaster(ed)?(\s(version|\d{4}))*\s*$/u', ' ', $t );
		$t = preg_replace( '/\s(feat\.?|ft\.?|featuring)\s.*$/', ' ', $t );
		$t = str_replace( array( "'", "\xE2\x80\x99", "\xE2\x80\x98", '&' ), array( '', '', '', ' and ' ), $t );
		return trim( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $t ) );
	}

	/**
	 * Find a title in a list of names. Video titles such as "Band - Song (Official Video)"
	 * are also tried one part at a time, without the artist's name, and only count when a
	 * single song fits.
	 *
	 * @param string     $title  Title from the service.
	 * @param array      $names  Key => name.
	 * @param array|null $artist Names the artist goes by, to try the parts around a dash; null not to.
	 * @return string Key or ''.
	 */
	public static function match( $title, $names, $artist = null ) {
		$flat = array_filter( array_map( array( __CLASS__, 'norm' ), $names ), 'strlen' );
		$all  = array_search( self::norm( $title ), $flat, true );
		if ( false !== $all ) {
			return (string) $all;
		}
		if ( null === $artist ) {
			return '';
		}
		$skip  = array_map( array( __CLASS__, 'norm' ), $artist );
		$found = array();
		foreach ( preg_split( '/\s[-\x{2013}\x{2014}|:]\s/u', (string) $title, -1, PREG_SPLIT_NO_EMPTY ) as $p ) {
			$p = self::norm( $p );
			$k = in_array( $p, $skip, true ) ? false : array_search( $p, $flat, true );
			if ( false !== $k ) {
				$found[ $k ] = 1;
			}
		}
		return 1 === count( $found ) ? (string) key( $found ) : '';
	}

	/**
	 * Read one pasted line: "https://…", or "Song name, https://…" straight from a spreadsheet.
	 *
	 * @param string $line Line.
	 * @return array { title, url }
	 */
	private static function line( $line ) {
		if ( ! preg_match( '#(https?://\S+|spotify:[a-z]+:\w+)#i', $line, $m ) ) {
			return array( '', '' );
		}
		$title = trim( str_replace( $m[1], '', $line ), " \t,;|\"-" );
		return array( sanitize_text_field( $title ), self::clean( rtrim( $m[1], ',;"' ) ) );
	}

	/**
	 * Whether a link is to a whole release (or playlist) rather than one song.
	 *
	 * @param string $url Link.
	 * @return bool
	 */
	private static function is_release( $url ) {
		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		if ( 'apple' === self::service( $url ) ) {
			return false !== strpos( $path, '/album/' ) && empty( $query['i'] );
		}
		return (bool) preg_match( '#/(album|albums|playlist|sets)(/|$)#', $path );
	}

	/**
	 * Where to ask for a link's title. Only these fixed addresses are ever contacted.
	 *
	 * @param string $svc Service.
	 * @param string $url Link.
	 * @return string
	 */
	private static function oembed( $svc, $url ) {
		$at = array(
			'spotify'    => 'https://open.spotify.com/oembed?url=',
			'youtube'    => 'https://www.youtube.com/oembed?format=json&url=',
			'ytmusic'    => 'https://www.youtube.com/oembed?format=json&url=',
			'soundcloud' => 'https://soundcloud.com/oembed?format=json&url=',
			'deezer'     => 'https://api.deezer.com/oembed?format=json&url=',
			'tidal'      => 'https://oembed.tidal.com/?url=',
		);
		if ( 'ytmusic' === $svc ) {
			$url = str_replace( '//music.youtube.com', '//www.youtube.com', $url );
		}
		return isset( $at[ $svc ] ) ? $at[ $svc ] . rawurlencode( $url ) : '';
	}

	/**
	 * Get JSON from a service.
	 *
	 * @param string $url Address.
	 * @return array|null Null when it didn't answer.
	 */
	private static function json( $url ) {
		// A plain user agent: by default WordPress adds the site's own address to it.
		$r = wp_safe_remote_get(
			$url,
			array(
				'timeout'    => 6,
				'user-agent' => 'WordPress',
			)
		);
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return null;
		}
		$j = json_decode( wp_remote_retrieve_body( $r ), true );
		return is_array( $j ) ? $j : null;
	}

	/**
	 * Apple Music titles. One request covers all the links from one country's store, and an
	 * album link brings back every song on it.
	 *
	 * @param array $urls Row => link.
	 * @return array Row => list of { title, url, release }.
	 */
	private static function apple( $urls ) {
		$by  = array();
		$out = array();
		foreach ( $urls as $i => $u ) {
			$path  = (string) wp_parse_url( $u, PHP_URL_PATH );
			$query = array();
			wp_parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $query );
			$cc = preg_match( '#^/([a-z]{2})/#', $path, $m ) ? $m[1] : 'us';
			$id = ! empty( $query['i'] ) ? $query['i'] : ( preg_match( '#/(?:id)?(\d+)/?$#', $path, $m ) ? $m[1] : '' );
			if ( ctype_digit( (string) $id ) ) {
				$by[ $cc ][ (string) $id ] = $i;
			}
		}
		foreach ( $by as $cc => $ids ) {
			$j = self::json( 'https://itunes.apple.com/lookup?entity=song&limit=200&country=' . $cc . '&id=' . implode( ',', array_keys( $ids ) ) );
			foreach ( $j && isset( $j['results'] ) && is_array( $j['results'] ) ? $j['results'] : array() as $r ) {
				$cid = isset( $r['collectionId'] ) ? (string) $r['collectionId'] : '';
				$tid = isset( $r['trackId'] ) ? (string) $r['trackId'] : '';
				if ( isset( $r['wrapperType'] ) && 'collection' === $r['wrapperType'] && isset( $ids[ $cid ] ) ) {
					$out[ $ids[ $cid ] ][] = array(
						// Apple adds " - Single" and " - EP" to release names.
						'title'   => preg_replace( '/ - (Single|EP)$/', '', (string) $r['collectionName'] ),
						'url'     => $urls[ $ids[ $cid ] ],
						'release' => true,
					);
				} elseif ( $tid && isset( $ids[ $tid ] ) ) {
					$out[ $ids[ $tid ] ][] = array(
						'title'   => (string) $r['trackName'],
						'url'     => $urls[ $ids[ $tid ] ],
						'release' => false,
					);
				} elseif ( $tid && isset( $ids[ $cid ], $r['trackViewUrl'] ) ) {
					$u = self::clean( remove_query_arg( 'uo', (string) $r['trackViewUrl'] ) );
					if ( 'apple' === self::service( $u ) ) {
						$out[ $ids[ $cid ] ][] = array(
							'title'   => (string) $r['trackName'],
							'url'     => $u,
							'release' => false,
						);
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Match pasted lines to songs and releases.
	 *
	 * @param array $lines    Lines.
	 * @param array $songs    Song key => name.
	 * @param array $releases Release id => name.
	 * @return array Rows of { url, service, title, kind, key, state }.
	 */
	public static function find( $lines, $songs, $releases ) {
		$rows  = array();
		$apple = array();
		$read  = array();
		foreach ( array_slice( $lines, 0, self::BATCH ) as $i => $line ) {
			list( $title, $url ) = self::line( $line );
			$read[ $i ]          = array( $title, $url, $url ? self::service( $url ) : '', trim( $line ) );
			if ( ! $title && 'apple' === $read[ $i ][2] ) {
				$apple[ $i ] = $url;
			}
		}
		$apple = $apple ? self::apple( $apple ) : array();
		foreach ( $read as $i => $r ) {
			list( $title, $url, $svc, $raw ) = $r;
			if ( ! $svc ) {
				$rows[] = array(
					'url'     => '',
					'service' => '',
					'title'   => sanitize_text_field( $raw ),
					'kind'    => '',
					'key'     => '',
					'state'   => 'notlink',
				);
				continue;
			}
			$by = '';
			if ( isset( $apple[ $i ] ) ) {
				$got = $apple[ $i ];
			} else {
				if ( ! $title ) {
					$at    = self::oembed( $svc, $url );
					$j     = $at ? self::json( $at ) : null;
					$title = $j && isset( $j['title'] ) && is_string( $j['title'] ) ? $j['title'] : '';
					$by    = $j && isset( $j['author_name'] ) && is_string( $j['author_name'] ) ? $j['author_name'] : '';
					// SoundCloud titles read "Song by Artist".
					if ( 'soundcloud' === $svc && $by && preg_match( '/^(.+) by ' . preg_quote( $by, '/' ) . '$/iu', $title, $m ) ) {
						$title = $m[1];
					}
				}
				$got = array(
					array(
						'title'   => $title,
						'url'     => $url,
						'release' => self::is_release( $url ),
					),
				);
			}
			// Video and SoundCloud titles often carry the artist's name too.
			$artist = in_array( $svc, array( 'youtube', 'ytmusic', 'soundcloud' ), true ) ? array( (string) LAMTD_Settings::value( 'artist' ), preg_replace( '/( - Topic|\s?VEVO)$/i', '', $by ) ) : null;
			foreach ( $got as $g ) {
				$key    = '' === $g['title'] ? '' : self::match( $g['title'], $g['release'] ? $releases : $songs, $artist );
				$rows[] = array(
					'url'     => $g['url'],
					'service' => $svc,
					'title'   => sanitize_text_field( $g['title'] ),
					'kind'    => $g['release'] ? 'rel' : 'song',
					'key'     => $key,
					// Songs that came with an album link and aren't in the Songbook need no answer.
					'state'   => '' !== $key ? 'match' : ( '' === $g['title'] ? 'noname' : ( $g['url'] !== $url && ! $g['release'] ? 'extra' : 'nomatch' ) ),
				);
			}
		}
		return $rows;
	}

	/**
	 * Look up pasted links for the Songbook screen. Nothing is saved here: the screen fills
	 * in its own boxes and the artist presses Save.
	 */
	public static function ajax_find() {
		check_ajax_referer( 'lamtdp_songbook' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		$lines = isset( $_POST['lines'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lines'] ) ) : '';
		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $lines ) ), 'strlen' ) );
		$names = LAMTDP_Songbook::names();
		wp_send_json_success( self::find( $lines, $names['song'], $names['rel'] ) );
	}

	/**
	 * Service switches on the Songbook screen.
	 *
	 * @param array $set Songbook settings.
	 */
	public static function settings_fields( $set ) {
		?>
		<fieldset class="lamtdp-sba__svcs">
			<legend class="screen-reader-text"><?php esc_html_e( 'Streaming links', 'laminate-tour-dates-pro' ); ?></legend>
			<label><input type="checkbox" name="stream" value="1" <?php checked( $set['stream'] ); ?>> <?php esc_html_e( 'Show "Listen on" links under songs', 'laminate-tour-dates-pro' ); ?></label>
			<p class="lamtdp-sba__ticks">
				<?php foreach ( self::services() as $k => $s ) : ?>
					<label><input type="checkbox" name="svc[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( ! in_array( $k, (array) $set['svc_off'], true ) ); ?>> <?php echo esc_html( $s['name'] ); ?></label>
				<?php endforeach; ?>
			</p>
			<label><?php esc_html_e( 'Put this one first', 'laminate-tour-dates-pro' ); ?>
			<select name="svc_first">
				<?php foreach ( self::services() as $k => $s ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $set['svc_first'], $k ); ?>><?php echo esc_html( $s['name'] ); ?></option>
				<?php endforeach; ?>
			</select></label>
			<label><?php esc_html_e( 'Look', 'laminate-tour-dates-pro' ); ?>
			<select name="svc_look">
				<?php foreach ( self::looks() as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $set['svc_look'], $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select></label>
			<label><?php esc_html_e( 'Corners', 'laminate-tour-dates-pro' ); ?>
			<select name="svc_shape">
				<?php foreach ( self::shapes() as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $set['svc_shape'], $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select></label>
			<label><?php esc_html_e( 'Show', 'laminate-tour-dates-pro' ); ?>
			<select name="svc_show">
				<?php foreach ( self::shows() as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $set['svc_show'], $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select></label>
			<label><?php esc_html_e( 'Logos', 'laminate-tour-dates-pro' ); ?>
			<select name="svc_tone">
				<?php foreach ( self::tones() as $k => $l ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $set['svc_tone'], $k ); ?>><?php echo esc_html( $l ); ?></option>
				<?php endforeach; ?>
			</select></label>
			<?php foreach ( self::colours() as $k => $l ) : ?>
				<div class="lamtdp-sba__colour"><label for="lamtdp-sb-<?php echo esc_attr( $k ); ?>"><b><?php echo esc_html( $l ); ?></b></label> <input type="text" id="lamtdp-sb-<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $set[ $k ] ); ?>" data-colour></div>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'They open the song in the fan\'s own app or a new tab. Nothing plays on your site. Leave a colour empty to follow your design. Big buttons use your button style from Look, not these colours and corners.', 'laminate-tour-dates-pro' ); ?></p>
			<details class="lamtdp-sba__logos">
				<summary><?php esc_html_e( 'Use my own logo files', 'laminate-tour-dates-pro' ); ?></summary>
				<p class="description"><?php esc_html_e( 'YouTube Music, Amazon Music and Deezer don\'t offer a logo that anyone may use, so their names show instead. If you or your label have an approved file, add it here. A file you add replaces the built-in logo and is shown exactly as it is.', 'laminate-tour-dates-pro' ); ?></p>
				<?php foreach ( self::services() as $k => $s ) : ?>
					<?php $img = empty( $set['svc_img'][ $k ] ) ? 0 : (int) $set['svc_img'][ $k ]; ?>
					<div data-pickbox><b><?php echo esc_html( $s['name'] ); ?></b> <span data-preview><?php echo $img ? wp_get_attachment_image( $img, array( 44, 44 ) ) : ''; ?></span>
					<input type="hidden" name="svc_img[<?php echo esc_attr( $k ); ?>]" value="<?php echo (int) $img; ?>" data-cover>
					<button type="button" class="button button-small" data-pick aria-label="<?php /* translators: %s: streaming service */ echo esc_attr( sprintf( __( 'Choose a logo for %s', 'laminate-tour-dates-pro' ), $s['name'] ) ); ?>"><?php esc_html_e( 'Choose', 'laminate-tour-dates-pro' ); ?></button>
					<button type="button" class="button button-small button-link-delete" data-unpick aria-label="<?php /* translators: %s: streaming service */ echo esc_attr( sprintf( __( 'Remove my logo for %s', 'laminate-tour-dates-pro' ), $s['name'] ) ); ?>"><?php esc_html_e( 'Remove', 'laminate-tour-dates-pro' ); ?></button></div>
				<?php endforeach; ?>
			</details>
		</fieldset>
		<?php
	}

	/**
	 * The "Paste links" card.
	 */
	public static function paste_card() {
		?>
		<div class="lamtdp-card" data-paste data-lamtd-key="links" data-lamtd-tab="<?php esc_attr_e( 'Add links', 'laminate-tour-dates-pro' ); ?>">
			<h2><?php esc_html_e( 'Add lots of links at once', 'laminate-tour-dates-pro' ); ?></h2>
			<p><?php esc_html_e( 'Paste links here, one per line, from any mix of services. Laminate looks up each title and puts the link on the right song.', 'laminate-tour-dates-pro' ); ?></p>
			<ul class="lamtdp-sba__tips">
				<li><?php esc_html_e( 'Apple Music: paste an album link and every song on it is filled in.', 'laminate-tour-dates-pro' ); ?></li>
				<li><?php esc_html_e( 'Spotify: open your album in the desktop app, select all the songs, copy, and paste here.', 'laminate-tour-dates-pro' ); ?></li>
				<li><?php esc_html_e( 'Amazon Music and Bandcamp links need the song name in front, like: Song name, https://…', 'laminate-tour-dates-pro' ); ?></li>
			</ul>
			<label class="lamtdp-named" for="lamtdp-sb-paste"><b><?php esc_html_e( 'Links, one per line', 'laminate-tour-dates-pro' ); ?></b></label>
			<textarea id="lamtdp-sb-paste" rows="5" class="large-text code" placeholder="https://open.spotify.com/track/…&#10;https://music.apple.com/ca/album/…"></textarea>
			<p><button type="button" class="button button-primary" data-paste-go><?php esc_html_e( 'Match links to songs', 'laminate-tour-dates-pro' ); ?></button> <span class="description"><?php esc_html_e( 'The links are sent to their own service to get each title.', 'laminate-tour-dates-pro' ); ?></span></p>
			<p role="status" data-paste-status></p>
			<ul class="lamtdp-sba__left" data-paste-left></ul>
		</div>
		<?php
	}

	/**
	 * Words and addresses for the Songbook screen's script.
	 *
	 * @return array
	 */
	public static function admin_data() {
		$svc = array();
		foreach ( self::services() as $k => $s ) {
			$svc[ $k ] = array(
				'name'  => $s['name'],
				'hosts' => $s['hosts'],
			);
		}
		return array(
			'ajax'     => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'lamtdp_songbook' ),
			'batch'    => self::BATCH,
			'services' => $svc,
			'i18n'     => array(
				/* translators: 1: links done, 2: links in total */
				'busy'    => __( 'Looking up %1$d of %2$d…', 'laminate-tour-dates-pro' ),
				/* translators: %d: links added */
				'added'   => __( 'Links added: %d.', 'laminate-tour-dates-pro' ),
				/* translators: %d: links that need a person to pick the song */
				'left'    => __( 'Need your help: %d.', 'laminate-tour-dates-pro' ),
				/* translators: %d: links already there */
				'same'    => __( 'Already there: %d.', 'laminate-tour-dates-pro' ),
				'save'    => __( 'Check them below, then press Save the Songbook.', 'laminate-tour-dates-pro' ),
				'nomatch' => __( 'No song with this name', 'laminate-tour-dates-pro' ),
				'noname'  => __( 'Couldn\'t get the title', 'laminate-tour-dates-pro' ),
				'notlink' => __( 'Not a link', 'laminate-tour-dates-pro' ),
				'extra'   => __( 'On the album, but not in your Songbook yet, so skipped', 'laminate-tour-dates-pro' ),
				'taken'   => __( 'This one already has a different link', 'laminate-tour-dates-pro' ),
				'pick'    => __( 'Pick a song or release', 'laminate-tour-dates-pro' ),
				'songs'   => __( 'Songs', 'laminate-tour-dates-pro' ),
				'rels'    => __( 'Releases', 'laminate-tour-dates-pro' ),
				'use'     => __( 'Use this link', 'laminate-tour-dates-pro' ),
				'failed'  => __( 'Some links couldn\'t be looked up. They are still in the box, so you can try again.', 'laminate-tour-dates-pro' ),
			),
		);
	}
}
