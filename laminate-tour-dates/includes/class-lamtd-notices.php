<?php
/**
 * Notices on dates: "Just added", "Extra show added due to phenomenal demand", "Postponed" and so on.
 *
 * An artist picks one per show, or writes their own. It sits above the venue in the tour list
 * and at the top of the show page.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Notice types, rules, fields and output.
 */
class LAMTD_Notices {

	/**
	 * Every notice: key => [ standard wording, tone, icon ]. Tones share a colour.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'added'       => array( __( 'Just added', 'laminate-tour-dates' ), 'new', 'plus' ),
			'extra'       => array( __( 'Extra show added', 'laminate-tour-dates' ), 'new', 'plus' ),
			'demand'      => array( __( 'Extra show added due to phenomenal demand', 'laminate-tour-dates' ), 'new', 'plus' ),
			'matinee'     => array( __( 'Matinee added', 'laminate-tour-dates' ), 'new', 'sun' ),
			'final_tix'   => array( __( 'Final tickets released', 'laminate-tour-dates' ), 'new', 'ticket' ),
			'postponed'   => array( __( 'Postponed', 'laminate-tour-dates' ), 'change', 'pause' ),
			'rescheduled' => array( __( 'Rescheduled', 'laminate-tour-dates' ), 'change', 'swap' ),
			'venue'       => array( __( 'New venue', 'laminate-tour-dates' ), 'change', 'pin' ),
			'bigger'      => array( __( 'Moved to a bigger venue', 'laminate-tour-dates' ), 'change', 'up' ),
			'last'        => array( __( 'Final show of the tour', 'laminate-tour-dates' ), 'moment', 'flag' ),
			'home'        => array( __( 'Hometown show', 'laminate-tour-dates' ), 'moment', 'home' ),
			'guest'       => array( __( 'Special guest announced', 'laminate-tour-dates' ), 'moment', 'star' ),
			'free'        => array( __( 'Free entry', 'laminate-tour-dates' ), 'moment', 'heart' ),
			'custom'      => array( '', 'new', 'dot' ),
			'cancelled'   => array( __( 'Cancelled', 'laminate-tour-dates' ), 'off', 'cross' ),
		);
	}

	/**
	 * Tones an artist can give their own wording: key => label.
	 *
	 * @return array
	 */
	public static function tones() {
		return array(
			'new'    => __( 'News and extra shows', 'laminate-tour-dates' ),
			'change' => __( 'Changes', 'laminate-tour-dates' ),
			'moment' => __( 'Special moments', 'laminate-tour-dates' ),
		);
	}

	/**
	 * Choices for the show screen, in groups. Cancelled is a ticket status, so it isn't here.
	 *
	 * @return array group label => keys.
	 */
	private static function groups() {
		return array(
			__( 'News and extra shows', 'laminate-tour-dates' ) => array( 'added', 'extra', 'demand', 'matinee', 'final_tix' ),
			__( 'Changes', 'laminate-tour-dates' )         => array( 'postponed', 'rescheduled', 'venue', 'bigger' ),
			__( 'Special moments', 'laminate-tour-dates' ) => array( 'last', 'home', 'guest', 'free' ),
			__( 'Your own', 'laminate-tour-dates' )        => array( 'custom' ),
		);
	}

	/**
	 * Is the show not going ahead on its date?
	 *
	 * @param array $s Show.
	 * @return bool
	 */
	public static function is_off( $s ) {
		return 'cancelled' === $s['status'] || 'postponed' === $s['notice'];
	}

	/**
	 * The wording for a type: the artist's usual words from Settings, else the standard ones.
	 *
	 * @param string $key Type.
	 * @return string
	 */
	public static function word( $key ) {
		$types = self::types();
		$words = (array) LAMTD_Settings::value( 'notice_words' );
		return ! empty( $words[ $key ] ) ? (string) $words[ $key ] : ( isset( $types[ $key ] ) ? $types[ $key ][0] : '' );
	}

