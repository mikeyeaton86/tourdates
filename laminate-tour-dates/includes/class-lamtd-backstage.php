<?php
/**
 * Backstage: Laminate's own full-screen place for shows. The list, adding shows by writing them the
 * way you'd text them, and the show form.
 *
 * It works on the same shows, tours and fields as the WordPress screens, which stay available, so
 * nothing is moved or converted. The screen prints its own page: WordPress's admin styles and other
 * plugins' notices can't get in its way.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Backstage screen and the REST routes behind it.
 */
class LAMTD_Backstage {

	const PAGE = 'lamtd-shows';

	/**
	 * True while a show is being saved from this screen, so add-ons can put slow work off until later.
	 *
	 * @var bool
	 */
	private static $saving = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_head', array( __CLASS__, 'hide_menu_item' ) );
		add_action( 'load-edit.php', array( __CLASS__, 'from_list' ) );
		add_action( 'load-post-new.php', array( __CLASS__, 'from_new' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'get_edit_post_link', array( __CLASS__, 'edit_link' ), 10, 3 );
	}

	/**
	 * Whether a show is being saved from this screen right now.
	 *
	 * @return bool
	 */
	public static function is_saving() {
		return self::$saving;
	}

	/* ---------- Getting here ---------- */

	/**
	 * The screen's address.
	 *
	 * @param string $go Part to open: "add", "new" or "show/12".
	 * @return string
	 */
	public static function url( $go = '' ) {
		return admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=' . self::PAGE ) . ( $go ? '#/' . $go : '' );
	}

