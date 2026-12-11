<?php
/**
 * Sample content for the Pro demo pages, so none of them open empty:
 * giveaways, social wall posts, city votes, a sample squad and past-show photos.
 *
 * Everything made here is marked, so "Reset the demo tour" removes it again.
 * The photos are Adobe Stock (free tier) crowd shots bundled in assets/demo; the
 * fan names and handles are made up.
 *
 * @package GoboSite
 */

defined( 'ABSPATH' ) || exit;

const GOBOSITE_SEED = 'gobosite_seed';

/**
 * The demo photos, added to the media library once.
 *
 * @return int[] Attachment IDs, by file name.
 */
function gobosite_demo_media() {
	$seed = get_option( GOBOSITE_SEED, array() );
	$have = isset( $seed['media'] ) && is_array( $seed['media'] ) ? $seed['media'] : array();
	$out  = array();
	require_once ABSPATH . 'wp-admin/includes/image.php';
	foreach ( glob( GOBOSITE_DIR . '/assets/demo/*.jpg' ) as $file ) {
		$name = basename( $file, '.jpg' );
		if ( ! empty( $have[ $name ] ) && 'attachment' === get_post_type( $have[ $name ] ) ) {
			$out[ $name ] = (int) $have[ $name ];
			continue;
		}
		$up = wp_upload_bits( 'gobo-demo-' . $name . '.jpg', null, file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled file.
		if ( ! empty( $up['error'] ) ) {
			continue;
		}
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Gobo demo ' . $name,
				'post_status'    => 'inherit',
			),
			$up['file']
		);
		if ( ! $att || is_wp_error( $att ) ) {
			continue;
		}
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
		update_post_meta( $att, '_gobosite_demo', 1 );
		$out[ $name ] = (int) $att;
	}
	$seed['media'] = $out;
	update_option( GOBOSITE_SEED, $seed, false );
	return $out;
}

/**
 * Upcoming shows, soonest first.
 *
 * @param int $n How many.
 * @return array Shows.
 */
function gobosite_next_shows( $n ) {
	return class_exists( 'GOBOTD_Show' ) ? GOBOTD_Show::query( array( 'limit' => $n ) ) : array();
}

/**
 * Fill the demo pages.
 *
 * @param callable $say Progress line.
 */
