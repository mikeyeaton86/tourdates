<?php
/**
 * Backstage's Look screen: the real pages beside every choice about them.
 *
 * It saves through the Customize panel's own scopes and history (LAMTD_Customize), and adds two of its
 * own: "page" (LAMTD_Layout: order, names and switches of the parts) and "parts" (LAMTD_Elements: the
 * smaller things). The pages are drawn by this site with the unsaved choices; nothing is stored until Save.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Look screen.
 */
class LAMTD_Look {

	/**
	 * What is being drawn for the Look screen: tour, show or past. Empty on every normal page view.
	 *
	 * @var string
	 */
	private static $stage = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// After post types exist, before WordPress looks at the address.
		add_action( 'init', array( __CLASS__, 'stage' ), 99 );
	}

	/**
	 * Is this page being drawn for the Look screen?
	 *
	 * @return bool
	 */
	public static function is_stage() {
		return '' !== self::$stage;
	}

	/* ---------- What can be changed ---------- */

	/**
	 * Everything the Look screen can change. The same shape as LAMTD_Customize::scopes(), and a scope
	 * can have "preview": called with unsaved changes, it uses them for the rest of this page view.
	 *
	 * @return array id => [ label, values, save, preview ].
	 */
	public static function scopes() {
		$scopes          = LAMTD_Customize::scopes();
		$scopes['page']  = array(
			'label'   => __( 'Layout', 'laminate-tour-dates' ),
			'values'  => LAMTD_Layout::flatten(),
			'save'    => array( 'LAMTD_Layout', 'save' ),
			'preview' => array( 'LAMTD_Layout', 'preview' ),
		);
		$scopes['parts'] = array(
			'label'   => __( 'Show or hide', 'laminate-tour-dates' ),
			'values'  => self::switches(),
			'save'    => static function ( $changes ) {
				LAMTD_Elements::save( array_keys( array_filter( array_merge( self::switches(), $changes ) ) ) );
			},
			'preview' => static function ( $changes ) {
				$all = array_merge( self::switches(), $changes );
				LAMTD_Elements::use_draft( array_keys( array_diff_key( $all, array_filter( $all ) ) ) );
			},
		);
		/**
		 * Scopes of the Look screen. An add-on's switches for its own parts of the page go here.
		 *
		 * @param array $scopes id => [ label, values (flat, key => string), save, preview ].
		 */
		return (array) apply_filters( 'lamtd_look_scopes', $scopes );
	}

	/**
	 * Every element switch.
	 *
	 * @return array key => "1" or "0".
	 */
	private static function switches() {
		$off = LAMTD_Elements::off();
		$out = array();
		foreach ( array_keys( LAMTD_Elements::all() ) as $k ) {
			$out[ $k ] = in_array( $k, $off, true ) ? '0' : '1';
		}
		return $out;
	}

	/* ---------- REST ---------- */

	/**
	 * Routes.
	 */
	public static function routes() {
		$can = array( 'LAMTD_Customize', 'can' );
		register_rest_route(
			'laminate/v1',
			'/backstage/look',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'read' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'write' ),
					'permission_callback' => $can,
					'args'                => array(
						'changes' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			'laminate/v1',
			'/backstage/style',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'style' ),
				'permission_callback' => $can,
				'args'                => array(
					'do'   => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'keep', 'rename', 'delete' ),
					),
					'id'   => array( 'type' => 'string' ),
					'name' => array( 'type' => 'string' ),
					'look' => array( 'type' => 'object' ),
				),
			)
		);
	}

	/**
	 * Everything the screen needs.
	 *
	 * @return WP_REST_Response
	 */
	public static function read() {
		$presets = array();
		$style   = LAMTD_Settings::style_defaults();
		foreach ( LAMTD_Settings::presets() as $k => $p ) {
			$pal           = LAMTD_Settings::palette( $k, array() );
			$presets[ $k ] = array(
				'label' => $p['label'],
				'pal'   => $pal,
				'grad'  => LAMTD_Settings::gradient( $pal, $style ),
			);
		}
		$groups = array();
		foreach ( LAMTD_Settings::color_groups() as $title => $keys ) {
			$groups[] = array( $title, LAMTD_Customize::pairs( $keys ) );
		}
		$options = array();
		foreach ( LAMTD_Settings::style_options() as $k => $o ) {
			$options[ $k ] = array( $o[0], LAMTD_Customize::pairs( $o[1] ) );
		}
		$elements = array();
		foreach ( LAMTD_Elements::all() as $k => $e ) {
			$elements[] = array( $k, $e[0], $e[1] );
		}
		$pages = array();
		foreach ( LAMTD_Layout::parts() as $page => $list ) {
			foreach ( $list as $id => $p ) {
				$pages[ $page ][] = array( 'id' => $id ) + $p;
			}
		}
		$tours = array();
		foreach ( LAMTD_Layout::tour_buttons() as $k => $t ) {
			$tours[] = array( (string) $k, $t[0], $t[1] );
		}
		$data = array(
			'presets'  => $presets,
			'maps'     => LAMTD_Settings::css_maps(),
			'classes'  => LAMTD_Settings::class_map(),
			'groups'   => $groups,
			'options'  => $options,
			'ranges'   => LAMTD_Settings::style_ranges(),
			'elements' => $elements,
			'pages'    => $pages,
			'tours'    => $tours,
			'filters'  => LAMTD_Customize::pairs( LAMTD_Settings::filter_list() ),
			'fresh'    => self::fresh(),
			// Sections that add-ons bring to the Customize panel too, such as Pro's map.
			'sections' => (array) apply_filters( 'lamtd_customize_sections', array() ),
			'stage'    => array(
				'url'   => home_url( '/' ),
				'nonce' => wp_create_nonce( 'lamtd_stage' ),
			),
			'fonts'    => LAMTD_Fonts::list_url(),
			'page'     => LAMTD_Render::list_url(),
			/**
			 * Screens of add-ons that belong with the look.
			 *
			 * @param array $links List of [ label, url ].
			 */
			'links'    => array_values( (array) apply_filters( 'lamtd_look_links', array() ) ),
		);
		return rest_ensure_response( array_merge( $data, self::state() ) );
	}

	/**
	 * What changes with every save.
	 *
	 * @return array
	 */
	private static function state() {
		$scopes = array();
		foreach ( self::scopes() as $id => $s ) {
			$scopes[ $id ] = array(
				'label'  => $s['label'],
				'values' => $s['values'],
			);
		}
		$fonts = get_option( LAMTD_Fonts::OPTION );
		return array(
			'scopes'  => $scopes,
			'earlier' => LAMTD_Customize::earlier_list(),
			'warning' => LAMTD_Fonts::LOCAL === (int) $scopes['main']['values']['google_fonts'] && is_array( $fonts ) && ! empty( $fonts['error'] ) ? $fonts['error'] : '',
		);
	}

	/**
	 * The layout as it comes, for "Put it all back".
	 *
	 * @return array Scope => values.
	 */
	private static function fresh() {
		LAMTD_Layout::use_draft( array() );
		LAMTD_Settings::use_draft( array( 'main' => array_intersect_key( LAMTD_Settings::defaults(), array_flip( LAMTD_Layout::settings_used() ) ) ) );
		$page = LAMTD_Layout::flatten();
		LAMTD_Settings::use_draft( array() );
		LAMTD_Layout::use_draft( null );
		return array(
			'page'  => $page,
			'parts' => array_fill_keys( array_keys( LAMTD_Elements::all() ), '1' ),
		);
	}

	/**
	 * Save changes.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function write( $req ) {
		$done = LAMTD_Customize::store( (array) $req->get_param( 'changes' ), array( __CLASS__, 'scopes' ) );
		return is_wp_error( $done ) ? $done : rest_ensure_response( self::state() );
	}

	/**
	 * Keep the look on screen under a name, or rename or delete a saved style.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function style( $req ) {
		$name = trim( sanitize_text_field( (string) $req->get_param( 'name' ) ) );
		$id   = sanitize_title( (string) $req->get_param( 'id' ) );
		if ( 'keep' === $req->get_param( 'do' ) ) {
			// A new name never writes over a style that is already kept.
			if ( '' !== $name && LAMTD_Styles::find( $name ) ) {
				return new WP_Error( 'lamtd_taken', __( 'You already have a style with that name.', 'laminate-tour-dates' ), array( 'status' => 409 ) );
			}
			$id = LAMTD_Styles::store( $name, LAMTD_Customize::apply( LAMTD_Settings::get(), (array) $req->get_param( 'look' ) ) );
		} elseif ( ! isset( LAMTD_Styles::all()[ $id ] ) ) {
			return new WP_Error( 'lamtd_no_style', __( 'That style is no longer there. Reload the page and try again.', 'laminate-tour-dates' ), array( 'status' => 404 ) );
		} elseif ( 'rename' === $req->get_param( 'do' ) ) {
			if ( ! LAMTD_Styles::rename( $id, $name ) ) {
				return new WP_Error( 'lamtd_taken', __( 'That name is empty, or another style has it.', 'laminate-tour-dates' ), array( 'status' => 409 ) );
			}
		} else {
			LAMTD_Styles::delete( $id );
		}
		return rest_ensure_response( array( 'id' => $id ) + self::state() );
	}

	/* ---------- The pages beside the choices ---------- */

	/**
	 * Draw one page with unsaved choices, for the Look screen only. Read only: nothing is stored.
	 */
	public static function stage() {
		if ( ! isset( $_GET['lamtd_stage'], $_POST['lamtd_nonce'] ) || is_admin() ) {
			return;
		}
		if ( ! LAMTD_Customize::can() || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['lamtd_nonce'] ) ), 'lamtd_stage' ) ) {
			wp_die( esc_html__( 'This page is too old. Reload it and try again.', 'laminate-tour-dates' ), '', array( 'response' => 403 ) );
		}
		$page        = sanitize_key( wp_unslash( $_GET['lamtd_stage'] ) );
		self::$stage = in_array( $page, array( 'show', 'past' ), true ) ? $page : 'tour';

		$changes = isset( $_POST['changes'] ) ? json_decode( wp_unslash( $_POST['changes'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every value is cleaned by the scope it belongs to.
		$changes = is_array( $changes ) ? $changes : array();
		$as      = isset( $_POST['as'] ) ? sanitize_text_field( wp_unslash( $_POST['as'] ) ) : 'main';
		$styles  = LAMTD_Styles::all();
		$id      = 0 === strpos( $as, 'style-' ) ? substr( $as, 6 ) : '';
		$as      = isset( $styles[ $id ] ) ? $as : 'main';
		$look    = 'main' === $as ? LAMTD_Settings::get() : $styles[ $id ]['data'];
		$look    = LAMTD_Customize::apply( $look, isset( $changes[ $as ] ) && is_array( $changes[ $as ] ) ? $changes[ $as ] : array() );
		// Everything stands still, so each choice can be seen as soon as it's made.
		$look['style'] = array_merge(
			$look['style'],
			array(
				'play_in'      => 'off',
				'arrive'       => 'off',
				'notice_write' => 'off',
				'left_anim'    => 'off',
			)
		);
		$settings      = array();
		foreach ( self::scopes() as $scope => $s ) {
			if ( ! empty( $s['preview'] ) && ! empty( $changes[ $scope ] ) && is_array( $changes[ $scope ] ) ) {
				$more = call_user_func( $s['preview'], $changes[ $scope ] );
				if ( 'page' === $scope ) {
					$settings = (array) $more;
				}
			}
		}
		$fonts = isset( $changes['main']['google_fonts'] ) ? array( 'google_fonts' => min( 2, max( 0, (int) $changes['main']['google_fonts'] ) ) ) : array();
		$draft = array( 'main' => array_merge( $settings, $fonts, $look ) );
		foreach ( array_keys( $styles ) as $k ) {
			// Lists with a saved style of their own show the one being changed.
			$draft[ 'style-' . $k ] = $look;
		}
		LAMTD_Settings::use_draft( $draft );

		nocache_headers();
		add_filter( 'show_admin_bar', '__return_false' );
		add_filter( 'redirect_canonical', '__return_false' );
		add_filter( 'request', array( __CLASS__, 'request' ), 999 );
		add_action( 'template_redirect', array( __CLASS__, 'draw' ), 0 );
	}

	/**
	 * Which page to draw, whatever the site's front page is.
	 *
	 * @return array Query.
	 */
	public static function request() {
		if ( 'tour' === self::$stage ) {
			$url = LAMTD_Render::list_url();
			$id  = $url ? url_to_postid( $url ) : 0;
			// The front page has no address of its own to look up.
			$id = $id || ! $url ? $id : (int) get_option( 'page_on_front' );
			return $id ? array( 'page_id' => $id ) : array();
		}
		$s = self::example( self::$stage );
		return $s ? array(
			'post_type' => LAMTD_Post_Types::SHOW,
			'p'         => $s['id'],
		) : array();
	}

	/**
	 * A show that has the most to look at.
	 *
	 * @param string $page show or past.
	 * @return array|null
	 */
	private static function example( $page ) {
		$best = null;
		$top  = -1;
		foreach ( LAMTD_Show::query( array( 'when' => 'past' === $page ? 'past' : 'upcoming' ) ) as $s ) {
			if ( 'past' === $page ) {
				$n = ( $s['setlist'] ? 2 : 0 ) + ( $s['gallery'] ? 3 : 0 ) + ( $s['running'] ? 1 : 0 );
			} else {
				$n = ( 'cancelled' === $s['status'] ? 0 : 4 ) + ( $s['running'] ? 2 : 0 ) + ( in_array( $s['status'], array( 'on', 'near' ), true ) ? 2 : 0 ) + ( $s['access'] ? 1 : 0 ) + ( 'festival' === $s['type'] ? 0 : 1 );
				$n = $s['secret'] ? 0 : $n;
			}
			if ( $n > $top || ( $n === $top && 'past' === $page ) ) {
				$best = $s;
				$top  = $n;
			}
		}
		return $best;
	}

	/**
	 * The page itself, with the theme's own styles and nothing else around it.
	 */
	public static function draw() {
		global $wp_query;
		$html = '';
		if ( $wp_query->is_singular && have_posts() ) {
			the_post();
			$html = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
		}
		if ( 'tour' === self::$stage && false === strpos( $html, 'lamtd-list' ) ) {
			// No tour page yet, or a page builder that only draws it in its own template.
			$html = do_shortcode( '[laminate_tour_dates]' );
		}
		if ( 'tour' !== self::$stage && false === strpos( $html, 'lamtd-single' ) ) {
			$say  = 'past' === self::$stage ? __( 'Your first past show will be here the morning after you play it.', 'laminate-tour-dates' ) : __( 'Add a show to see its page here.', 'laminate-tour-dates' );
			$html = '<div class="lamtd lamtd-single" data-lamtd-none><p>' . esc_html( $say ) . '</p></div>';
			wp_enqueue_style( 'lamtd' );
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Robots-Tag: noindex' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php wp_head(); ?>
</head>
<body <?php body_class( 'lamtd-stage' ); ?>>
<div class="lamtd-stage__in"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the page's own content, already filtered by the_content like on the page itself. ?></div>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	}
}