	/**
	 * Register the screen.
	 */
	public static function menu() {
		$hook = add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'Shows', 'laminate-tour-dates' ), __( 'Shows', 'laminate-tour-dates' ), 'edit_posts', self::PAGE, '__return_null' );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'page' ) );
		}
	}

	/**
	 * "All shows" already leads here, so the menu doesn't need a second way in. Done late, after
	 * WordPress has used the menu to check who may open the screen.
	 */
	public static function hide_menu_item() {
		remove_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, self::PAGE );
	}

	/**
	 * Is this a plain visit to a shows screen, with nothing else asked for in the address?
	 *
	 * @return bool
	 */
	private static function plain_visit() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only looks at which screen was asked for.
		$get = isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' === $_SERVER['REQUEST_METHOD'];
		return $get && array( 'post_type' ) === array_keys( $_GET ) && LAMTD_Post_Types::SHOW === $_GET['post_type'] && current_user_can( 'edit_posts' );
		// phpcs:enable
	}

	/**
	 * From the WordPress list to this screen. Its filters, bulk actions and "all_posts=1" still open the list itself.
	 */
	public static function from_list() {
		if ( self::plain_visit() ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	/**
	 * From "Add show" to this screen. "lamtd_classic=1" opens the WordPress editor.
	 */
	public static function from_new() {
		if ( self::plain_visit() ) {
			wp_safe_redirect( self::url( 'add' ) );
			exit;
		}
	}

	/**
	 * "Edit show" in the toolbar on your own pages opens the show here.
	 *
	 * @param string $link    Edit link.
	 * @param int    $post_id Post ID.
	 * @param string $context "display" when the link will be printed.
	 * @return string
	 */
	public static function edit_link( $link, $post_id, $context ) {
		if ( $link && ! is_admin() && LAMTD_Post_Types::SHOW === get_post_type( $post_id ) ) {
			$url = self::url( 'show/' . (int) $post_id );
			return 'display' === $context ? esc_url( $url ) : $url;
		}
		return $link;
	}

	/* ---------- The page ---------- */

	/**
	 * Print the screen and stop.
	 */
	public static function page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates' ) );
		}
		LAMTD_Render::register_assets();
		wp_enqueue_media();
		wp_enqueue_style( 'lamtd' );
		wp_add_inline_style( 'lamtd', wp_strip_all_tags( LAMTD_Settings::font_face_css() . '.lamtd{' . LAMTD_Settings::css_vars() . '}' . LAMTD_Elements::css() . '.lamtd .lamtd-rv{opacity:1;transform:none;filter:none}' ) );
		LAMTD_Fonts::enqueue();
		wp_enqueue_style( 'lamtd-backstage', LAMTD_URL . 'assets/css/backstage.css', array(), LAMTD_VERSION );
		wp_enqueue_script( 'lamtd-cities', LAMTD_URL . 'assets/js/backstage-cities.js', array(), LAMTD_VERSION, true );
		wp_enqueue_script( 'lamtd-reader', LAMTD_URL . 'assets/js/backstage-reader.js', array( 'lamtd-cities' ), LAMTD_VERSION, true );
		wp_enqueue_script( 'lamtd-setlist-paste', LAMTD_URL . 'assets/js/setlist-paste.js', array(), LAMTD_VERSION, true );
		wp_enqueue_script( 'lamtd-backstage', LAMTD_URL . 'assets/js/backstage.js', array( 'lamtd-reader', 'lamtd-setlist-paste', 'wp-api-fetch', 'wp-i18n' ), LAMTD_VERSION, true );
		wp_set_script_translations( 'lamtd-backstage', 'laminate-tour-dates', LAMTD_DIR . 'languages' );
		wp_enqueue_script( 'lamtd-backstage-merch', LAMTD_URL . 'assets/js/backstage-merch.js', array( 'lamtd-backstage' ), LAMTD_VERSION, true );
		wp_set_script_translations( 'lamtd-backstage-merch', 'laminate-tour-dates', LAMTD_DIR . 'languages' );
		if ( LAMTD_Customize::can() ) {
			wp_enqueue_script( 'lamtd-font-picker', LAMTD_URL . 'assets/js/font-picker.js', array(), LAMTD_VERSION, true );
			foreach ( array( 'look', 'prefs' ) as $place ) {
				wp_enqueue_script( 'lamtd-backstage-' . $place, LAMTD_URL . 'assets/js/backstage-' . $place . '.js', array( 'lamtd-backstage', 'lamtd-font-picker' ), LAMTD_VERSION, true );
				wp_set_script_translations( 'lamtd-backstage-' . $place, 'laminate-tour-dates', LAMTD_DIR . 'languages' );
			}
		}
		wp_add_inline_script( 'lamtd-backstage', 'window.lamtdBackstage=' . wp_json_encode( self::data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		/**
		 * The Backstage screen is being printed. Add-ons enqueue their own files here.
		 */
		do_action( 'lamtd_backstage_enqueue' );

		// WordPress's old emoji styles aren't needed here.
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<title><?php echo esc_html( __( 'Shows', 'laminate-tour-dates' ) . ' ‹ ' . get_bloginfo( 'name' ) ); ?></title>
		<?php wp_print_styles(); ?>
</head>
<body class="lamtd-backstage wp-core-ui">
<div id="lbs">
	<div id="lbs-app"><nav id="lbs-rail" aria-label="<?php esc_attr_e( 'Laminate', 'laminate-tour-dates' ); ?>"></nav><main id="lbs-main" tabindex="-1"></main></div>
	<nav id="lbs-mob" aria-label="<?php esc_attr_e( 'Laminate', 'laminate-tour-dates' ); ?>"></nav>
	<div id="lbs-toast" role="status" aria-live="polite"></div>
</div>
<noscript><p><?php esc_html_e( 'This screen needs JavaScript.', 'laminate-tour-dates' ); ?> <a href="<?php echo esc_url( self::classic_url() ); ?>"><?php esc_html_e( 'Open the WordPress list instead', 'laminate-tour-dates' ); ?></a></p></noscript>
		<?php
		wp_print_media_templates();
		wp_print_scripts();
		wp_print_footer_scripts();
		?>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * The WordPress list.
	 *
	 * @return string
	 */
	private static function classic_url() {
		return admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&all_posts=1' );
	}

	/**
	 * Everything the screen needs to start.
	 *
	 * @return array
	 */
	private static function data() {
		$set     = LAMTD_Settings::get();
		$notices = array();
		foreach ( LAMTD_Notices::types() as $k => $t ) {
			$notices[ $k ] = array( 'custom' === $k ? __( 'Write my own', 'laminate-tour-dates' ) : LAMTD_Notices::word( $k ), $t[1], LAMTD_Notices::icon( $t[2] ) );
		}
		$outlets = array();
		foreach ( LAMTD_Outlets::catalogue() as $k => $o ) {
			$outlets[ $k ] = array( $o[0], (string) $o[3] );
		}
		$count = wp_count_posts( LAMTD_Post_Types::SHOW );
		$data  = array(
			'shows'   => self::all(),
			'tours'   => self::tours(),
			'artist'  => (string) $set['artist'],
			'site'    => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'photo'   => LAMTD_Render::card_photo(),
			'mark'    => LAMTD_Render::logomark( 48 ),
			'today'   => LAMTD_Show::today(),
			'locale'  => str_replace( '_', '-', get_user_locale() ),
			'clock'   => preg_match( '/[HG]/', (string) get_option( 'time_format' ) ) ? 24 : 12,
			'week'    => (int) get_option( 'start_of_week' ),
			'can'     => array(
				'manage'  => current_user_can( 'manage_options' ),
				'publish' => current_user_can( 'publish_posts' ),
				'tours'   => current_user_can( 'manage_categories' ),
				'upload'  => current_user_can( 'upload_files' ),
				'bin'     => (bool) EMPTY_TRASH_DAYS,
			),
			'status'  => LAMTD_Show::statuses(),
			'notices' => $notices,
			'tones'   => LAMTD_Notices::tones(),
			'outlets' => $outlets,
			'access'  => LAMTD_Show::access(),
			'ages'    => LAMTD_Show::ages(),
			'sizes'   => LAMTD_Show::sizes(),
			'regions' => LAMTD_Show::regions(),
			'when'    => LAMTD_Running::when(),
			'past'    => LAMTD_Running::past(),
			'usual'   => array(
				'run_show'  => $set['running_show'],
				'run_times' => $set['running_times'],
				'run_past'  => $set['running_past'],
			),
			'nav'     => self::nav(),
			'extras'  => LAMTD_More::listed(),
			'binned'  => isset( $count->trash ) ? (int) $count->trash : 0,
			'urls'    => array(
				'classic' => self::classic_url(),
				'bin'     => admin_url( 'edit.php?post_status=trash&post_type=' . LAMTD_Post_Types::SHOW ),
				'wp'      => admin_url(),
				'help'    => 'https://laminatetourdates.com/docs/',
				'more'    => LAMTD_More::url( 0 ),
			),
		);
		/**
		 * Filters what the Backstage screen starts with.
		 *
		 * Add-ons can add "import" (url and label: another way to add shows) and "shop"
		 * (the same for merch). What a show has besides its form is added with "lamtd_more_parts".
		 *
		 * @param array $data Everything the screen needs.
		 */
		return (array) apply_filters( 'lamtd_backstage_data', $data );
	}

	/**
	 * The places in the side rail.
	 *
	 * @return array List of [ key, label, url, here, count ].
	 */
	public static function nav() {
		$nav = array(
			array(
				'key'   => 'shows',
				'label' => __( 'Shows', 'laminate-tour-dates' ),
			),
			array(
				'key'   => 'merch',
				'label' => __( 'Merch', 'laminate-tour-dates' ),
				'url'   => self::url( 'merch' ),
				'here'  => true,
			),
		);
		if ( current_user_can( 'manage_options' ) ) {
			foreach ( array(
				'look'  => __( 'Look', 'laminate-tour-dates' ),
				'prefs' => __( 'Settings', 'laminate-tour-dates' ),
			) as $key => $label ) {
				$nav[] = array(
					'key'   => $key,
					'label' => $label,
					'url'   => self::url( $key ),
					// Part of this screen: no page load needed.
					'here'  => true,
				);
			}
		}
		/**
		 * Filters the places in the Backstage side rail.
		 *
		 * @param array $nav List of [ key (also the icon: shows, fans, music, merch, look, prefs), label, url, count (optional) ].
		 */
		return array_values( (array) apply_filters( 'lamtd_backstage_nav', $nav ) );
	}

	/* ---------- Reading ---------- */

	/**
	 * Post statuses this screen works with.
	 *
	 * @return array
	 */
	private static function post_statuses() {
		return array( 'publish', 'future', 'draft', 'pending', 'private' );
	}

	/**
	 * Every show this person may edit.
	 *
	 * @return array
	 */
	private static function all() {
		$posts = get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'post_status'    => self::post_statuses(),
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$out[] = self::pack( $post );
			}
		}
		return $out;
	}

	/**
	 * One show, as the screen uses it: the plugin's own field names, unformatted.
	 *
	 * @param WP_Post $post Show.
	 * @return array
	 */
	private static function pack( $post ) {
		$d     = LAMTD_Show::get( $post );
		$terms = get_the_terms( $post, LAMTD_Post_Types::TOUR );
		$keep  = array_merge( array_keys( LAMTD_Post_Types::fields() ), array( 'play_days', 'going' ) );
		$out   = array_intersect_key( $d, array_flip( $keep ) );
		unset( $out['play_date'], $out['play_more'] );
		return array_merge(
			$out,
			array(
				'id'          => $post->ID,
				'title'       => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
				'post'        => $post->post_status,
				'live_on'     => 'future' === $post->post_status ? substr( $post->post_date, 0, 10 ) : '',
				'tour'        => $terms && ! is_wp_error( $terms ) ? (int) $terms[0]->term_id : 0,
				'left'        => (int) $d['left'],
				// Shows saved by older versions can be without these.
				'near_mode'   => 'text' === $d['near_mode'] ? 'text' : 'pct',
				'age'         => $d['age'] ? $d['age'] : 'all',
				'running'     => is_array( $d['running'] ) ? $d['running'] : array(),
				'photo'       => (int) get_post_thumbnail_id( $post ),
				'outlets'     => LAMTD_Outlets::stored( $post->ID ),
				'outlet'      => (string) get_post_meta( $post->ID, '_lamtd_ticket_outlet', true ),
				'outlet_note' => (string) get_post_meta( $post->ID, '_lamtd_ticket_note', true ),
				'url'         => 'publish' === $post->post_status ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post ),
				'bin'         => current_user_can( 'delete_post', $post->ID ),
			)
		);
	}

	/**
	 * Every tour.
	 *
	 * @return array
	 */
	private static function tours() {
		$terms = get_terms(
			array(
				'taxonomy'   => LAMTD_Post_Types::TOUR,
				'hide_empty' => false,
				'orderby'    => 'term_id',
				'order'      => 'DESC',
			)
		);
		$out   = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
			$tour  = LAMTD_Show::tour( $t );
			$out[] = array(
				'id'       => $t->term_id,
				'name'     => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
				'subtitle' => (string) $tour['subtitle'],
				'color'    => $tour['color'] ? $tour['color'] : '#FFC93C',
			);
		}
		return $out;
	}

	/* ---------- REST ---------- */

	/**
	 * Register routes.
	 */
	public static function routes() {
		$can  = static function () {
			return current_user_can( 'edit_posts' );
		};
		$list = static function ( $key, $max ) {
			return array(
				$key => array(
					'type'     => 'array',
					'required' => true,
					'maxItems' => $max,
					'items'    => array( 'type' => 'object' ),
				),
			);
		};
		register_rest_route(
			'laminate/v1',
			'/backstage/save',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_save' ),
				'permission_callback' => $can,
				'args'                => $list( 'ops', 200 ),
			)
		);
		register_rest_route(
			'laminate/v1',
			'/backstage/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_preview' ),
				'permission_callback' => $can,
				'args'                => $list( 'shows', 8 ),
			)
		);
		register_rest_route(
			'laminate/v1',
			'/backstage/photos',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_photos' ),
				'permission_callback' => $can,
				'args'                => array(
					'ids' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'laminate/v1',
			'/backstage/photo/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_photo' ),
					'permission_callback' => array( __CLASS__, 'can_photo' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_photo_save' ),
					'permission_callback' => array( __CLASS__, 'can_photo' ),
				),
			)
		);
	}

	/**
	 * Only people who can edit the photo in WordPress can change its details.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return bool
	 */
	public static function can_photo( $req ) {
		return wp_attachment_is_image( (int) $req['id'] ) && current_user_can( 'edit_post', (int) $req['id'] );
	}

	/**
	 * One photo: what stays in view when it's cropped, and who took it.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array
	 */
	public static function rest_photo( $req ) {
		$id   = (int) $req['id'];
		$img  = wp_get_attachment_image_src( $id, 'large' );
		$auto = LAMTD_Render::photo_focus( 0, $img ? $img[1] : 0, $img ? $img[2] : 0 );
		return array(
			'url'     => $img ? $img[0] : '',
			'focus'   => LAMTD_Admin::focus( get_post_meta( $id, '_lamtd_focus', true ) ),
			'auto'    => $auto['x'] . ',' . $auto['y'],
			'ig'      => LAMTD_Admin::ig( get_post_meta( $id, '_lamtd_ig', true ) ),
			'caption' => (string) wp_get_attachment_caption( $id ),
		);
	}

	/**
	 * Save a photo's details.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array
	 */
	public static function rest_photo_save( $req ) {
		$id   = (int) $req['id'];
		$meta = array(
			'_lamtd_focus' => LAMTD_Admin::focus( $req['focus'] ),
			'_lamtd_ig'    => is_string( $req['ig'] ) ? LAMTD_Admin::ig( $req['ig'] ) : '',
		);
		foreach ( $meta as $k => $v ) {
			if ( '' === $v ) {
				delete_post_meta( $id, $k );
			} else {
				update_post_meta( $id, $k, $v );
			}
		}
		if ( is_string( $req['caption'] ) && wp_get_attachment_caption( $id ) !== $req['caption'] ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_excerpt' => sanitize_text_field( $req['caption'] ),
					)
				)
			);
		}
		return self::rest_photo( $req );
	}

	/**
	 * Small versions of photos, for the form.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array ID => address.
	 */
	public static function rest_photos( $req ) {
		$out = array();
		foreach ( array_slice( wp_parse_id_list( $req['ids'] ), 0, 200 ) as $id ) {
			$url = wp_attachment_is_image( $id ) && current_user_can( 'read_post', $id ) ? wp_get_attachment_image_url( $id, 'medium' ) : '';
			if ( $url ) {
				$out[ $id ] = $url;
			}
		}
		return (object) $out;
	}

	/**
	 * Shows as fans will see them, before they are saved, drawn by the same code as the real page.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array html.
	 */
	public static function rest_preview( $req ) {
		$rows = '';
		$run  = '';
		foreach ( $req['shows'] as $in ) {
			$s     = self::unsaved( $in );
			$rows .= LAMTD_Render::row( $s );
			if ( ! empty( $in['line_up'] ) ) {
				// Show the whole line-up here. What fans see before the day is chosen beside it.
				$s['run_show']  = 'now';
				$s['run_times'] = 'off' === $s['run_times'] ? 'off' : 'now';
				$s['run_past']  = 'keep';
				$run            = LAMTD_Running::html( $s );
			}
		}
		$cls  = esc_attr( LAMTD_Settings::style_classes() );
		$html = '<div class="lamtd lamtd-list ' . $cls . '"><ol class="lamtd-rows">' . $rows . '</ol></div>';
		if ( $run ) {
			$html .= '<div class="lamtd lamtd-single ' . $cls . '">' . $run . '</div>';
		}
		return array( 'html' => LAMTD_Kses::clean( $html ) );
	}

	/**
	 * A show made of what is in the form, on top of what is saved.
	 *
	 * @param array $in Fields.
	 * @return array Show, as LAMTD_Show::get() gives it.
	 */
	private static function unsaved( $in ) {
		$id   = isset( $in['id'] ) ? absint( $in['id'] ) : 0;
		$post = $id && current_user_can( 'edit_post', $id ) ? get_post( $id ) : null;
		if ( $post && LAMTD_Post_Types::SHOW === $post->post_type ) {
			$s = LAMTD_Show::get( $post );
		} else {
			$s = array(
				'id'    => 0,
				'title' => '',
				'url'   => home_url( '/' ),
				'going' => 0,
				'tour'  => null,
			);
			foreach ( LAMTD_Post_Types::fields() as $key => $type ) {
				$s[ $key ] = LAMTD_Post_Types::sanitize( '', $type );
			}
		}
		$s = array_merge( $s, self::fields( $in ) );
		if ( isset( $in['title'] ) ) {
			$s['title'] = sanitize_text_field( $in['title'] );
		}
		if ( '' === $s['title'] ) {
			$s['title'] = __( 'Venue to come', 'laminate-tour-dates' );
		}
		if ( isset( $in['tour'] ) ) {
			$term      = get_term( absint( $in['tour'] ), LAMTD_Post_Types::TOUR );
			$s['tour'] = $term && ! is_wp_error( $term ) ? LAMTD_Show::tour( $term ) : null;
		}
		foreach ( array( 'outlet', 'outlet_note' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$s[ $k ] = sanitize_text_field( $in[ $k ] );
			}
		}
		if ( isset( $in['outlets'] ) ) {
			$s['outlets'] = LAMTD_Outlets::clean( $in['outlets'] );
		}
		return LAMTD_Show::shape( $s );
	}

	/**
	 * The plugin's own fields out of what the screen sent, cleaned. Fields that weren't sent stay out.
	 *
	 * @param array $in Raw fields.
	 * @return array
	 */
	private static function fields( $in ) {
		if ( isset( $in['play_days'] ) && is_array( $in['play_days'] ) ) {
			$days            = LAMTD_Post_Types::sanitize( $in['play_days'], 'dates' );
			$in['play_date'] = $days ? $days[0] : '';
			$in['play_more'] = array_slice( $days, 1 );
		}
		if ( isset( $in['country'] ) && is_scalar( $in['country'] ) && empty( $in['region'] ) ) {
			// The place filter groups countries by region. Keep whatever was there when the country isn't one we know.
			$region = self::region( (string) $in['country'] );
			if ( $region ) {
				$in['region'] = $region;
			}
		}
		$out = array();
		foreach ( LAMTD_Post_Types::fields() as $key => $type ) {
			if ( ! array_key_exists( $key, $in ) ) {
				continue;
			}
			$many = 'running' === $type || 'dates' === $type || 0 === strpos( $type, 'list' );
			if ( $many ? ! is_array( $in[ $key ] ) : ! is_scalar( $in[ $key ] ) ) {
				continue;
			}
			$out[ $key ] = LAMTD_Post_Types::sanitize( $in[ $key ], $type );
		}
		return $out;
	}

	/**
	 * The region a country belongs to, for the place filter.
	 *
	 * @param string $country Two-letter code, as Laminate writes it (UK for Britain).
	 * @return string Region key, or '' when it isn't a code we know.
	 */
	private static function region( $country ) {
		$map  = array(
			'na' => 'US CA',
			'eu' => 'AD AL AT AX BA BE BG BY CH CY CZ DE DK EE ES FI FO FR GB GG GI GR HR HU IE IM IS IT JE LI LT LU LV MC MD ME MK MT NL NO PL PT RO RS RU SE SI SK SM UA UK VA XK',
			'la' => 'AG AI AR AW BB BL BO BR BS BZ CL CO CR CU CW DM DO EC GD GF GP GT GY HN HT JM KN KY LC MQ MX NI PA PE PR PY SR SV SX TC TT UY VC VE VG VI',
			'as' => 'AE AF AM AZ BD BH BN BT CN GE HK ID IL IN IQ IR JO JP KG KH KP KR KW KZ LA LB LK MM MN MO MV MY NP OM PH PK PS QA SA SG SY TH TJ TL TM TR TW UZ VN YE',
			'oc' => 'AS AU CK FJ FM GU KI MH MP NC NR NU NZ PF PG PW SB TO TV VU WF WS',
			'af' => 'AO BF BI BJ BW CD CF CG CI CM CV DJ DZ EG EH ER ET GA GH GM GN GQ GW KE KM LR LS LY MA MG ML MR MU MW MZ NA NE NG RE RW SC SD SL SN SO SS ST SZ TD TG TN TZ UG YT ZA ZM ZW',
		);
		$code = strtoupper( trim( $country ) );
		foreach ( 2 === strlen( $code ) ? $map : array() as $region => $codes ) {
			if ( in_array( $code, explode( ' ', $codes ), true ) ) {
				return $region;
			}
		}
		return '';
	}

	/* ---------- Saving ---------- */

	/**
	 * Carry out a list of changes: save, bin and restore shows; save and remove tours.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array ids (one per change, 0 when it failed), shows (as they are now), gone, errors, tours.
	 */
	public static function rest_save( $req ) {
		$out          = array(
			'ids'    => array(),
			'shows'  => array(),
			'gone'   => array(),
			'errors' => array(),
		);
		self::$saving = true;
		foreach ( array_values( $req['ops'] ) as $i => $op ) {
			$do = isset( $op['do'] ) ? (string) $op['do'] : '';
			$id = isset( $op['id'] ) ? absint( $op['id'] ) : 0;
			switch ( $do ) {
				case 'save':
					$got = self::save_show( $id, isset( $op['fields'] ) && is_array( $op['fields'] ) ? $op['fields'] : array(), isset( $op['post'] ) ? (string) $op['post'] : '' );
					break;
				case 'bin':
					$got = self::bin_show( $id );
					break;
				case 'restore':
					$got = self::restore_show( $id );
					break;
				case 'tour':
					$got = self::save_tour( $id, isset( $op['fields'] ) && is_array( $op['fields'] ) ? $op['fields'] : array() );
					break;
				case 'tour_del':
					$got = self::remove_tour( $id );
					break;
				default:
					$got = new WP_Error( 'lamtd_op', __( 'That change isn\'t one Laminate knows.', 'laminate-tour-dates' ) );
			}
			if ( is_wp_error( $got ) ) {
				$out['ids'][]    = 0;
				$out['errors'][] = array(
					'op'      => $i,
					'message' => $got->get_error_message(),
				);
				continue;
			}
			$out['ids'][] = (int) $got;
			if ( 'bin' === $do ) {
				$out['gone'][] = (int) $got;
			} elseif ( 'save' === $do || 'restore' === $do ) {
				$out['shows'][] = self::pack( get_post( $got ) );
			}
		}
		self::$saving = false;
		$out['tours'] = self::tours();
		return $out;
	}

	/**
	 * A show this person may change, or an error.
	 *
	 * @param int    $id  Show ID.
	 * @param string $cap What they want to do.
	 * @return WP_Post|WP_Error
	 */
	private static function mine( $id, $cap = 'edit_post' ) {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || LAMTD_Post_Types::SHOW !== $post->post_type ) {
			return new WP_Error( 'lamtd_not_found', __( 'That show isn\'t there any more.', 'laminate-tour-dates' ) );
		}
		if ( ! current_user_can( $cap, $id ) ) {
			return new WP_Error( 'lamtd_not_allowed', __( 'You aren\'t allowed to change that show.', 'laminate-tour-dates' ) );
		}
		return $post;
	}

	/**
	 * Save a show. Only the fields that were sent change.
	 *
	 * @param int    $id   Show ID, or 0 for a new one.
	 * @param array  $in   Raw fields.
	 * @param string $want "publish", "draft", or '' to leave it as it is.
	 * @return int|WP_Error Show ID.
	 */
	private static function save_show( $id, $in, $want ) {
		$new  = ! $id;
		$post = $new ? null : self::mine( $id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( $post && isset( $in['region'] ) && '' === $in['region'] && ! isset( $in['country'] ) ) {
			$in['country'] = get_post_meta( $id, '_lamtd_country', true ); // To work the region out again.
		}
		$title  = isset( $in['title'] ) && is_scalar( $in['title'] ) ? trim( sanitize_text_field( $in['title'] ) ) : null;
		$fields = self::fields( $in );
		$goes   = 'publish' === $want || ( $post && in_array( $post->post_status, array( 'publish', 'future' ), true ) && 'draft' !== $want );
		if ( $goes ) {
			$date  = isset( $fields['date'] ) ? $fields['date'] : ( $new ? '' : get_post_meta( $id, '_lamtd_date', true ) );
			$venue = null !== $title ? $title : ( $new ? '' : $post->post_title );
			if ( ! $date || '' === $venue ) {
				return new WP_Error( 'lamtd_missing', __( 'A show needs a date and a venue before fans can see it.', 'laminate-tour-dates' ) );
			}
		}
		if ( $new ) {
			// A draft can wait without a venue.
			add_filter( 'wp_insert_post_empty_content', '__return_false' );
			$id = wp_insert_post(
				array(
					'post_type'   => LAMTD_Post_Types::SHOW,
					'post_status' => 'draft',
					'post_title'  => wp_slash( (string) $title ),
				),
				true
			);
			remove_filter( 'wp_insert_post_empty_content', '__return_false' );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			// Every field is stored, as the WordPress screen does, so sorting and filters find the show.
			foreach ( LAMTD_Post_Types::fields() as $key => $type ) {
				if ( ! isset( $fields[ $key ] ) ) {
					$fields[ $key ] = LAMTD_Post_Types::sanitize( '', $type );
				}
			}
		}
		foreach ( $fields as $key => $value ) {
			update_post_meta( $id, '_lamtd_' . $key, wp_slash( $value ) );
		}
		if ( isset( $in['outlets'] ) ) {
			LAMTD_Outlets::store( $id, $in['outlets'] );
		}
		if ( isset( $in['outlet'] ) ) {
			$outlet = sanitize_key( $in['outlet'] );
			update_post_meta( $id, '_lamtd_ticket_outlet', isset( LAMTD_Outlets::catalogue()[ $outlet ] ) ? $outlet : '' );
		}
		if ( isset( $in['outlet_note'] ) ) {
			update_post_meta( $id, '_lamtd_ticket_note', wp_slash( mb_substr( sanitize_text_field( $in['outlet_note'] ), 0, 40 ) ) );
		}
		if ( isset( $in['tour'] ) ) {
			$tour = absint( $in['tour'] );
			wp_set_object_terms( $id, $tour && term_exists( $tour, LAMTD_Post_Types::TOUR ) ? array( $tour ) : array(), LAMTD_Post_Types::TOUR );
		}
		if ( isset( $in['photo'] ) ) {
			$photo = absint( $in['photo'] );
			if ( $photo && wp_attachment_is_image( $photo ) ) {
				set_post_thumbnail( $id, $photo );
			} elseif ( ! $photo ) {
				delete_post_thumbnail( $id );
			}
		}
		// The post itself comes last: whatever listens for a published show finds its date and place in it.
		$save = array( 'ID' => $id );
		if ( null !== $title ) {
			$save['post_title'] = wp_slash( $title );
		}
		if ( 'draft' === $want ) {
			$save['post_status'] = 'draft';
		} elseif ( 'publish' === $want ) {
			$save['post_status'] = current_user_can( 'publish_posts' ) ? 'publish' : 'pending';
			if ( $post && 'future' === $post->post_status ) {
				$save['post_date']     = current_time( 'mysql' );
				$save['post_date_gmt'] = current_time( 'mysql', true );
				$save['edit_date']     = true;
			}
		}
		add_filter( 'wp_insert_post_empty_content', '__return_false' );
		$done = wp_update_post( $save, true );
		remove_filter( 'wp_insert_post_empty_content', '__return_false' );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		/**
		 * A show was saved from the Backstage screen.
		 *
		 * @param int   $id     Show ID.
		 * @param array $fields Names of the fields that were saved.
		 * @param bool  $new    Whether it was just added.
		 */
		do_action( 'lamtd_show_saved', $id, array_keys( $in ), $new );
		return $id;
	}

	/**
	 * Move a show to the bin.
	 *
	 * @param int $id Show ID.
	 * @return int|WP_Error
	 */
	private static function bin_show( $id ) {
		$post = self::mine( $id, 'delete_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return wp_trash_post( $id ) ? $id : new WP_Error( 'lamtd_bin', __( 'That show wouldn\'t go in the bin.', 'laminate-tour-dates' ) );
	}

	/**
	 * Take a show back out of the bin, as it was.
	 *
	 * @param int $id Show ID.
	 * @return int|WP_Error
	 */
	private static function restore_show( $id ) {
		$post = self::mine( $id, 'delete_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
		$done = wp_untrash_post( $id );
		remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
		return $done ? $id : new WP_Error( 'lamtd_bin', __( 'That show isn\'t in the bin any more.', 'laminate-tour-dates' ) );
	}

	/**
	 * Add or change a tour.
	 *
	 * @param int   $id Tour ID, or 0 for a new one.
	 * @param array $in name, color, subtitle.
	 * @return int|WP_Error
	 */
	private static function save_tour( $id, $in ) {
		if ( ! current_user_can( 'manage_categories' ) ) {
			return new WP_Error( 'lamtd_not_allowed', __( 'You aren\'t allowed to change tours.', 'laminate-tour-dates' ) );
		}
		$name = isset( $in['name'] ) && is_scalar( $in['name'] ) ? trim( sanitize_text_field( $in['name'] ) ) : '';
		if ( ! $id && '' === $name ) {
			return new WP_Error( 'lamtd_missing', __( 'The tour needs a name.', 'laminate-tour-dates' ) );
		}
		if ( ! $id ) {
			$term = wp_insert_term( wp_slash( $name ), LAMTD_Post_Types::TOUR );
		} elseif ( '' !== $name ) {
			$term = wp_update_term( $id, LAMTD_Post_Types::TOUR, array( 'name' => wp_slash( $name ) ) );
		} else {
			$term = term_exists( $id, LAMTD_Post_Types::TOUR );
		}
		if ( ! $term || is_wp_error( $term ) ) {
			return is_wp_error( $term ) ? $term : new WP_Error( 'lamtd_not_found', __( 'That tour isn\'t there any more.', 'laminate-tour-dates' ) );
		}
		$id = (int) $term['term_id'];
		if ( isset( $in['color'] ) ) {
			update_term_meta( $id, 'lamtd_color', (string) sanitize_hex_color( $in['color'] ) );
		}
		if ( isset( $in['subtitle'] ) && is_scalar( $in['subtitle'] ) ) {
			update_term_meta( $id, 'lamtd_subtitle', wp_slash( sanitize_text_field( $in['subtitle'] ) ) );
		}
		return $id;
	}

	/**
	 * Remove a tour. Its shows stay.
	 *
	 * @param int $id Tour ID.
	 * @return int|WP_Error
	 */
	private static function remove_tour( $id ) {
		if ( ! current_user_can( 'delete_term', $id ) ) {
			return new WP_Error( 'lamtd_not_allowed', __( 'You aren\'t allowed to change tours.', 'laminate-tour-dates' ) );
		}
		$done = wp_delete_term( $id, LAMTD_Post_Types::TOUR );
		return true === $done ? $id : new WP_Error( 'lamtd_not_found', __( 'That tour isn\'t there any more.', 'laminate-tour-dates' ) );
	}
}
