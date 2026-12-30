<?php
/**
 * The Customize panel: people who can change Laminate's settings style their tour dates
 * on the page itself, see it change, and press Save to make it live for fans.
 *
 * Nothing here is printed or loaded for anyone else.
 *
 * The panel works with "scopes". "main" is the site's main style, "style-ID" is a saved style
 * that a list on the page uses, and add-ons can bring their own. A scope's values are a flat
 * list: preset, soldout, play_label, play_pos, google_fonts, font_head, file_head (an uploaded
 * font), c_KEY (a colour, only when it differs from the preset) and s_KEY (a style option).
 * The browser only ever sends the values that were changed.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Customize panel.
 */
class LAMTD_Customize {

	const OPTION = 'lamtd_earlier_looks';

	/**
	 * Saved styles rendered on this page.
	 *
	 * @var string[]
	 */
	private static $used = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'read_draft' ) );
	}

	/**
	 * Who may see the panel and save with it: the same people who can open Laminate's settings.
	 *
	 * @return bool
	 */
	public static function can() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether this page view gets the panel.
	 *
	 * @return bool
	 */
	private static function here() {
		if ( ! is_user_logged_in() || ! self::can() || LAMTD_Look::is_stage() || ! LAMTD_Settings::value( 'customize' ) ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_embed() || is_customize_preview() ) {
			return false;
		}
		// Page builders show the page inside their own editor.
		foreach ( array( 'elementor-preview', 'fl_builder', 'et_fb', 'bricks', 'ct_builder', 'vc_editable' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether an editor is open.
				return false;
			}
		}
		return true;
	}

	/**
	 * Note that a saved style is used on this page.
	 *
	 * @param string $id Style id.
	 */
	public static function uses( $id ) {
		self::$used[ (string) $id ] = (string) $id;
	}

	/* ---------- Values ---------- */

	/**
	 * Look settings as the panel's flat values.
	 *
	 * @param array $look Settings (main settings or a saved style's data).
	 * @return array
	 */
	private static function flatten( $look ) {
		$look = wp_parse_args( $look, LAMTD_Settings::defaults() );
		$out  = array(
			'preset'     => (string) $look['preset'],
			'soldout'    => (string) $look['soldout'],
			'play_label' => (string) $look['play_label'],
			'play_pos'   => (string) $look['play_pos'],
		);
		foreach ( array( 'head', 'body', 'btn' ) as $k ) {
			$out[ 'font_' . $k ] = (string) $look[ 'font_' . $k ];
			$out[ 'file_' . $k ] = isset( $look['font_files'][ $k ] ) ? (string) $look['font_files'][ $k ] : '';
		}
		foreach ( (array) $look['colors'] as $k => $v ) {
			$out[ 'c_' . $k ] = (string) $v;
		}
		foreach ( wp_parse_args( (array) $look['style'], LAMTD_Settings::style_defaults() ) as $k => $v ) {
			$out[ 's_' . $k ] = (string) $v;
		}
		return $out;
	}

	/**
	 * Put changed values into look settings and clean the result with the settings page's own rules.
	 * Everything that is not part of a look is left out of the answer.
	 *
	 * @param array $look    Current settings (main settings or a saved style's data).
	 * @param array $changes Flat values that changed. An empty colour goes back to the preset's.
	 * @return array Look settings.
	 */
	public static function apply( $look, $changes ) {
		$all = array_merge( LAMTD_Settings::get(), $look );
		foreach ( $changes as $k => $v ) {
			$v = is_scalar( $v ) ? (string) $v : '';
			if ( 0 === strpos( $k, 'c_' ) ) {
				$all['colors'][ substr( $k, 2 ) ] = $v;
			} elseif ( 0 === strpos( $k, 's_' ) ) {
				$all['style'][ substr( $k, 2 ) ] = $v;
			} elseif ( 0 === strpos( $k, 'file_' ) ) {
				$all['font_files'][ substr( $k, 5 ) ] = $v;
			} elseif ( in_array( $k, array( 'preset', 'soldout', 'play_label', 'play_pos', 'font_head', 'font_body', 'font_btn' ), true ) ) {
				$all[ $k ] = $v;
			}
		}
		return LAMTD_Styles::pick( LAMTD_Settings::sanitize( $all ) );
	}

	/**
	 * The scopes that can be changed: the main style, the saved styles, and whatever add-ons bring.
	 *
	 * @param string[]|null $styles Only these saved styles; null for all of them.
	 * @return array id => [ label, values, save ].
	 */
	public static function scopes( $styles = null ) {
		$set                  = LAMTD_Settings::get();
		$main                 = self::flatten( $set );
		$main['google_fonts'] = (string) $set['google_fonts'];
		$out                  = array(
			'main' => array(
				'label'  => __( 'Main style', 'laminate-tour-dates' ),
				'values' => $main,
				'save'   => array( __CLASS__, 'save_main' ),
			),
		);
		foreach ( LAMTD_Styles::all() as $id => $st ) {
			if ( null === $styles || in_array( (string) $id, $styles, true ) ) {
				$out[ 'style-' . $id ] = array(
					'label'  => $st['name'],
					'values' => self::flatten( $st['data'] ),
					'save'   => static function ( $changes ) use ( $id, $st ) {
						LAMTD_Styles::update( $id, self::apply( $st['data'], $changes ) );
					},
				);
			}
		}
		/**
		 * Settings an add-on lets artists change in the Customize panel.
		 *
		 * @param array $scopes id => [ label, values (flat, key => string), save (called with the changed
		 *                      values; must sanitize them) ].
		 */
		return array_merge( (array) apply_filters( 'lamtd_customize_scopes', array() ), $out );
	}

	/**
	 * Save changes to the main style. Only the look is touched; every other setting stays as stored.
	 *
	 * @param array $changes Flat values.
	 */
	public static function save_main( $changes ) {
		$set = LAMTD_Settings::get();
		$new = array_merge( $set, self::apply( $set, $changes ) );
		if ( isset( $changes['google_fonts'] ) ) {
			$new['google_fonts'] = min( 2, max( 0, (int) $changes['google_fonts'] ) );
		}
		update_option( LAMTD_Settings::OPTION, $new );
	}

	/* ---------- Preview ---------- */

	/**
	 * Dates and wording are written by the server, so the panel asks for the page again with its
	 * unsaved changes and copies the parts it needs. Read only: nothing is stored.
	 */
	public static function read_draft() {
		if ( ! isset( $_GET['lamtd_draft'], $_GET['lamtd_nonce'] ) || ! is_array( $_GET['lamtd_draft'] ) || ! self::here() || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['lamtd_nonce'] ) ), 'lamtd_draft' ) ) {
			return;
		}
		nocache_headers();
		$in     = map_deep( wp_unslash( $_GET['lamtd_draft'] ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by map_deep, then by the settings sanitizer.
		$styles = LAMTD_Styles::all();
		$draft  = array();
		foreach ( $in as $scope => $changes ) {
			$id = 0 === strpos( $scope, 'style-' ) ? substr( $scope, 6 ) : '';
			if ( ! is_array( $changes ) || ( 'main' !== $scope && ! isset( $styles[ $id ] ) ) ) {
				continue;
			}
			$draft[ $scope ] = self::apply( 'main' === $scope ? LAMTD_Settings::get() : $styles[ $id ]['data'], $changes );
		}
		LAMTD_Settings::use_draft( $draft );
		add_action( 'wp_footer', array( __CLASS__, 'print_vars' ) );
	}

	/**
	 * The date sizes for the preview: a date column is as wide as its longest date.
	 */
	public static function print_vars() {
		$vars   = array( 'main' => LAMTD_Dates::css_vars() );
		$styles = LAMTD_Styles::all();
		foreach ( self::$used as $id ) {
			if ( isset( $styles[ $id ] ) ) {
				LAMTD_Settings::use_style( $id, $styles[ $id ]['data'] );
				$vars[ 'style-' . $id ] = LAMTD_Dates::css_vars();
				LAMTD_Settings::use_style( null, null );
			}
		}
		echo '<span hidden data-lamtd-draftvars="' . esc_attr( wp_json_encode( $vars ) ) . '"></span>';
	}

	/* ---------- Saving ---------- */

	/**
	 * The one route the panel saves to.
	 */
	public static function routes() {
		register_rest_route(
			'laminate/v1',
			'/look',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'save' ),
				// Signed in by cookie, WordPress only sees a user here when the request carries a valid REST nonce.
				'permission_callback' => array( __CLASS__, 'can' ),
				'args'                => array(
					'changes' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Save what was changed, and remember how it looked before.
	 *
	 * @param array    $wanted Scope => flat values that changed.
	 * @param callable $scopes_of Gives the scopes that can be changed.
	 * @return array|WP_Error The scopes as they are now.
	 */
	public static function store( $wanted, $scopes_of ) {
		$scopes = call_user_func( $scopes_of );
		$before = array();
		foreach ( $wanted as $id => $changes ) {
			if ( ! isset( $scopes[ $id ] ) ) {
				return new WP_Error( 'lamtd_no_style', __( 'That style is no longer there. Reload the page and try again.', 'laminate-tour-dates' ), array( 'status' => 404 ) );
			}
			if ( is_array( $changes ) && $changes ) {
				$before[ $id ] = $changes;
			}
		}
		foreach ( $before as $id => $changes ) {
			call_user_func( $scopes[ $id ]['save'], $changes );
			$before[ $id ] = $scopes[ $id ]['values'];
		}
		$now = call_user_func( $scopes_of );
		// Changes that came to nothing, such as a colour that was already set, are not worth remembering.
		$before = array_filter(
			$before,
			static function ( $values, $id ) use ( $now ) {
				return $values !== $now[ $id ]['values'];
			},
			ARRAY_FILTER_USE_BOTH
		);
		if ( $before ) {
			$all = self::earlier();
			array_unshift(
				$all,
				array(
					'time'   => time(),
					'scopes' => $before,
				)
			);
			/**
			 * Length of the undo history. The oldest look makes way for the newest, so the option stays small.
			 *
			 * @param int $length Number of earlier looks to keep.
			 */
			$length = max( 1, (int) apply_filters( 'lamtd_look_history_length', 10 ) );
			update_option( self::OPTION, array_slice( $all, 0, $length ), false );
		}
		return $now;
	}

	/**
	 * Save from the panel.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( $req ) {
		$now = self::store( (array) $req->get_param( 'changes' ), array( __CLASS__, 'scopes' ) );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$values = array();
		foreach ( (array) $req->get_param( 'changes' ) as $id => $changes ) {
			$values[ $id ] = $now[ $id ]['values'];
		}
		$fonts = get_option( LAMTD_Fonts::OPTION );
		return rest_ensure_response(
			array(
				'values'  => $values,
				'earlier' => self::earlier_list(),
				'warning' => LAMTD_Fonts::LOCAL === (int) $now['main']['values']['google_fonts'] && is_array( $fonts ) && ! empty( $fonts['error'] ) ? $fonts['error'] : '',
			)
		);
	}

	/**
	 * Remembered looks, newest first.
	 *
	 * @return array
	 */
	private static function earlier() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Remembered looks for the panel, with when each one was replaced in the site's own time.
	 *
	 * @return array
	 */
	public static function earlier_list() {
		$out = array();
		foreach ( self::earlier() as $e ) {
			$out[] = array(
				'when'   => wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $e['time'] ),
				'scopes' => $e['scopes'],
			);
		}
		return $out;
	}

	/* ---------- The panel ---------- */

	/**
	 * Load the panel, once, on a page that shows tour dates or merch.
	 */
	public static function enqueue() {
		static $done = false;
		if ( $done || ! self::here() ) {
			return;
		}
		$done = true;
		wp_register_script( 'lamtd-font-picker', LAMTD_URL . 'assets/js/font-picker.js', array(), LAMTD_VERSION, true );
		wp_enqueue_script( 'lamtd-customize-mark', LAMTD_URL . 'assets/js/customize-mark.js', array(), LAMTD_VERSION, true );
		wp_enqueue_script( 'lamtd-customize', LAMTD_URL . 'assets/js/customize.js', array( 'lamtd', 'lamtd-customize-mark', 'lamtd-font-picker' ), LAMTD_VERSION, true );
		/**
		 * The Customize panel is being loaded. Add-ons enqueue their part here, with "lamtd-customize" as a dependency.
		 */
		do_action( 'lamtd_customize_enqueue' );
		// Printed late, when every saved style on the page is known.
		add_action( 'wp_footer', array( __CLASS__, 'data' ), 5 );
	}

	/**
	 * Everything the panel needs to start.
	 */
	public static function data() {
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
		$scopes = array();
		foreach ( self::scopes( array_values( self::$used ) ) as $id => $s ) {
			unset( $s['save'] );
			$scopes[ $id ] = $s;
		}
		$data = array(
			'user'     => get_current_user_id(),
			'rest'     => esc_url_raw( rest_url( 'laminate/v1/look' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'draft'    => wp_create_nonce( 'lamtd_draft' ),
			'css'      => LAMTD_URL . 'assets/css/customize.css?ver=' . LAMTD_VERSION,
			'fonts'    => LAMTD_Fonts::list_url(),
			'settings' => LAMTD_Backstage::url( 'look' ),
			'list'     => LAMTD_Render::list_url(),
			'presets'  => $presets,
			'maps'     => LAMTD_Settings::css_maps(),
			'classes'  => LAMTD_Settings::class_map(),
			'scopes'   => $scopes,
			'earlier'  => self::earlier_list(),
			'sections' => self::sections(),
			'i18n'     => self::words(),
		);
		wp_add_inline_script( 'lamtd-customize', 'window.lamtdCustomize = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * A field for one of the style options, with the choices and limits it has in Settings.
	 *
	 * @param string $key    Style option.
	 * @param string $label  Label for options that are a number.
	 * @param string $unit   Unit for options that are a number.
	 * @return array
	 */
	private static function field( $key, $label = '', $unit = 'px' ) {
		$ranges = LAMTD_Settings::style_ranges();
		if ( isset( $ranges[ $key ] ) ) {
			return array(
				'key'   => 's_' . $key,
				'type'  => 'range',
				'label' => $label,
				'min'   => $ranges[ $key ][0],
				'max'   => $ranges[ $key ][1],
				'unit'  => $unit,
			);
		}
		$opt = LAMTD_Settings::style_options()[ $key ];
		return array(
			'key'     => 's_' . $key,
			'type'    => 'choice',
			'label'   => $opt[0],
			'choices' => self::pairs( $opt[1] ),
		);
	}

	/**
	 * Choices as a list, which keeps their order in JSON.
	 *
	 * @param array $choices value => label.
	 * @return array [ value, label ][]
	 */
	public static function pairs( $choices ) {
		$out = array();
		foreach ( $choices as $v => $l ) {
			$out[] = array( (string) $v, $l );
		}
		return $out;
	}

	/**
	 * The panel's sections. A field has a key, type (colour, choice, range, font or text) and label.
	 * "redraw" marks fields the server has to write; "mark" is the part of the page they change.
	 *
	 * @return array
	 */
	private static function sections() {
		$colours = array();
		foreach ( LAMTD_Settings::color_groups() as $title => $keys ) {
			$fields = array();
			foreach ( $keys as $k => $label ) {
				$fields[] = array(
					'key'   => 'c_' . $k,
					'type'  => 'colour',
					'label' => $label,
				);
			}
			$colours[] = array(
				'title'  => $title,
				'fields' => $fields,
			);
		}

		$row   = '.lamtd-row .lamtd-date';
		$every = $row . ', [data-lamtd-playdate], .lamtd-nt__was, .lamtd-single .lamtd-kicker > span:last-child';
		$dates = array();
		foreach ( array( 'date_fmt', 'date_custom', 'date_sep', 'date_layout', 'size_date', 'size_dtext', 'date_dow', 'date_year', 'date_case' ) as $k ) {
			$f = 'date_custom' === $k ? array(
				'key'   => 's_date_custom',
				'type'  => 'text',
				'label' => __( 'Custom format', 'laminate-tour-dates' ),
				'max'   => 30,
				'hint'  => __( 'PHP date letters, such as j F Y.', 'laminate-tour-dates' ),
			) : self::field( $k, __( 'Date size', 'laminate-tour-dates' ) );
			if ( 0 === strpos( $k, 'date_' ) ) {
				$f['redraw'] = true;
			}
			$f['mark'] = in_array( $k, array( 'date_layout', 'date_year', 'size_date', 'size_dtext' ), true ) ? $row : $every;
			$dates[]   = $f;
		}

		$fonts = array();
		foreach ( array(
			'head' => __( 'Headlines', 'laminate-tour-dates' ),
			'body' => __( 'Text', 'laminate-tour-dates' ),
			'btn'  => __( 'Buttons', 'laminate-tour-dates' ),
		) as $k => $label ) {
			$fonts[] = array(
				'key'   => 'font_' . $k,
				'type'  => 'font',
				'label' => $label,
			);
		}
		$fonts[] = array(
			'key'     => 'google_fonts',
			'scope'   => 'main',
			'type'    => 'radio',
			'label'   => __( 'Google fonts', 'laminate-tour-dates' ),
			'choices' => self::pairs(
				array(
					0 => __( 'Off: only fonts from my theme, or ones I uploaded', 'laminate-tour-dates' ),
					2 => __( 'Host them on my site (downloaded from Google when I save)', 'laminate-tour-dates' ),
					1 => __( 'Load them from Google (Google sees visitors\' IP addresses)', 'laminate-tour-dates' ),
				)
			),
		);

		$soldout = array(
			'key'     => 'soldout',
			'type'    => 'choice',
			'label'   => __( 'Sold out style', 'laminate-tour-dates' ),
			'choices' => self::pairs(
				array(
					'stamp' => __( 'Bold stamp', 'laminate-tour-dates' ),
					'badge' => __( 'Quiet badge', 'laminate-tour-dates' ),
				)
			),
			'redraw'  => true,
			'mark'    => '.lamtd-badge--out',
		);
		$play    = array(
			array(
				'key'         => 'play_label',
				'type'        => 'text',
				'label'       => __( 'Festival play day label', 'laminate-tour-dates' ),
				'placeholder' => __( 'We play', 'laminate-tour-dates' ),
				'max'         => 40,
				'redraw'      => true,
				'mark'        => '.lamtd-day.is-play',
			),
			array(
				'key'     => 'play_pos',
				'type'    => 'choice',
				'label'   => __( 'Label position', 'laminate-tour-dates' ),
				'choices' => self::pairs(
					array(
						'before' => __( 'Before the date', 'laminate-tour-dates' ),
						'after'  => __( 'After the date', 'laminate-tour-dates' ),
					)
				),
				'redraw'  => true,
				'mark'    => '.lamtd-day.is-play',
			),
		);

		$out = array(
			array(
				'id'     => 'colours',
				'title'  => __( 'Colours', 'laminate-tour-dates' ),
				'groups' => $colours,
			),
			array(
				'id'     => 'dates',
				'needs'  => '.lamtd-list, .lamtd-single',
				'title'  => __( 'Dates', 'laminate-tour-dates' ),
				'fields' => $dates,
			),
			array(
				'id'     => 'fonts',
				'title'  => __( 'Fonts and sizes', 'laminate-tour-dates' ),
				'fields' => array_merge(
					$fonts,
					array(
						self::field( 'head_case' ),
						self::field( 'head_weight' ),
						self::field( 'tracking' ),
						self::field( 'size_venue', __( 'Venue name size', 'laminate-tour-dates' ) ),
						self::field( 'size_body', __( 'Text size', 'laminate-tour-dates' ) ),
					)
				),
			),
			array(
				'id'     => 'buttons',
				'title'  => __( 'Buttons and corners', 'laminate-tour-dates' ),
				'fields' => array(
					self::field( 'btn_shape' ),
					self::field( 'btn_fill' ),
					self::field( 'btn_line' ),
					self::field( 'grad_count' ),
					self::field( 'grad_angle', __( 'Gradient angle', 'laminate-tour-dates' ), '°' ),
					self::field( 'btn_size' ),
					self::field( 'btn_width' ),
					self::field( 'btn_case' ),
					self::field( 'btn_weight' ),
					self::field( 'btn_hover' ),
					self::field( 'radius' ),
				),
			),
			array(
				'id'     => 'showpage',
				'needs'  => '.lamtd-show',
				'title'  => __( 'Upcoming show pages', 'laminate-tour-dates' ),
				'fields' => array( self::field( 'hero_h' ) ),
			),
			array(
				'id'     => 'badges',
				'needs'  => '.lamtd-list, .lamtd-single',
				'title'  => __( 'Badges, notices and festivals', 'laminate-tour-dates' ),
				'fields' => array_merge(
					array(
						self::field( 'badge_fill' ),
						$soldout,
						self::field( 'left_line' ),
						self::field( 'notice_look' ),
						self::field( 'size_notice', __( 'Notice size', 'laminate-tour-dates' ) ),
						self::field( 'lines_pct', __( 'Lines on cancelled shows', 'laminate-tour-dates' ), '%' ),
					),
					$play
				),
			),
		);
		/**
		 * Sections of the Customize panel. Add-ons can add their own; give its fields a "scope"
		 * registered with lamtd_customize_scopes.
		 *
		 * @param array $out Sections.
		 */
		return (array) apply_filters( 'lamtd_customize_sections', $out );
	}

	/**
	 * The panel's wording.
	 *
	 * @return array
	 */
	private static function words() {
		return array(
			'customize'   => __( 'Customize', 'laminate-tour-dates' ),
			'title'       => __( 'Customize your dates', 'laminate-tour-dates' ),
			'intro'       => __( 'Only you can see this. Fans see your changes once you press Save.', 'laminate-tour-dates' ),
			'presets'     => __( 'Presets', 'laminate-tour-dates' ),
			'presetsNote' => __( 'A preset changes your colours. Your fonts, dates and buttons stay as they are.', 'laminate-tour-dates' ),
			'whichStyle'  => __( 'Style to change', 'laminate-tour-dates' ),
			'mainNote'    => __( 'Your main style. Saving changes every page, except lists that use their own saved style.', 'laminate-tour-dates' ),
			/* translators: %s: name of a saved style */
			'styleNote'   => __( 'A list on this page uses the saved style "%s". Saving changes it on every page that uses it.', 'laminate-tour-dates' ),
			'save'        => __( 'Save', 'laminate-tour-dates' ),
			'saving'      => __( 'Saving…', 'laminate-tour-dates' ),
			'saved'       => __( 'Saved. Fans see it now.', 'laminate-tour-dates' ),
			'undo'        => __( 'Undo', 'laminate-tour-dates' ),
			'undone'      => __( 'Undone. Fans see your earlier look again.', 'laminate-tour-dates' ),
			'cancel'      => __( 'Cancel', 'laminate-tour-dates' ),
			'noChanges'   => __( 'Nothing changed yet', 'laminate-tour-dates' ),
			'unsaved'     => __( 'Not saved yet', 'laminate-tour-dates' ),
			/* translators: %s: names of the styles that were changed */
			'willSave'    => __( 'Not saved yet: %s', 'laminate-tour-dates' ),
			'restored'    => __( 'Your unsaved changes are still here.', 'laminate-tour-dates' ),
			'ask'         => __( 'You have changes that are not saved.', 'laminate-tour-dates' ),
			'askLeave'    => __( 'You have changes that are not saved. Leave this site without them?', 'laminate-tour-dates' ),
			'keep'        => __( 'Keep editing', 'laminate-tour-dates' ),
			'throw'       => __( 'Throw them away', 'laminate-tour-dates' ),
			'leave'       => __( 'Leave', 'laminate-tour-dates' ),
			'failed'      => __( 'That didn\'t save. Check your connection and try again. Your changes are still here.', 'laminate-tour-dates' ),
			'expired'     => __( 'You were signed out or this page is too old to save. Reload it and sign in. Your changes will still be here.', 'laminate-tour-dates' ),
			'noPreview'   => __( 'This can\'t be shown here right now, but it will still be saved.', 'laminate-tour-dates' ),
			'missing'     => __( 'Nothing on this page uses this.', 'laminate-tour-dates' ),
			'seeList'     => __( 'Open my tour dates', 'laminate-tour-dates' ),
			'earlier'     => __( 'Earlier looks', 'laminate-tour-dates' ),
			'earlierNote' => __( 'Every time you save, the look you had before is kept here. Pick one to see it, then press Save to bring it back.', 'laminate-tour-dates' ),
			/* translators: %s: date and time */
			'until'       => __( 'Until %s', 'laminate-tour-dates' ),
			'reset'       => __( 'Back to the preset colour', 'laminate-tour-dates' ),
			'themeFont'   => __( 'My theme\'s font', 'laminate-tour-dates' ),
			'fontOff'     => __( 'Google fonts are off, so fans would see your theme\'s font instead. Choose how to load them below.', 'laminate-tour-dates' ),
			'fontResults' => __( 'Google fonts', 'laminate-tour-dates' ),
			'fontNone'    => __( 'No Google font matches. You can still use this name for a theme or uploaded font.', 'laminate-tour-dates' ),
			'more'        => __( 'Every choice, in Backstage', 'laminate-tour-dates' ),
			'close'       => __( 'Close', 'laminate-tour-dates' ),
			'shrink'      => __( 'Shrink the panel', 'laminate-tour-dates' ),
			'grow'        => __( 'Show the settings', 'laminate-tour-dates' ),
			'move'        => __( 'Move the panel. Use the arrow keys.', 'laminate-tour-dates' ),
			'resize'      => __( 'Resize the panel. Use the up and down arrow keys.', 'laminate-tour-dates' ),
		);
	}
}
