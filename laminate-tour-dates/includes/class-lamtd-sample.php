<?php
/**
 * One-click sample tour, so a new install (or a Live Preview) looks real straight away.
 * Everything it adds is marked, so "Remove sample tour" takes away only sample content.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sample content loader.
 */
class LAMTD_Sample {

	const MARK   = '_lamtd_sample';
	const OPTION = 'lamtd_sample';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_lamtd_sample_load', array( __CLASS__, 'handle_load' ) );
		add_action( 'admin_post_lamtd_sample_remove', array( __CLASS__, 'handle_remove' ) );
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
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=lamtd_sample_remove' ), 'lamtd_sample_remove' );
			return '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Remove sample tour', 'laminate-tour-dates' ) . '</a>';
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=lamtd_sample_load' ), 'lamtd_sample_load' );
		return '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Load sample tour', 'laminate-tour-dates' ) . '</a>';
	}

	/**
	 * Notice on the shows list when there are no shows yet, or after loading / removing.
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || LAMTD_Post_Types::SHOW !== $screen->post_type || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$done = isset( $_GET['lamtd_sample'] ) ? sanitize_key( wp_unslash( $_GET['lamtd_sample'] ) ) : '';
		if ( 'loaded' === $done ) {
			$page = get_option( self::OPTION );
			$link = ! empty( $page['page'] ) ? ' <a href="' . esc_url( get_permalink( $page['page'] ) ) . '">' . esc_html__( 'See the tour page', 'laminate-tour-dates' ) . '</a>' : '';
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Sample tour added: shows, a festival and merch for the band Paper Satellites.', 'laminate-tour-dates' ) . wp_kses_post( $link ) . '</p></div>';
			return;
		}
		if ( 'removed' === $done ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Sample tour removed. Your own shows were not touched.', 'laminate-tour-dates' ) . '</p></div>';
			return;
		}
		if ( 'edit' !== $screen->base || self::loaded() ) {
			return;
		}
		$count = wp_count_posts( LAMTD_Post_Types::SHOW );
		if ( (int) $count->publish + (int) $count->draft + (int) $count->future > 0 ) {
			return;
		}
		LAMTD_Kses::out( '<div class="notice notice-info"><p><strong>' . esc_html__( 'New to Laminate?', 'laminate-tour-dates' ) . '</strong> ' . esc_html__( 'Load a sample tour to see how everything looks, then remove it in one click when you add your own dates.', 'laminate-tour-dates' ) . '</p><p>' . self::buttons() . '</p></div>' );
	}

	/**
	 * Load request.
	 */
	public static function handle_load() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates' ) );
		}
		check_admin_referer( 'lamtd_sample_load' );
		self::load();
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&all_posts=1&lamtd_sample=loaded' ) );
		exit;
	}

	/**
	 * Remove request.
	 */
	public static function handle_remove() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates' ) );
		}
		check_admin_referer( 'lamtd_sample_remove' );
		self::remove();
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&all_posts=1&lamtd_sample=removed' ) );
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
			'paper-satellites-skyline' => array( __( 'Skyline World Tour', 'laminate-tour-dates' ), __( 'Stadiums', 'laminate-tour-dates' ), '#FFC93C' ),
			'paper-satellites-upclose' => array( __( 'Up Close', 'laminate-tour-dates' ), __( 'Intimate theatres', 'laminate-tour-dates' ), '#4CC9F0' ),
		);
		$tid   = array();
		foreach ( $tours as $slug => $t ) {
			$term = term_exists( $slug, LAMTD_Post_Types::TOUR );
			if ( ! $term ) {
				$term = wp_insert_term( $t[0], LAMTD_Post_Types::TOUR, array( 'slug' => $slug ) );
				if ( is_wp_error( $term ) ) {
					continue;
				}
				$made['terms'][] = (int) $term['term_id'];
				update_term_meta( (int) $term['term_id'], self::MARK, 1 );
			}
			$tid[ $slug ] = (int) $term['term_id'];
			update_term_meta( $tid[ $slug ], 'lamtd_subtitle', $t[1] );
			update_term_meta( $tid[ $slug ], 'lamtd_color', $t[2] );
		}

		$d = function ( $days ) {
			return gmdate( 'Y-m-d', strtotime( sprintf( '%+d days', (int) $days ), current_time( 'timestamp' ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local date wanted.
		};
		// venue, tour, type, start, end, play, city, country, region, status, left, price, from, size, access, age, other play days.
		$shows  = array(
			array( 'Wembley Stadium', 'skyline', 'show', 40, 0, 0, 'London', 'UK', 'eu', 'near', 8, '£85', 85, 'stadium', array( 'stepfree', 'captions' ), 'all' ),
			array( 'Croke Park', 'skyline', 'show', 44, 0, 0, 'Dublin', 'IE', 'eu', 'on', 0, '€79', 68, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Olympiastadion', 'skyline', 'show', 52, 0, 0, 'Berlin', 'DE', 'eu', 'out', 0, '€79', 68, 'stadium', array( 'stepfree', 'bsl' ), 'all' ),
			array( 'Summer Sound Festival', '', 'festival', 70, 73, 72, 'Somerset', 'UK', 'eu', 'on', 0, '', 0, 'outdoor', array( 'stepfree' ), 'all', array( 73 ) ),
			array( 'Royal Albert Hall', 'upclose', 'show', 90, 0, 0, 'London', 'UK', 'eu', 'pre', 0, '£45', 45, 'theatre', array( 'stepfree', 'captions' ), 'all' ),
			array( 'Massey Hall', 'upclose', 'show', 120, 0, 0, 'Toronto', 'CA', 'na', 'soon', 0, '', 0, 'theatre', array( 'relaxed' ), '14' ),
			array( 'SoFi Stadium', 'skyline', 'show', 135, 0, 0, 'Los Angeles', 'US', 'na', 'on', 0, '$95', 75, 'stadium', array( 'stepfree', 'captions' ), 'all' ),
			array( 'Foro Sol', 'skyline', 'show', 142, 0, 0, 'Mexico City', 'MX', 'la', 'on', 0, 'MX$1,800', 78, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Allianz Parque', 'skyline', 'show', 150, 0, 0, 'São Paulo', 'BR', 'la', 'near', 12, 'R$450', 70, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Estadio River Plate', 'skyline', 'show', 155, 0, 0, 'Buenos Aires', 'AR', 'la', 'pre', 0, '', 0, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'DHL Stadium', 'skyline', 'show', 168, 0, 0, 'Cape Town', 'ZA', 'af', 'soon', 0, '', 0, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Tokyo Dome', 'skyline', 'show', 182, 0, 0, 'Tokyo', 'JP', 'as', 'on', 0, '¥14,000', 72, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'National Stadium', 'skyline', 'show', 188, 0, 0, 'Singapore', 'SG', 'as', 'on', 0, 'S$148', 85, 'stadium', array( 'stepfree', 'captions' ), 'all' ),
			array( 'Accor Stadium', 'skyline', 'show', 196, 0, 0, 'Sydney', 'AU', 'oc', 'near', 6, 'A$129', 66, 'stadium', array( 'stepfree', 'captions' ), 'all' ),
			array( 'Eden Park', 'skyline', 'show', 201, 0, 0, 'Auckland', 'NZ', 'oc', 'on', 0, 'NZ$119', 54, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Accor Arena', 'skyline', 'show', 31, 0, 0, 'Paris', 'FR', 'eu', 'on', 0, '€75', 64, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Ziggo Dome', 'skyline', 'show', 34, 0, 0, 'Amsterdam', 'NL', 'eu', 'on', 0, '€72', 61, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Palau Sant Jordi', 'skyline', 'show', 37, 0, 0, 'Barcelona', 'ES', 'eu', 'near', 9, '€69', 59, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Unipol Forum', 'skyline', 'show', 40, 0, 0, 'Milan', 'IT', 'eu', 'on', 0, '€69', 59, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Tele2 Arena', 'skyline', 'show', 43, 0, 0, 'Stockholm', 'SE', 'eu', 'out', 0, 'SEK 895', 66, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Royal Arena', 'skyline', 'show', 46, 0, 0, 'Copenhagen', 'DK', 'eu', 'on', 0, 'DKK 595', 68, 'arena', array( 'stepfree' ), 'all' ),
			array( 'O2 Arena', 'skyline', 'show', 49, 0, 0, 'Prague', 'CZ', 'eu', 'pre', 0, '', 0, 'arena', array( 'stepfree' ), 'all' ),
			array( 'AO Arena', 'skyline', 'show', 52, 0, 0, 'Manchester', 'UK', 'eu', 'on', 0, '£65', 65, 'arena', array( 'stepfree' ), 'all' ),
			array( 'OVO Hydro', 'skyline', 'show', 55, 0, 0, 'Glasgow', 'UK', 'eu', 'soon', 0, '', 0, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Madison Square Garden', 'skyline', 'show', 100, 0, 0, 'New York', 'US', 'na', 'on', 0, '$89', 70, 'arena', array( 'stepfree' ), 'all' ),
			array( 'United Center', 'skyline', 'show', 103, 0, 0, 'Chicago', 'US', 'na', 'on', 0, '$79', 62, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Chase Center', 'skyline', 'show', 106, 0, 0, 'San Francisco', 'US', 'na', 'near', 9, '$85', 67, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Climate Pledge Arena', 'skyline', 'show', 109, 0, 0, 'Seattle', 'US', 'na', 'on', 0, '$79', 62, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Red Rocks Amphitheatre', 'skyline', 'show', 112, 0, 0, 'Morrison, CO', 'US', 'na', 'out', 0, '$99', 78, 'outdoor', array( 'stepfree' ), 'all' ),
			array( 'Moody Center', 'skyline', 'show', 115, 0, 0, 'Austin', 'US', 'na', 'on', 0, '$75', 59, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Scotiabank Arena', 'skyline', 'show', 118, 0, 0, 'Toronto', 'CA', 'na', 'pre', 0, '', 0, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Rogers Arena', 'skyline', 'show', 121, 0, 0, 'Vancouver', 'CA', 'na', 'on', 0, 'C$95', 54, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Bell Centre', 'skyline', 'show', 124, 0, 0, 'Montreal', 'CA', 'na', 'soon', 0, '', 0, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Scotiabank Saddledome', 'skyline', 'show', 127, 0, 0, 'Calgary', 'CA', 'na', 'on', 0, 'C$85', 48, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Canadian Tire Centre', 'skyline', 'show', 130, 0, 0, 'Ottawa', 'CA', 'na', 'on', 0, 'C$79', 45, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Rogers Place', 'skyline', 'show', 133, 0, 0, 'Edmonton', 'CA', 'na', 'near', 9, 'C$85', 48, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Movistar Arena', 'skyline', 'show', 140, 0, 0, 'Santiago', 'CL', 'la', 'on', 0, 'CLP 79,000', 70, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Estadio El Campín', 'skyline', 'show', 143, 0, 0, 'Bogotá', 'CO', 'la', 'out', 0, 'COP 320,000', 64, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Farmasi Arena', 'skyline', 'show', 146, 0, 0, 'Rio de Janeiro', 'BR', 'la', 'on', 0, 'R$390', 61, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Coca-Cola Dome', 'skyline', 'show', 160, 0, 0, 'Johannesburg', 'ZA', 'af', 'pre', 0, '', 0, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Eko Convention Centre', 'skyline', 'show', 163, 0, 0, 'Lagos', 'NG', 'af', 'on', 0, '₦85,000', 45, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Gocheok Sky Dome', 'skyline', 'show', 175, 0, 0, 'Seoul', 'KR', 'as', 'soon', 0, '', 0, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Impact Arena', 'skyline', 'show', 178, 0, 0, 'Bangkok', 'TH', 'as', 'on', 0, '฿3,500', 77, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Jio World Garden', 'skyline', 'show', 181, 0, 0, 'Mumbai', 'IN', 'as', 'on', 0, '₹6,500', 61, 'outdoor', array( 'stepfree' ), 'all' ),
			array( 'Kai Tak Stadium', 'skyline', 'show', 184, 0, 0, 'Hong Kong', 'HK', 'as', 'near', 9, 'HK$880', 86, 'stadium', array( 'stepfree' ), 'all' ),
			array( 'Rod Laver Arena', 'skyline', 'show', 192, 0, 0, 'Melbourne', 'AU', 'oc', 'on', 0, 'A$119', 61, 'arena', array( 'stepfree' ), 'all' ),
			array( 'RAC Arena', 'skyline', 'show', 195, 0, 0, 'Perth', 'AU', 'oc', 'out', 0, 'A$109', 56, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Brisbane Entertainment Centre', 'skyline', 'show', 198, 0, 0, 'Brisbane', 'AU', 'oc', 'on', 0, 'A$109', 56, 'arena', array( 'stepfree' ), 'all' ),
			array( 'Brixton Academy', '', 'show', -30, 0, 0, 'London', 'UK', 'eu', 'out', 0, '£40', 40, 'club', array(), '14' ),
		);
		// venue => extra fields, so the list shows a few notices and a badge in the artist's own words.
		$extras = array(
			'Ziggo Dome'            => array( 'notice' => 'demand' ),
			'Palau Sant Jordi'      => array(
				'near_mode' => 'text',
				'near_text' => __( 'Almost gone', 'laminate-tour-dates' ),
				'near_fill' => 90,
			),
			'Unipol Forum'          => array(
				'notice'    => 'bigger',
				'old_venue' => 'Alcatraz',
			),
			'Croke Park'            => array( 'notice' => 'added' ),
			'Royal Arena'           => array(
				'notice'      => 'rescheduled',
				'old_date'    => $d( 12 ),
				'notice_note' => __( 'Original tickets are still valid', 'laminate-tour-dates' ),
			),
			'Royal Albert Hall'     => array( 'notice' => 'home' ),
			'Madison Square Garden' => array( 'notice' => 'guest' ),
			'Moody Center'          => array(
				'status'      => 'cancelled',
				'notice_note' => __( 'Refunds from your ticket seller', 'laminate-tour-dates' ),
			),
			'Eden Park'             => array( 'notice' => 'last' ),
		);
		$fields = LAMTD_Post_Types::fields();
		foreach ( $shows as $s ) {
			$id = wp_insert_post(
				array(
					'post_type'    => LAMTD_Post_Types::SHOW,
					'post_status'  => 'publish',
					'post_title'   => $s[0],
					'post_content' => __( 'This is a sample show from Laminate. Edit it, or remove the whole sample tour from Laminate > Settings.', 'laminate-tour-dates' ),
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
				'stage'      => $fest ? __( 'Main stage', 'laminate-tour-dates' ) : '',
			);
			if ( 'soon' === $s[9] ) {
				$meta['onsale'] = gmdate( 'Y-m-d\T10:00', strtotime( '+5 days', current_time( 'timestamp' ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local date wanted.
			}
			if ( $s[3] < 0 ) {
				$meta['setlist'] = "Static Bloom\nParallel Lines\nNorthern Sky\nEncore\nPaper Satellites";
			}
			if ( ! $fest ) {
				$meta['running'] = array(
					array(
						'time' => '18:00',
						'name' => __( 'Doors', 'laminate-tour-dates' ),
						'kind' => 'info',
					),
					array(
						'time' => '19:30',
						'name' => 'Nova Lane',
						'note' => __( 'Support', 'laminate-tour-dates' ),
						'url'  => 'https://example.com/nova-lane',
					),
					array(
						'time' => '20:45',
						'name' => 'Paper Satellites',
					),
					array(
						'time' => '22:45',
						'name' => __( 'Curfew', 'laminate-tour-dates' ),
						'kind' => 'info',
					),
				);
			}
			$meta = array_merge( $meta, isset( $extras[ $s[0] ] ) ? $extras[ $s[0] ] : array() );
			foreach ( $meta as $k => $v ) {
				update_post_meta( $id, '_lamtd_' . $k, LAMTD_Post_Types::sanitize( $v, $fields[ $k ] ) );
			}
			update_post_meta( $id, self::MARK, 1 );
			if ( $s[1] && isset( $tid[ 'paper-satellites-' . $s[1] ] ) ) {
				wp_set_object_terms( $id, array( $tid[ 'paper-satellites-' . $s[1] ] ), LAMTD_Post_Types::TOUR );
			}
			$made['posts'][] = (int) $id;
		}

		$merch = array(
			array( __( 'Skyline tour tee', 'laminate-tour-dates' ), '30', '40', __( 'Tour exclusive', 'laminate-tour-dates' ), 'tee' ),
			array( __( 'Logo hoodie', 'laminate-tour-dates' ), '55', '', '', 'hoodie' ),
			array( __( 'Signed vinyl LP', 'laminate-tour-dates' ), '28', '35', __( 'Limited', 'laminate-tour-dates' ), 'vinyl' ),
			array( __( 'Tour poster', 'laminate-tour-dates' ), '15', '', '', 'poster' ),
		);
		foreach ( $merch as $i => $m ) {
			$id = wp_insert_post(
				array(
					'post_type'   => LAMTD_Merch::TYPE,
					'post_status' => 'publish',
					'post_title'  => $m[0],
					'menu_order'  => $i,
				)
			);
			if ( ! $id || is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, '_lamtd_price', $m[1] );
			update_post_meta( $id, '_lamtd_was', $m[2] );
			update_post_meta( $id, '_lamtd_label', $m[3] );
			update_post_meta( $id, '_lamtd_url', 'https://example.com/shop' );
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
				'post_title'   => __( 'Tour (sample)', 'laminate-tour-dates' ),
				'post_content' => "<!-- wp:laminate/tour-dates /-->\n\n<!-- wp:laminate/merch /-->",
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
		$file = LAMTD_DIR . 'assets/sample/' . $name . '.jpg';
		if ( ! file_exists( $file ) ) {
			return 0;
		}
		$up = wp_upload_bits( 'laminate-sample-' . $name . '.jpg', null, file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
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
		if ( function_exists( 'wp_generate_attachment_metadata' ) ) { // Loaded by admin-post.php, where the sample is added.
			wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
		}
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
					wp_delete_term( $tid, LAMTD_Post_Types::TOUR );
				}
			}
		}
		delete_option( self::OPTION );
	}
}
