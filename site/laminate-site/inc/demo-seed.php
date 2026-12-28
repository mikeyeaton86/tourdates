<?php
/**
 * Sample content for the Pro demo pages, so none of them open empty:
 * giveaways, social wall posts, city votes, a sample squad and past-show photos.
 *
 * Everything made here is marked, so "Reset the demo tour" removes it again.
 * The photos are Adobe Stock (free tier) crowd and band shots bundled in assets/demo; the
 * fan names and handles are made up.
 *
 * @package LaminateSite
 */

defined( 'ABSPATH' ) || exit;

const LAMSITE_SEED = 'lamsite_seed';

/**
 * The demo photos, added to the media library once.
 *
 * @return int[] Attachment IDs, by file name.
 */
function lamsite_demo_media() {
	$seed = get_option( LAMSITE_SEED, array() );
	$have = isset( $seed['media'] ) && is_array( $seed['media'] ) ? $seed['media'] : array();
	$out  = array();
	require_once ABSPATH . 'wp-admin/includes/image.php';
	foreach ( array_merge( glob( LAMSITE_DIR . '/assets/demo/*.jpg' ), glob( LAMSITE_DIR . '/assets/demo/*.mp4' ) ) as $file ) {
		$ext  = pathinfo( $file, PATHINFO_EXTENSION );
		$name = basename( $file, '.' . $ext ) . ( 'mp4' === $ext ? '-mp4' : '' );
		if ( ! empty( $have[ $name ] ) && 'attachment' === get_post_type( $have[ $name ] ) ) {
			$out[ $name ] = (int) $have[ $name ];
			continue;
		}
		$up = wp_upload_bits( 'laminate-demo-' . basename( $file ), null, file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled file.
		if ( ! empty( $up['error'] ) ) {
			continue;
		}
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => 'mp4' === $ext ? 'video/mp4' : 'image/jpeg',
				'post_title'     => 'Laminate demo ' . $name,
				'post_status'    => 'inherit',
			),
			$up['file']
		);
		if ( ! $att || is_wp_error( $att ) ) {
			continue;
		}
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
		update_post_meta( $att, '_lamsite_demo', 1 );
		$out[ $name ] = (int) $att;
	}
	$seed['media'] = $out;
	update_option( LAMSITE_SEED, $seed, false );
	return $out;
}

/**
 * Upcoming shows, soonest first.
 *
 * @param int $n How many.
 * @return array Shows.
 */
function lamsite_next_shows( $n ) {
	return class_exists( 'LAMTD_Show' ) ? LAMTD_Show::query( array( 'limit' => $n ) ) : array();
}

/**
 * Fill the demo pages.
 *
 * @param callable $say Progress line.
 */