function gobosite_seed_demo( $say ) {
	global $wpdb;
	$seed  = get_option( GOBOSITE_SEED, array() );
	$media = gobosite_demo_media();
	$pics  = array_values( $media );
	$next  = gobosite_next_shows( 3 );

	// The sample band's name, so hashtags and sign-up text say Paper Satellites and not the site title.
	if ( class_exists( 'GOBOTD_Settings' ) ) {
		$set = get_option( GOBOTD_Settings::OPTION, array() );
		$set = is_array( $set ) ? $set : array();
		if ( empty( $set['artist'] ) || get_bloginfo( 'name' ) === $set['artist'] ) {
			$set['artist'] = 'Paper Satellites';
			remove_all_filters( 'sanitize_option_' . GOBOTD_Settings::OPTION );
			update_option( GOBOTD_Settings::OPTION, $set );
			$say( 'Set the artist name to Paper Satellites.' );
		}
	}

	// Past shows: three photos each, with made-up photographer handles.
	$past = get_posts(
		array(
			'post_type'      => 'gobotd_show',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_gobosite_demo', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);
	if ( $pics && $past ) {
		$handles = array( 'lenswithlou', 'nightshift.photo', 'pitlightsjo' );
		$n       = 0;
		foreach ( $past as $i => $sid ) {
			if ( get_post_meta( $sid, '_gobotd_gallery', true ) ) {
				continue;
			}
			$ids = array();
			for ( $k = 0; $k < 3; $k++ ) {
				$ids[] = $pics[ ( $i * 3 + $k ) % count( $pics ) ];
			}
			update_post_meta( $sid, '_gobotd_gallery', implode( ',', $ids ) );
			++$n;
		}
		foreach ( $pics as $j => $att ) {
			update_post_meta( $att, '_gobotd_ig', $handles[ $j % 3 ] );
		}
		if ( $n ) {
			$say( "Added photos to $n past shows." );
		}
	}

	// Giveaways: three open, one already drawn.
	if ( class_exists( 'GOBOTDP_Giveaways' ) && empty( $seed['give'] ) ) {
		GOBOTDP_Giveaways::maybe_install();
		$first = isset( $next[0] ) ? $next[0] : null;
		$third = isset( $next[2] ) ? $next[2] : $first;
		$list  = array(
			array( 'Two tickets and a meet and greet', 'Win a pair of tickets, then come backstage after the show to meet the band and get your tour programme signed.', $first, 9, 1, 'fan-3', 'Which song do you want to hear live?', 214 ),
			array( 'Signed vinyl LP', 'The new album on heavyweight vinyl, signed by all four of us. Three winners, posted anywhere in the world.', null, 16, 3, 'fan-6', '', 486 ),
			array( 'Watch soundcheck from the side of the stage', 'Come in early, watch soundcheck from the wings and pick one song for the encore.', $third, 21, 1, 'fan-5', '', 97 ),
			array( 'Tour poster bundle', 'All three screen-printed tour posters, numbered and signed.', null, -6, 2, 'fan-7', '', 352 ),
		);
		$made = array();
		foreach ( $list as $g ) {
			$id = wp_insert_post(
				array(
					'post_type'    => GOBOTDP_Giveaways::CPT,
					'post_status'  => 'publish',
					'post_title'   => $g[0],
					'post_content' => $g[1],
				)
			);
			if ( ! $id || is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, '_gobotdp_show', $g[2] ? (int) $g[2]['id'] : 0 );
			update_post_meta( $id, '_gobotdp_closes', wp_date( 'Y-m-d 20:00', time() + $g[3] * DAY_IN_SECONDS ) );
			update_post_meta( $id, '_gobotdp_winners', $g[4] );
			if ( $g[6] ) {
				update_post_meta( $id, '_gobotdp_question', $g[6] );
			}
			if ( $g[3] < 0 ) {
				update_post_meta( $id, '_gobotdp_drawn', gmdate( 'Y-m-d H:i:s', time() + $g[3] * DAY_IN_SECONDS ) );
			}
			if ( ! empty( $media[ $g[5] ] ) ) {
				set_post_thumbnail( $id, $media[ $g[5] ] );
			}
			update_post_meta( $id, '_gobosite_demo', 1 );
			// Entry counts. The addresses use the reserved .invalid domain, so no email can ever reach them.
			$t = $wpdb->prefix . 'gobotdp_entries';
			for ( $e = 1; $e <= $g[7]; $e++ ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$t,
					array(
						'give_id' => $id,
						'name'    => 'Demo fan',
						'email'   => "demo-$id-$e@example.invalid",
						'status'  => 'demo',
						'created' => gmdate( 'Y-m-d H:i:s', time() - $e * 600 ),
					)
				);
			}
			$made[] = (int) $id;
		}
		$seed['give'] = $made;
		$say( 'Added ' . count( $made ) . ' giveaways.' );
	}

	// Social wall: approved Instagram-style posts on the next three shows (the page shows the next one).
	if ( class_exists( 'GOBOTDP_Social' ) && $pics && $next ) {
		GOBOTDP_Social::install();
		$t     = $wpdb->prefix . 'gobotdp_social';
		$posts = array(
			array( 'fan-1', 'mara.sees.bands', 'Phones up for Half Light. Every single one of us.' ),
			array( 'fan-6', 'jonnyonthebarrier', 'Confetti in my hair until next week and I am not complaining' ),
			array( 'fan-2', 'sofia.loud', 'Three hours early and worth every minute' ),
			array( 'fan-5', 'thatgiglife_', 'Best crowd of the whole tour, no contest' ),
			array( 'fan-4', 'ellie.frontrow', 'When the lights hit during the encore' ),
			array( 'fan-8', 'gigdiaries.tom', 'Filmed the whole of Runaway Signal, sorry to the person behind me' ),
			array( 'fan-3', 'kai.and.the.crowd', 'Hands up if you lost your voice' ),
			array( 'fan-7', 'nora.goes.out', 'Still buzzing. Same time next year?' ),
		);
		$n = 0;
		foreach ( $next as $s => $show ) {
			foreach ( $posts as $i => $p ) {
				if ( empty( $media[ $p[0] ] ) ) {
					continue;
				}
				$ok = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare(
						"INSERT IGNORE INTO {$t} (show_id, network, ext_id, kind, media, thumb, link, author, caption, posted, status, att, created) VALUES (%d, 'instagram', %s, 'photo', %s, '', 'https://www.instagram.com/', %s, %s, %s, 'approved', %d, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						(int) $show['id'],
						'gobo-demo-' . (int) $show['id'] . '-' . $i,
						wp_json_encode( array( array( 'photo', (string) wp_get_attachment_image_url( $media[ $p[0] ], 'large' ) ) ) ),
						$p[1],
						$p[2],
						gmdate( 'Y-m-d H:i:s', time() - ( $i + 1 ) * 3700 ),
						$media[ $p[0] ],
						gmdate( 'Y-m-d H:i:s' )
					)
				);
				$n += (int) $ok;
			}
		}
		if ( $n ) {
			$say( "Added $n social wall posts." );
		}
	}

	// City votes.
	if ( class_exists( 'GOBOTDP_Votes' ) && empty( $seed['votes'] ) ) {
		$t      = $wpdb->prefix . 'gobotdp_cities';
		$cities = array(
			'glasgow'     => array( 'Glasgow', 412 ),
			'mexico-city' => array( 'Mexico City', 377 ),
			'melbourne'   => array( 'Melbourne', 341 ),
			'dublin'      => array( 'Dublin', 288 ),
			'chicago'     => array( 'Chicago', 254 ),
			'lisbon'      => array( 'Lisbon', 197 ),
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $cities as $key => $c ) {
				$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (ckey, name, votes, updated) VALUES (%s, %s, %d, %s)", $key, $c[0], $c[1], gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			$seed['votes'] = array_keys( $cities );
			$say( 'Added city votes.' );
		}
	}

	// A sample squad with people and a chat, opened from a link on the Squads page.
	if ( class_exists( 'GOBOTDP_Squads' ) && empty( $seed['squad'] ) && $next ) {
		$sq = $wpdb->prefix . 'gobotdp_squads';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sq ) ) === $sq ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$now  = gmdate( 'Y-m-d H:i:s' );
			$code = 'gobodemo' . strtolower( wp_generate_password( 4, false ) );
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$sq,
				array(
					'show_id' => (int) $next[0]['id'],
					'code'    => $code,
					'name'    => 'Front row or bust',
					'created' => $now,
					'active'  => $now,
				)
			);
			$squad  = (int) $wpdb->insert_id;
			$people = array( array( 'Maya', 320, 1, 1 ), array( 'Jonny', 200, 1, 0 ), array( 'Priya', 40, 0, 0 ), array( 'Sam', 140, 1, 0 ) );
			$pid    = array();
			foreach ( $people as $p ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prefix . 'gobotdp_squad_people',
					array(
						'squad_id' => $squad,
						'name'     => $p[0],
						'token'    => hash( 'sha256', wp_generate_password( 32, true, true ) ),
						'hue'      => $p[1],
						'tickets'  => $p[2],
						'owner'    => $p[3],
						'joined'   => $now,
					)
				);
				$pid[] = (int) $wpdb->insert_id;
			}
			$chat = array(
				array( 0, 'Tickets are in! Section A, as close as we could get' ),
				array( 1, 'Legend. Meet at the pub on the corner at 6?' ),
				array( 3, 'I\'m in. Bringing the light-up sign' ),
				array( 2, 'Still hunting a ticket, will check the waitlist tonight' ),
				array( 0, 'Fingers crossed! Doors at 7, so 6 works' ),
			);
			foreach ( $chat as $k => $m ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prefix . 'gobotdp_squad_msgs',
					array(
						'squad_id'  => $squad,
						'person_id' => $pid[ $m[0] ],
						'body'      => $m[1],
						'created'   => gmdate( 'Y-m-d H:i:s', time() - ( count( $chat ) - $k ) * 1800 ),
					)
				);
			}
			$seed['squad'] = array(
				'id'   => $squad,
				'code' => $code,
				'show' => (int) $next[0]['id'],
			);
			$say( 'Added a sample squad.' );
		}
	}

	update_option( GOBOSITE_SEED, $seed, false );
}