	/**
	 * The notice a show carries now, or null.
	 *
	 * @param array $s Show.
	 * @return array|null key, text, tone, icon, note, old_date, old_venue.
	 */
	public static function get( $s ) {
		$types = self::types();
		$key   = 'cancelled' === $s['status'] ? 'cancelled' : (string) $s['notice'];
		if ( '' === $key || ! isset( $types[ $key ] ) ) {
			return null;
		}
		$off = in_array( $key, array( 'cancelled', 'postponed' ), true );
		// Old news drops away on its last day. A show that isn't happening keeps saying so.
		if ( ! $off && $s['notice_until'] && LAMTD_Show::today() > $s['notice_until'] ) {
			return null;
		}
		// Once the show has been, only what is still true stays.
		if ( ! empty( $s['past'] ) && ! $off && ! in_array( $key, array( 'last', 'home' ), true ) ) {
			return null;
		}
		$text = 'cancelled' !== $key && '' !== (string) $s['notice_text'] ? (string) $s['notice_text'] : self::word( $key );
		if ( '' === $text ) {
			return null;
		}
		$moved = in_array( $key, array( 'rescheduled', 'venue', 'bigger' ), true );
		$n     = array(
			'key'       => $key,
			'text'      => $text,
			'tone'      => 'custom' === $key && $s['notice_tone'] ? $s['notice_tone'] : $types[ $key ][1],
			'icon'      => $types[ $key ][2],
			'note'      => (string) $s['notice_note'],
			'old_date'  => $moved && $s['old_date'] !== $s['date'] ? (string) $s['old_date'] : '',
			'old_venue' => $moved ? (string) $s['old_venue'] : '',
		);
		/**
		 * Filters the notice on a date. Return null for none.
		 *
		 * @param array|null $n Notice: key, text, tone (new, change, moment, off), icon, note, old_date, old_venue.
		 * @param array      $s Show.
		 */
		return apply_filters( 'lamtd_notice', $n, $s );
	}

	/**
	 * A small icon, drawn in the current text colour.
	 *
	 * @param string $name Icon.
	 * @return string SVG.
	 */
	public static function icon( $name ) {
		$paths = array(
			'plus'   => 'M8 3.5v9M3.5 8h9',
			'sun'    => 'M8 5.6a2.4 2.4 0 1 0 0 4.8a2.4 2.4 0 1 0 0-4.8M8 1.9v1.2M8 12.9v1.2M1.9 8h1.2M12.9 8h1.2',
			'ticket' => 'M2.5 5h11v2a1 1 0 0 0 0 2v2h-11V9a1 1 0 0 0 0-2zM9.5 5.4v5.2',
			'pause'  => 'M6 4.2v7.6M10 4.2v7.6',
			'swap'   => 'M3 6h9.2M9.8 3.4L12.4 6M13 10H3.8M6.2 12.6L3.6 10',
			'pin'    => 'M8 13.4C5.4 10.8 4 8.7 4 6.7a4 4 0 0 1 8 0c0 2-1.4 4.1-4 6.7M8 6.6v.1',
			'up'     => 'M8 12.8V3.6M4.2 7.2L8 3.4l3.8 3.8',
			'flag'   => 'M4.5 13.4V3h7.4L10 5.8l1.9 2.8H4.5',
			'home'   => 'M2.8 8L8 3.2L13.2 8M4.6 7.2v5.4h6.8V7.2',
			'star'   => 'M8 2.8l1.6 3.4l3.7.5l-2.7 2.6l.7 3.7L8 11.2l-3.3 1.8l.7-3.7L2.7 6.7l3.7-.5z',
			'heart'  => 'M8 12.8C4.6 10.4 3 8.6 3 6.5a2.6 2.6 0 0 1 5-1a2.6 2.6 0 0 1 5 1c0 2.1-1.6 3.9-5 6.3',
			'cross'  => 'M4.6 4.6l6.8 6.8M11.4 4.6l-6.8 6.8',
			'dot'    => 'M8 7.9v.2',
		);
		$d     = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['dot'];
		return '<svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="' . ( 'dot' === $name ? '6' : '2' ) . '" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="' . esc_attr( $d ) . '"/></svg>';
	}

