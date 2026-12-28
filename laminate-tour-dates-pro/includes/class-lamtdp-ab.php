<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names built from $wpdb->prefix and fixed column or clause strings are interpolated; every value goes through $wpdb->prepare().
/**
 * A/B tests: show visitors one of two (or more) saved styles at random, and count how many
 * of each group click a ticket button. The results screen says which style sells better.
 *
 * Works with page caching: every visitor gets the same HTML with every style's CSS, and a
 * small script picks the visitor's style in the browser and remembers it.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * A/B tests of saved styles.
 */
class LAMTDP_AB {

	const OPTION = 'lamtdp_ab_tests';
	const TABLE  = 'lamtdp_ab';
	const PAGE   = 'lamtdp-ab';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'shortcode_atts_laminate_tour_dates', array( __CLASS__, 'shortcode_atts' ), 10, 3 );
		add_filter( 'lamtd_tour_list_output', array( __CLASS__, 'output' ), 10, 2 );
		add_filter( 'register_block_type_args', array( __CLASS__, 'block_args' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_lamtdp_ab', array( __CLASS__, 'handle' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		if ( get_option( 'lamtdp_db' ) !== LAMTDP_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create the results table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = $wpdb->prefix . self::TABLE;
		dbDelta(
			"CREATE TABLE {$table} (
				test varchar(64) NOT NULL,
				variant varchar(64) NOT NULL,
				day date NOT NULL,
				views bigint(20) unsigned NOT NULL DEFAULT 0,
				clicks bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (test,variant,day)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'lamtdp_db', LAMTDP_VERSION, false );
	}

	/**
	 * All tests: slug => [ name, variants (style ids), status running|paused, started ].
	 *
	 * @return array
	 */
	public static function tests() {
		$t = get_option( self::OPTION, array() );
		return is_array( $t ) ? $t : array();
	}

	/**
	 * One test by slug or name.
	 *
	 * @param string $ref Slug or name.
	 * @return array|null With 'slug'.
	 */
	public static function find( $ref ) {
		$ref = trim( (string) $ref );
		if ( '' === $ref ) {
			return null;
		}
		$all  = self::tests();
		$slug = sanitize_title( $ref );
		if ( isset( $all[ $slug ] ) ) {
			return array( 'slug' => $slug ) + $all[ $slug ];
		}
		foreach ( $all as $k => $t ) {
			if ( 0 === strcasecmp( $t['name'], $ref ) ) {
				return array( 'slug' => $k ) + $t;
			}
		}
		return null;
	}

	/**
	 * The saved styles a test uses that still exist.
	 *
	 * @param array $test Test.
	 * @return array Styles from LAMTD_Styles::find().
	 */
	private static function styles( $test ) {
		$out = array();
		foreach ( (array) $test['variants'] as $id ) {
			$st = LAMTD_Styles::find( $id );
			if ( $st ) {
				$out[] = $st;
			}
		}
		return $out;
	}

	/**
	 * Let the shortcode take ab="test name".
	 *
	 * @param array $out   Parsed attributes.
	 * @param array $pairs Defaults.
	 * @param array $atts  Raw attributes.
	 * @return array
	 */
	public static function shortcode_atts( $out, $pairs, $atts ) {
		$out['ab'] = isset( $atts['ab'] ) ? sanitize_text_field( $atts['ab'] ) : '';
		return $out;
	}

	/**
	 * Give the tour dates block an "A/B test" setting.
	 *
	 * @param array  $args Block type args.
	 * @param string $name Block name.
	 * @return array
	 */
	public static function block_args( $args, $name ) {
		if ( 'laminate/tour-dates' === $name ) {
			$args['attributes']           = isset( $args['attributes'] ) ? $args['attributes'] : array();
			$args['attributes']['abTest'] = array(
				'type'    => 'string',
				'default' => '',
			);
		}
		return $args;
	}

	/**
	 * Block editor: the A/B test picker.
	 */
	public static function editor_assets() {
		wp_enqueue_script( 'lamtdp-editor', LAMTDP_URL . 'assets/js/editor.js', array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), LAMTDP_VERSION, true );
		$opts = array(
			array(
				'value' => '',
				'label' => __( 'No test', 'laminate-tour-dates-pro' ),
			),
		);
		foreach ( self::tests() as $slug => $t ) {
			$opts[] = array(
				'value' => $slug,
				'label' => $t['name'],
			);
		}
		wp_localize_script( 'lamtdp-editor', 'lamtdpTests', $opts );
	}

	/**
	 * Front-end script.
	 */
	public static function register_assets() {
		wp_register_script( 'lamtdp-ab', LAMTDP_URL . 'assets/js/ab.js', array(), LAMTDP_VERSION, true );
		wp_localize_script( 'lamtdp-ab', 'lamtdpAB', array( 'url' => esc_url_raw( rest_url( 'laminate-pro/v1/ab' ) ) ) );
	}

	/**
	 * List settings from shortcode or block attributes.
	 *
	 * @param array $a Attributes.
	 * @return array
	 */
	private static function list_args( $a ) {
		$flag = function ( $v ) {
			return is_bool( $v ) ? $v : 'no' !== $v;
		};
		return array(
			'tour'    => isset( $a['tour'] ) ? sanitize_title( $a['tour'] ) : '',
			'when'    => isset( $a['when'] ) && in_array( $a['when'], array( 'upcoming', 'past', 'all' ), true ) ? $a['when'] : 'upcoming',
			'limit'   => isset( $a['limit'] ) ? absint( $a['limit'] ) : 0,
			'filters' => isset( $a['filters'] ) ? $flag( $a['filters'] ) : true,
			'chips'   => isset( $a['chips'] ) ? $flag( $a['chips'] ) : true,
			'parts'   => true,
		);
	}

	/**
	 * Swap the tour list for its A/B test version when the list names a running test.
	 *
	 * @param string $html Lite's output.
	 * @param array  $atts Shortcode or block attributes.
	 * @return string
	 */
	public static function output( $html, $atts ) {
		$ref  = ! empty( $atts['ab'] ) ? $atts['ab'] : ( ! empty( $atts['abTest'] ) ? $atts['abTest'] : '' );
		$test = self::find( $ref );
		// The Look screen shows the look being changed, not the ones being tested.
		if ( ! $test || 'running' !== $test['status'] || LAMTD_Look::is_stage() ) {
			return $html;
		}
		$styles = self::styles( $test );
		if ( count( $styles ) < 2 ) {
			return $html;
		}
		LAMTD_Render::enqueue();
		$css  = '';
		$vars = array();
		foreach ( $styles as $st ) {
			LAMTD_Settings::use_style( $st['id'], $st['data'] );
			$css   .= LAMTD_Settings::font_face_css() . '.lamtd.lamtd-s-' . $st['id'] . '{' . LAMTD_Settings::css_vars() . '}';
			$vars[] = array(
				'id'  => $st['id'],
				'cls' => LAMTD_Settings::style_classes(),
			);
			LAMTD_Styles::enqueue_fonts( $st );
			LAMTD_Settings::use_style( null, null );
		}
		LAMTD_Settings::use_style( $styles[0]['id'], $styles[0]['data'] );
		$list = LAMTD_Render::tour_list( self::list_args( $atts ) );
		LAMTD_Settings::use_style( null, null );

		wp_enqueue_script( 'lamtdp-ab' );
		$handle = 'lamtdp-ab-' . sanitize_key( $test['slug'] );
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, false, array( 'lamtd' ), LAMTDP_VERSION );
			wp_add_inline_style( $handle, wp_strip_all_tags( $css ) . '.lamtdp-ab:not(.is-ready){opacity:0;animation:lamtdp-show 0s 1.5s forwards}@keyframes lamtdp-show{to{opacity:1}}' );
		}
		wp_enqueue_style( $handle );
		return '<div class="lamtdp-ab" data-lamtdp-ab="' . esc_attr( $test['slug'] ) . '" data-lamtdp-run="' . esc_attr( (string) $test['started'] ) . '" data-lamtdp-variants="' . esc_attr( wp_json_encode( $vars ) ) . '"' . ( is_user_logged_in() ? ' data-lamtdp-nocount' : '' ) . '>'
			. $list . '</div>';
	}

	/**
	 * REST route the browser reports views and ticket clicks to.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/ab',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'hit' ),
				'args'                => array(
					'test'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'variant' => array(
						'type'     => 'string',
						'required' => true,
					),
					'event'   => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'view', 'click' ),
					),
				),
			)
		);
	}

	/**
	 * Count one view or one click.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function hit( $req ) {
		$test = self::find( $req['test'] );
		$var  = sanitize_title( $req['variant'] );
		if ( ! $test || 'running' !== $test['status'] || ! in_array( $var, (array) $test['variants'], true ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}
		self::count( $test['slug'], $var, 'click' === $req['event'] ? 'clicks' : 'views' );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Add one to today's count.
	 *
	 * @param string $test    Test slug.
	 * @param string $variant Style id.
	 * @param string $col     views or clicks.
	 */
	private static function count( $test, $variant, $col ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$col   = 'clicks' === $col ? 'clicks' : 'views';
		$day   = current_time( 'Y-m-d' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- counters in our own table; names are fixed above.
		$done = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET {$col} = {$col} + 1 WHERE test = %s AND variant = %s AND day = %s", $test, $variant, $day ) );
		if ( ! $done ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (test, variant, day, views, clicks) VALUES (%s, %s, %s, 0, 0)", $test, $variant, $day ) );
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET {$col} = {$col} + 1 WHERE test = %s AND variant = %s AND day = %s", $test, $variant, $day ) );
		}
		// phpcs:enable
	}

	/**
	 * Totals per variant.
	 *
	 * @param string $test Test slug.
	 * @return array variant => [ views, clicks ].
	 */
	public static function totals( $test ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table, read for the results screen.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT variant, SUM(views) AS v, SUM(clicks) AS c FROM {$table} WHERE test = %s GROUP BY variant", $test ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r->variant ] = array( (int) $r->v, (int) $r->c );
		}
		return $out;
	}

	/**
	 * Standard normal CDF.
	 *
	 * @param float $z Z score.
	 * @return float
	 */
	private static function phi( $z ) {
		$t = 1 / ( 1 + 0.2316419 * abs( $z ) );
		$d = 0.3989423 * exp( -$z * $z / 2 );
		$p = $d * $t * ( 0.3193815 + $t * ( -0.3565638 + $t * ( 1.781478 + $t * ( -1.821256 + $t * 1.330274 ) ) ) );
		return $z > 0 ? 1 - $p : $p;
	}

	/**
	 * Who's ahead, and how sure we are.
	 *
	 * @param array $test Test.
	 * @return array rows (id, name, views, clicks, rate), leader id, confidence 0-1, verdict.
	 */
	public static function results( $test ) {
		$tot  = self::totals( $test['slug'] );
		$rows = array();
		foreach ( (array) $test['variants'] as $id ) {
			$st     = LAMTD_Styles::find( $id );
			$v      = isset( $tot[ $id ] ) ? $tot[ $id ][0] : 0;
			$c      = isset( $tot[ $id ] ) ? min( $tot[ $id ][1], $v ) : 0;
			$rows[] = array(
				'id'     => $id,
				'name'   => $st ? $st['name'] : $id,
				'gone'   => ! $st,
				'views'  => $v,
				'clicks' => $c,
				'rate'   => $v ? $c / $v : 0,
			);
		}
		$lead = null;
		foreach ( $rows as $r ) {
			if ( ! $lead || $r['rate'] > $lead['rate'] ) {
				$lead = $r;
			}
		}
		$conf = 1;
		foreach ( $rows as $r ) {
			if ( $r['id'] === $lead['id'] ) {
				continue;
			}
			$n1 = $lead['views'];
			$n2 = $r['views'];
			if ( ! $n1 || ! $n2 ) {
				$conf = 0;
				continue;
			}
			$p  = ( $lead['clicks'] + $r['clicks'] ) / ( $n1 + $n2 );
			$se = sqrt( max( $p * ( 1 - $p ) * ( 1 / $n1 + 1 / $n2 ), 1e-12 ) );
			$z  = ( $lead['rate'] - $r['rate'] ) / $se;
			// One-sided: how sure we are the leader really is better than this one.
			$conf = min( $conf, self::phi( $z ) );
		}
		$min = PHP_INT_MAX;
		foreach ( $rows as $r ) {
			$min = min( $min, $r['views'] );
		}
		if ( $min < 100 ) {
			$verdict = 'early';
		} elseif ( $conf >= 0.95 ) {
			$verdict = 'winner';
		} else {
			$verdict = 'close';
		}
		return array(
			'rows'       => $rows,
			'leader'     => $lead ? $lead['id'] : '',
			'confidence' => $conf,
			'verdict'    => $verdict,
		);
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'A/B tests', 'laminate-tour-dates-pro' ), __( 'A/B tests', 'laminate-tour-dates-pro' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Admin URL of the tests screen.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	private static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=' . self::PAGE ) );
	}

	/**
	 * Create, pause, resume, reset, delete, or use the winner.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_ab' );
		global $wpdb;
		$all = self::tests();
		$do  = isset( $_POST['do'] ) ? sanitize_text_field( wp_unslash( $_POST['do'] ) ) : '';
		$bit = explode( ':', $do );
		$act = $bit[0];
		$id  = isset( $bit[1] ) ? sanitize_title( $bit[1] ) : '';
		$msg = '';
		if ( 'create' === $act ) {
			$name = isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 50 ) : '';
			$vars = isset( $_POST['variants'] ) ? array_values( array_unique( array_filter( array_map( 'sanitize_title', (array) wp_unslash( $_POST['variants'] ) ) ) ) ) : array();
			$vars = array_values(
				array_filter(
					$vars,
					function ( $v ) {
						return (bool) LAMTD_Styles::find( $v );
					}
				)
			);
			if ( '' === $name ) {
				/* translators: %d: test number */
				$name = sprintf( __( 'Test %d', 'laminate-tour-dates-pro' ), count( $all ) + 1 );
			}
			if ( count( $vars ) < 2 ) {
				$msg = 'need2';
			} else {
				$slug = sanitize_title( $name );
				$slug = '' === $slug ? 'test' : $slug;
				$base = $slug;
				$n    = 2;
				while ( isset( $all[ $slug ] ) ) {
					$slug = $base . '-' . $n;
					++$n;
				}
				$all[ $slug ] = array(
					'name'     => $name,
					'variants' => $vars,
					'status'   => 'running',
					'started'  => time(),
				);
				$msg          = 'created';
			}
		} elseif ( isset( $all[ $id ] ) ) {
			$table = $wpdb->prefix . self::TABLE;
			if ( 'pause' === $act || 'resume' === $act ) {
				$all[ $id ]['status'] = 'pause' === $act ? 'paused' : 'running';
				$msg                  = 'pause' === $act ? 'paused' : 'resumed';
			} elseif ( 'reset' === $act || 'delete' === $act ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE test = %s", $id ) );
				if ( 'delete' === $act ) {
					unset( $all[ $id ] );
				} else {
					// A new start time makes every browser count as a new visitor again.
					$all[ $id ]['started'] = time();
				}
				$msg = 'reset' === $act ? 'reset' : 'deleted';
			} elseif ( 'apply' === $act && isset( $bit[2] ) ) {
				$st = LAMTD_Styles::find( sanitize_title( $bit[2] ) );
				if ( $st ) {
					$s = LAMTD_Settings::get();
					foreach ( LAMTD_Styles::keys() as $k ) {
						if ( array_key_exists( $k, $st['data'] ) ) {
							$s[ $k ] = $st['data'][ $k ];
						}
					}
					update_option( LAMTD_Settings::OPTION, $s );
					$all[ $id ]['status'] = 'paused';
					$msg                  = 'applied';
				}
			}
		}
		update_option( self::OPTION, $all, false );
		wp_safe_redirect( self::url( array( 'done' => $msg ) ) );
		exit;
	}

	/**
	 * The A/B tests screen.
	 */
	public static function page() {
		$styles = LAMTD_Styles::all();
		$tests  = self::tests();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$msgs = array(
			'created' => __( 'Test started. Add it to a page with the block\'s "A/B test" setting or the shortcode below.', 'laminate-tour-dates-pro' ),
			'need2'   => __( 'Pick at least two different saved styles.', 'laminate-tour-dates-pro' ),
			'paused'  => __( 'Test paused. Everyone sees the first style until you resume it.', 'laminate-tour-dates-pro' ),
			'resumed' => __( 'Test running again.', 'laminate-tour-dates-pro' ),
			'reset'   => __( 'Results cleared. The test starts again from zero.', 'laminate-tour-dates-pro' ),
			'deleted' => __( 'Test deleted.', 'laminate-tour-dates-pro' ),
			'applied' => __( 'Done: that style is now the look of your whole site, and the test is paused.', 'laminate-tour-dates-pro' ),
		);
		wp_enqueue_style( 'lamtdp-admin', LAMTDP_URL . 'assets/css/admin.css', array(), LAMTDP_VERSION );
		?>
		<div class="wrap lamtdp-wrap">
			<h1><?php esc_html_e( 'A/B tests', 'laminate-tour-dates-pro' ); ?></h1>
			<?php if ( isset( $msgs[ $done ] ) ) : ?>
				<div class="notice notice-<?php echo 'need2' === $done ? 'warning' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $msgs[ $done ] ); ?></p></div>
			<?php endif; ?>
			<p class="lamtdp-lede"><?php esc_html_e( 'Find out which look sells more tickets. Visitors are split at random between your saved styles, and each keeps seeing the same one. Laminate counts how many people in each group click a ticket button.', 'laminate-tour-dates-pro' ); ?></p>

			<?php if ( count( $styles ) < 2 ) : ?>
				<div class="lamtdp-card">
					<h2><?php esc_html_e( 'First, save two styles', 'laminate-tour-dates-pro' ); ?></h2>
					<?php /* translators: %s: link to settings */ ?>
					<p><?php printf( esc_html__( 'Go to %s, make a look and save it as Style A, change it and save it as Style B. Then come back here.', 'laminate-tour-dates-pro' ), '<a href="' . esc_url( LAMTD_Backstage::url( 'look/style' ) ) . '">' . esc_html__( 'Settings > Saved styles', 'laminate-tour-dates-pro' ) . '</a>' ); ?></p>
				</div>
			<?php else : ?>
				<form class="lamtdp-card lamtdp-new" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="lamtdp_ab">
					<?php wp_nonce_field( 'lamtdp_ab' ); ?>
					<h2><?php esc_html_e( 'New test', 'laminate-tour-dates-pro' ); ?></h2>
					<div class="lamtdp-new__row">
						<label><span><?php esc_html_e( 'Name', 'laminate-tour-dates-pro' ); ?></span><input name="name" maxlength="50" placeholder="<?php esc_attr_e( 'e.g. Summer tour page', 'laminate-tour-dates-pro' ); ?>"></label>
						<?php
						$keys = array_keys( $styles );
						foreach ( array( 'A', 'B', 'C' ) as $n => $letter ) :
							?>
							<label><span>
							<?php
							/* translators: %s: A, B or C */
							printf( esc_html__( 'Style %s', 'laminate-tour-dates-pro' ), esc_html( $letter ) );
							echo 2 === $n ? ' <em>' . esc_html__( '(optional)', 'laminate-tour-dates-pro' ) . '</em>' : '';
							?>
							</span>
								<select name="variants[]">
									<?php if ( 2 === $n ) : ?>
										<option value=""><?php esc_html_e( 'None', 'laminate-tour-dates-pro' ); ?></option>
									<?php endif; ?>
									<?php foreach ( $styles as $sid => $st ) : ?>
										<option value="<?php echo esc_attr( $sid ); ?>" <?php selected( 2 !== $n && isset( $keys[ $n ] ) && $keys[ $n ] === $sid ); ?>><?php echo esc_html( $st['name'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						<?php endforeach; ?>
						<button class="button button-primary" name="do" value="create"><?php esc_html_e( 'Start test', 'laminate-tour-dates-pro' ); ?></button>
					</div>
				</form>
			<?php endif; ?>

			<?php
			foreach ( $tests as $slug => $t ) :
				$t['slug'] = $slug;
				$res       = self::results( $t );
				$max       = 0;
				foreach ( $res['rows'] as $r ) {
					$max = max( $max, $r['rate'] );
				}
				?>
				<section class="lamtdp-card lamtdp-test">
					<header class="lamtdp-test__head">
						<div>
							<h2><?php echo esc_html( $t['name'] ); ?> <span class="lamtdp-pill is-<?php echo esc_attr( $t['status'] ); ?>"><?php echo 'running' === $t['status'] ? esc_html__( 'Running', 'laminate-tour-dates-pro' ) : esc_html__( 'Paused', 'laminate-tour-dates-pro' ); ?></span></h2>
							<code>[laminate_tour_dates ab="<?php echo esc_html( $t['name'] ); ?>"]</code>
						</div>
						<p class="lamtdp-verdict is-<?php echo esc_attr( $res['verdict'] ); ?>">
							<?php
							$lead = '';
							foreach ( $res['rows'] as $r ) {
								if ( $r['id'] === $res['leader'] ) {
									$lead = $r['name'];
								}
							}
							if ( 'winner' === $res['verdict'] ) {
								/* translators: 1: style name, 2: percent */
								printf( esc_html__( '%1$s sells better (%2$s sure).', 'laminate-tour-dates-pro' ), '<b>' . esc_html( $lead ) . '</b>', esc_html( number_format_i18n( $res['confidence'] * 100, 0 ) . '%' ) );
							} elseif ( 'close' === $res['verdict'] ) {
								/* translators: 1: style name, 2: percent */
								printf( esc_html__( '%1$s is ahead, but it\'s too close to call (%2$s sure). Keep it running.', 'laminate-tour-dates-pro' ), '<b>' . esc_html( $lead ) . '</b>', esc_html( number_format_i18n( $res['confidence'] * 100, 0 ) . '%' ) );
							} else {
								esc_html_e( 'Collecting results. Laminate needs at least 100 visitors on each style before it calls a winner.', 'laminate-tour-dates-pro' );
							}
							?>
						</p>
					</header>
					<table class="lamtdp-res">
						<thead><tr><th><?php esc_html_e( 'Style', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'Visitors', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'Clicked tickets', 'laminate-tour-dates-pro' ); ?></th><th><?php esc_html_e( 'Ticket click rate', 'laminate-tour-dates-pro' ); ?></th><th></th></tr></thead>
						<tbody>
						<?php foreach ( $res['rows'] as $r ) : ?>
							<tr class="<?php echo $r['id'] === $res['leader'] && 'early' !== $res['verdict'] ? 'is-lead' : ''; ?>">
								<td><b><?php echo esc_html( $r['name'] ); ?></b><?php echo $r['gone'] ? ' <em>' . esc_html__( '(style deleted)', 'laminate-tour-dates-pro' ) . '</em>' : ''; ?></td>
								<td><?php echo esc_html( number_format_i18n( $r['views'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $r['clicks'] ) ); ?></td>
								<td class="lamtdp-rate"><span class="lamtdp-bar"><i style="width:<?php echo esc_attr( $max ? round( $r['rate'] / $max * 100 ) : 0 ); ?>%"></i></span> <?php echo esc_html( number_format_i18n( $r['rate'] * 100, 1 ) ); ?>%</td>
								<td>
									<?php if ( ! $r['gone'] ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="lamtdp_ab"><?php wp_nonce_field( 'lamtdp_ab' ); ?>
											<button class="button<?php echo 'winner' === $res['verdict'] && $r['id'] === $res['leader'] ? ' button-primary' : ''; ?>" name="do" value="apply:<?php echo esc_attr( $slug . ':' . $r['id'] ); ?>" onclick="return confirm(this.dataset.q)" data-q="<?php esc_attr_e( 'Use this style for your whole site and pause the test?', 'laminate-tour-dates-pro' ); ?>"><?php esc_html_e( 'Use on whole site', 'laminate-tour-dates-pro' ); ?></button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<form class="lamtdp-test__acts" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="lamtdp_ab"><?php wp_nonce_field( 'lamtdp_ab' ); ?>
						<?php if ( 'running' === $t['status'] ) : ?>
							<button class="button" name="do" value="pause:<?php echo esc_attr( $slug ); ?>"><?php esc_html_e( 'Pause', 'laminate-tour-dates-pro' ); ?></button>
						<?php else : ?>
							<button class="button" name="do" value="resume:<?php echo esc_attr( $slug ); ?>"><?php esc_html_e( 'Resume', 'laminate-tour-dates-pro' ); ?></button>
						<?php endif; ?>
						<button class="button" name="do" value="reset:<?php echo esc_attr( $slug ); ?>" onclick="return confirm(this.dataset.q)" data-q="<?php esc_attr_e( 'Clear all results and start again?', 'laminate-tour-dates-pro' ); ?>"><?php esc_html_e( 'Reset results', 'laminate-tour-dates-pro' ); ?></button>
						<button class="button-link button-link-delete" name="do" value="delete:<?php echo esc_attr( $slug ); ?>" onclick="return confirm(this.dataset.q)" data-q="<?php esc_attr_e( 'Delete this test and its results?', 'laminate-tour-dates-pro' ); ?>"><?php esc_html_e( 'Delete test', 'laminate-tour-dates-pro' ); ?></button>
						<?php /* translators: %s: date */ ?>
						<span class="lamtdp-since"><?php printf( esc_html__( 'Started %s', 'laminate-tour-dates-pro' ), esc_html( date_i18n( get_option( 'date_format' ), (int) $t['started'] ) ) ); ?></span>
					</form>
				</section>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Visitors who are logged in to your site aren\'t counted, so checking the page yourself doesn\'t change the results. A style keeps its saved look during the test; changes to labels and the sold-out stamp follow your main style.', 'laminate-tour-dates-pro' ); ?></p>
		</div>
		<?php
	}
}
