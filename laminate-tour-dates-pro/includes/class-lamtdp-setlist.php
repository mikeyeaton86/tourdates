<?php
/**
 * Set list voting: fans pick the songs they most want to hear at a show.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Song votes.
 */
class LAMTDP_Setlist {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 20 );
		LAMTDP_Sections::add( 'songvote', __( 'Pick the songs voting (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'section' ), 'top', 40 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-setlist', LAMTDP_URL . 'assets/css/setlist.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-setlist', LAMTDP_URL . 'assets/js/setlist.js', array(), LAMTDP_VERSION, true );
		wp_localize_script(
			'lamtdp-setlist',
			'LAMTDP_SETLIST',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/' ) ),
				'i18n' => array(
					/* translators: 1: picked, 2: allowed */
					'count'  => __( '%1$d of %2$d picked', 'laminate-tour-dates-pro' ),
					'thanks' => __( 'Thanks! Your picks are in.', 'laminate-tour-dates-pro' ),
					'hidden' => __( 'Thanks! Your picks are in. We\'ll see you there.', 'laminate-tour-dates-pro' ),
					'full'   => __( 'That\'s all your picks. Tap one to swap it.', 'laminate-tour-dates-pro' ),
					'failed' => __( 'That didn\'t go through. Please try again.', 'laminate-tour-dates-pro' ),
					/* translators: %d: votes */
					'votes'  => _n_noop( '%d vote', '%d votes', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * Is voting switched on?
	 *
	 * @return bool
	 */
	private static function on() {
		return (bool) LAMTDP_Alerts::settings()['sv'];
	}

	/**
	 * A song's key.
	 *
	 * @param string $name Song.
	 * @return string
	 */
	private static function key( $name ) {
		return substr( md5( strtolower( trim( $name ) ) ), 0, 10 );
	}

	/**
	 * The songs fans can vote for at a show: key => name.
	 *
	 * @param int $id Show.
	 * @return array
	 */
	public static function songs( $id ) {
		$own = (string) get_post_meta( $id, '_lamtdp_sv_songs', true );
		$raw = '' !== trim( $own ) ? $own : (string) LAMTDP_Alerts::settings()['sv_songs'];
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && count( $out ) < 60 ) {
				$out[ self::key( $line ) ] = $line;
			}
		}
		return $out;
	}

	/**
	 * Is voting open for this show? It closes when doors open (or at show time).
	 *
	 * @param array $s Show.
	 * @return bool
	 */
	private static function open( $s ) {
		// Some callers pass only part of a show: fill the gaps so nothing warns.
		$s = wp_parse_args(
			(array) $s,
			array(
				'id'     => 0,
				'date'   => '',
				'time'   => '',
				'doors'  => '',
				'past'   => false,
				'status' => '',
			)
		);
		if ( ! self::on() || $s['past'] || 'cancelled' === $s['status'] || get_post_meta( $s['id'], '_lamtdp_sv_off', true ) ) {
			return false;
		}
		$t = LAMTD_Show::ts( $s['date'], $s['doors'] ? $s['doors'] : ( $s['time'] ? $s['time'] : '18:00' ) );
		return ! $t || time() < $t;
	}

	/**
	 * Results, most votes first.
	 *
	 * @param int $id Show.
	 * @return array { list: [{key,name,votes,pct}], total }
	 */
	public static function results( $id ) {
		$songs  = self::songs( $id );
		$counts = get_post_meta( $id, '_lamtdp_sv', true );
		$counts = is_array( $counts ) ? $counts : array();
		$fans   = (int) get_post_meta( $id, '_lamtdp_sv_fans', true );
		$list   = array();
		foreach ( $songs as $k => $name ) {
			$v      = isset( $counts[ $k ] ) ? (int) $counts[ $k ] : 0;
			$list[] = array(
				'key'   => $k,
				'name'  => $name,
				'votes' => $v,
				'pct'   => $fans ? (int) round( 100 * $v / $fans ) : 0,
			);
		}
		usort(
			$list,
			function ( $a, $b ) {
				return $b['votes'] - $a['votes'];
			}
		);
		return array(
			'list'  => $list,
			'total' => $fans,
		);
	}

	/* ---------------------------------------------------------------- Admin */

	/**
	 * The box on the show screen.
	 */
	public static function meta_box() {
		add_meta_box( 'lamtdp-setlist', __( 'Set list vote', 'laminate-tour-dates-pro' ), array( __CLASS__, 'meta_box_html' ), LAMTD_Post_Types::SHOW, 'side' );
	}

	/**
	 * Box contents: switch, songs, results.
	 *
	 * @param WP_Post $post Show.
	 */
	public static function meta_box_html( $post ) {
		wp_nonce_field( 'lamtdp_sv', 'lamtdp_sv_nonce' );
		$r = self::results( $post->ID );
		?>
		<p><label><input type="checkbox" name="lamtdp_sv_off" value="1" <?php checked( (bool) get_post_meta( $post->ID, '_lamtdp_sv_off', true ) ); ?>> <?php esc_html_e( 'No song vote for this show', 'laminate-tour-dates-pro' ); ?></label></p>
		<p><label for="lamtdp_sv_songs"><?php esc_html_e( 'Songs for this show only (leave empty to use the list in Fans > On your pages)', 'laminate-tour-dates-pro' ); ?></label>
		<textarea id="lamtdp_sv_songs" name="lamtdp_sv_songs" rows="5" class="widefat"><?php echo esc_textarea( (string) get_post_meta( $post->ID, '_lamtdp_sv_songs', true ) ); ?></textarea></p>
		<?php if ( $r['total'] ) : ?>
			<p><strong>
			<?php
			/* translators: %d: fans */
			echo esc_html( sprintf( _n( '%d fan voted', '%d fans voted', $r['total'], 'laminate-tour-dates-pro' ), $r['total'] ) );
			?>
			</strong></p>
			<ol>
				<?php foreach ( array_slice( $r['list'], 0, 10 ) as $song ) : ?>
					<li><?php echo esc_html( $song['name'] ); ?> <span class="description"><?php echo esc_html( $song['pct'] . '%' ); ?></span></li>
				<?php endforeach; ?>
			</ol>
			<p><label><input type="checkbox" name="lamtdp_sv_reset" value="1"> <?php esc_html_e( 'Clear the votes when I save', 'laminate-tour-dates-pro' ); ?></label></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No votes yet. Voting closes when doors open.', 'laminate-tour-dates-pro' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save the box.
	 *
	 * @param int $post_id Show.
	 */
	public static function save( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ! isset( $_POST['lamtdp_sv_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['lamtdp_sv_nonce'] ) ), 'lamtdp_sv' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$songs = isset( $_POST['lamtdp_sv_songs'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lamtdp_sv_songs'] ) ) : '';
		if ( '' !== trim( $songs ) ) {
			update_post_meta( $post_id, '_lamtdp_sv_songs', $songs );
		} else {
			delete_post_meta( $post_id, '_lamtdp_sv_songs' );
		}
		if ( empty( $_POST['lamtdp_sv_off'] ) ) {
			delete_post_meta( $post_id, '_lamtdp_sv_off' );
		} else {
			update_post_meta( $post_id, '_lamtdp_sv_off', 1 );
		}
		if ( ! empty( $_POST['lamtdp_sv_reset'] ) ) {
			delete_post_meta( $post_id, '_lamtdp_sv' );
			delete_post_meta( $post_id, '_lamtdp_sv_fans' );
		}
	}

	/* ---------------------------------------------------------------- Fans */

	/**
	 * The vote on the show page.
	 *
	 * @param string $html Earlier sections.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function section( $html, $s ) {
		$songs = self::songs( (int) $s['id'] );
		if ( count( $songs ) < 2 || ! self::open( $s ) ) {
			return $html;
		}
		wp_enqueue_style( 'lamtdp-setlist' );
		wp_enqueue_script( 'lamtdp-setlist' );
		$set   = LAMTDP_Alerts::settings();
		$picks = min( count( $songs ) - 1, max( 1, (int) $set['sv_picks'] ) );
		$id    = (int) $s['id'];
		$res   = $set['sv_live'] ? self::results( $id ) : null;
		$out   = '<section class="lamtdp-sv" id="lamtdp-setlist" data-lamtdp-setlist data-show="' . $id . '" data-picks="' . (int) $picks . '"' . ( $res ? ' data-results="' . esc_attr( wp_json_encode( $res ) ) . '"' : '' ) . ' aria-labelledby="lamtdp-sv-' . $id . '">';
		$out  .= '<div class="lamtdp-sv__head"><h2 class="lamtdp-sv__h" id="lamtdp-sv-' . $id . '">' . esc_html( LAMTDP_Look::name( 'songvote', __( 'Pick the songs', 'laminate-tour-dates-pro' ) ) ) . '</h2>';
		/* translators: %d: number of songs */
		$out .= '<p class="lamtdp-sv__s">' . esc_html( sprintf( _n( 'Which song do you most want to hear at this show? Pick %d.', 'Which songs do you most want to hear at this show? Pick up to %d.', $picks, 'laminate-tour-dates-pro' ), $picks ) ) . '</p></div>';
		$out .= '<form class="lamtdp-sv__form"><fieldset><legend class="screen-reader-text">' . esc_html__( 'Songs', 'laminate-tour-dates-pro' ) . '</legend><div class="lamtdp-sv__songs">';
		$i    = 0;
		foreach ( $songs as $k => $name ) {
			$out .= '<label class="lamtdp-sv__song" style="--i:' . (int) $i . '"><input type="checkbox" name="songs[]" value="' . esc_attr( $k ) . '"><span>' . esc_html( $name ) . '</span></label>';
			++$i;
		}
		$out .= '</div></fieldset>';
		/* translators: 1: picked, 2: allowed */
		$out .= '<div class="lamtdp-sv__bar"><p class="lamtdp-sv__count" data-count aria-live="polite">' . esc_html( sprintf( __( '%1$d of %2$d picked', 'laminate-tour-dates-pro' ), 0, $picks ) ) . '</p><button class="lamtd-btn" type="submit" disabled>' . esc_html__( 'Send my picks', 'laminate-tour-dates-pro' ) . '</button></div>';
		$out .= '<p class="lamtdp-sv__msg" data-msg role="status"></p></form>';
		$out .= '<ol class="lamtdp-sv__results" data-results-list hidden></ol>';
		$out .= '</section>';
		return $html . $out;
	}

	/**
	 * REST route.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/setlist',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'vote' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'laminate-pro/v1',
			'/setlist/one',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'vote_one' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Can fans vote for this song at this show? Returns the song's vote key, or ''.
	 *
	 * @param array  $s    Show.
	 * @param string $name Song name.
	 * @return string
	 */
	public static function votable( $s, $name ) {
		if ( ! $s || ! self::open( $s ) ) {
			return '';
		}
		$k = self::key( $name );
		return isset( self::songs( (int) $s['id'] )[ $k ] ) ? $k : '';
	}

	/**
	 * One vote for one song, from the Songbook. Each visitor can vote once per song per show,
	 * on top of (and counted with) their picks on the show page.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function vote_one( $req ) {
		$id   = absint( $req->get_param( 'show' ) );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || LAMTD_Post_Types::SHOW !== $post->post_type || 'publish' !== $post->post_status ) {
			return new WP_Error( 'lamtdp_show', __( 'That show could not be found.', 'laminate-tour-dates-pro' ), array( 'status' => 404 ) );
		}
		$s = LAMTD_Show::get( $post );
		if ( ! self::open( $s ) ) {
			return new WP_Error( 'lamtdp_closed', __( 'Voting for this show has closed.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		$k = sanitize_key( (string) $req->get_param( 'song' ) );
		if ( ! isset( self::songs( $id )[ $k ] ) ) {
			return new WP_Error( 'lamtdp_pick', __( 'Fans can\'t vote for that song at this show.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$who = substr( md5( wp_hash( $ip . '|' . $ua ) . '|' . $id ), 0, 20 );
		// No more than 30 single votes an hour from one address.
		$rl = 'lamtdp_svr_' . substr( md5( wp_hash( $ip ) ), 0, 16 );
		$n  = (int) get_transient( $rl );
		if ( $n >= 30 ) {
			return new WP_Error( 'lamtdp_slow_down', __( 'Please wait a little before voting again.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
		}
		set_transient( $rl, $n + 1, HOUR_IN_SECONDS );
		$once = 'lamtdp_sv1_' . substr( md5( $who . '|' . $k ), 0, 20 );
		$dup  = (bool) get_transient( $once );
		if ( ! $dup ) {
			$counts       = get_post_meta( $id, '_lamtdp_sv', true );
			$counts       = is_array( $counts ) ? $counts : array();
			$counts[ $k ] = ( isset( $counts[ $k ] ) ? (int) $counts[ $k ] : 0 ) + 1;
			update_post_meta( $id, '_lamtdp_sv', $counts );
			// Count this visitor as one voter for the show, once.
			if ( ! get_transient( 'lamtdp_sv_' . $who ) && ! get_transient( 'lamtdp_svw_' . $who ) ) {
				update_post_meta( $id, '_lamtdp_sv_fans', (int) get_post_meta( $id, '_lamtdp_sv_fans', true ) + 1 );
				set_transient( 'lamtdp_svw_' . $who, 1, 30 * DAY_IN_SECONDS );
			}
			set_transient( $once, 1, 30 * DAY_IN_SECONDS );
			LAMTDP_Songbook::flush();
		}
		$res = self::results( $id );
		$pct = 0;
		foreach ( $res['list'] as $row ) {
			if ( $row['key'] === $k ) {
				$pct = $row['pct'];
			}
		}
		return rest_ensure_response(
			array(
				'again' => $dup,
				'pct'   => $pct,
			)
		);
	}

	/**
	 * A fan's picks. One set of picks per show per visitor (by a hash, no IP is kept).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function vote( $req ) {
		$id   = absint( $req->get_param( 'show' ) );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || LAMTD_Post_Types::SHOW !== $post->post_type || 'publish' !== $post->post_status ) {
			return new WP_Error( 'lamtdp_show', __( 'That show could not be found.', 'laminate-tour-dates-pro' ), array( 'status' => 404 ) );
		}
		$s = LAMTD_Show::get( $post );
		if ( ! self::open( $s ) ) {
			return new WP_Error( 'lamtdp_closed', __( 'Voting for this show has closed.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		$songs = self::songs( $id );
		$set   = LAMTDP_Alerts::settings();
		$max   = min( count( $songs ) - 1, max( 1, (int) $set['sv_picks'] ) );
		$picks = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $req->get_param( 'songs' ) ) ) ) );
		$picks = array_slice( array_values( array_intersect( $picks, array_keys( $songs ) ) ), 0, $max );
		if ( ! $picks ) {
			return new WP_Error( 'lamtdp_pick', __( 'Pick at least one song.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$once = 'lamtdp_sv_' . substr( md5( wp_hash( $ip . '|' . $ua ) . '|' . $id ), 0, 20 );
		$dup  = (bool) get_transient( $once );
		if ( ! $dup ) {
			$counts = get_post_meta( $id, '_lamtdp_sv', true );
			$counts = is_array( $counts ) ? $counts : array();
			foreach ( $picks as $k ) {
				$counts[ $k ] = ( isset( $counts[ $k ] ) ? (int) $counts[ $k ] : 0 ) + 1;
			}
			update_post_meta( $id, '_lamtdp_sv', $counts );
			$who = substr( md5( wp_hash( $ip . '|' . $ua ) . '|' . $id ), 0, 20 );
			if ( ! get_transient( 'lamtdp_svw_' . $who ) ) {
				update_post_meta( $id, '_lamtdp_sv_fans', (int) get_post_meta( $id, '_lamtdp_sv_fans', true ) + 1 );
			}
			set_transient( $once, 1, 30 * DAY_IN_SECONDS );
			LAMTDP_Songbook::flush();
		}
		return rest_ensure_response(
			array(
				'again'   => $dup,
				'picks'   => $picks,
				'results' => $set['sv_live'] ? self::results( $id ) : null,
			)
		);
	}
}
