<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names built from $wpdb->prefix and fixed column or clause strings are interpolated; every value goes through $wpdb->prepare().
/**
 * Social wall: one hashtag per show, and a swipeable story-style feed of what fans post with it.
 *
 * Instagram: with the artist's Business or Creator account connected, posts with the show's
 * hashtag (photos, reels and carousels) are saved every hour while the show is close. Hashtag
 * search only returns the last 24 hours, so saving as they arrive is what keeps them.
 * TikTok: there is no hashtag search for ordinary apps, so fans (or the artist) paste TikTok
 * links, read through TikTok's public oEmbed. Approved fan photos from Fan uploads join in too.
 *
 * Nothing shows until the artist approves it.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Show hashtags and the social feed.
 */
class LAMTDP_Social {

	const PAGE   = 'lamtdp-social';
	const OPTION = 'lamtdp_social';

	/**
	 * Posts from the rest of the tour, kept for a few minutes.
	 */
	const FILL = 'lamtdp_wall_fill';
	const TABLE  = 'lamtdp_social';
	const DB_VER = '2';
	const CRON   = 'lamtdp_social_fetch';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( get_option( 'lamtdp_social_db' ) !== self::DB_VER ) {
			self::install();
		}
		LAMTDP_Sections::add( 'social', __( 'Social wall: show hashtag and fan feed (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'section' ), 'end', 8 );
		add_filter( 'lamtd_single_sections', array( __CLASS__, 'past_place' ), 20, 2 );
		add_filter( 'lamtdp_fans_in_gallery', array( __CLASS__, 'fans_in_gallery' ), 10, 2 );
		add_shortcode( 'laminate_social', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 18 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'admin_post_lamtdp_social', array( __CLASS__, 'handle' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( self::CRON, array( __CLASS__, 'fetch_all' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'save_tag' ), 25 );
		$ig = self::settings();
		if ( $ig['ig_user'] && $ig['ig_token'] && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	/**
	 * The posts table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = $wpdb->prefix . self::TABLE;
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				show_id bigint(20) unsigned NOT NULL,
				network varchar(12) NOT NULL,
				ext_id varchar(64) NOT NULL,
				kind varchar(12) NOT NULL DEFAULT 'photo',
				media text NOT NULL,
				thumb text NOT NULL,
				link varchar(255) NOT NULL DEFAULT '',
				author varchar(120) NOT NULL DEFAULT '',
				caption text NOT NULL,
				posted datetime NOT NULL,
				status varchar(10) NOT NULL DEFAULT 'pending',
				att bigint(20) unsigned NOT NULL DEFAULT 0,
				likes int(10) unsigned NOT NULL DEFAULT 0,
				comments int(10) unsigned NOT NULL DEFAULT 0,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY ext (network,ext_id),
				KEY show_status (show_id,status)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'lamtdp_social_db', self::DB_VER, false );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'on'        => 1,
				'pattern'   => '{artist}{city}',
				'ig_user'   => '',
				'ig_token'  => '',
				'before'    => 7,
				'after'     => 10,
				'tiktok'    => 1,
				'fanphotos' => 1,
				'title'     => '',
				'cta'       => '',
				'layout'    => 'wall',
				'tiles'     => 'even',
				'past_pos'  => 'photos',
				'past_hero' => 1,
				'past_big'  => 1,
				'up_hero'   => 1,
				'up_fill'   => 1,
				'last'      => array(),
			)
		);
	}

	/* ---------------------------------------------------------------- Hashtags */

	/**
	 * Squash words into one hashtag word: "Paper Satellites" + "São Paulo" = PaperSatellitesSaoPaulo.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function squash( $s ) {
		$s = remove_accents( wp_strip_all_tags( (string) $s ) );
		$s = ucwords( strtolower( preg_replace( '/[^A-Za-z0-9]+/', ' ', $s ) ) );
		return str_replace( ' ', '', $s );
	}

	/**
	 * The words in a hashtag: PaperSatellitesNYNov12 = Paper, Satellites, NY, Nov12.
	 *
	 * @param string $tag Hashtag without the #.
	 * @return string[]
	 */
	private static function tag_words( $tag ) {
		$w = preg_split( '/(?<=_)|(?<=[\p{Ll}\d])(?=\p{Lu})|(?<=\p{Lu})(?=\p{Lu}\p{Ll})/u', (string) $tag, -1, PREG_SPLIT_NO_EMPTY );
		return $w ? $w : array( (string) $tag );
	}

	/**
	 * The hashtag as HTML that can only wrap between its words.
	 *
	 * @param string $tag Hashtag without the #.
	 * @return string Escaped HTML.
	 */
	private static function tag_html( $tag ) {
		return '#' . implode( '<wbr>', array_map( 'esc_html', self::tag_words( $tag ) ) );
	}

	/**
	 * Lengths the headline hashtag is sized by: the whole tag and its longest word, in characters.
	 *
	 * @param string $tag Hashtag without the #.
	 * @return string CSS custom properties.
	 */
	private static function tag_size( $tag ) {
		$words    = self::tag_words( $tag );
		$words[0] = '#' . $words[0];
		$len      = array_map( 'strlen', $words );
		return '--n:' . (int) array_sum( $len ) . ';--w:' . (int) max( $len );
	}

	/**
	 * The show's hashtag, without the #.
	 *
	 * @param array|int $s Show.
	 * @return string
	 */
	public static function tag( $s ) {
		$s   = is_array( $s ) ? $s : LAMTD_Show::get( $s );
		$own = trim( (string) get_post_meta( $s['id'], '_lamtdp_tag', true ), "# \t" );
		return '' !== $own ? $own : self::auto_tag( $s );
	}

	/**
	 * The hashtag the pattern makes for a show.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function auto_tag( $s ) {
		$tag = self::base_tag( $s );
		if ( '' === $tag || empty( $s['date'] ) ) {
			return $tag;
		}
		static $bases = null;
		if ( null === $bases ) {
			$bases = array();
			$ids   = get_posts(
				array(
					'post_type'      => LAMTD_Post_Types::SHOW,
					'post_status'    => 'publish',
					'posts_per_page' => 500,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				$b                           = self::base_tag( LAMTD_Show::get( $id ) );
				$bases[ strtolower( $b ) ][] = (int) $id;
			}
		}
		$same = isset( $bases[ strtolower( $tag ) ] ) ? $bases[ strtolower( $tag ) ] : array();
		if ( count( array_diff( $same, array( (int) $s['id'] ) ) ) ) {
			// Two shows would share a tag (a second night, or two venues in one city): add the date.
			$tag .= gmdate( 'Mj', strtotime( $s['date'] ) );
		}
		return $tag;
	}

	/**
	 * The pattern's tag before clashes are sorted out.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	private static function base_tag( $s ) {
		$artist = LAMTD_Settings::value( 'artist' );
		$artist = $artist ? $artist : get_bloginfo( 'name' );
		$year   = $s['date'] ? substr( $s['date'], 0, 4 ) : '';
		$tour   = $s['tour'] ? $s['tour']['name'] : '';
		$tag    = strtr(
			self::settings()['pattern'],
			array(
				'{artist}' => self::squash( $artist ),
				'{city}'   => self::squash( $s['city'] ),
				'{venue}'  => self::squash( $s['title'] ),
				'{year}'   => $year,
				'{tour}'   => self::squash( $tour ),
			)
		);
		return preg_replace( '/[^A-Za-z0-9_]/', '', $tag );
	}

	/**
	 * Hashtag box on the show edit screen.
	 */
	public static function meta_box() {
		add_meta_box( 'lamtdp_tag', __( 'Show hashtag (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'box' ), LAMTD_Post_Types::SHOW, 'side' );
	}

	/**
	 * Render the hashtag box.
	 *
	 * @param WP_Post $post Show.
	 */
	public static function box( $post ) {
		wp_nonce_field( 'lamtdp_tag', 'lamtdp_tag_nonce' );
		$own  = (string) get_post_meta( $post->ID, '_lamtdp_tag', true );
		$auto = 'auto-draft' === $post->post_status ? '' : self::auto_tag( LAMTD_Show::get( $post ) );
		echo '<p><label><b>#</b> <input type="text" class="widefat" aria-label="' . esc_attr__( 'Hashtag', 'laminate-tour-dates-pro' ) . '" name="lamtdp_tag" value="' . esc_attr( $own ) . '" placeholder="' . esc_attr( $auto ) . '"></label></p>';
		echo '<p class="description">' . esc_html__( 'Fans post with this tag and their photos and videos join the social wall on this show page. Leave empty to use the one shown.', 'laminate-tour-dates-pro' ) . '</p>';
	}

	/**
	 * Save the hashtag box.
	 *
	 * @param int $post_id Show.
	 */
	public static function save_tag( $post_id ) {
		if ( ! isset( $_POST['lamtdp_tag_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lamtdp_tag_nonce'] ), 'lamtdp_tag' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$t = isset( $_POST['lamtdp_tag'] ) ? preg_replace( '/[^A-Za-z0-9_]/', '', sanitize_text_field( wp_unslash( $_POST['lamtdp_tag'] ) ) ) : '';
		update_post_meta( $post_id, '_lamtdp_tag', $t );
	}

	/* ---------------------------------------------------------------- Instagram */

	/**
	 * Graph API base.
	 *
	 * @return string
	 */
	private static function graph() {
		return 'https://graph.facebook.com/' . apply_filters( 'lamtdp_graph_version', 'v24.0' ) . '/';
	}

	/**
	 * A Graph API GET.
	 *
	 * @param string $path Path after the version.
	 * @param array  $args Query.
	 * @return array|WP_Error
	 */
	private static function ig_get( $path, $args ) {
		$s    = self::settings();
		$args = array_merge( $args, array( 'access_token' => $s['ig_token'] ) );
		$r    = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $args ), self::graph() . $path ), array( 'timeout' => 20 ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $j ) || isset( $j['error'] ) ) {
			return new WP_Error( 'ig', isset( $j['error']['message'] ) ? $j['error']['message'] : __( 'Instagram did not answer.', 'laminate-tour-dates-pro' ) );
		}
		return $j;
	}

	/**
	 * Shows whose hashtag is being watched now: from a few days before to a few days after.
	 *
	 * @return array Show arrays.
	 */
	public static function live_shows() {
		$s    = self::settings();
		$from = wp_date( 'Y-m-d', time() - (int) $s['after'] * DAY_IN_SECONDS );
		$to   = wp_date( 'Y-m-d', time() + (int) $s['before'] * DAY_IN_SECONDS );
		$ids  = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'post_status'    => 'publish',
				'posts_per_page' => 25, // Instagram allows 30 hashtags a week.
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_lamtd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
					array(
						'key'     => '_lamtd_date',
						'value'   => array( $from, $to ),
						'compare' => 'BETWEEN',
					),
				),
			)
		);
		return array_map( array( 'LAMTD_Show', 'get' ), $ids );
	}

	/**
	 * Save new Instagram posts for one show's hashtag.
	 *
	 * @param array $show Show.
	 * @return int|WP_Error New posts.
	 */
	public static function fetch_instagram( $show ) {
		$s = self::settings();
		if ( ! $s['ig_user'] || ! $s['ig_token'] ) {
			return new WP_Error( 'setup', __( 'Connect Instagram first.', 'laminate-tour-dates-pro' ) );
		}
		$tag = strtolower( self::tag( $show ) );
		$hid = get_post_meta( $show['id'], '_lamtdp_ig_hashtag', true );
		if ( ! $hid || 0 !== strpos( (string) $hid, $tag . ':' ) ) {
			$j = self::ig_get(
				'ig_hashtag_search',
				array(
					'user_id' => $s['ig_user'],
					'q'       => $tag,
				)
			);
			if ( is_wp_error( $j ) ) {
				return $j;
			}
			if ( empty( $j['data'][0]['id'] ) ) {
				return 0;
			}
			$hid = $tag . ':' . $j['data'][0]['id'];
			update_post_meta( $show['id'], '_lamtdp_ig_hashtag', $hid );
		}
		$id    = substr( $hid, strlen( $tag ) + 1 );
		$added = 0;
		foreach ( array( 'recent_media', 'top_media' ) as $edge ) {
			$j = self::ig_get(
				$id . '/' . $edge,
				array(
					'user_id' => $s['ig_user'],
					'fields'  => 'id,media_type,media_url,thumbnail_url,permalink,caption,timestamp,like_count,comments_count,children{media_type,media_url}',
					'limit'   => 50,
				)
			);
			if ( is_wp_error( $j ) ) {
				return $added ? $added : $j;
			}
			foreach ( isset( $j['data'] ) ? (array) $j['data'] : array() as $m ) {
				$added += self::save_instagram( $show['id'], $m ) ? 1 : 0;
			}
		}
		return $added;
	}

	/**
	 * Save one Instagram media item.
	 *
	 * @param int   $show Show ID.
	 * @param array $m    Media from the Graph API.
	 * @return bool New.
	 */
	public static function save_instagram( $show, $m ) {
		global $wpdb;
		if ( empty( $m['id'] ) ) {
			return false;
		}
		$type  = isset( $m['media_type'] ) ? $m['media_type'] : 'IMAGE';
		$media = array();
		if ( 'CAROUSEL_ALBUM' === $type && ! empty( $m['children']['data'] ) ) {
			foreach ( $m['children']['data'] as $c ) {
				if ( ! empty( $c['media_url'] ) ) {
					$media[] = array( 'VIDEO' === $c['media_type'] ? 'video' : 'photo', $c['media_url'] );
				}
			}
		} elseif ( ! empty( $m['media_url'] ) ) {
			$media[] = array( 'VIDEO' === $type ? 'video' : 'photo', $m['media_url'] );
		}
		// Reels with licensed music come back without a file: keep the post as a link-out cover.
		$kind = 'CAROUSEL_ALBUM' === $type ? 'carousel' : ( 'VIDEO' === $type ? 'video' : 'photo' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		$ok = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO ' . self::table() . ' (show_id, network, ext_id, kind, media, thumb, link, author, caption, posted, status, likes, comments, created) VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %d, %d, %s) ON DUPLICATE KEY UPDATE likes = VALUES(likes), comments = VALUES(comments)', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$show,
				'instagram',
				(string) $m['id'],
				$kind,
				wp_json_encode( $media ),
				isset( $m['thumbnail_url'] ) ? esc_url_raw( $m['thumbnail_url'] ) : '',
				isset( $m['permalink'] ) ? esc_url_raw( $m['permalink'] ) : '',
				'',
				isset( $m['caption'] ) ? wp_strip_all_tags( $m['caption'] ) : '',
				isset( $m['timestamp'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( $m['timestamp'] ) ) : current_time( 'mysql', true ),
				'pending',
				isset( $m['like_count'] ) ? (int) $m['like_count'] : 0,
				isset( $m['comments_count'] ) ? (int) $m['comments_count'] : 0,
				current_time( 'mysql', true )
			)
		);
		return 1 === (int) $ok; // 1 = new row, 2 = counts refreshed.
	}

	/**
	 * Hourly: watch every live show's hashtag.
	 */
	public static function fetch_all() {
		$s   = self::settings();
		$new = 0;
		$err = '';
		foreach ( self::live_shows() as $show ) {
			$r = self::fetch_instagram( $show );
			if ( is_wp_error( $r ) ) {
				$err = $r->get_error_message();
				break;
			}
			$new += $r;
		}
		$s['last'] = array(
			'time'  => time(),
			'new'   => $new,
			'error' => $err,
		);
		update_option( self::OPTION, $s, false );
	}

	/* ---------------------------------------------------------------- TikTok */

	/**
	 * A TikTok video ID from a link.
	 *
	 * @param string $url Link.
	 * @return string
	 */
	public static function tiktok_id( $url ) {
		return preg_match( '#tiktok\.com/@[^/]+/video/(\d{8,})#', (string) $url, $m ) ? $m[1] : '';
	}

	/**
	 * Add a TikTok video by its link, through TikTok's public oEmbed.
	 *
	 * @param int    $show   Show ID.
	 * @param string $url    Link.
	 * @param string $status pending|approved.
	 * @return int|WP_Error Row ID.
	 */
	public static function add_tiktok( $show, $url, $status = 'pending' ) {
		global $wpdb;
		$url = esc_url_raw( trim( (string) $url ) );
		if ( preg_match( '#^https://(vm|vt)\.tiktok\.com/#', $url ) ) {
			$h   = wp_safe_remote_head( $url, array( 'redirection' => 0 ) );
			$loc = is_wp_error( $h ) ? '' : wp_remote_retrieve_header( $h, 'location' );
			$url = $loc ? esc_url_raw( strtok( $loc, '?' ) ) : $url;
		}
		$vid = self::tiktok_id( $url );
		if ( ! $vid ) {
			return new WP_Error( 'tiktok', __( 'That doesn\'t look like a TikTok video link.', 'laminate-tour-dates-pro' ) );
		}
		$r = wp_safe_remote_get( 'https://www.tiktok.com/oembed?url=' . rawurlencode( $url ), array( 'timeout' => 15 ) );
		$j = is_wp_error( $r ) ? null : json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $j ) || empty( $j['thumbnail_url'] ) ) {
			return new WP_Error( 'tiktok', __( 'TikTok could not find that video. Is it public?', 'laminate-tour-dates-pro' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		$ok = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . self::table() . ' (show_id, network, ext_id, kind, media, thumb, link, author, caption, posted, status, created) VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$show,
				'tiktok',
				$vid,
				'video',
				'[]',
				esc_url_raw( $j['thumbnail_url'] ),
				$url,
				isset( $j['author_name'] ) ? sanitize_text_field( $j['author_name'] ) : '',
				isset( $j['title'] ) ? sanitize_text_field( $j['title'] ) : '',
				current_time( 'mysql', true ),
				$status,
				current_time( 'mysql', true )
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'dupe', __( 'That video is already on the wall.', 'laminate-tour-dates-pro' ) );
		}
		$id = (int) $wpdb->insert_id;
		if ( 'approved' === $status ) {
			self::keep( $id );
		}
		return $id;
	}

