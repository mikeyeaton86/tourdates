<?php
/**
 * Settings, in Backstage: the short list of things that aren't about the look. Every change is saved as
 * it's made, and can be undone.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * What the Settings screen reads and writes.
 */
class LAMTD_Prefs {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * The settings this screen may change. Everything else belongs to Look.
	 *
	 * @return array
	 */
	private static function keys() {
		return array( 'artist', 'list_page', 'customize', 'going', 'going_list', 'card_photo', 'card_photo_use', 'media', 'media_auto', 'video', 'share_mark', 'badge', 'tix_title', 'tix_custom', 'currency', 'running_show', 'running_times', 'running_past', 'notice_words', 'passcode', 'google_fonts', 'preset' );
	}

	/**
	 * Routes.
	 */
	public static function routes() {
		$can = array( 'LAMTD_Customize', 'can' );
		register_rest_route(
			'laminate/v1',
			'/backstage/prefs',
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
						'set' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			'laminate/v1',
			'/backstage/do',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'act' ),
				'permission_callback' => $can,
				'args'                => array(
					'do' => array(
						'type'     => 'string',
						'required' => true,
					),
					'id' => array( 'type' => 'string' ),
				),
			)
		);
	}

	/**
	 * Everything the screen shows.
	 *
	 * @return WP_REST_Response
	 */
	public static function read() {
		$words = array();
		foreach ( LAMTD_Notices::types() as $k => $t ) {
			if ( 'custom' !== $k ) {
				$words[] = array( $k, $t[0] );
			}
		}
		$presets = array();
		foreach ( LAMTD_Settings::presets() as $k => $p ) {
			$pal       = LAMTD_Settings::palette( $k, array() );
			$presets[] = array( $k, $p['label'], $pal['bg'], $pal['text'], LAMTD_Settings::gradient( $pal, LAMTD_Settings::style_defaults() ) );
		}
		return rest_ensure_response(
			array(
				'words'   => $words,
				'presets' => $presets,
				'when'    => LAMTD_Customize::pairs( LAMTD_Running::when() ),
				'past'    => LAMTD_Customize::pairs( LAMTD_Running::past() ),
			) + self::state()
		);
	}

	/**
	 * What can change with every save.
	 *
	 * @return array
	 */
	private static function state() {
		$s      = LAMTD_Settings::get();
		$values = array_intersect_key( $s, array_flip( self::keys() ) );
		// Keep it an object in JSON, also when it's empty.
		$values['notice_words'] = (object) $values['notice_words'];
		$values['tix_custom']   = array_values( (array) $values['tix_custom'] );

		$known = array();
		foreach ( LAMTD_Outlets::catalogue() as $k => $o ) {
			$known[] = array( $k, $o[0], (string) $o[1], (string) $o[3] );
		}
		$url   = LAMTD_Render::list_url();
		$at    = (int) $s['list_page'] ? (int) $s['list_page'] : max( 0, (int) get_transient( 'lamtd_list_page' ) );
		$fonts = get_option( LAMTD_Fonts::OPTION );
		$count = wp_count_posts( LAMTD_Post_Types::SHOW );
		return array(
			'values'  => $values,
			'photo'   => $s['card_photo'] ? (string) wp_get_attachment_image_url( $s['card_photo'], 'medium' ) : '',
			'known'   => $known,
			'pages'   => self::pages(),
			'at'      => $url ? $at : 0,
			'url'     => $url,
			'sample'  => LAMTD_Sample::loaded(),
			'bin'     => isset( $count->trash ) ? (int) $count->trash : 0,
			'warning' => LAMTD_Fonts::LOCAL === (int) $s['google_fonts'] && is_array( $fonts ) && ! empty( $fonts['error'] ) ? $fonts['error'] : '',
			/**
			 * Pages an add-on can make for the artist.
			 *
			 * @param array $pages key => [ label, help, url (empty until it's there), make (callable, returns the page's ID) ].
			 */
			'makers'  => array_map(
				static function ( $p ) {
					return array(
						'label' => $p['label'],
						'help'  => $p['help'],
						'url'   => $p['url'],
					);
				},
				(array) apply_filters( 'lamtd_prefs_pages', array() )
			),
			/**
			 * More links for the Settings screen.
			 *
			 * @param array $links List of [ label, help, url ].
			 */
			'links'   => array_values( (array) apply_filters( 'lamtd_prefs_links', array() ) ),
			// The badge and the mark are gone once an add-on takes the branding off.
			'branded' => ! has_action( 'lamtd_pro_loaded' ),
		);
	}

	/**
	 * Does this page show the tour dates?
	 *
	 * @param WP_Post $page Page.
	 * @return bool
	 */
	private static function has_list( $page ) {
		return false !== strpos( $page->post_content, '[laminate_tour_dates' ) || has_block( 'laminate/tour-dates', $page ) || false !== strpos( (string) get_post_meta( $page->ID, '_elementor_data', true ), 'laminate' );
	}

	/**
	 * Published pages.
	 *
	 * @return array List of [ id, title, whether the dates are on it, whether a page builder made it ].
	 */
	private static function pages() {
		$out = array();
		foreach ( get_pages( array( 'sort_column' => 'post_title' ) ) as $p ) {
			$title = trim( html_entity_decode( wp_strip_all_tags( $p->post_title ), ENT_QUOTES, 'UTF-8' ) );
			$out[] = array( $p->ID, '' === $title ? '#' . $p->ID : $title, self::has_list( $p ), (bool) get_post_meta( $p->ID, '_elementor_edit_mode', true ) );
		}
		return $out;
	}

	/**
	 * Save changes on top of what is stored.
	 *
	 * @param array $set Raw settings.
	 */
	private static function store( $set ) {
		$all = array_merge( LAMTD_Settings::get(), array_intersect_key( $set, array_flip( self::keys() ) ) );
		// Settings only registers its own check in the dashboard, so it's asked for here.
		update_option( LAMTD_Settings::OPTION, LAMTD_Settings::sanitize( $all ) );
		if ( isset( $set['google_fonts'] ) ) {
			LAMTD_Fonts::on_save();
		}
	}

	/**
	 * Save.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function write( $req ) {
		self::store( (array) $req->get_param( 'set' ) );
		return rest_ensure_response( self::state() );
	}

	/**
	 * Things that are more than a setting: pages and the sample tour.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function act( $req ) {
		$do   = $req->get_param( 'do' );
		$id   = (string) $req->get_param( 'id' );
		$page = 0;
		$no   = new WP_Error( 'lamtd_no', __( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates' ), array( 'status' => 403 ) );
		if ( 'sample' === $do || 'unsample' === $do ) {
			if ( 'sample' === $do ) {
				LAMTD_Sample::load();
			} else {
				LAMTD_Sample::remove();
			}
			delete_transient( 'lamtd_list_page' );
		} elseif ( ! current_user_can( 'publish_pages' ) ) {
			return $no;
		} elseif ( 'page' === $do ) {
			// A page for the dates, with nothing else on it.
			$page = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => __( 'Tour', 'laminate-tour-dates' ),
					'post_content' => '<!-- wp:laminate/tour-dates /-->',
				)
			);
			if ( $page ) {
				self::store( array( 'list_page' => $page ) );
			}
		} elseif ( 'put' === $do ) {
			// The dates go under whatever is on the page already.
			$post = get_post( absint( $id ) );
			if ( ! $post || 'page' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
				return $no;
			}
			if ( ! self::has_list( $post ) ) {
				wp_update_post(
					array(
						'ID'           => $post->ID,
						'post_content' => wp_slash( trim( $post->post_content . "\n\n" . '<!-- wp:laminate/tour-dates /-->' ) ),
					)
				);
			}
		} elseif ( 'make' === $do ) {
			$all  = (array) apply_filters( 'lamtd_prefs_pages', array() );
			$page = isset( $all[ $id ] ) && ! $all[ $id ]['url'] ? (int) call_user_func( $all[ $id ]['make'] ) : 0;
		}
		return rest_ensure_response( array( 'page' => $page ) + self::state() );
	}
}