/**
 * Remove what gobosite_seed_demo() made.
 */
function gobosite_unseed_demo() {
	global $wpdb;
	$seed = get_option( GOBOSITE_SEED, array() );
	foreach ( isset( $seed['give'] ) ? (array) $seed['give'] : array() as $id ) {
		$wpdb->delete( $wpdb->prefix . 'gobotdp_entries', array( 'give_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_delete_post( (int) $id, true );
	}
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'gobotdp_social' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->prefix}gobotdp_social WHERE ext_id LIKE 'gobo-demo-%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	foreach ( isset( $seed['votes'] ) ? (array) $seed['votes'] : array() as $key ) {
		$wpdb->delete( $wpdb->prefix . 'gobotdp_cities', array( 'ckey' => $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	if ( ! empty( $seed['squad']['id'] ) ) {
		$id = (int) $seed['squad']['id'];
		$wpdb->delete( $wpdb->prefix . 'gobotdp_squad_msgs', array( 'squad_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->prefix . 'gobotdp_squad_people', array( 'squad_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->prefix . 'gobotdp_squads', array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	// Keep the photos in the media library; they are reused on the next setup.
	update_option( GOBOSITE_SEED, array( 'media' => isset( $seed['media'] ) ? $seed['media'] : array() ), false );
}

/**
 * [gobosite_sample_squad]: a link that opens the sample squad.
 */
add_shortcode(
	'gobosite_sample_squad',
	function () {
		$seed = get_option( GOBOSITE_SEED, array() );
		if ( empty( $seed['squad']['code'] ) ) {
			return '';
		}
		$url = add_query_arg( 'squad', $seed['squad']['code'], get_permalink() );
		return '<p class="gs-sample-squad"><a class="gs-btn gs-btn--line" href="' . esc_url( $url ) . '">' . esc_html__( 'Peek inside a sample squad', 'gobo-site' ) . '</a></p>';
	}
);
