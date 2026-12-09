<?php
/**
 * One-click sample tour, so a new install (or a Live Preview) looks real straight away.
 * Everything it adds is marked, so "Remove sample tour" takes away only sample content.
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sample content loader.
 */
class GOBOTD_Sample {

	const MARK   = '_gobotd_sample';
	const OPTION = 'gobotd_sample';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_gobotd_sample_load', array( __CLASS__, 'handle_load' ) );
		add_action( 'admin_post_gobotd_sample_remove', array( __CLASS__, 'handle_remove' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Whether sample content is installed.
	 *
	 * @return bool
	 */
	public static function loaded() {
		return (bool) get_option( self::OPTION );
	}

	/**
	 * Load / remove buttons (used on the settings page and in the empty-list notice).
	 *
	 * @return string
	 */
	public static function buttons() {
		if ( self::loaded() ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=gobotd_sample_remove' ), 'gobotd_sample_remove' );
			return '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Remove sample tour', 'gobo-tour-dates' ) . '</a>';
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=gobotd_sample_load' ), 'gobotd_sample_load' );
		return '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Load sample tour', 'gobo-tour-dates' ) . '</a>';
	}

	/**
	 * Notice on the shows list when there are no shows yet, or after loading / removing.
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || GOBOTD_Post_Types::SHOW !== $screen->post_type || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$done = isset( $_GET['gobotd_sample'] ) ? sanitize_key( wp_unslash( $_GET['gobotd_sample'] ) ) : '';
		if ( 'loaded' === $done ) {
			$page = get_option( self::OPTION );
			$link = ! empty( $page['page'] ) ? ' <a href="' . esc_url( get_permalink( $page['page'] ) ) . '">' . esc_html__( 'See the tour page', 'gobo-tour-dates' ) . '</a>' : '';
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Sample tour added: shows, a festival and merch for the band Paper Satellites.', 'gobo-tour-dates' ) . wp_kses_post( $link ) . '</p></div>';
			return;
		}
		if ( 'removed' === $done ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Sample tour removed. Your own shows were not touched.', 'gobo-tour-dates' ) . '</p></div>';
			return;
		}
		if ( 'edit' !== $screen->base || self::loaded() ) {
			return;
		}
		$count = wp_count_posts( GOBOTD_Post_Types::SHOW );
		if ( (int) $count->publish + (int) $count->draft + (int) $count->future > 0 ) {
			return;
		}
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'New to Gobo?', 'gobo-tour-dates' ) . '</strong> ' . esc_html__( 'Load a sample tour to see how everything looks, then remove it in one click when you add your own dates.', 'gobo-tour-dates' ) . '</p><p>' . self::buttons() . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in buttons().
	}

	/**
	 * Load request.
	 */
	public static function handle_load() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'gobo-tour-dates' ) );
		}
		check_admin_referer( 'gobotd_sample_load' );
		self::load();
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW . '&gobotd_sample=loaded' ) );
		exit;
	}

	/**
	 * Remove request.
	 */
	public static function handle_remove() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'gobo-tour-dates' ) );
		}
		check_admin_referer( 'gobotd_sample_remove' );
		self::remove();
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW . '&gobotd_sample=removed' ) );
		exit;
	}

	/**
	 * Add the sample tour. Dates are always in the future, relative to today.
	 *
	 * @return array Created ids.
	 */
	public static function load() {
		if ( self::loaded() ) {
			return get_option( self::OPTION );
		}
		$made = array(
			'posts' => array(),
			'terms' => array(),
			'page'  => 0,
		);

		$tours = array(
			'paper-satellites-skyline' => array( __( 'Skyline World Tour', 'gobo-tour-dates' ), __( 'Stadiums', 'gobo-tour-dates' ), '#FFC93C' ),
			'paper-satellites-upclose' => array( __( 'Up Close', 'gobo-tour-dates' ), __( 'Intimate theatres', 'gobo-tour-dates' ), '#4CC9F0' ),
		);
		$tid   = array();
		foreach ( $tours as $slug => $t ) {
			$term = term_exists( $slug, GOBOTD_Post_Types::TOUR );
			if ( ! $term ) {
				$term = wp_insert_term( $t[0], GOBOTD_Post_Types::TOUR, array( 'slug' => $slug ) );
				if ( is_wp_error( $term ) ) {
					continue;
				}
				$made['terms'][] = (int) $term['term_id'];
				update_term_meta( (int) $term['term_id'], self::MARK, 1 );
			}
			$tid[ $slug ] = (int) $term['term_id'];
			update_term_meta( $tid[ $slug ], 'gobotd_subtitle', $t[1] );
			update_term_meta( $tid[ $slug ], 'gobotd_color', $t[2] );
		}

		$d = function ( $days ) {
			return gmdate( 'Y-m-d', strtotime( '+' . (int) $days . ' days', current_time( 'timestamp' ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local date wanted.
		};
		// venue, tour, type, start, end, play, city, country, region, status, left, price, from, size, access, age, other play days.
		$shows  = array(
			array( 'Wembley Stadium', 'skyline', 'show', 40, 0, 0, 'London', 'UK', 'eu', 'near', 8, '£85', 85, 'stadium', array( 'stepfree', 'captions' ), 'all' ),
			array( 'Croke Park', 'skyline', 'show', 44, 0, 0, 'Dublin', 'IE', 'eu', 'on', 0, '€79', 68, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Olympiastadion', 'skyline', 'show', 52, 0, 0, 'Berlin', 'DE', 'eu', 'out', 0, '€79', 68, 'stadium', array( 'stepfree', 'bsl' ), 'all' ),
			array( 'Summer Sound Festival', '', 'festival', 70, 73, 72, 'Somerset', 'UK', 'eu', 'on', 0, '', 0, 'outdoor', array( 'stepfree' ), 'all', array( 73 ) ),
			array( 'Royal Albert Hall', 'upclose', 'show', 90, 0, 0, 'London', 'UK', 'eu', 'pre', 0, '£45', 45, 'theatre', array( 'stepfree', 'captions' ), 'all' ),
			array( 'Massey Hall', 'upclose', 'show', 120, 0, 0, 'Toronto', 'CA', 'na', 'soon', 0, '', 0, 'theatre', array( 'relaxed' ), '14' ),
			array( 'Brixton Academy', '', 'show', -30, 0, 0, 'London', 'UK', 'eu', 'out', 0, '£40', 40, 'club', array(), '14' ),
		);
		$fields = GOBOTD_Post_Types::fields();
		foreach ( $shows as $s ) {
			$id = wp_insert_post(
				array(
					'post_type'    => GOBOTD_Post_Types::SHOW,
					'post_status'  => 'publish',
					'post_title'   => $s[0],
					'post_content' => __( 'This is a sample show from Gobo. Edit it, or remove the whole sample tour from Gobo > Settings.', 'gobo-tour-dates' ),
				)
			);
			if ( ! $id || is_wp_error( $id ) ) {
				continue;
			}
			$fest = 'festival' === $s[2];
			$meta = array(
				'type'       => $s[2],
				'date'       => $d( $s[3] ),
				'end_date'   => $fest ? $d( $s[4] ) : '',
				'play_date'  => $fest ? $d( $s[5] ) : '',
				'play_more'  => $fest && ! empty( $s[16] ) ? array_map( $d, (array) $s[16] ) : array(),
				'city'       => $s[6],
				'country'    => $s[7],
				'region'     => $s[8],
				'status'     => $s[9],
				'left'       => $s[10],
				'price'      => $s[11],
				'price_from' => $s[12],
				'size'       => $s[13],
				'access'     => $s[14],
				'age'        => $s[15],
				'ticket_url' => 'https://example.com/tickets',
				'doors'      => $fest ? '' : '18:00',
				'time'       => $fest ? '' : '19:30',
				'stage'      => $fest ? __( 'Main stage', 'gobo-tour-dates' ) : '',
			);
			if ( 'soon' === $s[9] ) {
				$meta['onsale'] = gmdate( 'Y-m-d\T10:00', strtotime( '+5 days', current_time( 'timestamp' ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local date wanted.
			}
			if ( $s[3] < 0 ) {
				$meta['setlist'] = "Static Bloom\nParallel Lines\nNorthern Sky\nEncore\nPaper Satellites";
			}
			foreach ( $meta as $k => $v ) {
				update_post_meta( $id, '_gobotd_' . $k, GOBOTD_Post_Types::sanitize( $v, $fields[ $k ] ) );
			}
			update_post_meta( $id, self::MARK, 1 );
			if ( $s[1] && isset( $tid[ 'paper-satellites-' . $s[1] ] ) ) {
				wp_set_object_terms( $id, array( $tid[ 'paper-satellites-' . $s[1] ] ), GOBOTD_Post_Types::TOUR );
			}
			$made['posts'][] = (int) $id;
		}

		$merch = array(
			array( __( 'Skyline tour tee', 'gobo-tour-dates' ), '30', '40', __( 'Tour exclusive', 'gobo-tour-dates' ), 'tee' ),
			array( __( 'Logo hoodie', 'gobo-tour-dates' ), '55', '', '', 'hoodie' ),
			array( __( 'Signed vinyl LP', 'gobo-tour-dates' ), '28', '35', __( 'Limited', 'gobo-tour-dates' ), 'vinyl' ),
			array( __( 'Tour poster', 'gobo-tour-dates' ), '15', '', '', 'poster' ),
		);
		foreach ( $merch as $i => $m ) {
			$id = wp_insert_post(
				array(
					'post_type'   => GOBOTD_Merch::TYPE,
					'post_status' => 'publish',
					'post_title'  => $m[0],
					'menu_order'  => $i,
				)
			);
			if ( ! $id || is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, '_gobotd_price', $m[1] );
			update_post_meta( $id, '_gobotd_was', $m[2] );
			update_post_meta( $id, '_gobotd_label', $m[3] );
			update_post_meta( $id, '_gobotd_url', 'https://example.com/shop' );
			update_post_meta( $id, self::MARK, 1 );
			$made['posts'][] = (int) $id;
			$att             = self::image( $m[4], $id );
			if ( $att ) {
				set_post_thumbnail( $id, $att );
				$made['posts'][] = $att;
			}
		}

		$page = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Tour (sample)', 'gobo-tour-dates' ),
				'post_content' => "<!-- wp:gobo/tour-dates /-->\n\n<!-- wp:gobo/merch /-->",
			)
		);
		if ( $page && ! is_wp_error( $page ) ) {
			update_post_meta( $page, self::MARK, 1 );
			$made['posts'][] = (int) $page;
			$made['page']    = (int) $page;
		}

		update_option( self::OPTION, $made, false );
		return $made;
	}

	/**
	 * Copy a bundled sample image into the media library.
	 *
	 * @param string $name   File name without extension.
	 * @param int    $owner  Post the image belongs to.
	 * @return int Attachment id, or 0.
	 */
	private static function image( $name, $owner ) {
		$file = GOBOTD_DIR . 'assets/sample/' . $name . '.jpg';
		if ( ! file_exists( $file ) ) {
			return 0;
		}
		$up = wp_upload_bits( 'gobo-sample-' . $name . '.jpg', null, file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
		if ( ! empty( $up['error'] ) ) {
			return 0;
		}
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => $name,
				'post_status'    => 'inherit',
			),
			$up['file'],
			$owner
		);
		if ( ! $att || is_wp_error( $att ) ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
		update_post_meta( $att, self::MARK, 1 );
		return (int) $att;
	}

	/**
	 * Remove everything the sample added, and nothing else.
	 */
	public static function remove() {
		$made = get_option( self::OPTION );
		if ( is_array( $made ) ) {
			foreach ( (array) $made['posts'] as $id ) {
				if ( get_post_meta( $id, self::MARK, true ) ) {
					if ( 'attachment' === get_post_type( $id ) ) {
						wp_delete_attachment( $id, true );
					} else {
						wp_delete_post( $id, true );
					}
				}
			}
			foreach ( (array) $made['terms'] as $tid ) {
				if ( get_term_meta( $tid, self::MARK, true ) ) {
					wp_delete_term( $tid, GOBOTD_Post_Types::TOUR );
				}
			}
		}
		delete_option( self::OPTION );
	}
}
