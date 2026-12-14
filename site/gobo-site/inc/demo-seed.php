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
	foreach ( array_merge( glob( GOBOSITE_DIR . '/assets/demo/*.jpg' ), glob( GOBOSITE_DIR . '/assets/demo/*.mp4' ) ) as $file ) {
		$ext  = pathinfo( $file, PATHINFO_EXTENSION );
		$name = basename( $file, '.' . $ext ) . ( 'mp4' === $ext ? '-mp4' : '' );
		if ( ! empty( $have[ $name ] ) && 'attachment' === get_post_type( $have[ $name ] ) ) {
			$out[ $name ] = (int) $have[ $name ];
			continue;
		}
		$up = wp_upload_bits( 'gobo-demo-' . basename( $file ), null, file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled file.
		if ( ! empty( $up['error'] ) ) {
			continue;
		}
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => 'mp4' === $ext ? 'video/mp4' : 'image/jpeg',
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
	$next  = gobosite_next_shows( 3 );

	// The sample band's name, so hashtags and sign-up text say Paper Satellites and not the site title.
	if ( class_exists( 'GOBOTD_Settings' ) ) {
		$set = get_option( GOBOTD_Settings::OPTION, array() );
		$set = is_array( $set ) ? $set : array();
		$demo = get_page_by_path( 'demo' );
		$want = $demo ? (int) $demo->ID : 0;
		$fix  = array();
		if ( empty( $set['artist'] ) || get_bloginfo( 'name' ) === $set['artist'] ) {
			$set['artist'] = 'Paper Satellites';
			$fix[]         = 'Set the artist name to Paper Satellites.';
		}
		// "See all dates" and the breadcrumbs on show pages go to the demo's tour page, not the marketing home page.
		if ( $want && (int) ( $set['list_page'] ?? 0 ) !== $want ) {
			$set['list_page'] = $want;
			$fix[]            = 'Show pages now link back to the demo tour page.';
		}
		if ( $fix ) {
			remove_all_filters( 'sanitize_option_' . GOBOTD_Settings::OPTION );
			update_option( GOBOTD_Settings::OPTION, $set );
			delete_transient( 'gobotd_list_page' );
			array_map( $say, $fix );
		}
	}

	// WordPress's default site title shows in browser tabs and search results.
	$title = trim( (string) get_option( 'blogname' ) );
	if ( '' === $title || preg_match( '/^my wordpress( (website|site|blog))?$/i', $title ) ) {
		update_option( 'blogname', 'Gobo Tour Dates' );
		$say( 'Set the site title to Gobo Tour Dates.' );
	}
	$tag = trim( (string) get_option( 'blogdescription' ) );
	if ( '' === $tag || 'Just another WordPress site' === $tag ) {
		update_option( 'blogdescription', 'Tour dates for bands, comedians and theatre companies' );
	}

	// Past shows: a showcase of 10 band photos each (the slideshow on past show pages), with photographer handles.
	$photos = array_values( array_intersect_key( $media, array_flip( preg_grep( '/^(fan|wall)-\d+$/', array_keys( $media ) ) ) ) );
	$past   = array();
	foreach ( get_posts(
		array(
			'post_type'      => 'gobotd_show',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_gobosite_demo', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	) as $sid ) {
		$d = (string) get_post_meta( $sid, '_gobotd_date', true );
		if ( $d && $d < wp_date( 'Y-m-d' ) ) {
			$past[ $sid ] = $d;
		}
	}
	if ( $photos && $past && ( empty( $seed['gallery'] ) || (int) $seed['gallery'] < 2 ) ) {
		$handles = array( 'lenswithlou', 'nightshift.photo', 'pitlightsjo', 'flashfreemaya', 'stagelight.sam' );
		$i       = 0;
		foreach ( array_keys( $past ) as $sid ) {
			$ids = array();
			for ( $k = 0; $k < 10; $k++ ) {
				$ids[] = $photos[ ( $i * 7 + $k * 5 ) % count( $photos ) ];
			}
			update_post_meta( $sid, '_gobotd_gallery', implode( ',', array_unique( $ids ) ) );
			++$i;
		}
		foreach ( $photos as $j => $att ) {
			update_post_meta( $att, '_gobotd_ig', $handles[ $j % count( $handles ) ] );
		}
		$seed['gallery'] = 2;
		$say( 'Added 10 photos to each of ' . count( $past ) . ' past shows.' );
	}

	// Past shows' social walls: fan posts from the night, posted just after the show.
	if ( class_exists( 'GOBOTDP_Social' ) && $past && $photos && empty( $seed['past_social'] ) ) {
		GOBOTDP_Social::install();
		$t = $wpdb->prefix . 'gobotdp_social';
		$wpdb->query( "DELETE FROM {$t} WHERE ext_id LIKE 'gobo-demo-past-%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cols   = $wpdb->get_col( "SHOW COLUMNS FROM {$t}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = in_array( 'likes', (array) $cols, true ) && in_array( 'comments', (array) $cols, true );
		$reels  = array();
		foreach ( preg_grep( '/^reel-\d+$/', array_keys( $media ) ) as $r ) {
			if ( ! empty( $media[ $r . '-mp4' ] ) ) {
				$reels[] = array( $media[ $r ], (string) wp_get_attachment_url( $media[ $r . '-mp4' ] ) );
			}
		}
		$fans = gobosite_demo_handles();
		$caps = gobosite_demo_captions();
		$n    = 0;
		$si   = 0;
		foreach ( $past as $sid => $day ) {
			$many = 8 + ( $si * 5 ) % 9;
			$end  = strtotime( $day . ' 23:15:00' );
			for ( $i = 0; $i < $many; $i++ ) {
				$k     = $i + $si * 11;
				$att   = 0;
				$mjson = array();
				if ( $reels && 1 === $i % 5 ) {
					$r     = $reels[ ( $k ) % count( $reels ) ];
					$kind  = 'video';
					$att   = $r[0];
					$mjson = array( array( 'video', $r[1] ) );
				} elseif ( 3 === $i % 4 ) {
					$kind = 'carousel';
					for ( $c = 0; $c < 2 + $k % 3; $c++ ) {
						$pid     = $photos[ ( $k * 3 + $c * 7 ) % count( $photos ) ];
						$att     = $att ? $att : $pid;
						$mjson[] = array( 'photo', (string) wp_get_attachment_image_url( $pid, 'large' ) );
					}
				} else {
					$kind    = 'photo';
					$att     = $photos[ ( $k * 7 + 3 ) % count( $photos ) ];
					$mjson[] = array( 'photo', (string) wp_get_attachment_image_url( $att, 'large' ) );
				}
				$row = array(
					'show_id' => (int) $sid,
					'network' => 'instagram',
					'ext_id'  => 'gobo-demo-past-' . (int) $sid . '-' . $i,
					'kind'    => $kind,
					'media'   => wp_json_encode( $mjson ),
					'thumb'   => 'video' === $kind ? (string) wp_get_attachment_image_url( $att, 'large' ) : '',
					'link'    => 'https://www.instagram.com/',
					'author'  => $fans[ ( $k * 13 ) % count( $fans ) ],
					'caption' => $caps[ ( $k * 3 ) % count( $caps ) ],
					'posted'  => gmdate( 'Y-m-d H:i:s', $end + $i * 2700 + ( $k * 900 ) % 1500 ),
					'status'  => 'approved',
					'att'     => $att,
					'created' => gmdate( 'Y-m-d H:i:s' ),
				);
				if ( $counts ) {
					$row['likes']    = 60 + ( $k * 173 ) % 3100 + ( 'video' === $kind ? 1500 : 0 );
					$row['comments'] = 3 + ( $k * 29 ) % 160;
				}
				$n += (int) $wpdb->insert( $t, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			++$si;
		}
		$seed['past_social'] = 1;
		$say( "Added $n fan posts to past show walls." );
	}

	// Social wall: a busy feed for the next three shows (the page shows the next one): photos,
	// carousels and short muted reels, with likes and comments where the plugin stores them.
	if ( class_exists( 'GOBOTDP_Social' ) && $next && ( empty( $seed['social'] ) || (int) $seed['social'] < 2 ) ) {
		GOBOTDP_Social::install();
		$t = $wpdb->prefix . 'gobotdp_social';
		$wpdb->query( "DELETE FROM {$t} WHERE ext_id LIKE 'gobo-demo-%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cols   = $wpdb->get_col( "SHOW COLUMNS FROM {$t}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = in_array( 'likes', (array) $cols, true ) && in_array( 'comments', (array) $cols, true );
		$photos = array_values( array_intersect_key( $media, array_flip( preg_grep( '/^(fan|wall)-\d+$/', array_keys( $media ) ) ) ) );
		$reels  = array();
		foreach ( preg_grep( '/^reel-\d+$/', array_keys( $media ) ) as $r ) {
			if ( ! empty( $media[ $r . '-mp4' ] ) ) {
				$reels[] = array( $media[ $r ], (string) wp_get_attachment_url( $media[ $r . '-mp4' ] ) );
			}
		}
		$handles = gobosite_demo_handles();
		$caps    = gobosite_demo_captions();
		$n = 0;
		foreach ( $next as $s => $show ) {
			for ( $i = 0; $i < 40; $i++ ) {
				$k     = $i + $s * 7;
				$media_json = array();
				$att   = 0;
				if ( $reels && 0 === $i % 6 ) {
					$r          = $reels[ ( $i / 6 + $s ) % count( $reels ) ];
					$kind       = 'video';
					$att        = $r[0];
					$media_json = array( array( 'video', $r[1] ) );
				} elseif ( $photos && 3 === $i % 5 ) {
					$kind = 'carousel';
					$many = 2 + $k % 3;
					for ( $c = 0; $c < $many; $c++ ) {
						$pid          = $photos[ ( $k * 3 + $c * 5 ) % count( $photos ) ];
						$att          = $att ? $att : $pid;
						$media_json[] = array( 'photo', (string) wp_get_attachment_image_url( $pid, 'large' ) );
					}
				} elseif ( $photos ) {
					$kind         = 'photo';
					$att          = $photos[ ( $k * 7 ) % count( $photos ) ];
					$media_json[] = array( 'photo', (string) wp_get_attachment_image_url( $att, 'large' ) );
				} else {
					continue;
				}
				$row = array(
					'show_id' => (int) $show['id'],
					'network' => 'instagram',
					'ext_id'  => 'gobo-demo-' . (int) $show['id'] . '-' . $i,
					'kind'    => $kind,
					'media'   => wp_json_encode( $media_json ),
					'thumb'   => 'video' === $kind ? (string) wp_get_attachment_image_url( $att, 'large' ) : '',
					'link'    => 'https://www.instagram.com/',
					'author'  => $handles[ ( $k * 11 ) % count( $handles ) ],
					'caption' => $caps[ ( $k * 5 ) % count( $caps ) ],
					'posted'  => gmdate( 'Y-m-d H:i:s', time() - ( 600 + $i * 2000 + ( $k * 1300 ) % 1800 ) ),
					'status'  => 'approved',
					'att'     => $att,
					'created' => gmdate( 'Y-m-d H:i:s' ),
				);
				if ( $counts ) {
					$row['likes']    = 40 + ( $k * 137 ) % 2400 + ( 'video' === $kind ? 1800 : 0 );
					$row['comments'] = 2 + ( $k * 31 ) % 140;
				}
				$n += (int) $wpdb->insert( $t, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		$seed['social'] = $counts ? 2 : 1;
		$say( "Added $n social wall posts." );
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

	// Ticket outlets: several on-sale shows sell through more than one company, so the Tickets
	// button opens its outlet menu (a sheet on phones). Shows with one outlet still click straight through.
	if ( class_exists( 'GOBOTD_Outlets' ) && empty( $seed['outlets'] ) ) {
		$sets = array(
			'GB' => array( 'seetickets', array( array( 'gigantic', 'https://www.gigantic.com/', '' ), array( 'ticketmaster', 'https://www.ticketmaster.co.uk/', 'VIP packages' ), array( 'twickets', 'https://www.twickets.live/', 'Fan resale at face value' ) ) ),
			'US' => array( 'ticketmaster', array( array( 'axs', 'https://www.axs.com/', '' ), array( 'livenation', 'https://www.livenation.com/', 'VIP packages' ), array( 'boxoffice', 'https://example.com/box-office', 'No booking fee' ) ) ),
			'CA' => array( 'ticketmaster', array( array( 'livenation', 'https://www.livenation.com/', 'VIP packages' ), array( 'boxoffice', 'https://example.com/box-office', 'No booking fee' ) ) ),
			'*'  => array( 'ticketmaster', array( array( 'eventim', 'https://www.eventim.de/', '' ), array( 'dice', 'https://dice.fm/', 'No booking fee' ), array( 'twickets', 'https://www.twickets.live/', 'Fan resale' ) ) ),
		);
		$made = array();
		$seen = 0;
		foreach ( GOBOTD_Show::query( array( 'limit' => 40 ) ) as $s ) {
			if ( count( $made ) >= 10 ) {
				break;
			}
			if ( 'festival' === $s['type'] || empty( $s['ticket_url'] ) || ! in_array( $s['status'], array( 'on', 'pre', 'near' ), true ) || get_post_meta( $s['id'], GOBOTD_Outlets::META, true ) ) {
				continue;
			}
			// Every fourth on-sale show keeps its single outlet, so the straight-through button shows too.
			if ( 2 === $seen++ % 4 ) {
				continue;
			}
			$cc   = strtoupper( (string) $s['country'] );
			$set  = isset( $sets[ $cc ] ) ? $sets[ $cc ] : ( 'UK' === $cc ? $sets['GB'] : $sets['*'] );
			$rows = array();
			foreach ( $set[1] as $i => $r ) {
				$rows[] = array(
					'o'    => $r[0],
					'url'  => $r[1],
					'note' => $r[2],
					'out'  => 'near' === $s['status'] && 0 === $i,
				);
			}
			update_post_meta( $s['id'], '_gobotd_ticket_outlet', $set[0] );
			update_post_meta( $s['id'], GOBOTD_Outlets::META, $rows );
			$made[] = (int) $s['id'];
		}
		if ( $made ) {
			$seed['outlets'] = array_values( $made );
			$say( sprintf( 'Added ticket outlets to %d shows.', count( $made ) ) );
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
	foreach ( isset( $seed['outlets'] ) ? (array) $seed['outlets'] : array() as $id ) {
		delete_post_meta( (int) $id, '_gobotd_outlets' );
		delete_post_meta( (int) $id, '_gobotd_ticket_outlet' );
	}
	unset( $seed['social'] );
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

/**
 * Made-up fan handles for the demo social walls.
 *
 * @return string[]
 */
function gobosite_demo_handles() {
	return array( 'mara.sees.bands', 'jonnyonthebarrier', 'sofia.loud', 'thatgiglife_', 'ellie.frontrow', 'gigdiaries.tom', 'kai.and.the.crowd', 'nora.goes.out', 'livewithlena', 'barrierbaby', 'sam_in_the_pit', 'priya.plays.loud', 'encore.emma', 'theo.on.tour', 'soundcheck.sara', 'ravi.records', 'jules.at.the.gig', 'noisy.neighbour', 'hannahfrontrow', 'setlist.sid', 'clara.crowdsurfs', 'mo.and.the.music', 'lucy.lights', 'benji.bootleg', 'tessa.tunes', 'dan.goes.deaf', 'iris.in.the.crowd', 'olly.on.the.rail', 'gemma.gigs', 'finn.feels.it', 'zara.sings.along', 'leo.loudest', 'amelie.amped', 'callum.claps', 'rosie.rocks.on', 'nico.night.out', 'freya.firstrow', 'jas.and.the.band', 'mila.makes.noise', 'eddie.encores' );
}

/**
 * Captions for the demo social walls.
 *
 * @return string[]
 */
function gobosite_demo_captions() {
	return array(
		'Phones up for Half Light. Every single one of us.',
		'Confetti in my hair until next week and I am not complaining',
		'Three hours early and worth every minute',
		'Best crowd of the whole tour, no contest',
		'When the lights hit during the encore',
		'Filmed the whole of Runaway Signal, sorry to the person behind me',
		'Hands up if you lost your voice',
		'Still buzzing. Same time next year?',
		'First gig with my sister and she cried at the opener',
		'Front row. Barrier. Bruises. Worth it.',
		'They played the deep cut!!! I screamed',
		'Matching tour tees, obviously',
		'POV: the whole room sings the bridge back to them',
		'Drove 4 hours for this and would do it again tomorrow',
		'Ten years of this band and they just keep getting better',
		'That drum solo though',
		'My ears are ringing and my heart is full',
		'Caught the setlist at the end. Framing it.',
		'Rain outside, magic inside',
		'Proposed during Satellites. She said yes!!',
		'Squad photo before doors',
		'The pre-show queue was a party on its own',
		'Can we talk about the light show',
		'Still can\'t believe they did the acoustic one',
		'Best night of the year, easily',
		'Lost my friends, found the front',
		'Someone tell the sound guy he\'s a genius',
		'Sang every word, have no voice, no regrets',
	);
}