	/**
	 * Fan-sent TikTok links.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/social/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_add' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_list' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * A fan sends a TikTok link for a show.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_add( $req ) {
		$set = self::settings();
		$id  = (int) $req['id'];
		if ( ! $set['tiktok'] || LAMTD_Post_Types::SHOW !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			return new WP_Error( 'closed', __( 'Not open for this show.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		if ( '' !== (string) $req->get_param( 'website' ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'lamtdp_sl_' . substr( wp_hash( $ip ), 0, 16 );
		$n   = (int) get_transient( $key );
		if ( $n >= 8 ) {
			return new WP_Error( 'slow', __( 'Thanks! That\'s plenty for now.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		$r = self::add_tiktok( $id, (string) $req->get_param( 'url' ) );
		if ( is_wp_error( $r ) ) {
			return new WP_Error( $r->get_error_code(), $r->get_error_message(), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/* ---------------------------------------------------------------- Posts */

	/**
	 * Posts for a show.
	 *
	 * @param int    $show   Show ID, 0 for all.
	 * @param string $status Status, or '' for any.
	 * @param int    $limit  Max.
	 * @return array Rows as arrays, newest first.
	 */
	public static function posts( $show, $status = 'approved', $limit = 60 ) {
		global $wpdb;
		$where = array( '1=1' );
		$args  = array();
		if ( $show ) {
			$where[] = 'show_id = %d';
			$args[]  = $show;
		}
		if ( $status ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		}
		$args[] = $limit;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- our own table, placeholders built above.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY posted DESC LIMIT %d', $args ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * On approval: copy the photo (or video) into the media library, because Instagram's links expire.
	 *
	 * @param int $id Row ID.
	 */
	public static function keep( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A );
		if ( ! $row || $row['att'] ) {
			return;
		}
		$media = json_decode( $row['media'], true );
		$src   = 'tiktok' === $row['network'] ? $row['thumb'] : ( is_array( $media ) && $media ? $media[0][1] : '' );
		if ( 'instagram' === $row['network'] && is_array( $media ) ) {
			foreach ( $media as $m ) {
				if ( 'photo' === $m[0] ) {
					$src = $m[1];
					break;
				}
			}
			if ( $media && 'video' === $media[0][0] && $src === $media[0][1] ) {
				$src = $row['thumb']; // A reel: its cover becomes the poster.
			}
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		// Instagram's video links expire after a few days, so reels are copied into the media library too.
		if ( 'instagram' === $row['network'] && is_array( $media ) ) {
			$changed = false;
			foreach ( $media as $k => $m ) {
				if ( 'video' !== $m[0] || false === strpos( (string) $m[1], 'cdninstagram' ) && false === strpos( (string) $m[1], 'fbcdn' ) ) {
					continue;
				}
				$vtmp = download_url( $m[1], 120 );
				if ( is_wp_error( $vtmp ) ) {
					continue;
				}
				$vid = media_handle_sideload(
					array(
						'name'     => 'instagram-' . $row['ext_id'] . '-' . $k . '.mp4',
						'tmp_name' => $vtmp,
					),
					(int) $row['show_id']
				);
				if ( is_wp_error( $vid ) ) {
					wp_delete_file( $vtmp );
					continue;
				}
				update_post_meta( $vid, '_lamtdp_social', 1 );
				$media[ $k ][1] = wp_get_attachment_url( $vid );
				$changed        = true;
			}
			if ( $changed ) {
				$wpdb->update( self::table(), array( 'media' => wp_json_encode( $media ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		if ( '' === $src ) {
			return;
		}
		$tmp = download_url( $src, 30 );
		if ( is_wp_error( $tmp ) ) {
			return;
		}
		$att = media_handle_sideload(
			array(
				'name'     => $row['network'] . '-' . $row['ext_id'] . '.jpg',
				'tmp_name' => $tmp,
			),
			(int) $row['show_id']
		);
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $tmp );
			return;
		}
		update_post_meta( $att, '_lamtdp_social', 1 );
		$wpdb->update( self::table(), array( 'att' => $att ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Everything the feed shows for a show: approved social posts and approved fan photos.
	 *
	 * @param int $show Show ID.
	 * @return array Slides: type, src, poster, link, net, by, text, embed.
	 */
	public static function slides( $show ) {
		$set = self::settings();
		$out = array();
		foreach ( self::posts( $show ) as $r ) {
			$media = json_decode( $r['media'], true );
			$media = is_array( $media ) ? $media : array();
			$local = $r['att'] ? wp_get_attachment_image_url( (int) $r['att'], 'large' ) : '';
			$by    = $r['author'] ? '@' . ltrim( $r['author'], '@' ) : '';
			if ( 'tiktok' === $r['network'] ) {
				$out[] = array(
					'type'   => 'embed',
					'poster' => $local ? $local : $r['thumb'],
					'embed'  => 'https://www.tiktok.com/player/v1/' . rawurlencode( $r['ext_id'] ) . '?autoplay=1&loop=1&music_info=0&description=0&rel=0',
					'link'   => $r['link'],
					'net'    => 'tiktok',
					'by'     => $by,
					'text'   => $r['caption'],
				) + self::extra( $r, 1 );
				continue;
			}
			if ( ! $media ) {
				$out[] = array(
					'type'   => 'link',
					'poster' => $local,
					'link'   => $r['link'],
					'net'    => 'instagram',
					'by'     => $by,
					'text'   => $r['caption'],
				) + self::extra( $r, 1 );
				continue;
			}
			foreach ( $media as $i => $m ) {
				if ( ! is_array( $m ) || ! isset( $m[0], $m[1] ) ) {
					continue;
				}
				$out[] = array(
					'type'   => $m[0],
					'src'    => 'photo' === $m[0] && $local && 0 === $i ? $local : $m[1],
					'poster' => $local,
					'link'   => $r['link'],
					'net'    => 'instagram',
					'by'     => $by,
					'text'   => 0 === $i ? $r['caption'] : '',
					'group'  => count( $media ) > 1 ? (int) $r['id'] : 0,
				) + self::extra( $r, count( $media ) );
			}
		}
		if ( $set['fanphotos'] && class_exists( 'LAMTDP_Fans' ) ) {
			foreach ( LAMTDP_Fans::memories( $show ) as $c ) {
				foreach ( LAMTDP_Fans::photos( $c->comment_ID ) as $pid ) {
					$u = wp_get_attachment_image_url( $pid, 'large' );
					if ( $u ) {
						$out[] = array(
							'type' => 'photo',
							'src'  => $u,
							'net'  => 'fan',
							'by'   => $c->comment_author,
							'text' => wp_trim_words( $c->comment_content, 30 ),
							'id'   => 'f' . $pid,
							'at'   => gmdate( 'c', strtotime( $c->comment_date_gmt ) ),
						);
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Before a show, few fans have posted with its hashtag. Make up two rows with approved posts from the
	 * rest of the tour, each with the city it's from. They go as the show's own posts come in.
	 *
	 * @param array $slides The show's own slides.
	 * @param int   $id     Show.
	 * @return array
	 */
	private static function fill( $slides, $id ) {
		$need = 8 - self::pieces( $slides );
		if ( $need <= 0 ) {
			return $slides;
		}
		$piles = get_transient( self::FILL );
		if ( ! is_array( $piles ) ) {
			$piles = array();
			foreach ( array_slice( LAMTD_Show::query( array( 'when' => 'past' ) ), 0, 12 ) as $p ) {
				$from = self::slides( (int) $p['id'] );
				$sets = array();
				foreach ( $from as $k => $sl ) {
					$sl['from'] = (string) $p['city'];
					// The photos of one post stay together.
					$sets[ empty( $sl['group'] ) ? 's' . $k : 'g' . $sl['group'] ][] = $sl;
				}
				if ( $sets ) {
					$piles[ (int) $p['id'] ] = array_slice( array_values( $sets ), 0, 8 );
				}
			}
			set_transient( self::FILL, $piles, 10 * MINUTE_IN_SECONDS );
		}
		unset( $piles[ $id ] );
		// One from each city in turn, newest show first.
		for ( $i = 0; $i < 8 && $need > 0; $i++ ) {
			foreach ( $piles as $sets ) {
				if ( $need > 0 && isset( $sets[ $i ] ) ) {
					$slides = array_merge( $slides, $sets[ $i ] );
					--$need;
				}
			}
		}
		return $slides;
	}

	/**
	 * How many tiles some slides make: a post with several photos is one.
	 *
	 * @param array $slides Slides.
	 * @return int
	 */
	private static function pieces( $slides ) {
		$n    = 0;
		$seen = array();
		foreach ( $slides as $sl ) {
			if ( empty( $sl['group'] ) || ! isset( $seen[ $sl['group'] ] ) ) {
				++$n;
			}
			if ( ! empty( $sl['group'] ) ) {
				$seen[ $sl['group'] ] = 1;
			}
		}
		return $n;
	}

	/**
	 * Wall details for a post: its ID, likes, comments, when, and how many pieces it has.
	 *
	 * @param array $r   Row.
	 * @param int   $num Pieces (photos/videos).
	 * @return array
	 */
	private static function extra( $r, $num ) {
		return array(
			'id'    => (int) $r['id'],
			'likes' => isset( $r['likes'] ) ? (int) $r['likes'] : 0,
			'chats' => isset( $r['comments'] ) ? (int) $r['comments'] : 0,
			'at'    => gmdate( 'c', strtotime( $r['posted'] . ' UTC' ) ),
			'n'     => (int) $num,
		);
	}

	/**
	 * Newest posts for a show, for the wall's live check (approved only).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_list( $req ) {
		$id = absint( $req['id'] );
		if ( ! self::settings()['on'] || LAMTD_Post_Types::SHOW !== get_post_type( $id ) ) {
			return new WP_Error( 'lamtdp_none', __( 'Not found.', 'laminate-tour-dates-pro' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'slides' => self::slides( $id ) ) );
	}

	/* ---------------------------------------------------------------- Front end */

	/**
	 * Register the feed's script and styles.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-social', LAMTDP_URL . 'assets/css/social.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-social', LAMTDP_URL . 'assets/js/social.js', array(), LAMTDP_VERSION, true );
		wp_localize_script(
			'lamtdp-social',
			'LAMTDP_SOCIAL',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/social/' ) ),
				'i18n' => array(
					'copied'  => __( 'Hashtag copied. Paste it in your post.', 'laminate-tour-dates-pro' ),
					'close'   => __( 'Close', 'laminate-tour-dates-pro' ),
					'prev'    => __( 'Previous', 'laminate-tour-dates-pro' ),
					'next'    => __( 'Next', 'laminate-tour-dates-pro' ),
					'sound'   => __( 'Tap for sound', 'laminate-tour-dates-pro' ),
					'mute'    => __( 'Mute', 'laminate-tour-dates-pro' ),
					'pause'   => __( 'Pause', 'laminate-tour-dates-pro' ),
					'play'    => __( 'Play', 'laminate-tour-dates-pro' ),
					/* translators: %s: network name */
					'open'    => __( 'Watch on %s', 'laminate-tour-dates-pro' ),
					'sending' => __( 'Adding…', 'laminate-tour-dates-pro' ),
					'thanks'  => __( 'Thanks! The band will have a look and it will appear here soon.', 'laminate-tour-dates-pro' ),
					'failed'  => __( 'That didn\'t work. Check the link and try again.', 'laminate-tour-dates-pro' ),
					'fan'     => __( 'Fan photo', 'laminate-tour-dates-pro' ),
					/* translators: %d: number of new posts */
					'fresh'   => __( '%d new posts', 'laminate-tour-dates-pro' ),
					'fresh1'  => __( '1 new post', 'laminate-tour-dates-pro' ),
					'now'     => __( 'just now', 'laminate-tour-dates-pro' ),
					/* translators: %d: minutes */
					'm'       => __( '%dm', 'laminate-tour-dates-pro' ),
					/* translators: %d: hours */
					'h'       => __( '%dh', 'laminate-tour-dates-pro' ),
					/* translators: %d: days */
					'd'       => __( '%dd', 'laminate-tour-dates-pro' ),
					/* translators: %s: time, such as 4m */
					'latest'  => __( 'latest %s ago', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * Network marks (simple glyphs, not logos).
	 *
	 * @param string $net Network.
	 * @return string SVG.
	 */
	private static function glyph( $net ) {
		if ( 'tiktok' === $net ) {
			return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4v10.5a3.5 3.5 0 1 1-3-3.46" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><path d="M14 4c.6 2.6 2.4 4.2 5 4.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>';
		}
		if ( 'instagram' === $net ) {
			return '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.2" cy="6.8" r="1.2" fill="currentColor"/></svg>';
		}
		return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-2.5h6L17 8h3v11H4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="12" cy="13" r="3.5" fill="none" stroke="currentColor" stroke-width="2"/></svg>';
	}

	/**
	 * The social wall for one show.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function wall( $s, $layout = '' ) {
		$set = self::settings();
		if ( ! $set['on'] ) {
			return '';
		}
		$layout = in_array( $layout, array( 'wall', 'rail' ), true ) ? $layout : ( 'rail' === $set['layout'] ? 'rail' : 'wall' );
		if ( 'wall' === $layout ) {
			return self::grid( $s );
		}
		$tag    = self::tag( $s );
		$slides = self::slides( (int) $s['id'] );
		wp_enqueue_style( 'lamtdp-social' );
		wp_enqueue_script( 'lamtdp-social' );
		$title = LAMTDP_Look::name( 'social', '' !== $set['title'] ? $set['title'] : ( $s['past'] ? __( 'From the night', 'laminate-tour-dates-pro' ) : __( 'Going? Share it', 'laminate-tour-dates-pro' ) ) );
		$cta   = '' !== $set['cta'] ? $set['cta'] : __( 'Post yours with', 'laminate-tour-dates-pro' );
		$tiles = '';
		$seen  = array();
		foreach ( $slides as $i => $sl ) {
			if ( ! empty( $sl['group'] ) ) {
				if ( isset( $seen[ $sl['group'] ] ) ) {
					continue;
				}
				$seen[ $sl['group'] ] = 1;
			}
			$img    = 'photo' === $sl['type'] ? $sl['src'] : ( isset( $sl['poster'] ) ? $sl['poster'] : '' );
			$tiles .= '<li><button type="button" class="lamtdp-sw__tile is-' . esc_attr( $sl['net'] ) . ( 'photo' !== $sl['type'] ? ' is-video' : '' ) . '" data-i="' . esc_attr( $i ) . '">'
				. ( $img ? '<img src="' . esc_url( $img ) . '" alt="" loading="lazy">' : ( 'video' === $sl['type'] ? '<video src="' . esc_url( $sl['src'] ) . '#t=0.5" muted playsinline preload="metadata"></video>' : '' ) )
				. '<span class="lamtdp-sw__net">' . self::glyph( $sl['net'] ) . '</span>'
				. ( $sl['by'] ? '<span class="lamtdp-sw__by">' . esc_html( $sl['by'] ) . '</span>' : '' )
				. '<span class="screen-reader-text">' . esc_html( trim( $sl['by'] . ' ' . wp_trim_words( $sl['text'], 12 ) ) ) . '</span></button></li>';
		}
		$ig = 'https://www.instagram.com/explore/tags/' . rawurlencode( strtolower( $tag ) ) . '/';
		$tt = 'https://www.tiktok.com/tag/' . rawurlencode( strtolower( $tag ) );
		ob_start();
		?>
		<section class="lamtdp-sw<?php echo $slides ? '' : ' is-empty'; ?>" data-lamtdp-social data-show="<?php echo esc_attr( $s['id'] ); ?>" data-slides="<?php echo esc_attr( wp_json_encode( $slides ) ); ?>" aria-label="<?php esc_attr_e( 'Fan posts', 'laminate-tour-dates-pro' ); ?>">
			<div class="lamtdp-sw__head">
				<div>
					<h2 class="lamtdp-sw__title"><?php echo esc_html( $title ); ?></h2>
					<p class="lamtdp-sw__cta"><?php echo esc_html( $cta ); ?> <button type="button" class="lamtdp-sw__tag" data-tag="<?php echo esc_attr( '#' . $tag ); ?>"><b><?php echo self::tag_html( $tag ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tag_html(). ?></b><span aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 8V6.5A2.5 2.5 0 0 0 13.5 4h-7A2.5 2.5 0 0 0 4 6.5v7A2.5 2.5 0 0 0 6.5 16H8" fill="none" stroke="currentColor" stroke-width="2"/></svg></span><span class="screen-reader-text"><?php esc_html_e( 'Copy hashtag', 'laminate-tour-dates-pro' ); ?></span></button></p>
				</div>
				<div class="lamtdp-sw__post">
					<a class="lamtdp-sw__go is-instagram" href="<?php echo esc_url( $ig ); ?>" target="_blank" rel="noopener" data-copy><?php echo self::glyph( 'instagram' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?><span>Instagram</span></a>
					<a class="lamtdp-sw__go is-tiktok" href="<?php echo esc_url( $tt ); ?>" target="_blank" rel="noopener" data-copy><?php echo self::glyph( 'tiktok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?><span>TikTok</span></a>
				</div>
			</div>
			<?php if ( $tiles ) : ?>
				<ul class="lamtdp-sw__rail"><?php echo $tiles; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></ul>
			<?php else : ?>
				<p class="lamtdp-sw__none"><?php esc_html_e( 'Be the first: post a photo or video with the hashtag and it will show up here.', 'laminate-tour-dates-pro' ); ?></p>
			<?php endif; ?>
			<?php if ( $set['tiktok'] ) : ?>
				<form class="lamtdp-sw__add" data-lamtdp-social-add>
					<label><span class="screen-reader-text"><?php esc_html_e( 'TikTok link', 'laminate-tour-dates-pro' ); ?></span><input type="url" name="url" required placeholder="<?php esc_attr_e( 'Posted on TikTok? Paste the link', 'laminate-tour-dates-pro' ); ?>" inputmode="url"></label>
					<input type="text" name="website" tabindex="-1" autocomplete="off" class="lamtdp-hp" aria-hidden="true">
					<button type="submit" class="lamtd-btn lamtd-btn--line"><?php esc_html_e( 'Add', 'laminate-tour-dates-pro' ); ?></button>
					<p class="lamtdp-sw__msg" role="status"></p>
				</form>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * A colour for a fan's initial, the same every time for the same name.
	 *
	 * @param string $name Name.
	 * @return int Hue.
	 */
	private static function hue( $name ) {
		return abs( crc32( strtolower( (string) $name ) ) ) % 360;
	}

	/**
	 * The wall layout: a dense grid of posts with who's posting, likes, comments and how long ago.
	 * Reels play muted as they scroll into view; new posts slide in while the page is open.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function grid( $s ) {
		$set    = self::settings();
		$tag    = self::tag( $s );
		$slides = self::slides( (int) $s['id'] );
		$own    = count( $slides );
		$slides = empty( $s['past'] ) && $set['up_fill'] ? self::fill( $slides, (int) $s['id'] ) : $slides;
		$filled = count( $slides ) > $own;
		wp_enqueue_style( 'lamtdp-social' );
		wp_enqueue_script( 'lamtdp-social' );
		$title  = LAMTDP_Look::name( 'social', '' !== $set['title'] ? $set['title'] : ( $s['past'] ? __( 'From the night', 'laminate-tour-dates-pro' ) : __( 'Going? Share it', 'laminate-tour-dates-pro' ) ) );
		$cta    = '' !== $set['cta'] ? $set['cta'] : __( 'Post yours with', 'laminate-tour-dates-pro' );
		$hero   = empty( $s['past'] ) ? $set['up_hero'] : $set['past_hero'];
		$big    = ! empty( $s['past'] ) && $set['past_big'];
		$tiles  = '';
		$seen   = array();
		$fans   = array();
		$kinds  = array(
			'photo' => 0,
			'video' => 0,
		);
		$posts  = 0;
		$latest = 0;
		foreach ( $slides as $i => $sl ) {
			if ( ! empty( $sl['group'] ) ) {
				if ( isset( $seen[ $sl['group'] ] ) ) {
					continue;
				}
				$seen[ $sl['group'] ] = 1;
			}
			++$posts;
			++$kinds[ 'photo' === $sl['type'] ? 'photo' : 'video' ];
			$by = isset( $sl['by'] ) ? (string) $sl['by'] : '';
			if ( '' !== $by ) {
				$fans[ strtolower( $by ) ] = $by;
			}
			$at     = ! empty( $sl['at'] ) ? strtotime( $sl['at'] ) : 0;
			$latest = max( $latest, $at );
			$video  = 'photo' !== $sl['type'];
			$img    = ! $video ? $sl['src'] : ( isset( $sl['poster'] ) ? $sl['poster'] : '' );
			$media  = '';
			if ( 'video' === $sl['type'] ) {
				$media = '<video src="' . esc_url( $sl['src'] ) . '"' . ( $img ? ' poster="' . esc_url( $img ) . '"' : '' ) . ' muted loop playsinline preload="none" data-autoplay></video>';
			} elseif ( $img ) {
				$media = '<img src="' . esc_url( $img ) . '" alt="" loading="lazy" decoding="async">';
			}
			$name   = ltrim( $by, '@' );
			$likes  = isset( $sl['likes'] ) ? (int) $sl['likes'] : 0;
			$chats  = isset( $sl['chats'] ) ? (int) $sl['chats'] : 0;
			$num    = isset( $sl['n'] ) ? (int) $sl['n'] : 1;
			$tiles .= '<li class="lamtdp-wl__item' . ( $posts > 24 ? ' is-later' : '' ) . ( $big && 1 === $posts ? ' is-big' : '' ) . '"><button type="button" class="lamtdp-sw__tile lamtdp-wl__tile is-' . esc_attr( $sl['net'] ) . ( $video ? ' is-video' : '' ) . '" data-i="' . esc_attr( $i ) . '" data-id="' . esc_attr( isset( $sl['id'] ) ? $sl['id'] : '' ) . '">'
				. '<span class="lamtdp-wl__media' . ( $video ? ' is-tall' : '' ) . '">' . $media
				. '<span class="lamtdp-sw__net">' . self::glyph( $sl['net'] ) . '</span>'
				. ( ! empty( $sl['from'] ) ? '<span class="lamtdp-wl__from">' . esc_html( $sl['from'] ) . '</span>' : '' )
				. ( $num > 1 ? '<span class="lamtdp-wl__many" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="7" y="7" width="13" height="13" rx="3" fill="none" stroke="currentColor" stroke-width="2"/><path d="M4 16V6a2 2 0 0 1 2-2h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>' . (int) $num . '</span>' : '' )
				. ( $video ? '<span class="lamtdp-wl__play" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5.5v13l10.5-6.5z" fill="currentColor"/></svg></span>' : '' )
				. '</span>'
				. '<span class="lamtdp-wl__foot">'
				. '<span class="lamtdp-wl__who"><i class="lamtdp-wl__av" style="--h:' . (int) self::hue( $name ) . '">' . esc_html( strtoupper( function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 1 ) : substr( $name, 0, 1 ) ) ) . '</i><b>' . esc_html( $by ? $by : __( 'Fan photo', 'laminate-tour-dates-pro' ) ) . '</b>' . ( $at ? '<time datetime="' . esc_attr( gmdate( 'c', $at ) ) . '" data-ago>' . esc_html( self::ago( $at ) ) . '</time>' : '' ) . '</span>'
				. ( '' !== trim( (string) $sl['text'] ) ? '<span class="lamtdp-wl__cap">' . esc_html( wp_trim_words( $sl['text'], 18 ) ) . '</span>' : '' )
				. ( $likes || $chats ? '<span class="lamtdp-wl__stats">' . ( $likes ? '<span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" fill="currentColor"/></svg>' . esc_html( self::short( $likes ) ) . '</span>' : '' ) . ( $chats ? '<span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 17.5V6.5A2.5 2.5 0 0 1 7.5 4h9A2.5 2.5 0 0 1 19 6.5v7a2.5 2.5 0 0 1-2.5 2.5H9z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>' . esc_html( self::short( $chats ) ) . '</span>' : '' ) . '</span>' : '' )
				. '</span>'
				. '<span class="screen-reader-text">' . esc_html( trim( $by . ' ' . wp_trim_words( $sl['text'], 12 ) ) ) . '</span></button></li>';
		}
		$faces = '';
		foreach ( array_slice( array_values( $fans ), 0, 5 ) as $k => $f ) {
			$n      = ltrim( $f, '@' );
			$faces .= '<i class="lamtdp-wl__av" style="--h:' . (int) self::hue( $n ) . ';--k:' . (int) $k . '">' . esc_html( strtoupper( function_exists( 'mb_substr' ) ? mb_substr( $n, 0, 1 ) : substr( $n, 0, 1 ) ) ) . '</i>';
		}
		$ig = 'https://www.instagram.com/explore/tags/' . rawurlencode( strtolower( $tag ) ) . '/';
		$tt = 'https://www.tiktok.com/tag/' . rawurlencode( strtolower( $tag ) );
		ob_start();
		?>
		<section class="lamtdp-sw lamtdp-wl<?php echo $slides ? '' : ' is-empty'; ?><?php echo 'masonry' === self::settings()['tiles'] ? ' lamtdp-wl--masonry' : ''; ?><?php echo $hero ? ' lamtdp-wl--past' : ''; ?><?php echo empty( $s['past'] ) ? ' lamtdp-wl--up' : ''; ?><?php echo $filled ? ' is-filled' : ''; ?><?php echo $big && $posts > 4 ? ' has-big' : ''; ?>" data-lamtdp-social data-wall data-show="<?php echo esc_attr( $s['id'] ); ?>" data-slides="<?php echo esc_attr( wp_json_encode( $slides ) ); ?>" aria-label="<?php esc_attr_e( 'Fan posts', 'laminate-tour-dates-pro' ); ?>">
			<?php if ( $hero ) : ?>
				<div class="lamtdp-wl__hero">
					<p class="lamtdp-wl__eyebrow"><span class="lamtdp-wl__dot" aria-hidden="true"></span><?php echo esc_html( empty( $s['past'] ) ? $title : implode( ' · ', array_filter( array( $title, $s['city'], $s['date'] ? lamtdp_date( $s['date'], 'j M Y' ) : '' ) ) ) ); ?></p>
					<h2 class="lamtdp-wl__big"><button type="button" class="lamtdp-sw__tag lamtdp-wl__bigtag" style="<?php echo esc_attr( self::tag_size( $tag ) ); ?>" data-tag="<?php echo esc_attr( '#' . $tag ); ?>"><b><?php echo self::tag_html( $tag ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tag_html(). ?></b><span aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 8V6.5A2.5 2.5 0 0 0 13.5 4h-7A2.5 2.5 0 0 0 4 6.5v7A2.5 2.5 0 0 0 6.5 16H8" fill="none" stroke="currentColor" stroke-width="2"/></svg></span><span class="screen-reader-text"><?php esc_html_e( 'Copy hashtag', 'laminate-tour-dates-pro' ); ?></span></button></h2>
					<div class="lamtdp-wl__herorow">
						<?php if ( $faces ) : ?>
							<span class="lamtdp-wl__faces" aria-hidden="true"><?php echo $faces; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></span>
						<?php endif; ?>
						<p class="lamtdp-wl__lede">
							<?php
							if ( $filled ) {
								/* translators: %s: city of the show */
								echo esc_html( $s['city'] ? sprintf( __( 'What fans are posting from the tour. %s is next.', 'laminate-tour-dates-pro' ), $s['city'] ) : __( 'What fans are posting from the tour.', 'laminate-tour-dates-pro' ) );
							} elseif ( $posts ) {
								$bits = array();
								if ( $kinds['photo'] ) {
									/* translators: %s: number of photos */
									$bits[] = sprintf( _n( '%s photo', '%s photos', $kinds['photo'], 'laminate-tour-dates-pro' ), '<b>' . number_format_i18n( $kinds['photo'] ) . '</b>' );
								}
								if ( $kinds['video'] ) {
									/* translators: %s: number of videos */
									$bits[] = sprintf( _n( '%s video', '%s videos', $kinds['video'], 'laminate-tour-dates-pro' ), '<b>' . number_format_i18n( $kinds['video'] ) . '</b>' );
								}
								/* translators: %s: number of fans */
								$bits[] = sprintf( _n( 'from %s fan', 'from %s fans', max( 1, count( $fans ) ), 'laminate-tour-dates-pro' ), '<b>' . number_format_i18n( max( 1, count( $fans ) ) ) . '</b>' );
								echo wp_kses( implode( ' ', array( implode( ' · ', array_slice( $bits, 0, -1 ) ), end( $bits ) ) ), array( 'b' => array() ) );
							} elseif ( empty( $s['past'] ) ) {
								esc_html_e( 'Be the first: post a photo or video with the hashtag and it will show up here.', 'laminate-tour-dates-pro' );
							} else {
								esc_html_e( 'Were you there? Post your photos and videos with the hashtag and they show up here.', 'laminate-tour-dates-pro' );
							}
							?>
						</p>
						<div class="lamtdp-sw__post">
							<a class="lamtdp-sw__go is-instagram" href="<?php echo esc_url( $ig ); ?>" target="_blank" rel="noopener" data-copy><?php echo self::glyph( 'instagram' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?><span>Instagram</span></a>
							<a class="lamtdp-sw__go is-tiktok" href="<?php echo esc_url( $tt ); ?>" target="_blank" rel="noopener" data-copy><?php echo self::glyph( 'tiktok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?><span>TikTok</span></a>
						</div>
					</div>
				</div>
			<?php else : ?>
			<div class="lamtdp-sw__head">
				<div>
					<h2 class="lamtdp-sw__title"><?php echo esc_html( $title ); ?></h2>
					<p class="lamtdp-sw__cta"><?php echo esc_html( $cta ); ?> <button type="button" class="lamtdp-sw__tag" data-tag="<?php echo esc_attr( '#' . $tag ); ?>"><b><?php echo self::tag_html( $tag ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tag_html(). ?></b><span aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 8V6.5A2.5 2.5 0 0 0 13.5 4h-7A2.5 2.5 0 0 0 4 6.5v7A2.5 2.5 0 0 0 6.5 16H8" fill="none" stroke="currentColor" stroke-width="2"/></svg></span><span class="screen-reader-text"><?php esc_html_e( 'Copy hashtag', 'laminate-tour-dates-pro' ); ?></span></button></p>
				</div>
				<div class="lamtdp-sw__post">
					<a class="lamtdp-sw__go is-instagram" href="<?php echo esc_url( $ig ); ?>" target="_blank" rel="noopener" data-copy><?php echo self::glyph( 'instagram' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?><span>Instagram</span></a>
					<a class="lamtdp-sw__go is-tiktok" href="<?php echo esc_url( $tt ); ?>" target="_blank" rel="noopener" data-copy><?php echo self::glyph( 'tiktok' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?><span>TikTok</span></a>
				</div>
			</div>
			<?php endif; ?>
			<?php if ( $tiles && ! $hero ) : ?>
				<div class="lamtdp-wl__live">
					<span class="lamtdp-wl__dot" aria-hidden="true"></span>
					<span class="lamtdp-wl__faces" aria-hidden="true"><?php echo $faces; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></span>
					<span class="lamtdp-wl__count">
						<?php
						/* translators: 1: posts, 2: fans */
						echo esc_html( sprintf( _n( '%1$s post', '%1$s posts', $posts, 'laminate-tour-dates-pro' ), number_format_i18n( $posts ) ) . ' · ' . sprintf( _n( '%s fan', '%s fans', max( 1, count( $fans ) ), 'laminate-tour-dates-pro' ), number_format_i18n( max( 1, count( $fans ) ) ) ) );
						?>
					</span>
					<?php if ( $latest ) : ?>
						<span class="lamtdp-wl__latest"><?php /* translators: %s: time, such as 4m */ printf( esc_html__( 'latest %s ago', 'laminate-tour-dates-pro' ), '<time datetime="' . esc_attr( gmdate( 'c', $latest ) ) . '" data-ago>' . esc_html( self::ago( $latest ) ) . '</time>' ); ?></span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $tiles ) : ?>
				<button type="button" class="lamtdp-wl__fresh" hidden></button>
				<ul class="lamtdp-wl__grid"><?php echo $tiles; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></ul>
				<?php if ( $posts > 24 ) : ?>
					<p class="lamtdp-wl__more-wrap"><button type="button" class="lamtd-btn lamtd-btn--line lamtdp-wl__more"><?php esc_html_e( 'See more posts', 'laminate-tour-dates-pro' ); ?></button></p>
				<?php endif; ?>
			<?php elseif ( ! $hero ) : ?>
				<p class="lamtdp-sw__none"><?php esc_html_e( 'Be the first: post a photo or video with the hashtag and it will show up here.', 'laminate-tour-dates-pro' ); ?></p>
			<?php endif; ?>
			<?php if ( $set['tiktok'] ) : ?>
				<form class="lamtdp-sw__add" data-lamtdp-social-add>
					<label><span class="screen-reader-text"><?php esc_html_e( 'TikTok link', 'laminate-tour-dates-pro' ); ?></span><input type="url" name="url" required placeholder="<?php esc_attr_e( 'Posted on TikTok? Paste the link', 'laminate-tour-dates-pro' ); ?>" inputmode="url"></label>
					<input type="text" name="website" tabindex="-1" autocomplete="off" class="lamtdp-hp" aria-hidden="true">
					<button type="submit" class="lamtd-btn lamtd-btn--line"><?php esc_html_e( 'Add', 'laminate-tour-dates-pro' ); ?></button>
					<p class="lamtdp-sw__msg" role="status"></p>
				</form>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * "4m", "3h", "2d".
	 *
	 * @param int $t Timestamp.
	 * @return string
	 */
	private static function ago( $t ) {
		$d = max( 0, time() - (int) $t );
		if ( $d < 60 ) {
			return __( 'just now', 'laminate-tour-dates-pro' );
		}
		if ( $d < HOUR_IN_SECONDS ) {
			/* translators: %d: minutes */
			return sprintf( __( '%dm', 'laminate-tour-dates-pro' ), floor( $d / 60 ) );
		}
		if ( $d < DAY_IN_SECONDS ) {
			/* translators: %d: hours */
			return sprintf( __( '%dh', 'laminate-tour-dates-pro' ), floor( $d / HOUR_IN_SECONDS ) );
		}
		/* translators: %d: days */
		return sprintf( __( '%dd', 'laminate-tour-dates-pro' ), floor( $d / DAY_IN_SECONDS ) );
	}

	/**
	 * 1234 becomes 1.2k.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function short( $n ) {
		return $n >= 10000 ? round( $n / 1000 ) . 'k' : ( $n >= 1000 ? round( $n / 1000, 1 ) . 'k' : (string) $n );
	}

	/**
	 * On past shows the wall follows the band's photos straight away (setting past_pos).
	 *
	 * @param array $parts id => HTML.
	 * @param array $s     Show.
	 * @return array
	 */
	public static function past_place( $parts, $s ) {
		if ( empty( $s['past'] ) || 'photos' !== self::settings()['past_pos'] || empty( $parts['social'] ) ) {
			return $parts;
		}
		// With the photos switched off, the wall keeps its own place.
		if ( method_exists( 'LAMTD_Settings', 'section_order' ) && ! in_array( 'photos', LAMTD_Settings::section_order( true ), true ) ) {
			return $parts;
		}
		$parts['photos'] = ( isset( $parts['photos'] ) ? $parts['photos'] : '' ) . $parts['social'];
		unset( $parts['social'] );
		return $parts;
	}

	/**
	 * Whether the wall is where fan photos go, so the band's photos stay the band's.
	 *
	 * @return bool
	 */
	public static function wall_has_fans() {
		$set = self::settings();
		if ( ! $set['on'] || ! $set['fanphotos'] ) {
			return false;
		}
		if ( method_exists( 'LAMTD_Settings', 'section_order' ) && ! in_array( 'social', LAMTD_Settings::section_order(), true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Keep fan photos out of the band's gallery when the wall shows them.
	 *
	 * @param bool  $mix Mix them in.
	 * @param array $s   Show.
	 * @return bool
	 */
	public static function fans_in_gallery( $mix, $s ) {
		return $mix && ! self::wall_has_fans();
	}

	/**
	 * Show page section.
	 *
	 * @param string $html HTML so far.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function section( $html, $s ) {
		return $html . self::wall( $s );
	}

	/**
	 * [laminate_social show="123"] (or the next show when left out).
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'show'   => 0,
				'layout' => '',
			),
			$atts,
			'laminate_social'
		);
		$id   = absint( $atts['show'] );
		if ( ! $id ) {
			$next = LAMTD_Show::query( array( 'limit' => 1 ) );
			$id   = $next ? (int) $next[0]['id'] : 0;
		}
		return $id && LAMTD_Post_Types::SHOW === get_post_type( $id ) ? '<div class="lamtd">' . self::wall( LAMTD_Show::get( $id ), sanitize_key( $atts['layout'] ) ) . '</div>' : '';
	}

	/* ---------------------------------------------------------------- Admin */

	/**
	 * Admin menu entry.
	 */
	public static function menu() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table name only, no input.
		$n     = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status = 'pending'" );
		$label = __( 'Social wall', 'laminate-tour-dates-pro' ) . ( $n ? ' <span class="awaiting-mod">' . number_format_i18n( $n ) . '</span>' : '' );
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'Social wall', 'laminate-tour-dates-pro' ), $label, 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Admin styles.
	 *
	 * @param string $hook Screen.
	 */
	public static function admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'lamtdp-admin', LAMTDP_URL . 'assets/css/admin.css', array(), LAMTDP_VERSION );
		wp_enqueue_style( 'lamtdp-import', LAMTDP_URL . 'assets/css/import.css', array( 'lamtdp-admin' ), LAMTDP_VERSION );
		wp_enqueue_style( 'lamtdp-social-admin', LAMTDP_URL . 'assets/css/social-admin.css', array( 'lamtdp-import' ), LAMTDP_VERSION );
	}

	/**
	 * Approve, hide, add a TikTok link, fetch now, save settings.
	 */
	public static function handle() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_social' );
		delete_transient( self::FILL );
		$do  = isset( $_POST['do'] ) ? sanitize_text_field( wp_unslash( $_POST['do'] ) ) : '';
		$bit = explode( ':', $do );
		$msg = 'saved';
		if ( in_array( $bit[0], array( 'approve', 'hide', 'pending' ), true ) && ! empty( $bit[1] ) ) {
			$id = absint( $bit[1] );
			$wpdb->update( self::table(), array( 'status' => 'approve' === $bit[0] ? 'approved' : ( 'hide' === $bit[0] ? 'hidden' : 'pending' ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( 'approve' === $bit[0] ) {
				self::keep( $id );
			}
			$msg = $bit[0];
		} elseif ( 'tiktok' === $do ) {
			$r   = self::add_tiktok( isset( $_POST['show'] ) ? absint( $_POST['show'] ) : 0, isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '', 'approved' );
			$msg = is_wp_error( $r ) ? 'tterr' : 'ttok';
		} elseif ( 'fetch' === $do ) {
			self::fetch_all();
			$msg = 'fetched';
		} elseif ( 'settings' === $do ) {
			$s = self::settings();
			foreach ( array( 'pattern', 'ig_user', 'ig_token', 'title', 'cta' ) as $k ) {
				$s[ $k ] = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
			}
			$s['pattern'] = '' === $s['pattern'] ? '{artist}{city}' : $s['pattern'];
			foreach ( array( 'on', 'tiktok', 'fanphotos', 'past_hero', 'past_big', 'up_hero', 'up_fill' ) as $k ) {
				$s[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1;
			}
			$s['layout']   = isset( $_POST['layout'] ) && 'rail' === $_POST['layout'] ? 'rail' : 'wall';
			$s['tiles']    = isset( $_POST['tiles'] ) && 'masonry' === $_POST['tiles'] ? 'masonry' : 'even';
			$s['past_pos'] = isset( $_POST['past_pos'] ) && 'order' === $_POST['past_pos'] ? 'order' : 'photos';
			$s['before']   = isset( $_POST['before'] ) ? min( 30, absint( $_POST['before'] ) ) : 7;
			$s['after']    = isset( $_POST['after'] ) ? min( 30, absint( $_POST['after'] ) ) : 10;
			update_option( self::OPTION, $s, false );
		}
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'msg' => $msg,
						'tab' => $tab,
					)
				),
				admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=' . self::PAGE )
			)
		);
		exit;
	}

	/**
	 * Social wall screen: approval queue, show hashtags, settings.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$set   = self::settings();
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'pending'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab   = in_array( $tab, array( 'pending', 'approved', 'hidden', 'tags', 'settings' ), true ) ? $tab : 'pending';
		$msg   = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base  = admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=' . self::PAGE );
		$tabs  = array(
			'pending'  => __( 'To approve', 'laminate-tour-dates-pro' ),
			'approved' => __( 'On the wall', 'laminate-tour-dates-pro' ),
			'hidden'   => __( 'Hidden', 'laminate-tour-dates-pro' ),
			'tags'     => __( 'Show hashtags', 'laminate-tour-dates-pro' ),
			'settings' => __( 'Settings', 'laminate-tour-dates-pro' ),
		);
		$notes = array(
			'approve' => __( 'Approved. It is on the show page now.', 'laminate-tour-dates-pro' ),
			'hide'    => __( 'Hidden from the wall.', 'laminate-tour-dates-pro' ),
			'ttok'    => __( 'TikTok added to the wall.', 'laminate-tour-dates-pro' ),
			'tterr'   => __( 'That TikTok link could not be read. Is the video public?', 'laminate-tour-dates-pro' ),
			'fetched' => __( 'Checked Instagram for new posts.', 'laminate-tour-dates-pro' ),
			'saved'   => __( 'Saved.', 'laminate-tour-dates-pro' ),
		);
		$shows = array();
		foreach ( LAMTD_Show::query( array( 'when' => 'all' ) ) as $s ) {
			$shows[ $s['id'] ] = $s;
		}
		?>
		<div class="wrap lamtdp-wrap lamtdp-im lamtdp-sa">
			<h1><?php esc_html_e( 'Social wall', 'laminate-tour-dates-pro' ); ?></h1>
			<p class="lamtdp-lede"><?php esc_html_e( 'Every show gets its own hashtag. Instagram photos, reels and carousels with it are saved here, fans can add their TikToks, and approved fan uploads join in. Nothing goes on the show page until you approve it.', 'laminate-tour-dates-pro' ); ?></p>
			<?php if ( $msg && isset( $notes[ $msg ] ) ) : ?>
				<div class="notice <?php echo 'tterr' === $msg ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $notes[ $msg ] ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper lamtdp-tabs">
				<?php foreach ( $tabs as $k => $label ) : ?>
					<?php
					$count = in_array( $k, array( 'pending', 'approved' ), true ) ? count( self::posts( 0, $k, 500 ) ) : 0;
					?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $k, $base ) ); ?>" class="nav-tab<?php echo $tab === $k ? ' nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?><?php echo $count ? ' <span class="count">(' . esc_html( number_format_i18n( $count ) ) . ')</span>' : ''; ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( in_array( $tab, array( 'pending', 'approved', 'hidden' ), true ) ) : ?>
				<?php $rows = self::posts( 0, $tab, 120 ); ?>
				<form class="lamtdp-card lamtdp-sa__addtt" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'lamtdp_social' ); ?>
					<input type="hidden" name="action" value="lamtdp_social"><input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
					<b><?php esc_html_e( 'Add a TikTok', 'laminate-tour-dates-pro' ); ?></b>
					<label class="lamtdp-named"><b><?php esc_html_e( 'Link to the TikTok', 'laminate-tour-dates-pro' ); ?></b><input type="url" name="url" placeholder="https://www.tiktok.com/@fan/video/…" required></label>
					<label class="lamtdp-named"><b><?php esc_html_e( 'Which show it’s from', 'laminate-tour-dates-pro' ); ?></b><select name="show">
						<?php foreach ( $shows as $s ) : ?>
							<option value="<?php echo esc_attr( $s['id'] ); ?>"><?php echo esc_html( wp_date( 'j M Y', LAMTD_Show::ts( $s['date'] ) ) . ' · ' . ( $s['city'] ? $s['city'] : $s['title'] ) ); ?></option>
						<?php endforeach; ?>
					</select></label>
					<button type="submit" name="do" value="tiktok" class="button"><?php esc_html_e( 'Add to the wall', 'laminate-tour-dates-pro' ); ?></button>
				</form>
				<?php if ( ! $rows ) : ?>
					<div class="lamtdp-card lamtdp-empty"><p>
					<?php
					echo esc_html(
						'pending' === $tab
							? ( $set['ig_user'] ? __( 'Nothing waiting. New Instagram posts with your show hashtags are checked every hour, and fans\' TikTok links arrive here too.', 'laminate-tour-dates-pro' ) : __( 'Nothing waiting. Connect Instagram in Settings to collect posts with your show hashtags; fans\' TikTok links arrive here too.', 'laminate-tour-dates-pro' ) )
							: __( 'Nothing here yet.', 'laminate-tour-dates-pro' )
					);
					?>
					</p></div>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'lamtdp_social' ); ?>
						<input type="hidden" name="action" value="lamtdp_social"><input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
						<ul class="lamtdp-sa__grid">
						<?php foreach ( $rows as $r ) : ?>
							<?php
							$media = json_decode( $r['media'], true );
							$media = is_array( $media ) ? $media : array();
							$local = $r['att'] ? wp_get_attachment_image_url( (int) $r['att'], 'medium_large' ) : '';
							$first = $media ? $media[0] : null;
							$show  = isset( $shows[ $r['show_id'] ] ) ? $shows[ $r['show_id'] ] : null;
							?>
							<li class="lamtdp-sa__item">
								<a class="lamtdp-sa__media" href="<?php echo esc_url( $r['link'] ); ?>" target="_blank" rel="noopener">
									<?php if ( $local || ( $first && 'photo' === $first[0] ) || $r['thumb'] ) : ?>
										<img src="<?php echo esc_url( $local ? $local : ( $first && 'photo' === $first[0] ? $first[1] : $r['thumb'] ) ); ?>" alt="" loading="lazy">
									<?php elseif ( $first ) : ?>
										<video src="<?php echo esc_url( $first[1] ); ?>#t=0.5" muted playsinline preload="metadata"></video>
									<?php else : ?>
										<span class="lamtdp-sa__nofile"><?php esc_html_e( 'Reel with licensed music: plays on Instagram', 'laminate-tour-dates-pro' ); ?></span>
									<?php endif; ?>
									<span class="lamtdp-sa__badge is-<?php echo esc_attr( $r['network'] ); ?>"><?php echo esc_html( 'tiktok' === $r['network'] ? 'TikTok' : 'Instagram' ); ?><?php echo 'carousel' === $r['kind'] ? ' · ' . esc_html( count( $media ) ) : ( 'video' === $r['kind'] ? ' · ▶' : '' ); ?></span>
								</a>
								<div class="lamtdp-sa__meta">
									<b><?php echo esc_html( $show ? ( $show['city'] ? $show['city'] : $show['title'] ) : '–' ); ?></b>
									<span><?php echo esc_html( $r['author'] ? '@' . ltrim( $r['author'], '@' ) : human_time_diff( strtotime( $r['posted'] . ' UTC' ) ) . ' ' . __( 'ago', 'laminate-tour-dates-pro' ) ); ?></span>
									<?php if ( $r['caption'] ) : ?>
										<p><?php echo esc_html( wp_trim_words( $r['caption'], 18 ) ); ?></p>
									<?php endif; ?>
								</div>
								<div class="lamtdp-sa__acts">
									<?php if ( 'approved' !== $tab ) : ?>
										<button type="submit" name="do" value="approve:<?php echo esc_attr( $r['id'] ); ?>" class="button button-primary"><?php esc_html_e( 'Approve', 'laminate-tour-dates-pro' ); ?></button>
									<?php endif; ?>
									<?php if ( 'hidden' !== $tab ) : ?>
										<button type="submit" name="do" value="hide:<?php echo esc_attr( $r['id'] ); ?>" class="button"><?php esc_html_e( 'Hide', 'laminate-tour-dates-pro' ); ?></button>
									<?php endif; ?>
								</div>
							</li>
						<?php endforeach; ?>
						</ul>
					</form>
				<?php endif; ?>

			<?php elseif ( 'tags' === $tab ) : ?>
				<div class="lamtdp-card">
					<p><?php esc_html_e( 'Hashtags come from the pattern in Settings. Change one on its show\'s edit screen. Instagram is checked for shows from a few days before to a few days after the date.', 'laminate-tour-dates-pro' ); ?></p>
					<table class="lamtdp-table">
						<thead><tr><th><?php esc_html_e( 'Show', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'Hashtag', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'On the wall', 'laminate-tour-dates-pro' ); ?></th><th></th></tr></thead>
						<tbody>
						<?php
						$live = wp_list_pluck( self::live_shows(), 'id' );
						foreach ( $shows as $s ) :
							?>
							<tr>
								<td><b><?php echo esc_html( $s['city'] ? $s['city'] : $s['title'] ); ?></b> <small class="lamtdp-in__sub"><?php echo esc_html( wp_date( 'D j M Y', LAMTD_Show::ts( $s['date'] ) ) . ' · ' . $s['title'] ); ?></small></td>
								<td><code>#<?php echo esc_html( self::tag( $s ) ); ?></code><?php echo in_array( $s['id'], $live, true ) ? ' <span class="lamtdp-pill is-running">' . esc_html__( 'Watching', 'laminate-tour-dates-pro' ) . '</span>' : ''; ?></td>
								<td><?php echo esc_html( number_format_i18n( count( self::posts( $s['id'] ) ) ) ); ?></td>
								<td><a href="<?php echo esc_url( get_edit_post_link( $s['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'laminate-tour-dates-pro' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'lamtdp_social' ); ?>
					<input type="hidden" name="action" value="lamtdp_social"><input type="hidden" name="tab" value="settings">
					<div class="lamtdp-card">
						<h2><?php esc_html_e( 'Hashtags and wall', 'laminate-tour-dates-pro' ); ?></h2>
						<div class="lamtdp-im__opts lamtdp-ms__opts">
							<label><input type="checkbox" name="on" value="1" <?php checked( $set['on'] ); ?>> <?php esc_html_e( 'Show the social wall on show pages', 'laminate-tour-dates-pro' ); ?></label>
							<label><input type="checkbox" name="tiktok" value="1" <?php checked( $set['tiktok'] ); ?>> <?php esc_html_e( 'Let fans add their TikTok links (you approve each one)', 'laminate-tour-dates-pro' ); ?></label>
							<label><input type="checkbox" name="fanphotos" value="1" <?php checked( $set['fanphotos'] ); ?>> <?php esc_html_e( 'Mix in approved fan photos from Fan uploads', 'laminate-tour-dates-pro' ); ?></label>
						</div>
						<div class="lamtdp-new__row lamtdp-mt">
							<label><?php esc_html_e( 'Hashtag pattern', 'laminate-tour-dates-pro' ); ?><input type="text" name="pattern" value="<?php echo esc_attr( $set['pattern'] ); ?>"><em>{artist} {city} {venue} {tour} {year}</em></label>
							<label><?php esc_html_e( 'Wall title', 'laminate-tour-dates-pro' ); ?><input type="text" name="title" value="<?php echo esc_attr( $set['title'] ); ?>" placeholder="<?php esc_attr_e( 'Going? Share it', 'laminate-tour-dates-pro' ); ?>"></label>
							<label><?php esc_html_e( 'Hashtag prompt', 'laminate-tour-dates-pro' ); ?><input type="text" name="cta" value="<?php echo esc_attr( $set['cta'] ); ?>" placeholder="<?php esc_attr_e( 'Post yours with', 'laminate-tour-dates-pro' ); ?>"></label>
							<label><?php esc_html_e( 'Layout', 'laminate-tour-dates-pro' ); ?><select name="layout"><option value="wall" <?php selected( $set['layout'], 'wall' ); ?>><?php esc_html_e( 'Wall: a busy grid of posts, reels play as you scroll, new posts appear live', 'laminate-tour-dates-pro' ); ?></option><option value="rail" <?php selected( $set['layout'], 'rail' ); ?>><?php esc_html_e( 'Row: one swipeable row of posts', 'laminate-tour-dates-pro' ); ?></option></select><em><?php esc_html_e( 'Per page: [laminate_social layout="rail"]', 'laminate-tour-dates-pro' ); ?></em></label>
							<label><?php esc_html_e( 'Wall tiles', 'laminate-tour-dates-pro' ); ?><select name="tiles"><option value="even" <?php selected( $set['tiles'], 'even' ); ?>><?php esc_html_e( 'Even rows: every post the same size, lined up', 'laminate-tour-dates-pro' ); ?></option><option value="masonry" <?php selected( $set['tiles'], 'masonry' ); ?>><?php esc_html_e( 'Masonry: posts keep their own shape, staggered columns', 'laminate-tour-dates-pro' ); ?></option></select></label>
						</div>
						<p class="description"><?php esc_html_e( 'Colours and fonts follow your list style (accent, gradient, buttons).', 'laminate-tour-dates-pro' ); ?></p>
					</div>
					<div class="lamtdp-card">
						<h2><?php esc_html_e( 'Past shows', 'laminate-tour-dates-pro' ); ?></h2>
						<p><?php esc_html_e( 'After a show, its wall becomes the place for everything fans posted with the show\'s hashtag. Your own photos stay in the Showcase above it (Look > After a show).', 'laminate-tour-dates-pro' ); ?></p>
						<div class="lamtdp-im__opts lamtdp-ms__opts">
							<label><input type="checkbox" name="past_hero" value="1" <?php checked( $set['past_hero'] ); ?>> <?php esc_html_e( 'Big hashtag headline on past shows', 'laminate-tour-dates-pro' ); ?></label>
							<label><input type="checkbox" name="past_big" value="1" <?php checked( $set['past_big'] ); ?>> <?php esc_html_e( 'First post shown large on past shows', 'laminate-tour-dates-pro' ); ?></label>
							<label><input type="checkbox" name="up_hero" value="1" <?php checked( $set['up_hero'] ); ?>> <?php esc_html_e( 'Big hashtag headline on upcoming shows', 'laminate-tour-dates-pro' ); ?></label>
							<label><input type="checkbox" name="up_fill" value="1" <?php checked( $set['up_fill'] ); ?>> <?php esc_html_e( 'On upcoming shows, show posts from the rest of the tour until fans post with that show’s own hashtag', 'laminate-tour-dates-pro' ); ?></label>
						</div>
						<div class="lamtdp-new__row lamtdp-mt">
							<label><?php esc_html_e( 'Where the wall goes on past shows', 'laminate-tour-dates-pro' ); ?><select name="past_pos"><option value="photos" <?php selected( $set['past_pos'], 'photos' ); ?>><?php esc_html_e( 'Straight after your photos', 'laminate-tour-dates-pro' ); ?></option><option value="order" <?php selected( $set['past_pos'], 'order' ); ?>><?php esc_html_e( 'Where it sits in Look > Layout', 'laminate-tour-dates-pro' ); ?></option></select></label>
						</div>
						<p class="description"><?php esc_html_e( 'With "Mix in approved fan photos" on, fan uploads show in the wall instead of in your photos.', 'laminate-tour-dates-pro' ); ?></p>
					</div>
					<div class="lamtdp-card">
						<h2><?php esc_html_e( 'Instagram', 'laminate-tour-dates-pro' ); ?></h2>
						<p><?php esc_html_e( 'Needs an Instagram Business or Creator account linked to a Facebook Page, and a Meta app with Instagram Public Content Access. Paste the account\'s Instagram user ID and a long-lived access token. Instagram allows 30 different hashtags a week, so only shows near their date are watched.', 'laminate-tour-dates-pro' ); ?></p>
						<div class="lamtdp-new__row">
							<label><?php esc_html_e( 'Instagram user ID', 'laminate-tour-dates-pro' ); ?><input type="text" name="ig_user" value="<?php echo esc_attr( $set['ig_user'] ); ?>" placeholder="17841400000000000"></label>
							<label><?php esc_html_e( 'Access token', 'laminate-tour-dates-pro' ); ?><input type="password" name="ig_token" value="<?php echo esc_attr( $set['ig_token'] ); ?>" autocomplete="off"></label>
							<label><?php esc_html_e( 'Days before the show', 'laminate-tour-dates-pro' ); ?><input type="number" name="before" min="0" max="30" value="<?php echo esc_attr( $set['before'] ); ?>" class="small-text"></label>
							<label><?php esc_html_e( 'Days after', 'laminate-tour-dates-pro' ); ?><input type="number" name="after" min="0" max="30" value="<?php echo esc_attr( $set['after'] ); ?>" class="small-text"></label>
						</div>
						<?php if ( ! empty( $set['last']['time'] ) ) : ?>
							<p class="description">
							<?php
							/* translators: 1: time ago, 2: new posts */
							echo esc_html( $set['last']['error'] ? $set['last']['error'] : sprintf( __( 'Last checked %1$s ago, %2$s new posts.', 'laminate-tour-dates-pro' ), human_time_diff( $set['last']['time'] ), number_format_i18n( $set['last']['new'] ) ) );
							?>
							</p>
						<?php endif; ?>
						<h2 class="lamtdp-mt"><?php esc_html_e( 'TikTok', 'laminate-tour-dates-pro' ); ?></h2>
						<p><?php esc_html_e( 'TikTok has no hashtag search for websites, so the wall asks fans to paste their TikTok link (and you can add links on the To approve tab). Videos play in TikTok\'s own player, which only loads when someone taps play.', 'laminate-tour-dates-pro' ); ?></p>
					</div>
					<p class="lamtdp-im__acts">
						<button type="submit" name="do" value="settings" class="button button-primary"><?php esc_html_e( 'Save settings', 'laminate-tour-dates-pro' ); ?></button>
						<?php if ( $set['ig_user'] && $set['ig_token'] ) : ?>
							<button type="submit" name="do" value="fetch" class="button"><?php esc_html_e( 'Check Instagram now', 'laminate-tour-dates-pro' ); ?></button>
						<?php endif; ?>
					</p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