	/**
	 * Does this date drop into the list as a new one? Gives its notice, so a later notice can drop in again.
	 *
	 * @param array $s Show.
	 * @return string Notice key, or empty.
	 */
	public static function arrives( $s ) {
		$n   = self::get( $s );
		$key = $n && empty( $s['past'] ) && in_array( $n['key'], array( 'added', 'extra', 'demand', 'matinee' ), true ) ? $n['key'] : '';
		/**
		 * Filters whether a date drops into the tour list. Return an empty string for no, or any short key for yes.
		 *
		 * @param string $key Notice key, or empty.
		 * @param array  $s   Show.
		 */
		return (string) apply_filters( 'lamtd_arrives', $key, $s );
	}

	/**
	 * Row classes.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function row_class( $s ) {
		$n = self::get( $s );
		return ( $n ? ' has-notice is-nt-' . sanitize_html_class( $n['tone'] ) : '' ) . ( 'postponed' === $s['notice'] ? ' is-postponed' : '' );
	}

	/**
	 * The notice.
	 *
	 * @param array $s   Show.
	 * @param bool  $big For the show page.
	 * @return string
	 */
	public static function html( $s, $big = false ) {
		$n = self::get( $s );
		if ( ! $n ) {
			return '';
		}
		$was = '';
		if ( $n['old_date'] ) {
			$old = LAMTD_Show::ts( $n['old_date'] );
			$new = LAMTD_Show::ts( $s['date'] );
			$fmt = wp_date( 'Y', $old ) === wp_date( 'Y', $new ) ? 'j M' : 'j M Y';
			/* translators: read aloud before the old date or venue */
			$was .= '<span class="lamtd-nt__was"><span class="screen-reader-text">' . esc_html__( 'was', 'laminate-tour-dates' ) . ' </span><del>' . esc_html( LAMTD_Dates::text( $old, $fmt ) ) . '</del> <span class="screen-reader-text">' . esc_html__( 'now', 'laminate-tour-dates' ) . ' </span><b>' . esc_html( LAMTD_Dates::text( $new, $fmt ) ) . '</b></span> ';
		}
		if ( '' !== $n['old_venue'] ) {
			$was .= '<span class="lamtd-nt__was"><span class="screen-reader-text">' . esc_html__( 'was', 'laminate-tour-dates' ) . ' </span><del>' . esc_html( $n['old_venue'] ) . '</del></span>';
		}
		$html  = '<p class="lamtd-nt lamtd-nt--' . esc_attr( $n['tone'] ) . ( $big ? ' lamtd-nt--big' : '' ) . '" data-lamtd-notice="' . esc_attr( $n['key'] ) . '">';
		$html .= '<span class="lamtd-nt__in"><span class="lamtd-nt__ic" aria-hidden="true">' . self::icon( $n['icon'] ) . '</span><span class="lamtd-nt__t">' . esc_html( $n['text'] ) . '</span></span>';
		$html .= $was ? ' ' . $was : '';
		$html .= '' !== $n['note'] ? ' <span class="lamtd-nt__note">' . esc_html( $n['note'] ) . '</span>' : '';
		return $html . '</p>';
	}

	/**
	 * CSS variables, so a preview outside the front end looks the same.
	 *
	 * @return string Attributes for a wrapper.
	 */
	private static function pv_attrs() {
		return 'class="lamtd lamtd-ntpv ' . esc_attr( LAMTD_Settings::style_classes() ) . '" style="' . esc_attr( LAMTD_Settings::css_vars() ) . '"';
	}

