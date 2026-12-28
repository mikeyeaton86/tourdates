<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names built from $wpdb->prefix and fixed column or clause strings are interpolated; every value goes through $wpdb->prepare().
/**
 * Bring us to your city: fans vote for where the tour should go next.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * City votes.
 */
class LAMTDP_Votes {

	const DB_VER = 1;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_shortcode( 'laminate_city_votes', array( __CLASS__, 'shortcode' ) );
		add_filter( 'lamtd_tour_list_output', array( __CLASS__, 'list_output' ), 25, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'lamtdp_alerts_page_after', array( __CLASS__, 'admin_section' ) );
		add_action( 'admin_post_lamtdp_votes_reset', array( __CLASS__, 'reset' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'lamtdp_cities';
	}

	/**
	 * Create the table.
	 */
	public static function maybe_install() {
		if ( (int) get_option( 'lamtdp_votes_db' ) >= self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ckey varchar(120) NOT NULL,
				name varchar(120) NOT NULL,
				lat decimal(9,5) DEFAULT NULL,
				lng decimal(9,5) DEFAULT NULL,
				votes int(10) unsigned NOT NULL DEFAULT 0,
				updated datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY ckey (ckey),
				KEY votes (votes)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'lamtdp_votes_db', self::DB_VER );
	}

	/**
	 * Front-end files.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-votes', LAMTDP_URL . 'assets/css/votes.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-votes', LAMTDP_URL . 'assets/js/votes.js', array(), LAMTDP_VERSION, true );
		wp_localize_script(
			'lamtdp-votes',
			'LAMTDP_VOTES',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/' ) ),
				'i18n' => array(
					/* translators: %s: city */
					'thanks'  => __( 'Thanks! Your vote for %s is in.', 'laminate-tour-dates-pro' ),
					/* translators: %s: city */
					'alert'   => __( 'Get an email if we announce %s', 'laminate-tour-dates-pro' ),
					/* translators: %s: city */
					'voted'   => __( 'You already voted for %s today. Come back tomorrow.', 'laminate-tour-dates-pro' ),
					'city'    => __( 'Type your city first.', 'laminate-tour-dates-pro' ),
					'failed'  => __( 'That didn\'t work. Please try again.', 'laminate-tour-dates-pro' ),
					/* translators: %d: votes */
					'votes'   => _n_noop( '%d vote', '%d votes', 'laminate-tour-dates-pro' ),
					/* translators: %s: city */
					'voteFor' => __( 'Vote for %s', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * Turned on?
	 *
	 * @return bool
	 */
	private static function on() {
		return (bool) LAMTDP_Alerts::settings()['votes'];
	}

	/**
	 * How many cities the board shows, and how many more "Show more" adds.
	 *
	 * @return array [ shown, more ].
	 */
	public static function sizes() {
		$s = LAMTDP_Alerts::settings();
		return array( max( 3, min( 100, (int) $s['votes_top'] ) ), max( 0, min( 200, (int) $s['votes_more'] ) ) );
	}

	/**
	 * The board's key for a city name.
	 *
	 * @param string $name City.
	 * @return string
	 */
	private static function key( $name ) {
		$k = remove_accents( strtolower( $name ) );
		return substr( trim( preg_replace( '/[^a-z0-9]+/', '-', $k ), '-' ), 0, 120 );
	}

	/**
	 * Top cities.
	 *
	 * @param int $n How many.
	 * @return array List of { key, name, votes }.
	 */
	public static function top( $n = 6 ) {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ckey, name, votes FROM {$t} WHERE votes > 0 ORDER BY votes DESC, updated DESC LIMIT %d", $n ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		return array_map(
			function ( $r ) {
				return array(
					'key'   => $r->ckey,
					'name'  => $r->name,
					'votes' => (int) $r->votes,
				);
			},
			$rows ? $rows : array()
		);
	}

	/**
	 * Under the upcoming tour list.
	 *
	 * @param string $html List.
	 * @param array  $atts Attributes.
	 * @return string
	 */
	public static function list_output( $html, $atts ) {
		if ( ! self::on() || ( isset( $atts['votes'] ) && 'no' === $atts['votes'] ) || ( isset( $atts['when'] ) && 'past' === $atts['when'] ) ) {
			return $html;
		}
		$cls = preg_match( '/<div class="lamtd lamtd-list([^"]*)"/', $html, $m ) ? $m[1] : '';
		return LAMTDP_Look::place( $html, 'votes', self::box( $cls ) );
	}

	/**
	 * [laminate_city_votes].
	 *
	 * @return string
	 */
	public static function shortcode() {
		return self::on() ? self::box( ' ' . LAMTD_Settings::style_classes() ) : '';
	}

	/**
	 * The vote box: a city field and the leaderboard.
	 *
	 * @param string $cls Style classes.
	 * @return string
	 */
	public static function box( $cls ) {
		wp_enqueue_style( 'lamtdp-votes' );
		wp_enqueue_script( 'lamtdp-votes' );
		list( $shown, $more ) = self::sizes();
		$top                  = self::top( $shown + $more );
		$max                  = $top ? max( 1, $top[0]['votes'] ) : 1;
		$uid                  = 'lamtdp-v' . wp_rand( 100, 99999 );
		$out                  = '<div class="lamtd lamtdp-votes-wrap' . esc_attr( $cls ) . '"><section class="lamtdp-votes" data-lamtdp-votes aria-labelledby="' . esc_attr( $uid ) . '-h">';
		$out                 .= '<div class="lamtdp-votes__text"><span class="lamtdp-votes__pin" aria-hidden="true"></span><div><h2 class="lamtdp-votes__t" id="' . esc_attr( $uid ) . '-h">' . esc_html( LAMTDP_Look::name( 'votes', __( 'Bring us to your city', 'laminate-tour-dates-pro' ) ) ) . '</h2><p class="lamtdp-votes__s">' . esc_html__( 'Not playing near you? Vote for your city. The more votes, the more likely we come.', 'laminate-tour-dates-pro' ) . '</p></div></div>';
		$out                 .= '<form class="lamtdp-votes__form" novalidate><label class="screen-reader-text" for="' . esc_attr( $uid ) . '-c">' . esc_html__( 'Your city', 'laminate-tour-dates-pro' ) . '</label><input id="' . esc_attr( $uid ) . '-c" class="lamtd-input" name="city" maxlength="80" autocomplete="address-level2" placeholder="' . esc_attr__( 'Your city', 'laminate-tour-dates-pro' ) . '" required><button class="lamtd-btn" type="submit">' . esc_html__( 'Vote', 'laminate-tour-dates-pro' ) . '</button></form>';
		$out                 .= '<p class="lamtdp-votes__msg" data-msg role="status" aria-live="polite"></p>';
		$out                 .= '<ol class="lamtdp-votes__board" data-board data-max="' . esc_attr( $max ) . '" data-shown="' . esc_attr( $shown ) . '">';
		foreach ( $top as $i => $c ) {
			$out .= self::item( $c, $max, $i, $i >= $shown );
		}
		$out  .= '</ol>';
		$extra = max( 0, count( $top ) - $shown );
		/* translators: %d: number of cities */
		$out .= '<p class="lamtdp-votes__more"' . ( $extra ? '' : ' hidden' ) . '><button type="button" class="lamtd-btn lamtd-btn--line" data-more data-label="' . esc_attr__( 'Show %d more cities', 'laminate-tour-dates-pro' ) . '" data-less="' . esc_attr__( 'Show the top cities only', 'laminate-tour-dates-pro' ) . '">' . esc_html( sprintf( _n( 'Show %d more city', 'Show %d more cities', $extra, 'laminate-tour-dates-pro' ), $extra ) ) . '</button></p>';
		$out .= '</section></div>';
		return $out;
	}

	/**
	 * One leaderboard row.
	 *
	 * @param array $c   City.
	 * @param int   $max Top votes.
	 * @param int   $i   Place.
	 * @param bool  $later Hidden until "Show more".
	 * @return string
	 */
	private static function item( $c, $max, $i, $later = false ) {
		/* translators: %d: votes */
		$n = sprintf( _n( '%d vote', '%d votes', $c['votes'], 'laminate-tour-dates-pro' ), $c['votes'] );
		/* translators: %s: city */
		$vf = sprintf( __( 'Vote for %s', 'laminate-tour-dates-pro' ), $c['name'] );
		return '<li' . ( $later ? ' class="is-more"' : '' ) . ' data-key="' . esc_attr( $c['key'] ) . '" data-votes="' . esc_attr( $c['votes'] ) . '" style="--w:' . esc_attr( round( 100 * $c['votes'] / $max, 1 ) ) . '%;--i:' . (int) $i . '"><span class="lamtdp-votes__bar" aria-hidden="true"></span><b>' . esc_html( $c['name'] ) . '</b><em data-n>' . esc_html( $n ) . '</em><button type="button" class="lamtdp-votes__plus" data-name="' . esc_attr( $c['name'] ) . '" aria-label="' . esc_attr( $vf ) . '">+1</button></li>';
	}

	/**
	 * REST route.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/vote',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'vote' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * A vote. One per city per visitor per day (by a hash, no IP is kept).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function vote( $req ) {
		global $wpdb;
		if ( ! self::on() ) {
			return new WP_Error( 'lamtdp_off', __( 'Voting is switched off.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		$name = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $req->get_param( 'city' ) ) ) );
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 80 ) : substr( $name, 0, 80 );
		$key  = self::key( $name );
		if ( strlen( $key ) < 2 ) {
			return new WP_Error( 'lamtdp_city', __( 'Type your city first.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$who  = substr( wp_hash( $ip . '|' . ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' ) ), 0, 16 );
		$rl   = 'lamtdp_rl_vote_' . $who;
		$used = (int) get_transient( $rl );
		if ( $used >= 10 ) {
			return new WP_Error( 'lamtdp_slow_down', __( 'Please wait a little before voting again.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
		}
		set_transient( $rl, $used + 1, HOUR_IN_SECONDS );
		$t    = self::table();
		$row  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE ckey = %s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$once = 'lamtdp_vote_' . substr( md5( $who . $key ), 0, 20 );
		$dup  = (bool) get_transient( $once );
		if ( ! $row ) {
			// The first vote names the city as the fan typed it, tidied up.
			$label = function_exists( 'mb_convert_case' ) ? mb_convert_case( $name, MB_CASE_TITLE, 'UTF-8' ) : ucwords( $name );
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t,
				array(
					'ckey'    => $key,
					'name'    => $label,
					'votes'   => 0,
					'updated' => current_time( 'mysql', true ),
				)
			);
			$hit = LAMTDP_Map::geocode( $name );
			if ( $hit ) {
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$t,
					array(
						'lat' => $hit[0],
						'lng' => $hit[1],
					),
					array( 'ckey' => $key )
				); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE ckey = %s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		}
		if ( ! $dup ) {
			set_transient( $once, 1, DAY_IN_SECONDS );
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET votes = votes + 1, updated = %s WHERE ckey = %s", current_time( 'mysql', true ), $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		}
		$votes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT votes FROM {$t} WHERE ckey = %s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		return rest_ensure_response(
			array(
				'key'   => $key,
				'name'  => $row ? $row->name : $name,
				'votes' => $votes,
				'again' => $dup,
				'top'   => self::top( array_sum( self::sizes() ) ),
			)
		);
	}

	/**
	 * Votes on the Fans & alerts screen.
	 */
	public static function admin_section() {
		$top = self::top( 100 );
		?>
		<div class="lamtdp-card" data-lamtd-key="votes" data-lamtd-tab="<?php esc_attr_e( 'City votes', 'laminate-tour-dates-pro' ); ?>">
			<h2><?php esc_html_e( 'City votes', 'laminate-tour-dates-pro' ); ?></h2>
			<?php if ( $top ) : ?>
				<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'City', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'Votes', 'laminate-tour-dates-pro' ); ?></th></tr></thead><tbody>
				<?php foreach ( $top as $c ) : ?>
					<tr><td><?php echo esc_html( $c['name'] ); ?></td><td><?php echo esc_html( number_format_i18n( $c['votes'] ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:10px">
					<input type="hidden" name="action" value="lamtdp_votes_reset">
					<?php wp_nonce_field( 'lamtdp_votes_reset' ); ?>
					<button class="button" data-lamtd-ask="<?php esc_attr_e( 'Clear every city vote?', 'laminate-tour-dates-pro' ); ?>" data-lamtd-text="<?php esc_attr_e( 'This can\'t be undone.', 'laminate-tour-dates-pro' ); ?>"><?php esc_html_e( 'Clear votes', 'laminate-tour-dates-pro' ); ?></button>
				</form>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'No votes yet. Fans vote under your tour list.', 'laminate-tour-dates-pro' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Clear all votes.
	 */
	public static function reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_votes_reset' );
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . self::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		wp_safe_redirect( LAMTDP_Alerts::url() );
		exit;
	}
}