function lamsite_seed_demo( $say ) {
	global $wpdb;
	$seed  = get_option( LAMSITE_SEED, array() );
	$media = lamsite_demo_media();
	$next  = lamsite_next_shows( 3 );

	// The sample band's name, so hashtags and sign-up text say Paper Satellites and not the site title.
	if ( class_exists( 'LAMTD_Settings' ) ) {
		$set = get_option( LAMTD_Settings::OPTION, array() );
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
			remove_all_filters( 'sanitize_option_' . LAMTD_Settings::OPTION );
			update_option( LAMTD_Settings::OPTION, $set );
			delete_transient( 'lamtd_list_page' );
			array_map( $say, $fix );
		}
	}

	// WordPress's default site title shows in browser tabs and search results.
	$title = trim( (string) get_option( 'blogname' ) );
	if ( '' === $title || preg_match( '/^my wordpress( (website|site|blog))?$/i', $title ) ) {
		update_option( 'blogname', 'Laminate Tour Dates' );
		$say( 'Set the site title to Laminate Tour Dates.' );
	}
	$tag = trim( (string) get_option( 'blogdescription' ) );
	if ( '' === $tag || 'Just another WordPress site' === $tag ) {
		update_option( 'blogdescription', 'Tour dates for bands, comedians and theatre companies' );
	}

	// Past shows: a showcase of 10 band photos each (the slideshow on past show pages), with photographer handles.
	$photos = array_values( array_intersect_key( $media, array_flip( preg_grep( '/^(fan|wall)-\d+$/', array_keys( $media ) ) ) ) );
	$band   = array_values( array_intersect_key( $media, array_flip( preg_grep( '/^stage-\d+$/', array_keys( $media ) ) ) ) );
	$past   = array();
	foreach ( get_posts(
		array(
			'post_type'      => 'lamtd_show',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_lamsite_demo', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	) as $sid ) {
		$d = (string) get_post_meta( $sid, '_lamtd_date', true );
		if ( $d && $d < wp_date( 'Y-m-d' ) ) {
			$past[ $sid ] = $d;
		}
	}
	if ( $band && $past && ( empty( $seed['gallery'] ) || (int) $seed['gallery'] < 3 ) ) {
		$handles = array( 'lenswithlou', 'nightshift.photo', 'pitlightsjo', 'flashfreemaya', 'stagelight.sam' );
		$lead    = array( 0, 9, 1, 3, 4, 10, 6, 5 ); // The photo each show opens with.
		$i       = 0;
		foreach ( array_keys( $past ) as $sid ) {
			$ids = array();
			for ( $k = 0; $k < 10; $k++ ) {
				$ids[] = $band[ ( $lead[ $i % count( $lead ) ] + $k * 5 ) % count( $band ) ];
			}
			update_post_meta( $sid, '_lamtd_gallery', implode( ',', array_unique( $ids ) ) );
			++$i;
		}
		foreach ( $band as $j => $att ) {
			update_post_meta( $att, '_lamtd_ig', $handles[ $j % count( $handles ) ] );
		}
		// 3: wide photos of a band on stage, sharp at full width (2 used upright crowd photos).
		$seed['gallery'] = 3;
		$say( 'Added 10 photos to each of ' . count( $past ) . ' past shows.' );
	}

	// The part of each band photo that stays in view when the slideshow crops it: faces, hands and the stage.
	if ( (int) ( $seed['focus'] ?? 0 ) < 2 ) {
		$focus = array(
			'stage-01' => '50,45',
			'stage-02' => '40,15',
			'stage-03' => '25,30',
			'stage-04' => '40,60',
			'stage-05' => '40,20',
			'stage-06' => '40,0',
			'stage-07' => '45,40',
			'stage-08' => '45,50',
			'stage-09' => '50,40',
			'stage-10' => '50,40',
			'stage-11' => '30,20',
			'stage-12' => '42,45',
		);
		foreach ( array_intersect_key( $focus, $media ) as $name => $at ) {
			update_post_meta( $media[ $name ], '_lamtd_focus', $at );
		}
		$seed['focus'] = 2;
		$say( 'Set how the demo photos are cropped.' );
	}

	// New York is NY in the demo's hashtags, so #PaperSatellitesNYNov12 fits on one line.
	if ( class_exists( 'LAMTDP_Social' ) ) {
		foreach ( array_keys( $past ) as $sid ) {
			if ( 'New York' === get_post_meta( $sid, '_lamtd_city', true ) && ! get_post_meta( $sid, '_lamtdp_tag', true ) ) {
				update_post_meta( $sid, '_lamtdp_tag', str_replace( 'NewYork', 'NY', LAMTDP_Social::auto_tag( LAMTD_Show::get( $sid ) ) ) );
				$say( 'Shortened New York to NY in the demo hashtag.' );
			}
		}
	}

	// Past shows' social walls: fan posts from the night, posted just after the show.
	if ( class_exists( 'LAMTDP_Social' ) && $past && $photos && (int) ( $seed['past_social'] ?? 0 ) < 2 ) {
		LAMTDP_Social::install();
		$t = $wpdb->prefix . 'lamtdp_social';
		$wpdb->query( "DELETE FROM {$t} WHERE ext_id LIKE 'laminate-demo-past-%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cols   = $wpdb->get_col( "SHOW COLUMNS FROM {$t}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = in_array( 'likes', (array) $cols, true ) && in_array( 'comments', (array) $cols, true );
		$reels  = array();
		foreach ( preg_grep( '/^reel-\d+$/', array_keys( $media ) ) as $r ) {
			if ( ! empty( $media[ $r . '-mp4' ] ) ) {
				$reels[] = array( $media[ $r ], (string) wp_get_attachment_url( $media[ $r . '-mp4' ] ) );
			}
		}
		$fans = lamsite_demo_handles();
		$caps = lamsite_demo_captions();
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
					'ext_id'  => 'laminate-demo-past-' . (int) $sid . '-' . $i,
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
		// 2: version 1 was wiped straight away by the upcoming wall's clean-up, so sites that have 1 get it again.
		$seed['past_social'] = 2;
		$say( "Added $n fan posts to past show walls." );
	}


	// Giveaways: three open, one already drawn.
	if ( class_exists( 'LAMTDP_Giveaways' ) && empty( $seed['give'] ) ) {
		LAMTDP_Giveaways::maybe_install();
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
					'post_type'    => LAMTDP_Giveaways::CPT,
					'post_status'  => 'publish',
					'post_title'   => $g[0],
					'post_content' => $g[1],
				)
			);
			if ( ! $id || is_wp_error( $id ) ) {
				continue;
			}
			update_post_meta( $id, '_lamtdp_show', $g[2] ? (int) $g[2]['id'] : 0 );
			update_post_meta( $id, '_lamtdp_closes', wp_date( 'Y-m-d 20:00', time() + $g[3] * DAY_IN_SECONDS ) );
			update_post_meta( $id, '_lamtdp_winners', $g[4] );
			if ( $g[6] ) {
				update_post_meta( $id, '_lamtdp_question', $g[6] );
			}
			if ( $g[3] < 0 ) {
				update_post_meta( $id, '_lamtdp_drawn', gmdate( 'Y-m-d H:i:s', time() + $g[3] * DAY_IN_SECONDS ) );
			}
			if ( ! empty( $media[ $g[5] ] ) ) {
				set_post_thumbnail( $id, $media[ $g[5] ] );
			}
			update_post_meta( $id, '_lamsite_demo', 1 );
			// Entry counts. The addresses use the reserved .invalid domain, so no email can ever reach them.
			$t = $wpdb->prefix . 'lamtdp_entries';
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

	// Social wall: a busy feed for the next three shows (the page shows the next one): photos,
	// carousels and short muted reels, with likes and comments where the plugin stores them.
	if ( class_exists( 'LAMTDP_Social' ) && $next && ( empty( $seed['social'] ) || (int) $seed['social'] < 2 ) ) {
		LAMTDP_Social::install();
		$t = $wpdb->prefix . 'lamtdp_social';
		$wpdb->query( "DELETE FROM {$t} WHERE ext_id LIKE 'laminate-demo-%' AND ext_id NOT LIKE 'laminate-demo-past-%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cols   = $wpdb->get_col( "SHOW COLUMNS FROM {$t}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = in_array( 'likes', (array) $cols, true ) && in_array( 'comments', (array) $cols, true );
		$photos = array_values( array_intersect_key( $media, array_flip( preg_grep( '/^(fan|wall)-\d+$/', array_keys( $media ) ) ) ) );
		$reels  = array();
		foreach ( preg_grep( '/^reel-\d+$/', array_keys( $media ) ) as $r ) {
			if ( ! empty( $media[ $r . '-mp4' ] ) ) {
				$reels[] = array( $media[ $r ], (string) wp_get_attachment_url( $media[ $r . '-mp4' ] ) );
			}
		}
		$handles = lamsite_demo_handles();
		$caps    = lamsite_demo_captions();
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
					'ext_id'  => 'laminate-demo-' . (int) $show['id'] . '-' . $i,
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
	if ( class_exists( 'LAMTDP_Votes' ) && empty( $seed['votes'] ) ) {
		$t      = $wpdb->prefix . 'lamtdp_cities';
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
	// Codes must fit the squad REST route ([a-z0-9]{6,12}). An older, longer code always said "This squad has closed": make it again.
	if ( ! empty( $seed['squad']['code'] ) && ! preg_match( '/^[a-z0-9]{6,12}$/', $seed['squad']['code'] ) ) {
		$old = (int) $seed['squad']['id'];
		$wpdb->delete( $wpdb->prefix . 'lamtdp_squad_msgs', array( 'squad_id' => $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->prefix . 'lamtdp_squad_people', array( 'squad_id' => $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->prefix . 'lamtdp_squads', array( 'id' => $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		unset( $seed['squad'] );
	}
	if ( class_exists( 'LAMTDP_Squads' ) && empty( $seed['squad'] ) && $next ) {
		$sq = $wpdb->prefix . 'lamtdp_squads';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sq ) ) === $sq ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$now  = gmdate( 'Y-m-d H:i:s' );
			$code = 'demo' . strtolower( wp_generate_password( 8, false ) );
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
					$wpdb->prefix . 'lamtdp_squad_people',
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
					$wpdb->prefix . 'lamtdp_squad_msgs',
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
	if ( class_exists( 'LAMTD_Outlets' ) && empty( $seed['outlets'] ) ) {
		$sets = array(
			'GB' => array( 'seetickets', array( array( 'gigantic', 'https://www.gigantic.com/', '' ), array( 'ticketmaster', 'https://www.ticketmaster.co.uk/', 'VIP packages' ), array( 'twickets', 'https://www.twickets.live/', 'Fan resale at face value' ) ) ),
			'US' => array( 'ticketmaster', array( array( 'axs', 'https://www.axs.com/', '' ), array( 'livenation', 'https://www.livenation.com/', 'VIP packages' ), array( 'boxoffice', 'https://example.com/box-office', 'No booking fee' ) ) ),
			'CA' => array( 'ticketmaster', array( array( 'livenation', 'https://www.livenation.com/', 'VIP packages' ), array( 'boxoffice', 'https://example.com/box-office', 'No booking fee' ) ) ),
			'*'  => array( 'ticketmaster', array( array( 'eventim', 'https://www.eventim.de/', '' ), array( 'dice', 'https://dice.fm/', 'No booking fee' ), array( 'twickets', 'https://www.twickets.live/', 'Fan resale' ) ) ),
		);
		$made = array();
		$seen = 0;
		foreach ( LAMTD_Show::query( array( 'limit' => 40 ) ) as $s ) {
			if ( count( $made ) >= 10 ) {
				break;
			}
			if ( 'festival' === $s['type'] || empty( $s['ticket_url'] ) || ! in_array( $s['status'], array( 'on', 'pre', 'near' ), true ) || get_post_meta( $s['id'], LAMTD_Outlets::META, true ) ) {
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
			update_post_meta( $s['id'], '_lamtd_ticket_outlet', $set[0] );
			update_post_meta( $s['id'], LAMTD_Outlets::META, $rows );
			$made[] = (int) $s['id'];
		}
		if ( $made ) {
			$seed['outlets'] = array_values( $made );
			$say( sprintf( 'Added ticket outlets to %d shows.', count( $made ) ) );
		}
	}

	// Show notices (Lite 0.1.15): a handful of upcoming dates get news, so the list shows them off
	// and first-time visitors see the new dates drop in. Shows with a notice or own ticket words set
	// by hand are left alone. What each show had before is kept, so a reset puts it back.
	if ( class_exists( 'LAMTD_Notices' ) && empty( $seed['notices'] ) ) {
		$plan = array(
			1  => array( 'notice' => 'added' ),
			3  => array( 'status' => 'near', 'near_mode' => 'text', 'near_text' => 'Almost gone', 'near_fill' => 88 ),
			5  => array( 'notice' => 'rescheduled', 'old_date' => -21, 'notice_note' => 'Tickets for the old date are still valid' ),
			7  => array( 'notice' => 'extra', 'notice_note' => 'A second night, after the first sold out' ),
			9  => array( 'notice' => 'bigger', 'old_venue' => true, 'notice_note' => 'Same date, more room. Your tickets carry over' ),
			12 => array( 'status' => 'cancelled', 'notice_note' => 'Refunds go back to the card you paid with' ),
		);
		$keys = array( 'status', 'near_mode', 'near_text', 'near_fill', 'notice', 'notice_note', 'old_date', 'old_venue' );
		$made = array();
		$i    = 0;
		foreach ( LAMTD_Show::query( array( 'limit' => 60 ) ) as $sh ) {
			if ( 'festival' === $sh['type'] || ! empty( $sh['secret'] ) ) {
				continue;
			}
			$at = $i++;
			if ( ! isset( $plan[ $at ] ) || '' !== (string) $sh['notice'] || 'cancelled' === $sh['status'] || 'text' === $sh['near_mode'] ) {
				continue;
			}
			$was = array();
			foreach ( $keys as $k ) {
				$was[ $k ] = get_post_meta( $sh['id'], '_lamtd_' . $k, true );
			}
			foreach ( $plan[ $at ] as $k => $v ) {
				if ( 'old_date' === $k ) {
					$v = wp_date( 'Y-m-d', strtotime( $sh['date'] . ' ' . (int) $v . ' days' ) );
				} elseif ( 'old_venue' === $k ) {
					$v = ( $sh['city'] ? $sh['city'] . ' ' : '' ) . 'Music Hall';
				}
				update_post_meta( $sh['id'], '_lamtd_' . $k, $v );
			}
			$made[ (int) $sh['id'] ] = $was;
		}
		if ( $made ) {
			$seed['notices'] = $made;
			$say( sprintf( 'Added show notices to %d demo dates.', count( $made ) ) );
		}
	}

	// Running orders with support acts on the next few shows and the latest past ones.
	if ( class_exists( 'LAMTD_Running' ) && empty( $seed['running'] ) ) {
		$bills = array(
			array( 'Glass Harbour', 'Nova Lake' ),
			array( 'Moth Radio', 'June Avenue' ),
			array( 'The Velvet Hours', 'Kite Theory' ),
		);
		$pick  = array();
		foreach ( LAMTD_Show::query( array( 'limit' => 12 ) ) as $sh ) {
			if ( 'festival' !== $sh['type'] && 'cancelled' !== $sh['status'] && count( $pick ) < 3 ) {
				$pick[] = $sh['id'];
			}
		}
		arsort( $past );
		$pick = array_merge( $pick, array_slice( array_keys( $past ), 0, 3 ) );
		$made = array();
		foreach ( $pick as $n => $id ) {
			if ( get_post_meta( $id, '_lamtd_running', true ) ) {
				continue;
			}
			$doors = (string) get_post_meta( $id, '_lamtd_doors', true );
			$t0    = strtotime( '2000-01-01 ' . ( $doors ? $doors : '18:30' ) );
			$at    = static function ( $min ) use ( $t0 ) {
				return gmdate( 'H:i', $t0 + $min * 60 );
			};
			$bill  = $bills[ $n % count( $bills ) ];
			$rows  = LAMTD_Running::sanitize(
				array(
					array( 'time' => $at( 0 ), 'name' => 'Doors', 'kind' => 'info' ),
					array( 'time' => $at( 45 ), 'name' => $bill[0], 'kind' => 'act', 'note' => 'Support' ),
					array( 'time' => $at( 95 ), 'name' => $bill[1], 'kind' => 'act', 'note' => 'Special guest' ),
					array( 'time' => $at( 150 ), 'name' => 'Paper Satellites', 'kind' => 'act', 'note' => 'Headline' ),
					array( 'time' => $at( 270 ), 'name' => 'Curfew', 'kind' => 'info' ),
				)
			);
			update_post_meta( $id, '_lamtd_running', $rows );
			$made[] = (int) $id;
		}
		if ( $made ) {
			$seed['running'] = $made;
			$say( sprintf( 'Added running orders to %d shows.', count( $made ) ) );
		}
	}

	// "Listen on" buttons in the Songbook (Pro 0.1.17). The band is made up, so they open each
	// service's home page. Links added by hand are kept, and a sample link that was taken off stays off.
	if ( class_exists( 'LAMTDP_Streaming' ) ) {
		$home = array(
			'spotify'    => 'https://open.spotify.com/',
			'apple'      => 'https://music.apple.com/',
			'youtube'    => 'https://www.youtube.com/',
			'tidal'      => 'https://tidal.com/',
			'bandcamp'   => 'https://bandcamp.com/',
			'amazon'     => 'https://music.amazon.com/',
			'soundcloud' => 'https://soundcloud.com/',
		);
		// Every song is on the big three; the extra one or two change from song to song.
		$more  = array( array( 'tidal' ), array( 'bandcamp', 'soundcloud' ), array(), array( 'amazon' ) );
		$book  = get_option( LAMTDP_Songbook::OPTION, array() );
		$book  = is_array( $book ) ? $book : array();
		$mine  = isset( $seed['listen'] ) ? (array) $seed['listen'] : array();
		$added = 0;
		$i     = 0;
		foreach ( wp_list_pluck( LAMTDP_Songbook::data()['songs'], 'name', 'key' ) as $key => $name ) {
			$extra = $more[ $i++ % count( $more ) ];
			if ( isset( $mine[ $key ] ) ) {
				continue;
			}
			$row   = isset( $book['songs'][ $key ] ) && is_array( $book['songs'][ $key ] ) ? $book['songs'][ $key ] : array( 'name' => $name );
			$have  = LAMTDP_Streaming::saved( $row );
			$links = array_diff_key( array_intersect_key( $home, array_flip( array_merge( array( 'spotify', 'apple', 'youtube' ), $extra ) ) ), $have );

			$row['links']          = $have + $links;
			$book['songs'][ $key ] = $row;
			$mine[ $key ]          = $links;
			++$added;
		}
		if ( $added ) {
			update_option( LAMTDP_Songbook::OPTION, $book );
			LAMTDP_Songbook::flush();
			$seed['listen'] = $mine;
			$say( sprintf( 'Added sample "Listen on" buttons to %d songs.', $added ) );
		}
	}

	update_option( LAMSITE_SEED, $seed, false );
}

/**
 * Remove what lamsite_seed_demo() made.
 */
function lamsite_unseed_demo() {
	global $wpdb;
	$seed = get_option( LAMSITE_SEED, array() );
	foreach ( isset( $seed['give'] ) ? (array) $seed['give'] : array() as $id ) {
		$wpdb->delete( $wpdb->prefix . 'lamtdp_entries', array( 'give_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_delete_post( (int) $id, true );
	}
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'lamtdp_social' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->prefix}lamtdp_social WHERE ext_id LIKE 'laminate-demo-%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	foreach ( isset( $seed['votes'] ) ? (array) $seed['votes'] : array() as $key ) {
		$wpdb->delete( $wpdb->prefix . 'lamtdp_cities', array( 'ckey' => $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	if ( ! empty( $seed['squad']['id'] ) ) {
		$id = (int) $seed['squad']['id'];
		$wpdb->delete( $wpdb->prefix . 'lamtdp_squad_msgs', array( 'squad_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->prefix . 'lamtdp_squad_people', array( 'squad_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->prefix . 'lamtdp_squads', array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	foreach ( isset( $seed['outlets'] ) ? (array) $seed['outlets'] : array() as $id ) {
		delete_post_meta( (int) $id, '_lamtd_outlets' );
		delete_post_meta( (int) $id, '_lamtd_ticket_outlet' );
	}
	foreach ( isset( $seed['notices'] ) ? (array) $seed['notices'] : array() as $id => $was ) {
		foreach ( (array) $was as $k => $v ) {
			if ( '' === $v || null === $v ) {
				delete_post_meta( (int) $id, '_lamtd_' . $k );
			} else {
				update_post_meta( (int) $id, '_lamtd_' . $k, $v );
			}
		}
	}
	foreach ( isset( $seed['running'] ) ? (array) $seed['running'] : array() as $id ) {
		delete_post_meta( (int) $id, '_lamtd_running' );
	}
	if ( ! empty( $seed['listen'] ) && class_exists( 'LAMTDP_Streaming' ) ) {
		$book = get_option( LAMTDP_Songbook::OPTION, array() );
		foreach ( (array) $seed['listen'] as $key => $links ) {
			if ( isset( $book['songs'][ $key ]['links'] ) ) {
				// Only the sample links go; one that was changed by hand stays.
				$book['songs'][ $key ]['links'] = array_diff_assoc( (array) $book['songs'][ $key ]['links'], (array) $links );
			}
		}
		update_option( LAMTDP_Songbook::OPTION, $book );
		LAMTDP_Songbook::flush();
	}
	unset( $seed['social'] );
	// Keep the photos in the media library; they are reused on the next setup.
	update_option( LAMSITE_SEED, array( 'media' => isset( $seed['media'] ) ? $seed['media'] : array() ), false );
}

/**
 * [lamsite_sample_squad]: a link that opens the sample squad.
 */
add_shortcode(
	'lamsite_sample_squad',
	function () {
		$seed = get_option( LAMSITE_SEED, array() );
		if ( empty( $seed['squad']['code'] ) ) {
			return '';
		}
		$url = add_query_arg( 'squad', $seed['squad']['code'], get_permalink() );
		return '<p class="gs-sample-squad"><a class="gs-btn gs-btn--line" href="' . esc_url( $url ) . '">' . esc_html__( 'Peek inside a sample squad', 'laminate-site' ) . '</a></p>';
	}
);

/**
 * Made-up fan handles for the demo social walls.
 *
 * @return string[]
 */
function lamsite_demo_handles() {
	return array( 'mara.sees.bands', 'jonnyonthebarrier', 'sofia.loud', 'thatgiglife_', 'ellie.frontrow', 'gigdiaries.tom', 'kai.and.the.crowd', 'nora.goes.out', 'livewithlena', 'barrierbaby', 'sam_in_the_pit', 'priya.plays.loud', 'encore.emma', 'theo.on.tour', 'soundcheck.sara', 'ravi.records', 'jules.at.the.gig', 'noisy.neighbour', 'hannahfrontrow', 'setlist.sid', 'clara.crowdsurfs', 'mo.and.the.music', 'lucy.lights', 'benji.bootleg', 'tessa.tunes', 'dan.goes.deaf', 'iris.in.the.crowd', 'olly.on.the.rail', 'gemma.gigs', 'finn.feels.it', 'zara.sings.along', 'leo.loudest', 'amelie.amped', 'callum.claps', 'rosie.rocks.on', 'nico.night.out', 'freya.firstrow', 'jas.and.the.band', 'mila.makes.noise', 'eddie.encores' );
}

/**
 * Captions for the demo social walls.
 *
 * @return string[]
 */
function lamsite_demo_captions() {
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
