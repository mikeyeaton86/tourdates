<?php
/**
 * Builds the Gobo marketing site on a fresh WordPress install.
 * Run through setup.sh, or: wp eval-file site/setup.php
 *
 * Safe to run again: pages are matched by their path and updated, never duplicated.
 *
 * @package GoboSite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Build or update the site.
 *
 * @param callable|null $log Receives one line of progress at a time.
 * @return string[] What was done.
 */
function gobosite_setup( $log = null ) {
	$done = array();
	$say  = function ( $line ) use ( $log, &$done ) {
		$done[] = $line;
		if ( $log ) {
			call_user_func( $log, $line );
		}
	};
	$dir = GOBOSITE_DIR . '/content';
	if ( ! is_readable( $dir . '/home.html' ) ) {
		$say( 'The theme\'s content folder is missing, so nothing was changed. Reinstall the Gobo Site theme.' );
		return $done;
	}

	/**
	 * Read a content file: "<!-- key: value | key: value -->" on the first line, then HTML.
	 *
	 * @param string $file Path.
	 * @return array [ meta, html ]
	 */
	$read = function ( $file ) {
		$raw  = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$meta = array();
		if ( preg_match( '/^<!--(.*?)-->\s*/s', $raw, $m ) ) {
			foreach ( explode( '|', $m[1] ) as $pair ) {
				$kv = array_map( 'trim', explode( ':', $pair, 2 ) );
				if ( 2 === count( $kv ) ) {
					$meta[ $kv[0] ] = $kv[1];
				}
			}
			$raw = substr( $raw, strlen( $m[0] ) );
		}
		return array( $meta, trim( $raw ) );
	};

	/**
	 * Create or update a page.
	 *
	 * @param string $slug   Slug.
	 * @param array  $meta   Meta from the file.
	 * @param string $html   Content.
	 * @param int    $parent Parent ID.
	 * @return int Page ID.
	 */
	$put = function ( $slug, $meta, $html, $parent = 0 ) use ( $say ) {
		$path = $parent ? get_page_uri( $parent ) . '/' . $slug : $slug;
		$have = get_page_by_path( $path );
		$args = array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => isset( $meta['title'] ) ? $meta['title'] : ucfirst( $slug ),
			'post_name'    => $slug,
			'post_content' => $html,
			'post_excerpt' => isset( $meta['excerpt'] ) ? $meta['excerpt'] : '',
			'post_parent'  => $parent,
			'menu_order'   => isset( $meta['order'] ) ? (int) $meta['order'] : 0,
		);
		if ( $have ) {
			$args['ID'] = $have->ID;
			$id         = wp_update_post( $args );
		} else {
			$id = wp_insert_post( $args );
		}
		update_post_meta( $id, '_wp_page_template', isset( $meta['template'] ) ? $meta['template'] : 'default' );
		foreach ( array( 'group', 'pro', 'own' ) as $k ) {
			if ( isset( $meta[ $k ] ) ) {
				update_post_meta( $id, '_gobosite_' . $k, $meta[ $k ] );
			} else {
				delete_post_meta( $id, '_gobosite_' . $k );
			}
		}
		$say( ( $have ? 'Updated ' : 'Created ' ) . '/' . get_page_uri( $id ) . '/' );
		return (int) $id;
	};

	// 1. Top-level pages.
	$ids = array();
	foreach ( array( 'home', 'demo', 'pricing', 'support', 'thanks', 'changelog', 'privacy', 'terms' ) as $slug ) {
		list( $meta, $html ) = $read( "$dir/$slug.html" );
		$ids[ $slug ]        = $put( $slug, $meta, $html );
	}

	// 2. Demo sub-pages (demo-*.html). Pro pages are skipped when Pro isn't active.
	foreach ( glob( "$dir/demo-*.html" ) as $file ) {
		list( $meta, $html ) = $read( $file );
		$slug                = substr( basename( $file, '.html' ), 5 );
		if ( ! empty( $meta['pro'] ) && ! defined( 'GOBOTDP_VERSION' ) ) {
			$old = get_page_by_path( 'demo/' . $slug );
			if ( $old ) {
				wp_trash_post( $old->ID );
			}
			continue;
		}
		$put( $slug, $meta, $html, $ids['demo'] );
	}
	// Demo pages that are now part of the tour list itself (alerts strip, city votes board).
	foreach ( array( 'alerts', 'city-votes' ) as $slug ) {
		$old = get_page_by_path( 'demo/' . $slug );
		if ( $old && 'trash' !== $old->post_status ) {
			wp_trash_post( $old->ID );
			$say( "Moved the old /demo/$slug/ page to the bin." );
		}
	}

	// 3. Docs.
	list( $meta, $html ) = $read( "$dir/docs/docs.html" );
	$ids['docs']         = $put( 'docs', $meta, $html );
	foreach ( glob( "$dir/docs/*.html" ) as $file ) {
		if ( 'docs.html' === basename( $file ) ) {
			continue;
		}
		list( $meta, $html ) = $read( $file );
		$put( basename( $file, '.html' ), $meta, $html, $ids['docs'] );
	}

	// 4. Reading settings, permalinks, menus.
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $ids['home'] );
	update_option( 'blogdescription', 'Tour dates for bands, comedians and theatre companies' );
	update_option( 'permalink_structure', '/%postname%/' );
	flush_rewrite_rules();

	$menus = array(
		'main'   => array( array( 'Features', home_url( '/#features' ) ), array( 'Live demo', $ids['demo'] ), array( 'Pricing', $ids['pricing'] ), array( 'Docs', $ids['docs'] ), array( 'Support', $ids['support'] ) ),
		'footer' => array( array( 'Privacy', $ids['privacy'] ), array( 'Licence terms', $ids['terms'] ) ),
	);
	$locs  = get_theme_mod( 'nav_menu_locations', array() );
	foreach ( $menus as $loc => $items ) {
		$name = 'main' === $loc ? 'Main menu' : 'Footer menu';
		$menu = wp_get_nav_menu_object( $name );
		if ( $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $it ) {
				wp_delete_post( $it->ID, true );
			}
			$mid = $menu->term_id;
		} else {
			$mid = wp_create_nav_menu( $name );
		}
		foreach ( $items as $pos => $it ) {
			$args = array(
				'menu-item-title'    => $it[0],
				'menu-item-status'   => 'publish',
				'menu-item-position' => $pos + 1,
			);
			if ( is_int( $it[1] ) ) {
				$args += array(
					'menu-item-object-id' => $it[1],
					'menu-item-object'    => 'page',
					'menu-item-type'      => 'post_type',
				);
			} else {
				$args += array(
					'menu-item-url'  => $it[1],
					'menu-item-type' => 'custom',
				);
			}
			wp_update_nav_menu_item( $mid, 0, $args );
		}
		$locs[ $loc ] = $mid;
	}
	set_theme_mod( 'nav_menu_locations', $locs );

	// 5. Optional values passed in by setup.sh (GOBOSITE_* environment variables).
	foreach ( array( 'support_email', 'fs_product_id', 'fs_public_key', 'fs_plan_id', 'wporg_url' ) as $k ) {
		$v = getenv( 'GOBOSITE_' . strtoupper( $k ) );
		if ( $v ) {
			set_theme_mod( 'gobosite_' . $k, sanitize_text_field( $v ) );
		}
	}

	// 6. Demo content: the plugin's own sample tour (Paper Satellites), if it isn't loaded yet.
	if ( class_exists( 'GOBOTD_Sample' ) && ! GOBOTD_Sample::loaded() ) {
		GOBOTD_Sample::load();
		$say( 'Loaded the sample tour.' );
	}

	// Past shows for the demo's archive and Songbook, with set lists. Marked so --reset can remove them.
	if ( post_type_exists( 'gobotd_show' ) ) {
		$have = get_posts(
			array(
				'post_type'      => 'gobotd_show',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_gobosite_demo', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( ! $have ) {
			$tour = get_term_by( 'slug', 'paper-satellites-skyline', 'gobotd_tour' );
			$past = json_decode( file_get_contents( "$dir/past-shows.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			foreach ( (array) $past as $p ) {
				$sid = wp_insert_post(
					array(
						'post_type'   => 'gobotd_show',
						'post_status' => 'publish',
						'post_title'  => $p['venue'],
					)
				);
				$meta = array(
					'type'    => 'show',
					'date'    => gmdate( 'Y-m-d', strtotime( $p['days'] . ' days', current_time( 'timestamp' ) ) ), // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
					'city'    => $p['city'],
					'country' => $p['country'],
					'region'  => $p['region'],
					'status'  => 'out',
					'price'   => $p['price'],
					'size'    => $p['size'],
					'doors'   => '19:00',
					'time'    => '20:30',
					'setlist' => $p['setlist'],
				);
				foreach ( $meta as $k => $v ) {
					update_post_meta( $sid, '_gobotd_' . $k, $v );
				}
				update_post_meta( $sid, '_gobosite_demo', 1 );
				if ( $tour ) {
					wp_set_object_terms( $sid, (int) $tour->term_id, 'gobotd_tour' );
				}
			}
			$say( 'Added ' . count( (array) $past ) . ' past shows with set lists.' );
		}
	}

	// The sample tour makes its own "Tour (sample)" page; the demo pages replace it, so keep it private.
	if ( class_exists( 'GOBOTD_Sample' ) ) {
		$made = get_option( GOBOTD_Sample::OPTION );
		if ( ! empty( $made['page'] ) && 'publish' === get_post_status( $made['page'] ) ) {
			wp_update_post( array( 'ID' => (int) $made['page'], 'post_status' => 'private' ) );
		}
	}

	// Place the demo shows on the tour map (Pro). Nominatim asks for at most one lookup a second.
	if ( class_exists( 'GOBOTDP_Map' ) ) {
		$todo = get_posts(
			array(
				'post_type'      => 'gobotd_show',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => '_gobotdp_lat', 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $todo as $sid ) {
			GOBOTDP_Map::locate( $sid );
			sleep( 1 );
		}
		if ( $todo ) {
			$say( 'Placed ' . count( $todo ) . ' shows on the map.' );
		}
	}

	// Sample content for the Pro demo pages (giveaways, social wall, votes, a squad, photos).
	gobosite_seed_demo( $say );

	// Remove WordPress's starter content.
	foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page' ) as $slug => $type ) {
		$p = get_page_by_path( $slug, OBJECT, $type );
		if ( $p ) {
			wp_delete_post( $p->ID, true );
		}
	}

	$say( 'Gobo site is ready: ' . home_url( '/' ) );
	return $done;
}
