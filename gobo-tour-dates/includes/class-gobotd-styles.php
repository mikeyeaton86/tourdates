<?php
/**
 * Saved styles: keep several looks under names, switch between them, or give one page
 * a different look (for example to compare two styles side by side).
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Saved styles.
 */
class GOBOTD_Styles {

	const OPTION = 'gobotd_styles';
	const LIMIT  = 20;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_gobotd_style', array( __CLASS__, 'handle' ) );
	}

	/**
	 * The settings that make up a style: everything about the look, nothing about content.
	 *
	 * @return array
	 */
	public static function keys() {
		return array( 'preset', 'colors', 'font_head', 'font_body', 'font_btn', 'font_files', 'style', 'soldout', 'play_label', 'play_pos' );
	}

	/**
	 * The look settings from a full settings array.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function pick( $settings ) {
		return array_intersect_key( (array) $settings, array_flip( self::keys() ) );
	}

	/**
	 * All saved styles, id => [ name, saved, data, fonts ].
	 *
	 * @return array
	 */
	public static function all() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Find a style by its id or name (any case).
	 *
	 * @param string $ref Id or name.
	 * @return array|null Style with its id under 'id'.
	 */
	public static function find( $ref ) {
		$ref = trim( (string) $ref );
		if ( '' === $ref ) {
			return null;
		}
		$all = self::all();
		$id  = sanitize_title( $ref );
		if ( isset( $all[ $id ] ) ) {
			return array( 'id' => $id ) + $all[ $id ];
		}
		foreach ( $all as $k => $st ) {
			if ( 0 === strcasecmp( $st['name'], $ref ) || sanitize_title( $st['name'] ) === $id ) {
				return array( 'id' => $k ) + $st;
			}
		}
		return null;
	}

	/**
	 * A name for a new style when none was typed: Style A, Style B, ...
	 *
	 * @return string
	 */
	private static function next_name() {
		$all = self::all();
		foreach ( range( 'A', 'Z' ) as $l ) {
			/* translators: %s: a letter, A to Z */
			$name = sprintf( __( 'Style %s', 'gobo-tour-dates' ), $l );
			if ( ! self::find( $name ) ) {
				return $name;
			}
		}
		/* translators: %d: number of saved styles */
		return sprintf( __( 'Style %d', 'gobo-tour-dates' ), count( $all ) + 1 );
	}

	/**
	 * Save a look under a name. The same name updates that style.
	 *
	 * @param string $name     Name (empty picks the next free "Style A/B/...").
	 * @param array  $settings Sanitized settings.
	 * @return string|false The style's id, or false when the list is full.
	 */
	public static function store( $name, $settings ) {
		$name = mb_substr( sanitize_text_field( $name ), 0, 40 );
		$name = '' === $name ? self::next_name() : $name;
		$all  = self::all();
		$have = self::find( $name );
		$id   = $have ? $have['id'] : sanitize_title( $name );
		if ( ! $have ) {
			if ( count( $all ) >= self::LIMIT ) {
				return false;
			}
			$id   = '' === $id ? 'style' : $id;
			$base = $id;
			$n    = 2;
			while ( isset( $all[ $id ] ) ) {
				$id = $base . '-' . $n;
				++$n;
			}
		}
		$data       = self::pick( $settings );
		$all[ $id ] = array(
			'name'  => $name,
			'saved' => time(),
			'data'  => $data,
			'fonts' => self::fetch_fonts( $data ),
		);
		update_option( self::OPTION, $all, false );
		return $id;
	}

	/**
	 * When fonts are hosted on the site, download this style's Google fonts now,
	 * so a page using the style needs nothing from Google.
	 *
	 * @param array $data Style data.
	 * @return string Stylesheet URL, or '' when not hosted.
	 */
	private static function fetch_fonts( $data ) {
		// Always the site's current font setting, never a value stored with the style.
		$s                 = array_merge( GOBOTD_Settings::get(), $data );
		$s['google_fonts'] = (int) GOBOTD_Settings::value( 'google_fonts' );
		if ( GOBOTD_Fonts::LOCAL !== $s['google_fonts'] ) {
			return '';
		}
		$fams = GOBOTD_Fonts::families( $s );
		if ( ! $fams ) {
			return '';
		}
		$res = GOBOTD_Fonts::download( $fams );
		return empty( $res['url'] ) ? '' : $res['url'];
	}

	/**
	 * Apply / rename / delete from the settings page.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change Gobo settings.', 'gobo-tour-dates' ) );
		}
		check_admin_referer( 'gobotd_style' );
		$do  = isset( $_POST['gobotd_style_do'] ) ? sanitize_text_field( wp_unslash( $_POST['gobotd_style_do'] ) ) : '';
		$bit = explode( ':', $do, 2 );
		$act = $bit[0];
		$id  = isset( $bit[1] ) ? sanitize_title( $bit[1] ) : '';
		$all = self::all();
		$msg = '';
		if ( isset( $all[ $id ] ) ) {
			if ( 'apply' === $act ) {
				$s = GOBOTD_Settings::get();
				foreach ( self::keys() as $k ) {
					if ( array_key_exists( $k, $all[ $id ]['data'] ) ) {
						$s[ $k ] = $all[ $id ]['data'][ $k ];
					}
				}
				// Runs the settings sanitizer, and downloads the fonts if they're hosted locally.
				update_option( GOBOTD_Settings::OPTION, $s );
				$msg = 'applied';
			} elseif ( 'rename' === $act ) {
				$names = isset( $_POST['gobotd_style_name'] ) ? (array) wp_unslash( $_POST['gobotd_style_name'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
				$name  = isset( $names[ $id ] ) ? mb_substr( sanitize_text_field( $names[ $id ] ), 0, 40 ) : '';
				$other = self::find( $name );
				if ( '' !== $name && ( ! $other || $other['id'] === $id ) ) {
					$all[ $id ]['name'] = $name;
					update_option( self::OPTION, $all, false );
					$msg = 'renamed';
				} else {
					$msg = 'taken';
				}
			} elseif ( 'delete' === $act ) {
				unset( $all[ $id ] );
				update_option( self::OPTION, $all, false );
				$msg = 'deleted';
			}
		}
		wp_safe_redirect( add_query_arg( 'gobotd_style', $msg, admin_url( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW . '&page=gobotd-settings' ) ) . '#gobotd-styles' );
		exit;
	}

	/**
	 * Message after an action.
	 */
	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$done = isset( $_GET['gobotd_style'] ) ? sanitize_key( wp_unslash( $_GET['gobotd_style'] ) ) : '';
		$msgs = array(
			'applied' => __( 'Style applied. It is now the look of your whole site.', 'gobo-tour-dates' ),
			'renamed' => __( 'Style renamed. Pages that used the old name need the new one.', 'gobo-tour-dates' ),
			'deleted' => __( 'Style deleted. Pages that used it now show your main style.', 'gobo-tour-dates' ),
			'taken'   => __( 'That name is empty or already used by another style.', 'gobo-tour-dates' ),
		);
		if ( isset( $msgs[ $done ] ) ) {
			echo '<div class="notice notice-' . ( 'taken' === $done ? 'warning' : 'success' ) . ' is-dismissible"><p>' . esc_html( $msgs[ $done ] ) . '</p></div>';
		}
	}

	/**
	 * Gradient of a saved style, for its swatch.
	 *
	 * @param array $st Style.
	 * @return string
	 */
	private static function swatch( $st ) {
		$d   = wp_parse_args( $st['data'], GOBOTD_Settings::defaults() );
		$pal = GOBOTD_Settings::palette( $d['preset'], (array) $d['colors'] );
		return 'background:' . $pal['bg'] . ';--g:' . GOBOTD_Settings::gradient( $pal, wp_parse_args( (array) $d['style'], GOBOTD_Settings::style_defaults() ) ) . ';color:' . $pal['text'];
	}

	/**
	 * The saved styles box on the settings page (inside the settings form).
	 * Save-as goes through the settings form; the other buttons belong to a separate form.
	 *
	 * @param string $name Settings option name.
	 */
	public static function section( $name ) {
		$all = self::all();
		?>
		<h2 id="gobotd-styles"><?php esc_html_e( 'Saved styles', 'gobo-tour-dates' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Save your look (preset, colours, fonts, buttons and badges) under a name. Switch your whole site to a saved style any time, or give one page its own style, for example to compare Style A and Style B.', 'gobo-tour-dates' ); ?></p>
		<div class="gobotd-styles">
			<p class="gobotd-styles__save">
				<label class="screen-reader-text" for="gobotd-style-new"><?php esc_html_e( 'Style name', 'gobo-tour-dates' ); ?></label>
				<input id="gobotd-style-new" class="regular-text" maxlength="40" name="<?php echo esc_attr( $name ); ?>[_style_name]" placeholder="<?php esc_attr_e( 'Name, e.g. Style A', 'gobo-tour-dates' ); ?>">
				<button type="submit" class="button" name="<?php echo esc_attr( $name ); ?>[_save_as]" value="1"><?php esc_html_e( 'Save current style', 'gobo-tour-dates' ); ?></button>
			</p>
			<?php if ( $all ) : ?>
				<ul class="gobotd-styles__list">
					<?php foreach ( $all as $id => $st ) : ?>
						<li class="gobotd-style">
							<span class="gobotd-style__sw" style="<?php echo esc_attr( self::swatch( $st ) ); ?>" aria-hidden="true">Aa</span>
							<span class="gobotd-style__main">
								<input class="gobotd-style__name" form="gobotd-styles-form" name="gobotd_style_name[<?php echo esc_attr( $id ); ?>]" value="<?php echo esc_attr( $st['name'] ); ?>" maxlength="40" aria-label="<?php esc_attr_e( 'Style name', 'gobo-tour-dates' ); ?>">
								<code>[gobo_tour_dates style="<?php echo esc_html( $st['name'] ); ?>"]</code>
							</span>
							<span class="gobotd-style__acts">
								<button type="submit" class="button button-primary" form="gobotd-styles-form" name="gobotd_style_do" value="apply:<?php echo esc_attr( $id ); ?>" data-confirm="<?php esc_attr_e( 'Use this style for your whole site? Unsaved changes on this page will be lost.', 'gobo-tour-dates' ); ?>"><?php esc_html_e( 'Use on whole site', 'gobo-tour-dates' ); ?></button>
								<button type="submit" class="button" form="gobotd-styles-form" name="gobotd_style_do" value="rename:<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Rename', 'gobo-tour-dates' ); ?></button>
								<button type="submit" class="button-link button-link-delete" form="gobotd-styles-form" name="gobotd_style_do" value="delete:<?php echo esc_attr( $id ); ?>" data-confirm="<?php esc_attr_e( 'Delete this style?', 'gobo-tour-dates' ); ?>"><?php esc_html_e( 'Delete', 'gobo-tour-dates' ); ?></button>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'To give a page its own style, pick it in the block\'s or Elementor widget\'s "Style" setting, or add style="name" to the shortcode. Saving a style with an existing name updates it.', 'gobo-tour-dates' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The separate form the apply / rename / delete buttons submit (printed after the settings form).
	 */
	public static function action_form() {
		?>
		<form id="gobotd-styles-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
			<input type="hidden" name="action" value="gobotd_style">
			<?php wp_nonce_field( 'gobotd_style' ); ?>
		</form>
		<?php
	}

	/**
	 * Options for block and widget pickers: '' => main style, then every saved style.
	 *
	 * @return array value => label.
	 */
	public static function choices() {
		$out = array( '' => __( 'Main style (from Settings)', 'gobo-tour-dates' ) );
		foreach ( self::all() as $id => $st ) {
			$out[ $id ] = $st['name'];
		}
		return $out;
	}

	/**
	 * Render something in a saved style. Unknown names fall back to the main style.
	 *
	 * @param string   $ref    Style id or name.
	 * @param callable $render Returns the HTML.
	 * @return string
	 */
	public static function wrap( $ref, $render ) {
		$st = self::find( $ref );
		if ( ! $st ) {
			return call_user_func( $render );
		}
		GOBOTD_Render::enqueue();
		GOBOTD_Settings::use_style( $st['id'], $st['data'] );
		$scope = '.gobotd.gobotd-s-' . $st['id'];
		$css   = GOBOTD_Settings::font_face_css() . $scope . '{' . GOBOTD_Settings::css_vars() . '}';
		self::enqueue_fonts( $st );
		$html = call_user_func( $render );
		GOBOTD_Settings::use_style( null, null );
		$handle = 'gobotd-s-' . $st['id'];
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, false, array( 'gobotd' ), GOBOTD_VERSION );
			wp_add_inline_style( $handle, wp_strip_all_tags( $css ) );
		}
		wp_enqueue_style( $handle );
		return $html;
	}

	/**
	 * Load a saved style's Google fonts.
	 *
	 * @param array $st Style.
	 */
	public static function enqueue_fonts( $st ) {
		$s    = GOBOTD_Settings::get();
		$fams = GOBOTD_Fonts::families( $s );
		if ( ! $fams ) {
			return;
		}
		$mode = (int) $s['google_fonts'];
		if ( GOBOTD_Fonts::GOOGLE === $mode ) {
			wp_enqueue_style( 'gobotd-fonts-' . $st['id'], GOBOTD_Fonts::google_url( $fams ), array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's URL is versioned by its query.
		} elseif ( GOBOTD_Fonts::LOCAL === $mode && ! empty( $st['fonts'] ) ) {
			wp_enqueue_style( 'gobotd-fonts-' . $st['id'], $st['fonts'], array(), (string) $st['saved'] );
		}
	}
}
