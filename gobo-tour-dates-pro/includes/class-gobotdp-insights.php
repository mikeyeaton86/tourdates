<?php
/**
 * Fan insights: what the artist's own fan data says about the tour.
 *
 * Reads the tables other Pro parts already keep (alerts sign-ups, city votes, super-fan points,
 * I'm going counts) and turns them into a demand map, a pulse for each upcoming show, a ranked
 * list of places to add a date, and a printable report to send a promoter.
 *
 * Everything is counted at city level. No fan's email or name leaves the Fans & alerts screen.
 *
 * @package GoboTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fan insights screen and promoter report.
 */
class GOBOTDP_Insights {

	const PAGE = 'gobotdp-insights';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 19 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_gobotdp_report', array( __CLASS__, 'report' ) );
		add_action( 'admin_post_gobotdp_profile_delete', array( 'GOBOTDP_Profile', 'admin_delete' ) );
	}

	/**
	 * Admin menu entry under Tour dates.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW, __( 'Fan insights', 'gobo-tour-dates-pro' ), __( 'Fan insights', 'gobo-tour-dates-pro' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Styles and the map script, on this screen only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'gobotdp-admin', GOBOTDP_URL . 'assets/css/admin.css', array(), GOBOTDP_VERSION );
		wp_enqueue_style( 'gobotdp-insights', GOBOTDP_URL . 'assets/css/insights.css', array( 'gobotdp-admin' ), GOBOTDP_VERSION );
		wp_enqueue_script( 'gobotdp-insights', GOBOTDP_URL . 'assets/js/insights.js', array(), GOBOTDP_VERSION, true );
	}

	/* ---------------------------------------------------------------- Data */

	/**
	 * Distance unit chosen in Tour map settings.
	 *
	 * @return string km|mi
	 */
	private static function unit() {
		return class_exists( 'GOBOTDP_Map' ) && 'mi' === GOBOTDP_Map::settings()['map_unit'] ? 'mi' : 'km';
	}

	/**
	 * A distance in the chosen unit, rounded for reading.
	 *
	 * @param float $km Kilometres.
	 * @return string
	 */
	private static function dist( $km ) {
		$u = self::unit();
		$v = 'mi' === $u ? $km * 0.621371 : $km;
		$v = $v >= 100 ? round( $v / 10 ) * 10 : round( $v );
		return number_format_i18n( $v ) . ' ' . $u;
	}

	/**
	 * Great-circle distance in km.
	 *
	 * @param float $a1 Lat 1.
	 * @param float $o1 Lng 1.
	 * @param float $a2 Lat 2.
	 * @param float $o2 Lng 2.
	 * @return float
	 */
	private static function km( $a1, $o1, $a2, $o2 ) {
		$r = M_PI / 180;
		$x = sin( ( $a2 - $a1 ) * $r / 2 ) ** 2 + cos( $a1 * $r ) * cos( $a2 * $r ) * sin( ( $o2 - $o1 ) * $r / 2 ) ** 2;
		return 12742 * asin( min( 1, sqrt( $x ) ) );
	}

	/**
	 * Upcoming shows, secret ones included (this is the artist's own screen).
	 *
	 * @return array Show arrays with lat and lng added.
	 */
	public static function shows() {
		$ids = get_posts(
			array(
				'post_type'      => GOBOTD_Post_Types::SHOW,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_gobotd_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
					array(
						'key'     => '_gobotd_date',
						'value'   => GOBOTD_Show::today(),
						'compare' => '>=',
					),
				),
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$s        = GOBOTD_Show::get( $id );
			$lat      = get_post_meta( $id, '_gobotdp_lat', true );
			$lng      = get_post_meta( $id, '_gobotdp_lng', true );
			$s['lat'] = '' === $lat ? null : (float) $lat;
			$s['lng'] = '' === $lng ? null : (float) $lng;
			$out[]    = $s;
		}
		return $out;
	}

	/**
	 * Every number on the screen, worked out in one pass.
	 *
	 * @return array
	 */
	public static function data() {
		global $wpdb;
		$p     = $wpdb->prefix;
		$now   = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- local week buckets.
		$shows = self::shows();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own tables, no user input.
		$fans  = $wpdb->get_results( "SELECT id, city, lat, lng, created, confirmed FROM {$p}gobotdp_fans WHERE status = 'confirmed'", ARRAY_A );
		$votes = $wpdb->get_results( "SELECT name, lat, lng, votes FROM {$p}gobotdp_cities WHERE votes > 0", ARRAY_A );
		$watch = $wpdb->get_results( "SELECT show_id, COUNT(*) n FROM {$p}gobotdp_watch GROUP BY show_id", OBJECT_K );
		$since = wp_date( 'Y-m-d H:i:s', $now - 14 * DAY_IN_SECONDS );
		$moves = $wpdb->get_results( $wpdb->prepare( "SELECT ref, created FROM {$p}gobotdp_points WHERE kind = 'going' AND created >= %s", $since ), ARRAY_A );
		// phpcs:enable

		$fans  = is_array( $fans ) ? $fans : array();
		$votes = is_array( $votes ) ? $votes : array();
		$watch = is_array( $watch ) ? $watch : array();
		$moves = is_array( $moves ) ? $moves : array();

		// City clusters: fans grouped by the city they gave, then votes joined to the nearest one.
		$cl = array();
		foreach ( $fans as $f ) {
			$name = trim( (string) $f['city'] );
			if ( '' === $name || null === $f['lat'] ) {
				continue;
			}
			$k = strtolower( remove_accents( strtok( $name, ',' ) ) );
			if ( ! isset( $cl[ $k ] ) ) {
				$cl[ $k ] = array(
					'name'  => trim( strtok( $name, ',' ) ),
					'lat'   => 0,
					'lng'   => 0,
					'fans'  => 0,
					'votes' => 0,
					'new'   => 0,
				);
			}
			$c          = &$cl[ $k ];
			$c['lat']  += (float) $f['lat'];
			$c['lng']  += (float) $f['lng'];
			$c['fans'] += 1;
			if ( strtotime( (string) ( $f['confirmed'] ? $f['confirmed'] : $f['created'] ) ) >= $now - 30 * DAY_IN_SECONDS ) {
				$c['new'] += 1;
			}
			unset( $c );
		}
		foreach ( $cl as &$c ) {
			$c['lat'] = round( $c['lat'] / $c['fans'], 4 );
			$c['lng'] = round( $c['lng'] / $c['fans'], 4 );
		}
		unset( $c );
		$total_votes = 0;
		foreach ( $votes as $v ) {
			$total_votes += (int) $v['votes'];
			if ( null === $v['lat'] ) {
				continue;
			}
			$best = null;
			$bd   = 60;
			foreach ( $cl as $k => $c ) {
				$d = self::km( $c['lat'], $c['lng'], (float) $v['lat'], (float) $v['lng'] );
				if ( $d < $bd ) {
					$bd   = $d;
					$best = $k;
				}
			}
			if ( null === $best ) {
				$best        = 'v:' . strtolower( remove_accents( $v['name'] ) );
				$cl[ $best ] = array(
					'name'  => $v['name'],
					'lat'   => (float) $v['lat'],
					'lng'   => (float) $v['lng'],
					'fans'  => 0,
					'votes' => 0,
					'new'   => 0,
				);
			}
			$cl[ $best ]['votes'] += (int) $v['votes'];
		}

		// Nearest upcoming show for every cluster, and the places with no date nearby.
		$gap_km = (int) apply_filters( 'gobotdp_insights_gap_km', 300 );
		foreach ( $cl as &$c ) {
			$c['near']  = null;
			$c['nearS'] = '';
			foreach ( $shows as $s ) {
				if ( null === $s['lat'] ) {
					continue;
				}
				$d = self::km( $c['lat'], $c['lng'], $s['lat'], $s['lng'] );
				if ( null === $c['near'] || $d < $c['near'] ) {
					$c['near']  = $d;
					$c['nearS'] = $s['city'] ? $s['city'] : $s['title'];
				}
			}
			$c['score'] = $c['fans'] + 2 * $c['votes'];
		}
		unset( $c );
		$cl = array_values( $cl );
		usort(
			$cl,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		$gaps = array_values(
			array_filter(
				$cl,
				function ( $c ) use ( $gap_km ) {
					return null === $c['near'] || $c['near'] > $gap_km;
				}
			)
		);

		// Pulse for each upcoming show.
		$pulse = array();
		foreach ( $shows as $s ) {
			$local = 0;
			if ( null !== $s['lat'] ) {
				foreach ( $fans as $f ) {
					if ( null !== $f['lat'] && self::km( $s['lat'], $s['lng'], (float) $f['lat'], (float) $f['lng'] ) <= 150 ) {
						++$local;
					}
				}
			}
			$wk = 0;
			$pw = 0;
			foreach ( $moves as $m ) {
				if ( (int) $m['ref'] !== (int) $s['id'] ) {
					continue;
				}
				if ( strtotime( $m['created'] ) >= $now - 7 * DAY_IN_SECONDS ) {
					++$wk;
				} else {
					++$pw;
				}
			}
			$days    = (int) floor( ( GOBOTD_Show::ts( $s['date'] ) - time() ) / DAY_IN_SECONDS );
			$pulse[] = array(
				'id'      => $s['id'],
				'title'   => $s['title'],
				'city'    => $s['city'],
				'date'    => $s['date'],
				'days'    => max( 0, $days ),
				'status'  => $s['status'],
				'going'   => (int) $s['going'],
				'watch'   => isset( $watch[ $s['id'] ] ) ? (int) $watch[ $s['id'] ]->n : 0,
				'local'   => $local,
				'week'    => $wk,
				'prev'    => $pw,
				'located' => null !== $s['lat'],
			);
		}

		// Fan list growth: confirmed sign-ups per week for 12 weeks, running total.
		$weeks = array_fill( 0, 12, 0 );
		$start = $now - 12 * WEEK_IN_SECONDS;
		$base  = 0;
		$new30 = 0;
		$old30 = 0;
		foreach ( $fans as $f ) {
			$t = strtotime( (string) ( $f['confirmed'] ? $f['confirmed'] : $f['created'] ) );
			if ( $t < $start ) {
				++$base;
			} else {
				$weeks[ min( 11, (int) floor( ( $t - $start ) / WEEK_IN_SECONDS ) ) ] += 1;
			}
			if ( $t >= $now - 30 * DAY_IN_SECONDS ) {
				++$new30;
			} elseif ( $t >= $now - 60 * DAY_IN_SECONDS ) {
				++$old30;
			}
		}
		$run = array();
		foreach ( $weeks as $n ) {
			$base += $n;
			$run[] = $base;
		}

		$going = 0;
		foreach ( $pulse as $r ) {
			$going += $r['going'];
		}

		return array(
			'fans'    => count( $fans ),
			'new30'   => $new30,
			'old30'   => $old30,
			'going'   => $going,
			'votes'   => $total_votes,
			'cities'  => count( $cl ),
			'shows'   => $shows,
			'pulse'   => $pulse,
			'cluster' => $cl,
			'gaps'    => $gaps,
			'growth'  => $run,
			'gap_km'  => $gap_km,
		);
	}

	/* ---------------------------------------------------------------- Screen */

	/**
	 * Little line chart of the running fan total.
	 *
	 * @param array $run Running totals.
	 * @return string SVG.
	 */
	private static function spark( $run ) {
		$max = max( 1, max( $run ) );
		$min = min( $run );
		$min = $min === $max ? 0 : $min;
		$pts = array();
		$n   = count( $run ) - 1;
		foreach ( $run as $i => $v ) {
			$pts[] = round( $i / max( 1, $n ) * 300, 1 ) . ',' . round( 70 - ( $v - $min ) / max( 1, $max - $min ) * 60, 1 );
		}
		$line = implode( ' ', $pts );
		return '<svg class="gobotdp-in__spark" viewBox="0 0 300 80" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="gobotdp-sg" x1="0" x2="1"><stop offset="0" stop-color="#ff6b6b"/><stop offset=".35" stop-color="#ffc93c"/><stop offset=".7" stop-color="#4cc9f0"/><stop offset="1" stop-color="#7b3fd6"/></linearGradient><linearGradient id="gobotdp-sf" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7b3fd6" stop-opacity=".22"/><stop offset="1" stop-color="#7b3fd6" stop-opacity="0"/></linearGradient></defs><polygon fill="url(#gobotdp-sf)" points="0,80 ' . esc_attr( $line ) . ' 300,80"/><polyline fill="none" stroke="url(#gobotdp-sg)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" points="' . esc_attr( $line ) . '"/></svg>';
	}

	/**
	 * Fan insights screen.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$base = admin_url( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW . '&page=' . self::PAGE );
		$fan  = isset( $_GET['fan'] ) ? absint( $_GET['fan'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $fan && class_exists( 'GOBOTDP_Profile' ) ) {
			GOBOTDP_Profile::admin_detail( $fan, $base );
			return;
		}
		$d     = self::data();
		$trend = $d['old30'] > 0 ? round( ( $d['new30'] - $d['old30'] ) / $d['old30'] * 100 ) : null;
		$pins  = array();
		foreach ( $d['shows'] as $s ) {
			if ( null !== $s['lat'] ) {
				$pins[] = array( $s['lat'], $s['lng'], $s['city'] ? $s['city'] : $s['title'], wp_date( 'j M', GOBOTD_Show::ts( $s['date'] ) ) );
			}
		}
		$clusters = array();
		foreach ( $d['cluster'] as $c ) {
			$clusters[] = array( $c['lat'], $c['lng'], $c['name'], $c['fans'], $c['votes'], null === $c['near'] || $c['near'] > $d['gap_km'] ? 1 : 0 );
		}
		$labels   = array(
			/* translators: %s: number of fans */
			'fans'  => __( '%s fans', 'gobo-tour-dates-pro' ),
			/* translators: %s: number of votes */
			'votes' => __( '%s votes', 'gobo-tour-dates-pro' ),
			'gap'   => __( 'No date nearby', 'gobo-tour-dates-pro' ),
			'show'  => __( 'Show', 'gobo-tour-dates-pro' ),
		);
		$max_heat = 1;
		foreach ( $d['pulse'] as $r ) {
			$max_heat = max( $max_heat, $r['going'] + $r['watch'] );
		}
		?>
		<div class="wrap gobotdp-wrap gobotdp-in">
			<h1><?php esc_html_e( 'Fan insights', 'gobo-tour-dates-pro' ); ?></h1>
			<?php if ( isset( $_GET['deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Profile deleted.', 'gobo-tour-dates-pro' ); ?></p></div>
			<?php endif; ?>
			<p class="gobotdp-lede"><?php esc_html_e( 'Where your fans are, how each show is building, and where a new date would sell. Worked out from your own sign-ups, city votes and I\'m going taps. Counts are by city only.', 'gobo-tour-dates-pro' ); ?></p>

			<div class="gobotdp-stats">
				<div class="gobotdp-stat"><b><?php echo esc_html( number_format_i18n( $d['fans'] ) ); ?></b><span><?php esc_html_e( 'Fans on your list', 'gobo-tour-dates-pro' ); ?></span></div>
				<div class="gobotdp-stat"><b><?php echo esc_html( '+' . number_format_i18n( $d['new30'] ) ); ?>
				<?php if ( null !== $trend ) : ?>
					<em class="gobotdp-in__trend <?php echo $trend >= 0 ? 'is-up' : 'is-down'; ?>"><?php echo esc_html( ( $trend >= 0 ? '▲ ' : '▼ ' ) . abs( $trend ) . '%' ); ?></em>
				<?php endif; ?>
				</b><span><?php esc_html_e( 'New in the last 30 days', 'gobo-tour-dates-pro' ); ?></span></div>
				<div class="gobotdp-stat"><b><?php echo esc_html( number_format_i18n( $d['going'] ) ); ?></b><span><?php esc_html_e( 'I\'m going, upcoming shows', 'gobo-tour-dates-pro' ); ?></span></div>
				<div class="gobotdp-stat"><b><?php echo esc_html( number_format_i18n( $d['votes'] ) ); ?></b><span><?php esc_html_e( 'Bring us to your city votes', 'gobo-tour-dates-pro' ); ?></span></div>
				<div class="gobotdp-stat"><b><?php echo esc_html( number_format_i18n( $d['cities'] ) ); ?></b><span><?php esc_html_e( 'Cities with fans', 'gobo-tour-dates-pro' ); ?></span></div>
			</div>

			<div class="gobotdp-card gobotdp-in__mapcard">
				<div class="gobotdp-card__head">
					<h2><?php esc_html_e( 'Demand map', 'gobo-tour-dates-pro' ); ?></h2>
					<div class="gobotdp-in__keys" role="group" aria-label="<?php esc_attr_e( 'Show on the map', 'gobo-tour-dates-pro' ); ?>">
						<button type="button" class="gobotdp-in__key is-on" data-layer="fans" aria-pressed="true"><i class="is-fans"></i><?php esc_html_e( 'Fans', 'gobo-tour-dates-pro' ); ?></button>
						<button type="button" class="gobotdp-in__key is-on" data-layer="votes" aria-pressed="true"><i class="is-votes"></i><?php esc_html_e( 'City votes', 'gobo-tour-dates-pro' ); ?></button>
						<button type="button" class="gobotdp-in__key is-on" data-layer="shows" aria-pressed="true"><i class="is-shows"></i><?php esc_html_e( 'Upcoming shows', 'gobo-tour-dates-pro' ); ?></button>
					</div>
				</div>
				<div class="gobotdp-in__map" data-gobotdp-insights data-dots="<?php echo esc_url( GOBOTDP_URL . 'assets/data/world-dots.json?v=' . GOBOTDP_VERSION ); ?>" data-clusters="<?php echo esc_attr( wp_json_encode( $clusters ) ); ?>" data-pins="<?php echo esc_attr( wp_json_encode( $pins ) ); ?>" data-labels="<?php echo esc_attr( wp_json_encode( $labels ) ); ?>">
					<canvas aria-hidden="true"></canvas>
					<div class="gobotdp-in__tip" hidden></div>
					<div class="gobotdp-in__zoom">
						<button type="button" data-zoom="in" aria-label="<?php esc_attr_e( 'Zoom in', 'gobo-tour-dates-pro' ); ?>">+</button>
						<button type="button" data-zoom="out" aria-label="<?php esc_attr_e( 'Zoom out', 'gobo-tour-dates-pro' ); ?>">&minus;</button>
						<button type="button" data-zoom="fit" aria-label="<?php esc_attr_e( 'Fit everything', 'gobo-tour-dates-pro' ); ?>">&#8634;</button>
					</div>
				</div>
				<p class="description"><?php esc_html_e( 'Bigger glow, more fans. Rings are city votes. Dashed rings have no date nearby. Scroll or pinch to zoom, drag to move.', 'gobo-tour-dates-pro' ); ?></p>
			</div>

			<div class="gobotdp-cols">
				<div class="gobotdp-card">
					<div class="gobotdp-card__head"><h2><?php esc_html_e( 'Where to add a date', 'gobo-tour-dates-pro' ); ?></h2></div>
					<?php if ( ! $d['gaps'] ) : ?>
						<p class="gobotdp-in__none"><?php esc_html_e( 'Every city with fans has a show nearby. Nice routing.', 'gobo-tour-dates-pro' ); ?></p>
					<?php else : ?>
						<ol class="gobotdp-in__gaps">
						<?php
						$top = max( 1, $d['gaps'][0]['score'] );
						foreach ( array_slice( $d['gaps'], 0, 6 ) as $i => $g ) :
							?>
							<li>
								<span class="gobotdp-in__rank"><?php echo esc_html( $i + 1 ); ?></span>
								<div>
									<b><?php echo esc_html( $g['name'] ); ?></b>
									<small>
									<?php
									$bits = array();
									if ( $g['fans'] ) {
										/* translators: %s: number of fans */
										$bits[] = sprintf( _n( '%s fan', '%s fans', $g['fans'], 'gobo-tour-dates-pro' ), number_format_i18n( $g['fans'] ) );
									}
									if ( $g['votes'] ) {
										/* translators: %s: number of votes */
										$bits[] = sprintf( _n( '%s vote', '%s votes', $g['votes'], 'gobo-tour-dates-pro' ), number_format_i18n( $g['votes'] ) );
									}
									if ( null !== $g['near'] ) {
										/* translators: 1: distance, 2: city */
										$bits[] = sprintf( __( 'nearest show %1$s away (%2$s)', 'gobo-tour-dates-pro' ), self::dist( $g['near'] ), $g['nearS'] );
									}
									echo esc_html( implode( ' · ', $bits ) );
									?>
									</small>
									<i class="gobotdp-in__meter" style="--w:<?php echo esc_attr( round( $g['score'] / $top * 100 ) ); ?>%"></i>
								</div>
							</li>
						<?php endforeach; ?>
						</ol>
						<p class="description">
						<?php
						/* translators: %s: distance */
						echo esc_html( sprintf( __( 'Ranked by fans plus city votes (votes count double). Only places more than %s from an upcoming show.', 'gobo-tour-dates-pro' ), self::dist( $d['gap_km'] ) ) );
						?>
						</p>
					<?php endif; ?>
				</div>

				<div class="gobotdp-card">
					<div class="gobotdp-card__head"><h2><?php esc_html_e( 'Fan list growth', 'gobo-tour-dates-pro' ); ?></h2><span class="gobotdp-since"><?php esc_html_e( 'Last 12 weeks', 'gobo-tour-dates-pro' ); ?></span></div>
					<?php echo self::spark( $d['growth'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above. ?>
					<h2 class="gobotdp-mt"><?php esc_html_e( 'Top fan cities', 'gobo-tour-dates-pro' ); ?></h2>
					<ul class="gobotdp-cities">
					<?php
					$byfans = $d['cluster'];
					usort(
						$byfans,
						function ( $a, $b ) {
							return $b['fans'] <=> $a['fans'];
						}
					);
					$byfans = array_slice(
						array_filter(
							$byfans,
							function ( $c ) {
								return $c['fans'] > 0;
							}
						),
						0,
						6
					);
					$mf     = $byfans ? max( 1, $byfans[0]['fans'] ) : 1;
					foreach ( $byfans as $c ) :
						?>
						<li><span><?php echo esc_html( $c['name'] ); ?></span><i style="--w:<?php echo esc_attr( round( $c['fans'] / $mf * 100 ) ); ?>%"></i><b><?php echo esc_html( number_format_i18n( $c['fans'] ) ); ?></b></li>
					<?php endforeach; ?>
					</ul>
				</div>
			</div>

			<div class="gobotdp-card">
				<div class="gobotdp-card__head"><h2><?php esc_html_e( 'Show pulse', 'gobo-tour-dates-pro' ); ?></h2><span class="gobotdp-since"><?php esc_html_e( 'Upcoming shows', 'gobo-tour-dates-pro' ); ?></span></div>
				<?php if ( ! $d['pulse'] ) : ?>
					<p class="gobotdp-in__none"><?php esc_html_e( 'No upcoming shows yet.', 'gobo-tour-dates-pro' ); ?></p>
				<?php else : ?>
				<div class="gobotdp-in__scroll">
				<table class="gobotdp-table gobotdp-in__pulse">
					<thead><tr>
						<th><?php esc_html_e( 'Show', 'gobo-tour-dates-pro' ); ?></th>
						<th><?php esc_html_e( 'Buzz', 'gobo-tour-dates-pro' ); ?></th>
						<th><?php esc_html_e( 'I\'m going', 'gobo-tour-dates-pro' ); ?></th>
						<th><?php esc_html_e( 'Alerts on', 'gobo-tour-dates-pro' ); ?></th>
						<th><?php esc_html_e( 'Fans nearby', 'gobo-tour-dates-pro' ); ?></th>
						<th><?php esc_html_e( 'This week', 'gobo-tour-dates-pro' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Report', 'gobo-tour-dates-pro' ); ?></span></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $d['pulse'] as $i => $r ) : ?>
						<tr<?php echo $i >= 10 ? ' class="is-more" hidden' : ''; ?>>
							<td><b><?php echo esc_html( $r['city'] ? $r['city'] : $r['title'] ); ?></b><small class="gobotdp-in__sub">
							<?php
							echo esc_html( wp_date( 'D j M Y', GOBOTD_Show::ts( $r['date'] ) ) . ' · ' );
							/* translators: %s: number of days */
							echo esc_html( 0 === $r['days'] ? __( 'today', 'gobo-tour-dates-pro' ) : sprintf( _n( 'in %s day', 'in %s days', $r['days'], 'gobo-tour-dates-pro' ), number_format_i18n( $r['days'] ) ) );
							?>
							</small></td>
							<td><span class="gobotdp-bar"><i style="width:<?php echo esc_attr( round( ( $r['going'] + $r['watch'] ) / $max_heat * 100 ) ); ?>%"></i></span></td>
							<td><?php echo esc_html( number_format_i18n( $r['going'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $r['watch'] ) ); ?></td>
							<td><?php echo $r['located'] ? esc_html( number_format_i18n( $r['local'] ) ) : '<span title="' . esc_attr__( 'Find the venue on the map first (Tour map).', 'gobo-tour-dates-pro' ) . '">–</span>'; ?></td>
							<td>
							<?php
							$diff = $r['week'] - $r['prev'];
							echo esc_html( '+' . number_format_i18n( $r['week'] ) );
							if ( $r['week'] || $r['prev'] ) {
								echo ' <em class="gobotdp-in__trend ' . ( $diff >= 0 ? 'is-up' : 'is-down' ) . '">' . esc_html( $diff >= 0 ? '▲' : '▼' ) . '</em>';
							}
							?>
							</td>
							<td><a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gobotdp_report&show=' . $r['id'] ), 'gobotdp_report' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Promoter report', 'gobo-tour-dates-pro' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
					<?php if ( count( $d['pulse'] ) > 10 ) : ?>
					<p><button type="button" class="button gobotdp-in__all" onclick="this.parentNode.remove();document.querySelectorAll('.gobotdp-in__pulse tr.is-more').forEach(function(r){r.hidden=false;});">
						<?php
						/* translators: %s: number of shows */
						echo esc_html( sprintf( __( 'Show all %s shows', 'gobo-tour-dates-pro' ), number_format_i18n( count( $d['pulse'] ) ) ) );
						?>
					</button></p>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Fans nearby counts confirmed fans within 150 km of the venue. This week compares new I\'m going taps with the week before. The promoter report opens a printable page (save it as PDF from the print dialog). It has counts only, never names or emails.', 'gobo-tour-dates-pro' ); ?></p>
				<?php endif; ?>
			</div>
			<?php
			if ( class_exists( 'GOBOTDP_Profile' ) ) {
				GOBOTDP_Profile::admin_card( $base );
			}
			?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------- Report */

	/**
	 * Printable one-page report for a promoter or venue.
	 */
	public static function report() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'gobo-tour-dates-pro' ) );
		}
		check_admin_referer( 'gobotdp_report' );
		$id = isset( $_GET['show'] ) ? absint( $_GET['show'] ) : 0;
		if ( ! $id || GOBOTD_Post_Types::SHOW !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'Show not found.', 'gobo-tour-dates-pro' ) );
		}
		echo self::report_html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
		exit;
	}

	/**
	 * The report page.
	 *
	 * @param int $id Show ID.
	 * @return string HTML document.
	 */
	public static function report_html( $id ) {
		global $wpdb;
		$s   = GOBOTD_Show::get( $id );
		$lat = get_post_meta( $id, '_gobotdp_lat', true );
		$lng = get_post_meta( $id, '_gobotdp_lng', true );
		$p   = $wpdb->prefix;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own tables.
		$fans  = $wpdb->get_results( "SELECT city, lat, lng, created, confirmed FROM {$p}gobotdp_fans WHERE status = 'confirmed' AND lat IS NOT NULL", ARRAY_A );
		$watch = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}gobotdp_watch WHERE show_id = %d", $id ) );
		$votes = $wpdb->get_results( "SELECT name, lat, lng, votes FROM {$p}gobotdp_cities WHERE votes > 0 AND lat IS NOT NULL", ARRAY_A );
		// phpcs:enable
		$rings  = array(
			50  => 0,
			150 => 0,
			300 => 0,
		);
		$cities = array();
		$month  = 0;
		$vnear  = 0;
		if ( '' !== $lat ) {
			foreach ( (array) $fans as $f ) {
				$d = self::km( (float) $lat, (float) $lng, (float) $f['lat'], (float) $f['lng'] );
				foreach ( $rings as $r => $n ) {
					if ( $d <= $r ) {
						++$rings[ $r ];
					}
				}
				if ( $d <= 300 ) {
					$c            = trim( strtok( (string) $f['city'], ',' ) );
					$c            = '' === $c ? __( 'Other', 'gobo-tour-dates-pro' ) : $c;
					$cities[ $c ] = ( isset( $cities[ $c ] ) ? $cities[ $c ] : 0 ) + 1;
					if ( strtotime( (string) ( $f['confirmed'] ? $f['confirmed'] : $f['created'] ) ) >= time() - 30 * DAY_IN_SECONDS ) {
						++$month;
					}
				}
			}
			foreach ( (array) $votes as $v ) {
				if ( self::km( (float) $lat, (float) $lng, (float) $v['lat'], (float) $v['lng'] ) <= 150 ) {
					$vnear += (int) $v['votes'];
				}
			}
		}
		arsort( $cities );
		$cities = array_slice( $cities, 0, 6, true );
		$top    = $cities ? max( $cities ) : 1;
		$artist = get_bloginfo( 'name' );
		$when   = wp_date( 'l j F Y', GOBOTD_Show::ts( $s['date'] ) );
		$where  = trim( implode( ', ', array_filter( array( $s['title'], $s['city'] ) ) ) );
		$big    = array(
			array( number_format_i18n( $s['going'] ), __( 'fans tapped I\'m going', 'gobo-tour-dates-pro' ) ),
			array( number_format_i18n( $watch ), __( 'fans want alerts for this show', 'gobo-tour-dates-pro' ) ),
			/* translators: %s: distance */
			array( number_format_i18n( $rings[150] ), sprintf( __( 'fans on the mailing list within %s', 'gobo-tour-dates-pro' ), self::dist( 150 ) ) ),
			/* translators: %s: distance */
			array( '+' . number_format_i18n( $month ), sprintf( __( 'new fans within %s in the last 30 days', 'gobo-tour-dates-pro' ), self::dist( 300 ) ) ),
		);
		if ( $vnear ) {
			$big[] = array( number_format_i18n( $vnear ), __( 'Bring us to your city votes from this area', 'gobo-tour-dates-pro' ) );
		}
		ob_start();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $artist . ' · ' . $where ); ?></title>
