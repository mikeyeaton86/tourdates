<?php
/**
 * How dates are written: format, weekday, case and the date layout in the tour list.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Date formats and layouts. All choices live in the style settings, so saved styles carry them too.
 */
class LAMTD_Dates {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_lamtd_date_preview', array( __CLASS__, 'ajax_preview' ) );
	}

	/**
	 * The formats on offer. "std" is Laminate's own mix, which varies by place (short in lists, long on show pages).
	 * Numbers use a dot here; the separator setting swaps it.
	 *
	 * @return array key => PHP date format.
	 */
	public static function formats() {
		return array(
			'std'       => '',
			'dmy_long'  => 'j F Y',
			'mdy_long'  => 'F j, Y',
			'dmy_ord'   => 'jS F Y',
			'mdy_ord'   => 'F jS, Y',
			'dmy_short' => 'j M Y',
			'mdy_short' => 'M j, Y',
			'dmy_yy'    => 'j M y',
			'dmy_num'   => 'd.m.y',
			'mdy_num'   => 'm.d.y',
			'dmy_num4'  => 'd.m.Y',
			'mdy_num4'  => 'm.d.Y',
			'ymd_num'   => 'Y.m.d',
			'custom'    => '',
		);
	}

	/**
	 * Current style options.
	 *
	 * @return array
	 */
	private static function style() {
		return wp_parse_args( (array) LAMTD_Settings::value( 'style' ), LAMTD_Settings::style_defaults() );
	}

	/**
	 * The chosen PHP date format, or '' for Laminate's standard dates.
	 *
	 * @param array $st Style options.
	 * @return string
	 */
	private static function format( $st ) {
		if ( 'custom' === $st['date_fmt'] ) {
			return trim( (string) $st['date_custom'] );
		}
		$all = self::formats();
		$fmt = isset( $all[ $st['date_fmt'] ] ) ? $all[ $st['date_fmt'] ] : '';
		return self::is_numeric( $st ) ? str_replace( '.', self::sep( $st ), $fmt ) : $fmt;
	}

	/**
	 * Whether the chosen format is all numbers.
	 *
	 * @param array $st Style options.
	 * @return bool
	 */
	private static function is_numeric( $st ) {
		return false !== strpos( $st['date_fmt'], '_num' );
	}

	/**
	 * Separator for number formats.
	 *
	 * @param array $st Style options.
	 * @return string
	 */
	private static function sep( $st ) {
		$seps = array(
			'dot'   => '.',
			'slash' => '/',
			'dash'  => '-',
			'space' => ' ',
		);
		return isset( $seps[ $st['date_sep'] ] ) ? $seps[ $st['date_sep'] ] : '.';
	}

	/**
	 * A format without its year (or the separator beside it).
	 *
	 * @param string $fmt PHP date format.
	 * @return string
	 */
	private static function no_year( $fmt ) {
		$fmt = preg_replace( '/[\s,.\/\-]*(?<!\\\\)[Yyo]/', '', $fmt );
		return (string) preg_replace( '/^[\s,.\/\-]+/', '', (string) $fmt );
	}

	/**
	 * Whether a format has any of these letters (ignoring escaped ones).
	 *
	 * @param string $fmt     PHP date format.
	 * @param string $letters Letters.
	 * @return bool
	 */
	private static function has( $fmt, $letters ) {
		return (bool) preg_match( '/(?<!\\\\)[' . $letters . ']/', $fmt );
	}

	/**
	 * Print a date and apply the case setting. English short months read "Sept" in the chosen formats.
	 *
	 * @param string $fmt PHP date format.
	 * @param int    $ts  Timestamp.
	 * @param array  $st  Style options.
	 * @return string
	 */
	private static function put( $fmt, $ts, $st ) {
		$out = wp_date( $fmt, $ts );
		if ( 'std' !== $st['date_fmt'] && 0 === strpos( get_locale(), 'en' ) && self::has( $fmt, 'M' ) ) {
			$out = preg_replace( '/\bSep\b/', 'Sept', $out );
		}
		return self::letters( $out, $st );
	}

	/**
	 * Apply the case setting.
	 *
	 * @param string $text Text.
	 * @param array  $st   Style options.
	 * @return string
	 */
	private static function letters( $text, $st ) {
		if ( 'upper' === $st['date_case'] ) {
			return mb_strtoupper( $text );
		}
		return 'lower' === $st['date_case'] ? mb_strtolower( $text ) : $text;
	}

	/**
	 * Weekday letter to use: the place's own (D or l), the artist's choice, or none.
	 *
	 * @param string $own D, l or '' when this place shows no weekday.
	 * @param array  $st  Style options.
	 * @return string
	 */
	private static function weekday( $own, $st ) {
		if ( '' === $own || 'off' === $st['date_dow'] ) {
			return '';
		}
		$map = array(
			'short' => 'D',
			'full'  => 'l',
		);
		return isset( $map[ $st['date_dow'] ] ) ? $map[ $st['date_dow'] ] : $own;
	}

	/**
	 * A weekday in front of a date format: "Tue 29 September", but "Tue, September 29".
	 *
	 * @param string $dow Weekday letter, or ''.
	 * @param string $fmt PHP date format.
	 * @return string
	 */
	private static function with_weekday( $dow, $fmt ) {
		if ( '' === $dow || self::has( $fmt, 'DlNw' ) ) {
			return $fmt;
		}
		return $dow . ( preg_match( '/^[FM]/', $fmt ) ? ', ' : ' ' ) . $fmt;
	}

	/**
	 * A date in the artist's format. The place it appears passes its standard format, which is used as it is
	 * until the artist picks another, and which says whether the weekday and year belong there.
	 *
	 * @param int    $ts  Timestamp, from LAMTD_Show::ts().
	 * @param string $std Standard PHP date format here, e.g. "D j M Y".
	 * @return string
	 */
	public static function text( $ts, $std ) {
		$st  = self::style();
		$own = preg_match( '/^[Dl]/', $std, $m ) ? $m[0] : '';
		$dow = self::weekday( $own, $st );
		$fmt = self::format( $st );
		if ( '' === $fmt ) {
			$fmt = preg_replace( '/^[Dl],? /', '', $std );
		} elseif ( ! self::has( $std, 'Yy' ) ) {
			$fmt = self::no_year( $fmt );
		}
		return self::put( self::with_weekday( $dow, $fmt ), $ts, $st );
	}

	/**
	 * A run of dates, such as a festival: "27–29 August 2027".
	 *
	 * @param int  $a    First day.
	 * @param int  $b    Last day.
	 * @param bool $dow  Weekdays belong here.
	 * @param bool $year The year belongs here.
	 * @return string
	 */
	public static function range( $a, $b, $dow = true, $year = true ) {
		$st   = self::style();
		$fmt  = self::format( $st );
		$fmt  = '' === $fmt ? 'j M Y' : $fmt;
		$day  = '' === self::weekday( $dow ? 'D' : '', $st ) ? '' : 'D';
		$last = $year ? $fmt : self::no_year( $fmt );
		// The first date only needs its year when the years differ.
		$first = $year && ( wp_date( 'Y', $a ) !== wp_date( 'Y', $b ) || ! preg_match( '/[Yy]$/', $fmt ) ) ? $fmt : self::no_year( $fmt );
		if ( 'std' !== $st['date_fmt'] && wp_date( 'Y-m', $a ) === wp_date( 'Y-m', $b ) ) {
			if ( preg_match( '/^(jS?) ([FM])( [Yy])?$/', $last, $m ) ) {
				$tail = ' ' . $m[2] . ( isset( $m[3] ) ? $m[3] : '' );
				return $day
					? self::put( 'D ' . $m[1], $a, $st ) . ' – ' . self::put( 'D ' . $m[1] . $tail, $b, $st )
					: self::put( $m[1], $a, $st ) . '–' . self::put( $m[1] . $tail, $b, $st );
			}
			if ( ! $day && preg_match( '/^([FM]) (jS?)(, [Yy])?$/', $last, $m ) ) {
				return self::put( $m[1] . ' ' . $m[2], $a, $st ) . '–' . self::put( $m[2] . ( isset( $m[3] ) ? $m[3] : '' ), $b, $st );
			}
		}
		return self::put( self::with_weekday( $day, $first ), $a, $st ) . ' – ' . self::put( self::with_weekday( $day, $last ), $b, $st );
	}

	/**
	 * Days played at a festival, as "<b>Sat</b> 26 & <b>Sun</b> 27 Jun" (the month only where it changes).
	 *
	 * @param int[] $days Timestamps.
	 * @return string[] HTML for each day.
	 */
	public static function days( $days ) {
		$st   = self::style();
		$fmt  = self::format( $st );
		$fmt  = '' === $fmt ? 'j M' : self::no_year( $fmt );
		$dow  = self::has( $fmt, 'DlNw' ) ? '' : self::weekday( 'D', $st );
		$out  = array();
		$days = array_values( $days );
		foreach ( $days as $i => $t ) {
			$f = $fmt;
			if ( preg_match( '/^(jS?) [FM]$/', $fmt, $m ) && isset( $days[ $i + 1 ] ) && wp_date( 'Y-m', $days[ $i + 1 ] ) === wp_date( 'Y-m', $t ) ) {
				$f = $m[1];
			}
			$out[] = ( $dow ? '<b>' . esc_html( self::put( $dow, $t, $st ) ) . '</b> ' : '' ) . esc_html( self::put( $f, $t, $st ) );
		}
		return $out;
	}

	/**
	 * The date layout in the tour list. "Automatic" stacks the standard date and writes out every other format.
	 *
	 * @param array $st Style options.
	 * @return string stack, stack_dm, col or line.
	 */
	private static function layout( $st ) {
		if ( 'auto' !== $st['date_layout'] ) {
			return $st['date_layout'];
		}
		return '' === self::format( $st ) ? 'stack' : 'line';
	}

	/**
	 * Extra class for a tour list row.
	 *
	 * @return string
	 */
	public static function row_class() {
		$layout = self::layout( self::style() );
		return in_array( $layout, array( 'col', 'line' ), true ) ? ' lamtd-row--d' . $layout : '';
	}

	/**
	 * The date in a tour list row (the inside of .lamtd-date), and the class that goes on it.
	 *
	 * @param int $a    The date.
	 * @param int $b    Last day of a festival, or 0.
	 * @return array class, html.
	 */
	public static function block( $a, $b = 0 ) {
		$st     = self::style();
		$layout = self::layout( $st );
		$year   = 'on' === $st['date_year'] || ( 'auto' === $st['date_year'] && in_array( $layout, array( 'col', 'line' ), true ) );
		$class  = 'lamtd-date lamtd-date--' . $layout . ' lamtd-date--' . $st['date_case'];

		if ( 'line' === $layout ) {
			$std = $year ? 'D j M Y' : 'D j M';
			return array( $class, self::written( $b ? self::range( $a, $b, true, $year ) : self::text( $a, $std ) ) );
		}

		// Weekday in its own small line. Festival runs keep the short names so both fit.
		$dow = self::weekday( 'D', $st );
		if ( $dow && $b ) {
			$dow = self::put( 'D', $a, $st ) . '–' . self::put( 'D', $b, $st );
		} elseif ( $dow ) {
			$dow = self::put( $dow, $a, $st );
		}
		$dow = $dow ? '<span class="lamtd-dow">' . esc_html( $dow ) . '</span>' : '';

		if ( 'col' === $layout ) {
			$text = $b ? self::range( $a, $b, false, $year ) : self::text( $a, $year ? 'j M Y' : 'j M' );
			return array( $class, self::written( $text ) . ( self::has( self::format( $st ), 'DlNw' ) ? '' : $dow ) );
		}

		$mon = self::put( 'M', $a, $st );
		if ( $b && wp_date( 'M', $a ) !== wp_date( 'M', $b ) ) {
			$mon .= '–' . self::put( 'M', $b, $st );
		}
		$mon  = '<span class="lamtd-mon">' . esc_html( $mon ) . '</span>';
		$num  = '<span class="lamtd-dnum">' . esc_html( wp_date( 'j', $a ) ) . '</span>';
		$num .= $b ? '<span class="lamtd-dnum lamtd-dnum--to"><i>–</i>' . esc_html( wp_date( 'j', $b ) ) . '</span>' : '';
		$yr   = $year ? '<span class="lamtd-dow lamtd-dyear">' . esc_html( wp_date( 'Y', $b ? $b : $a ) ) . '</span>' : '';
		return array( $class, ( 'stack_dm' === $layout ? $num . $mon : $mon . $num ) . $dow . $yr );
	}

	/**
	 * A written-out date. A run that needs two lines breaks at its dash, not inside a date.
	 *
	 * @param string $text Date or run of dates.
	 * @return string HTML.
	 */
	private static function written( $text ) {
		return '<span class="lamtd-dtext">' . str_replace( ' – ', ' –</span> <span>', '<span>' . esc_html( $text ) . '</span>' ) . '</span>';
	}

	/**
	 * CSS variables: the written date's size, and a column wide enough for the longest month.
	 *
	 * @return string
	 */
	public static function css_vars() {
		$st   = self::style();
		$size = (int) $st['size_dtext'];
		$css  = '--lamtd-size-dtext:' . $size . 'px;';
		if ( 'col' === self::layout( $st ) ) {
			$len = 0;
			for ( $m = 1; $m <= 12; $m++ ) {
				$len = max( $len, mb_strlen( self::text( LAMTD_Show::ts( sprintf( '2026-%02d-28', $m ) ), 'off' === $st['date_year'] ? 'j M' : 'j M Y' ) ) );
			}
			$wide = 'upper' === $st['date_case'] && ! self::is_numeric( $st ) ? 0.7 : 0.58;
			$css .= '--lamtd-date-w:' . (int) ceil( max( 60, $len * $wide * $size ) ) . 'px;';
		}
		return $css;
	}

	/**
	 * Format choices for the settings screen, each written as its own example.
	 *
	 * @return array key => label.
	 */
	public static function choices() {
		$ts  = LAMTD_Show::ts( '2026-09-29' );
		$out = array();
		foreach ( self::formats() as $k => $fmt ) {
			if ( 'std' === $k ) {
				$out[ $k ] = __( 'Laminate standard', 'laminate-tour-dates' );
			} elseif ( 'custom' === $k ) {
				$out[ $k ] = __( 'Custom format', 'laminate-tour-dates' );
			} else {
				$out[ $k ] = self::put(
					$fmt,
					$ts,
					array(
						'date_fmt'  => $k,
						'date_case' => 'none',
					)
				);
			}
		}
		$hints = array(
			'dmy_num'  => __( 'day first', 'laminate-tour-dates' ),
			'mdy_num'  => __( 'month first', 'laminate-tour-dates' ),
			'dmy_num4' => __( 'day first', 'laminate-tour-dates' ),
			'mdy_num4' => __( 'month first', 'laminate-tour-dates' ),
			'ymd_num'  => __( 'year first', 'laminate-tour-dates' ),
		);
		foreach ( $hints as $k => $hint ) {
			$out[ $k ] .= ' (' . $hint . ')';
		}
		return $out;
	}

	/**
	 * Clean a custom format: short, no markup.
	 *
	 * @param string $fmt PHP date format.
	 * @return string
	 */
	public static function sanitize_custom( $fmt ) {
		return trim( mb_substr( wp_strip_all_tags( (string) $fmt ), 0, 30 ) );
	}

	/**
	 * The sample dates in the settings preview.
	 *
	 * @return array[] first day, last day or 0.
	 */
	public static function samples() {
		return array(
			array( LAMTD_Show::ts( '2026-03-14' ), 0 ),
			array( LAMTD_Show::ts( '2026-04-02' ), 0 ),
			array( LAMTD_Show::ts( '2026-06-26' ), LAMTD_Show::ts( '2026-06-28' ) ),
			array( LAMTD_Show::ts( '2026-09-29' ), 0 ),
			array( LAMTD_Show::ts( '2026-10-03' ), 0 ),
		);
	}

	/**
	 * The size sliders: one for stacked dates, one for written-out dates. The settings show the one in use.
	 *
	 * @return array[] smallest, largest, help text.
	 */
	private static function sizes() {
		$help = __( 'Tour dates and festival dates are always the same size. Large sizes ease down on phones so they fit.', 'laminate-tour-dates' );
		return array(
			'size_date'  => array( 20, 72, $help ),
			'size_dtext' => array( 11, 48, $help . ' ' . __( 'The colour is under Colours > Page.', 'laminate-tour-dates' ) ),
		);
	}

	/**
	 * The date settings.
	 *
	 * @param string $name  Option name.
	 * @param array  $style Style options.
	 */
	public static function settings_section( $name, $style ) {
		$selects = array_filter(
			LAMTD_Settings::style_options(),
			static function ( $k ) {
				return 0 === strpos( $k, 'date_' );
			},
			ARRAY_FILTER_USE_KEY
		);
		?>
		<h2 id="lamtd-dates"><?php esc_html_e( 'Dates', 'laminate-tour-dates' ); ?></h2>
		<table class="form-table" role="presentation" data-lamtd-dates data-nonce="<?php echo esc_attr( wp_create_nonce( 'lamtd_date_preview' ) ); ?>">
			<?php foreach ( $selects as $k => $opt ) : ?>
				<tr data-daterow="<?php echo esc_attr( $k ); ?>"><th><label for="lamtd-st-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $opt[0] ); ?></label></th><td>
					<select id="lamtd-st-<?php echo esc_attr( $k ); ?>" data-style="<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $name ); ?>[style][<?php echo esc_attr( $k ); ?>]">
						<?php foreach ( $opt[1] as $v => $l ) : ?>
							<option value="<?php echo esc_attr( $v ); ?>" <?php selected( (string) $style[ $k ], (string) $v ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( 'date_fmt' === $k ) : ?>
						<p class="lamtd-datecustom" data-lamtd-datecustom<?php echo 'custom' === $style['date_fmt'] ? '' : ' hidden'; ?>>
							<label for="lamtd-date-custom" class="screen-reader-text"><?php esc_html_e( 'Custom format', 'laminate-tour-dates' ); ?></label>
							<input id="lamtd-date-custom" class="regular-text" maxlength="30" data-style="date_custom" name="<?php echo esc_attr( $name ); ?>[style][date_custom]" value="<?php echo esc_attr( $style['date_custom'] ); ?>" placeholder="j F Y">
							<span class="description"><?php esc_html_e( 'Letters: j or d = day, S = st/nd/th, M or F = month name, m = month number, y or Y = year, D or l = weekday. For example "j M y" gives 29 Sept 26.', 'laminate-tour-dates' ); ?></span>
						</p>
						<p class="description"><?php esc_html_e( 'Used in the tour list, on show pages and on share cards.', 'laminate-tour-dates' ); ?></p>
					<?php endif; ?>
				</td></tr>
			<?php endforeach; ?>
			<?php foreach ( self::sizes() as $k => $size ) : ?>
				<tr data-daterow="<?php echo esc_attr( $k ); ?>"><th><label for="lamtd-<?php echo esc_attr( $k ); ?>"><?php esc_html_e( 'Date size', 'laminate-tour-dates' ); ?></label></th><td>
					<input type="range" class="lamtd-range" id="lamtd-<?php echo esc_attr( $k ); ?>" data-style="<?php echo esc_attr( $k ); ?>" min="<?php echo esc_attr( $size[0] ); ?>" max="<?php echo esc_attr( $size[1] ); ?>" name="<?php echo esc_attr( $name ); ?>[style][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $style[ $k ] ); ?>"> <output for="lamtd-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $style[ $k ] ); ?>px</output>
					<p class="description"><?php echo esc_html( $size[2] ); ?></p>
				</td></tr>
			<?php endforeach; ?>
		</table>
		<?php
	}

	/**
	 * Dates for the live preview, using the choices on screen before they are saved.
	 */
	public static function ajax_preview() {
		check_ajax_referer( 'lamtd_date_preview', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$in = isset( $_POST['style'] ) && is_array( $_POST['style'] ) ? map_deep( wp_unslash( $_POST['style'] ), 'sanitize_text_field' ) : array();
		LAMTD_Settings::use_style( 'preview', array( 'style' => LAMTD_Settings::sanitize_style( $in ) ) );
		$rows = array();
		foreach ( self::samples() as $s ) {
			$rows[] = self::block( $s[0], $s[1] );
		}
		$fest = self::samples()[2][0];
		wp_send_json_success(
			array(
				'row'  => trim( self::row_class() ),
				'vars' => self::css_vars(),
				'rows' => $rows,
				'play' => LAMTD_Render::days_text( array( $fest ) ),
			)
		);
	}
}