	/**
	 * Notice box on the show screen.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box( $post ) {
		$s     = LAMTD_Show::get( $post );
		$types = self::types();
		$data  = array();
		foreach ( $types as $k => $t ) {
			$data[ $k ] = array( self::word( $k ), $t[1], self::icon( $t[2] ) );
		}
		?>
		<p class="lamtd-hint"><?php esc_html_e( 'A short line above the venue in your tour list, and at the top of the show page. To cancel a show, set Tickets to "Cancelled" above.', 'laminate-tour-dates' ); ?></p>
		<div class="lamtd-grid" data-lamtd-nt data-types="<?php echo esc_attr( wp_json_encode( $data ) ); ?>">
			<label><span><?php esc_html_e( 'Notice', 'laminate-tour-dates' ); ?></span>
				<select name="lamtd[notice]">
					<option value=""><?php esc_html_e( 'None', 'laminate-tour-dates' ); ?></option>
					<?php foreach ( self::groups() as $label => $keys ) : ?>
						<optgroup label="<?php echo esc_attr( $label ); ?>">
							<?php foreach ( $keys as $k ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['notice'], $k ); ?>><?php echo esc_html( 'custom' === $k ? __( 'Write my own', 'laminate-tour-dates' ) : self::word( $k ) ); ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select></label>
			<label data-nt-for="any"><span><?php esc_html_e( 'Your wording', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( '(leave empty for the standard words)', 'laminate-tour-dates' ); ?></em></span><input type="text" maxlength="80" name="lamtd[notice_text]" value="<?php echo esc_attr( $s['notice_text'] ); ?>"></label>
			<label data-nt-for="custom"><span><?php esc_html_e( 'Colour', 'laminate-tour-dates' ); ?></span>
				<select name="lamtd[notice_tone]">
					<?php foreach ( self::tones() as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['notice_tone'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></label>
			<label data-nt-for="rescheduled venue bigger"><span><?php esc_html_e( 'Old date', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( '(shown crossed out)', 'laminate-tour-dates' ); ?></em></span><input type="date" name="lamtd[old_date]" value="<?php echo esc_attr( $s['old_date'] ); ?>"></label>
			<label data-nt-for="rescheduled venue bigger"><span><?php esc_html_e( 'Old venue', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( '(shown crossed out)', 'laminate-tour-dates' ); ?></em></span><input type="text" name="lamtd[old_venue]" value="<?php echo esc_attr( $s['old_venue'] ); ?>"></label>
			<label data-nt-for="any cancelled"><span><?php esc_html_e( 'Extra line', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( '(optional)', 'laminate-tour-dates' ); ?></em></span><input type="text" maxlength="120" name="lamtd[notice_note]" value="<?php echo esc_attr( $s['notice_note'] ); ?>" placeholder="<?php esc_attr_e( 'Original tickets are still valid', 'laminate-tour-dates' ); ?>"></label>
			<label data-nt-for="until"><span><?php esc_html_e( 'Last day to show it', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( '(empty: until the show)', 'laminate-tour-dates' ); ?></em></span><input type="date" name="lamtd[notice_until]" value="<?php echo esc_attr( $s['notice_until'] ); ?>"></label>
		</div>
		<div <?php echo self::pv_attrs(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pv_attrs(). ?> data-lamtd-ntpv hidden>
			<p class="lamtd-nt"><span class="lamtd-nt__in"><span class="lamtd-nt__ic" aria-hidden="true"></span><span class="lamtd-nt__t"></span></span> <span class="lamtd-nt__was"><del></del></span> <span class="lamtd-nt__note"></span></p>
			<p class="lamtd-venue"><?php echo esc_html( $s['title'] ? $s['title'] : __( 'Your venue', 'laminate-tour-dates' ) ); ?></p>
		</div>
		<p class="description" data-nt-for="postponed"><?php esc_html_e( 'While a show is postponed, the ticket badge, ticket link and calendar buttons are hidden. When you have the new date, change the date and pick "Rescheduled".', 'laminate-tour-dates' ); ?></p>
		<?php
	}

	/**
	 * The "Nearly sold out" fields on the show screen: a percentage, or the artist's own words
	 * and how full the badge looks.
	 *
	 * @param int $id Post ID.
	 */
	public static function near_fields( $id ) {
		$s    = LAMTD_Show::get( $id );
		$fill = self::fill( $s );
		/* translators: %d: percent of tickets left */
		$pct = sprintf( __( '%d%% left', 'laminate-tour-dates' ), 0 );
		?>
		<fieldset class="lamtd-wide lamtd-near" data-lamtd-near data-pct="<?php echo esc_attr( $pct ); ?>" data-plain="<?php esc_attr_e( 'Nearly sold out', 'laminate-tour-dates' ); ?>">
			<legend><?php esc_html_e( 'What the "Nearly sold out" badge says', 'laminate-tour-dates' ); ?></legend>
			<label class="lamtd-check"><input type="radio" name="lamtd[near_mode]" value="pct" <?php checked( 'text' !== $s['near_mode'] ); ?>> <?php esc_html_e( 'The % of tickets left', 'laminate-tour-dates' ); ?></label>
			<label class="lamtd-check"><input type="radio" name="lamtd[near_mode]" value="text" <?php checked( $s['near_mode'], 'text' ); ?>> <?php esc_html_e( 'My own words', 'laminate-tour-dates' ); ?></label>
			<div class="lamtd-near__row">
				<label data-near="pct"><span><?php esc_html_e( 'Tickets left (%)', 'laminate-tour-dates' ); ?></span><input type="number" min="0" max="100" name="lamtd[left]" value="<?php echo esc_attr( $s['left'] ); ?>"></label>
				<label data-near="text"><span><?php esc_html_e( 'Words', 'laminate-tour-dates' ); ?></span><input type="text" maxlength="40" name="lamtd[near_text]" list="lamtd-near-ideas" value="<?php echo esc_attr( $s['near_text'] ); ?>" placeholder="<?php esc_attr_e( 'Few tickets remain', 'laminate-tour-dates' ); ?>"></label>
				<label data-near="text"><span><?php esc_html_e( 'How full it looks', 'laminate-tour-dates' ); ?></span><span class="lamtd-near__range"><input type="range" min="0" max="100" step="1" name="lamtd[near_fill]" value="<?php echo esc_attr( $fill ); ?>"> <output><?php echo esc_html( $fill ); ?>%</output></span></label>
				<div <?php echo self::pv_attrs(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pv_attrs(). ?> data-lamtd-nearpv><span class="lamtd-badge lamtd-badge--near lamtd-fill"><span></span></span></div>
			</div>
			<datalist id="lamtd-near-ideas">
				<?php foreach ( array( __( 'Few tickets remain', 'laminate-tour-dates' ), __( 'Almost gone', 'laminate-tour-dates' ), __( 'Last few tickets', 'laminate-tour-dates' ), __( 'Selling fast', 'laminate-tour-dates' ), __( 'Limited tickets', 'laminate-tour-dates' ), __( 'Final tickets', 'laminate-tour-dates' ) ) as $idea ) : ?>
					<option value="<?php echo esc_attr( $idea ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
		</fieldset>
		<?php
	}

	/**
	 * How full the badge looks when it carries the artist's own words, 0 to 100.
	 *
	 * @param array $s Show.
	 * @return int
	 */
	public static function fill( $s ) {
		return '' === (string) $s['near_fill'] ? 85 : max( 0, min( 100, (int) $s['near_fill'] ) );
	}

	/**
	 * Settings section.
	 *
	 * @param string $name  Field name prefix.
	 * @param array  $s     Settings.
	 * @param array  $style Style settings.
	 */
	public static function settings_section( $name, $s, $style ) {
		$all   = LAMTD_Settings::style_options();
		$words = (array) $s['notice_words'];
		?>
		<h2><?php esc_html_e( 'Notices', 'laminate-tour-dates' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Lines such as "Just added", "Rescheduled" or "Cancelled" on your dates. Pick one for a show on its edit screen. Their colours are under Colours.', 'laminate-tour-dates' ); ?></p>
		<table class="form-table" role="presentation">
			<?php foreach ( array( 'notice_look', 'arrive', 'notice_write' ) as $k ) : ?>
			<tr><th><label for="lamtd-st-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $all[ $k ][0] ); ?></label></th><td>
				<select id="lamtd-st-<?php echo esc_attr( $k ); ?>" data-style="<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $name ); ?>[style][<?php echo esc_attr( $k ); ?>]">
					<?php foreach ( $all[ $k ][1] as $v => $l ) : ?>
						<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $style[ $k ], $v ); ?>><?php echo esc_html( $l ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( 'arrive' === $k ) : ?>
					<p class="description"><?php esc_html_e( 'The other dates part, and the new show drops into the gap with a glow. It works on shows with the notice Just added, Extra show added or Matinee added. Fans who ask their device for less motion see the list as normal.', 'laminate-tour-dates' ); ?></p>
				<?php endif; ?>
			</td></tr>
			<?php endforeach; ?>
			<tr><th><label for="lamtd-size_notice"><?php esc_html_e( 'Notice text size', 'laminate-tour-dates' ); ?></label></th><td><input type="number" id="lamtd-size_notice" class="small-text" data-style="size_notice" min="11" max="24" name="<?php echo esc_attr( $name ); ?>[style][size_notice]" value="<?php echo esc_attr( $style['size_notice'] ); ?>"> px</td></tr>
			<tr><th><label for="lamtd-lines_pct"><?php esc_html_e( 'Lines on cancelled shows', 'laminate-tour-dates' ); ?></label></th><td><input type="number" id="lamtd-lines_pct" class="small-text" data-style="lines_pct" min="5" max="100" name="<?php echo esc_attr( $name ); ?>[style][lines_pct]" value="<?php echo esc_attr( $style['lines_pct'] ); ?>"> % <span class="description"><?php esc_html_e( 'How strong the diagonal lines look. Switch them off under "Show or hide anything".', 'laminate-tour-dates' ); ?></span></td></tr>
			<tr><th><?php esc_html_e( 'My usual wording', 'laminate-tour-dates' ); ?></th><td>
				<details><summary><?php esc_html_e( 'Change the standard words', 'laminate-tour-dates' ); ?></summary>
					<div class="lamtd-grid lamtd-ntwords">
						<?php foreach ( self::types() as $k => $t ) : ?>
							<?php
							if ( 'custom' === $k ) {
								continue;
							}
							?>
							<label><span><?php echo esc_html( $t[0] ); ?></span><input type="text" maxlength="80" name="<?php echo esc_attr( $name ); ?>[notice_words][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( isset( $words[ $k ] ) ? $words[ $k ] : '' ); ?>" placeholder="<?php echo esc_attr( $t[0] ); ?>"></label>
						<?php endforeach; ?>
					</div>
				</details>
				<p class="description"><?php esc_html_e( 'Used on every show with that notice. You can still write something different on one show.', 'laminate-tour-dates' ); ?></p>
			</td></tr>
		</table>
		<?php
	}

	/**
	 * Sanitize the settings.
	 *
	 * @param array $in  Raw input.
	 * @param array $out Clean settings so far.
	 * @return array
	 */
	public static function sanitize_settings( $in, $out ) {
		$out['notice_words'] = array();
		foreach ( array_keys( self::types() ) as $k ) {
			$v = isset( $in['notice_words'][ $k ] ) && is_scalar( $in['notice_words'][ $k ] ) ? mb_substr( sanitize_text_field( (string) $in['notice_words'][ $k ] ), 0, 80 ) : '';
			if ( '' !== $v ) {
				$out['notice_words'][ $k ] = $v;
			}
		}
		return $out;
	}
}