<style>
	@page { size: A4; margin: 14mm; }
	* { box-sizing: border-box; }
	body { margin: 0; background: #eef0f3; color: #0d0f14; font: 14px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Inter, Helvetica, Arial, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
	.sheet { max-width: 820px; margin: 28px auto; background: #fff; border-radius: 18px; overflow: hidden; box-shadow: 0 20px 60px rgba(13,15,20,.12); }
	.top { padding: 34px 40px 30px; background: #0d0f14; color: #fff; position: relative; }
	.top::after { content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: 5px; background: linear-gradient(90deg, #ff6b6b, #ffc93c, #4cc9f0, #7b3fd6); }
	.kick { margin: 0; font-size: 11px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; opacity: .6; }
	h1 { margin: 10px 0 4px; font-size: 40px; line-height: 1.02; letter-spacing: -.03em; font-weight: 800; }
	.when { margin: 0; font-size: 16px; opacity: .85; }
	.body { padding: 30px 40px 34px; }
	.big { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin: 0 0 26px; }
	.big div { border: 1px solid #e6e8ec; border-radius: 14px; padding: 16px 18px; }
	.big b { display: block; font-size: 34px; line-height: 1; letter-spacing: -.03em; font-weight: 800; }
	.big span { display: block; margin-top: 6px; font-size: 12.5px; color: #555b66; }
	h2 { margin: 0 0 12px; font-size: 12px; letter-spacing: .12em; text-transform: uppercase; color: #555b66; }
	ul { list-style: none; margin: 0 0 24px; padding: 0; display: grid; gap: 9px; }
	li { display: grid; grid-template-columns: 150px 1fr 44px; gap: 12px; align-items: center; }
	li i { display: block; height: 10px; border-radius: 6px; background: #eef0f3; overflow: hidden; }
	li i::after { content: ""; display: block; height: 100%; width: var(--w); border-radius: inherit; background: linear-gradient(90deg, #ff6b6b, #ffc93c, #4cc9f0, #7b3fd6); }
	li b { text-align: right; font-variant-numeric: tabular-nums; }
	.note { margin: 0; padding-top: 16px; border-top: 1px solid #e6e8ec; font-size: 11.5px; color: #6b717c; }
	.bar { max-width: 820px; margin: 0 auto; padding: 18px 0 0; display: flex; justify-content: flex-end; }
	.bar button { font: 600 14px/1 inherit; padding: 12px 20px; border-radius: 999px; border: 0; background: #0d0f14; color: #fff; cursor: pointer; }
	@media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; box-shadow: none; border-radius: 0; } }
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()"><?php esc_html_e( 'Print or save as PDF', 'gobo-tour-dates-pro' ); ?></button></div>
<main class="sheet">
	<header class="top">
		<p class="kick"><?php echo esc_html( $artist . ' · ' . __( 'Fan demand report', 'gobo-tour-dates-pro' ) ); ?></p>
		<h1><?php echo esc_html( $s['city'] ? $s['city'] : $s['title'] ); ?></h1>
		<p class="when"><?php echo esc_html( $when . ( $s['city'] && $s['title'] !== $s['city'] ? ' · ' . $s['title'] : '' ) ); ?></p>
	</header>
	<section class="body">
		<div class="big">
		<?php foreach ( $big as $b ) : ?>
			<div><b><?php echo esc_html( $b[0] ); ?></b><span><?php echo esc_html( $b[1] ); ?></span></div>
		<?php endforeach; ?>
		</div>
		<?php if ( $cities ) : ?>
		<h2>
			<?php
			/* translators: %s: distance */
			echo esc_html( sprintf( __( 'Where local fans live (within %s)', 'gobo-tour-dates-pro' ), self::dist( 300 ) ) );
			?>
		</h2>
		<ul>
			<?php foreach ( $cities as $c => $n ) : ?>
			<li><span><?php echo esc_html( $c ); ?></span><i style="--w:<?php echo esc_attr( round( $n / $top * 100 ) ); ?>%"></i><b><?php echo esc_html( number_format_i18n( $n ) ); ?></b></li>
		<?php endforeach; ?>
		</ul>
		<?php endif; ?>
		<p class="note">
		<?php
		/* translators: %s: date */
		echo esc_html( sprintf( __( 'Made %s from the artist\'s own fan list. Fans opted in to hear about shows. Counts only: no names or contact details are shared.', 'gobo-tour-dates-pro' ), wp_date( 'j F Y' ) ) );
		?>
		</p>
	</section>
</main>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}
}
