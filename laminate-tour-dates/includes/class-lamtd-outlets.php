<?php
/**
 * Ticket outlets: a show can sell through several ticket companies. The Tickets button
 * then opens into a menu of outlets (a slide-up sheet on phones). One outlet = straight through.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ticket outlets.
 */
class LAMTD_Outlets {

	const META = '_lamtd_outlets';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 20 );
	}

	/**
	 * Common ticket outlets. Marks are simple lettered badges in each outlet's colour, not the
	 * companies' logos: artists can upload the real logo for any outlet in Settings.
	 * Colours are close to each outlet's own and can be changed.
	 *
	 * @return array key => [ name, colour, mark, domains ].
	 */
	public static function catalogue() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$list = array(
			'ticketmaster' => array( 'Ticketmaster', '#026CDF', 'tm', 'ticketmaster.' ),
			'livenation'   => array( 'Live Nation', '#E21836', 'LN', 'livenation.' ),
			'axs'          => array( 'AXS', '#0067B1', 'AXS', 'axs.com' ),
			'seetickets'   => array( 'See Tickets', '#E5007D', 'see', 'seetickets.' ),
			'eventbrite'   => array( 'Eventbrite', '#F05537', 'eb', 'eventbrite.' ),
			'dice'         => array( 'DICE', '#111111', 'DICE', 'dice.fm' ),
			'twickets'     => array( 'Twickets', '#00A99D', 'tw', 'twickets.' ),
			'gigantic'     => array( 'Gigantic', '#E6007E', 'G', 'gigantic.com' ),
			'skiddle'      => array( 'Skiddle', '#5A2D82', 'sk', 'skiddle.com' ),
			'gigsandtours' => array( 'Gigs and Tours', '#D7141A', 'G&T', 'gigsandtours.com' ),
			'ticketline'   => array( 'Ticketline', '#0A8BD6', 'tl', 'ticketline.co.uk' ),
			'wegottickets' => array( 'WeGotTickets', '#F2A900', 'WGT', 'wegottickets.com' ),
			'fatsoma'      => array( 'Fatsoma', '#6B2BD9', 'fs', 'fatsoma.com' ),
			'ra'           => array( 'Resident Advisor', '#111111', 'RA', 'ra.co' ),
			'ticketweb'    => array( 'TicketWeb', '#1B3F8B', 'TW', 'ticketweb.' ),
			'eventim'      => array( 'Eventim', '#002B5C', 'ev', 'eventim.' ),
			'ticketek'     => array( 'Ticketek', '#E1261C', 'tk', 'ticketek.' ),
			'oztix'        => array( 'Oztix', '#F26522', 'oz', 'oztix.com' ),
			'moshtix'      => array( 'Moshtix', '#E3262B', 'mt', 'moshtix.com' ),
			'humanitix'    => array( 'Humanitix', '#2A1255', 'hx', 'humanitix.com' ),
			'etix'         => array( 'Etix', '#0096D6', 'etix', 'etix.com' ),
			'tixr'         => array( 'Tixr', '#111111', 'tixr', 'tixr.com' ),
			'seated'       => array( 'Seated', '#1F1F1F', 'st', 'seated.com' ),
			'bandsintown'  => array( 'Bandsintown', '#00B4B3', 'bit', 'bandsintown.com' ),
			'universe'     => array( 'Universe', '#3A3AF4', 'U', 'universe.com' ),
			'fever'        => array( 'Fever', '#1D1D1B', 'fv', 'feverup.com' ),
			'ticketswap'   => array( 'TicketSwap', '#00A3E0', 'ts', 'ticketswap.' ),
			'stubhub'      => array( 'StubHub', '#3F1D74', 'sh', 'stubhub.' ),
			'viagogo'      => array( 'viagogo', '#6CB33F', 'vg', 'viagogo.' ),
			'seatgeek'     => array( 'SeatGeek', '#FF5B49', 'sg', 'seatgeek.com' ),
			'vividseats'   => array( 'Vivid Seats', '#3B1F5F', 'vs', 'vividseats.com' ),
			'ticketsource' => array( 'TicketSource', '#E4002B', 'TS', 'ticketsource.' ),
			'boxoffice'    => array( __( 'Venue box office', 'laminate-tour-dates' ), '', '', '' ),
			'other'        => array( __( 'Other', 'laminate-tour-dates' ), '', '', '' ),
		);
		/**
		 * Filter the ticket outlet list.
		 *
		 * @param array $list key => [ name, colour, mark, domain ].
		 */
		$list = apply_filters( 'lamtd_outlets', $list );
		foreach ( self::custom() as $key => $c ) {
			$base         = isset( $list[ $key ] ) ? $list[ $key ] : array( $key, '', '', '' );
			$list[ $key ] = array(
				$c['name'] ? $c['name'] : $base[0],
				$c['color'] ? $c['color'] : $base[1],
				$base[2] ? $base[2] : self::initials( $c['name'] ? $c['name'] : $base[0] ),
				$c['domain'] ? $c['domain'] : $base[3],
				$c['logo'],
			);
		}
		$cache = $list;
		return $list;
	}

	/**
	 * The artist's own outlets and logo/colour overrides (Settings).
	 *
	 * @return array key => [ name, color, logo, domain ].
	 */
	public static function custom() {
		$out = array();
		foreach ( (array) LAMTD_Settings::value( 'tix_custom' ) as $c ) {
			if ( is_array( $c ) && ! empty( $c['key'] ) ) {
				$out[ $c['key'] ] = wp_parse_args(
					$c,
					array(
						'name'   => '',
						'color'  => '',
						'logo'   => '',
						'domain' => '',
					)
				);
			}
		}
		return $out;
	}

	/**
	 * Up to three letters for a mark.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function initials( $name ) {
		$words = preg_split( '/\s+/', trim( (string) $name ) );
		if ( count( $words ) > 1 ) {
			$s = '';
			foreach ( array_slice( $words, 0, 3 ) as $w ) {
				$s .= mb_substr( $w, 0, 1 );
			}
			return $s;
		}
		return mb_substr( (string) $name, 0, 2 );
	}

	/**
	 * Guess the outlet from a ticket link.
	 *
	 * @param string $url Link.
	 * @return string Outlet key, or 'other'.
	 */
	public static function detect( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! $host ) {
			return 'other';
		}
		foreach ( self::catalogue() as $key => $o ) {
			if ( ! empty( $o[3] ) && false !== strpos( $host, $o[3] ) ) {
				return $key;
			}
		}
		return 'other';
	}

	/**
	 * Stored extra outlets for a show.
	 *
	 * @param int $id Show ID.
	 * @return array rows [ o, url, note, out ].
	 */
	public static function stored( $id ) {
		$rows = get_post_meta( $id, self::META, true );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Every outlet for a show, the main ticket link first.
	 *
	 * @param array $s Show.
	 * @return array rows [ key, name, color, mark, logo, url, note, out ].
	 */
	public static function for_show( $s ) {
		$cat  = self::catalogue();
		$rows = array();
		if ( ! empty( $s['ticket_url'] ) ) {
			$rows[] = array(
				'o'    => isset( $s['outlet'] ) ? $s['outlet'] : (string) get_post_meta( $s['id'], '_lamtd_ticket_outlet', true ),
				'url'  => $s['ticket_url'],
				'note' => isset( $s['outlet_note'] ) ? $s['outlet_note'] : (string) get_post_meta( $s['id'], '_lamtd_ticket_note', true ),
				'out'  => false,
				'name' => '',
			);
		}
		// A preview brings its own rows, because they aren't saved yet.
		$rows = array_merge( $rows, isset( $s['outlets'] ) ? $s['outlets'] : self::stored( $s['id'] ) );
		$out  = array();
		foreach ( $rows as $r ) {
			if ( empty( $r['url'] ) ) {
				continue;
			}
			$key   = ! empty( $r['o'] ) && isset( $cat[ $r['o'] ] ) ? $r['o'] : self::detect( $r['url'] );
			$c     = $cat[ $key ];
			$name  = ! empty( $r['name'] ) ? $r['name'] : $c[0];
			$out[] = array(
				'key'   => $key,
				'name'  => $name,
				'color' => $c[1],
				'mark'  => $c[2] ? $c[2] : self::initials( $name ),
				'logo'  => isset( $c[4] ) ? $c[4] : '',
				'url'   => $r['url'],
				'note'  => isset( $r['note'] ) ? $r['note'] : '',
				'out'   => ! empty( $r['out'] ),
			);
		}
		return $out;
	}

	/**
	 * Style setting with default.
	 *
	 * @param string $k Key.
	 * @return string
	 */
	private static function st( $k ) {
		$st = wp_parse_args( (array) LAMTD_Settings::value( 'style' ), LAMTD_Settings::style_defaults() );
		return isset( $st[ $k ] ) ? (string) $st[ $k ] : '';
	}

	/**
	 * The Tickets button: a plain link for one outlet, or a button that opens the outlet menu.
	 *
	 * @param array  $s     Show.
	 * @param string $label Button text.
	 * @param string $cls   Button classes.
	 * @return string|null Null when the plain link should be used.
	 */
	public static function button( $s, $label, $cls = 'lamtd-btn' ) {
		$look = self::st( 'tix_look' );
		$list = self::for_show( $s );
		if ( 'off' === $look || count( $list ) < 2 ) {
			return null;
		}
		$logos = self::st( 'tix_logos' );
		$title = (string) LAMTD_Settings::value( 'tix_title' );
		$title = '' === $title ? __( 'Choose where to buy', 'laminate-tour-dates' ) : $title;
		$items = '';
		foreach ( $list as $i => $o ) {
			$mark = '';
			if ( 'off' !== $logos ) {
				$style = 'brand' === $logos && $o['color'] ? ' style="--lamtd-o:' . esc_attr( $o['color'] ) . '"' : '';
				$mark  = $o['logo']
					? '<span class="lamtd-tix__mark is-img"' . $style . '><img src="' . esc_url( $o['logo'] ) . '" alt="" loading="lazy"></span>'
					: ( 'boxoffice' === $o['key']
						? '<span class="lamtd-tix__mark is-icon"' . $style . '><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M4 6h16v3a2 2 0 0 0 0 4v5H4v-5a2 2 0 0 0 0-4V6Zm5 2v2h2V8H9Zm0 4v2h2v-2H9Z"/></svg></span>'
						: '<span class="lamtd-tix__mark"' . $style . ' data-len="' . (int) min( 4, mb_strlen( $o['mark'] ) ) . '">' . esc_html( $o['mark'] ) . '</span>' );
			}
			$note   = '' !== $o['note'] && 'off' !== self::st( 'tix_notes' ) ? '<small>' . esc_html( $o['note'] ) . '</small>' : '';
			$status = $o['out'] ? '<em class="lamtd-tix__out">' . esc_html__( 'Sold out', 'laminate-tour-dates' ) . '</em>' : '<em class="lamtd-tix__buy">' . esc_html__( 'Buy', 'laminate-tour-dates' ) . '</em>';
			$items .= '<li style="--i:' . (int) $i . '"><a class="lamtd-tix__o' . ( $o['out'] ? ' is-out' : '' ) . '" href="' . esc_url( $o['url'] ) . '" target="_blank" rel="noopener" data-lamtd-ticket="' . (int) $s['id'] . '" data-outlet="' . esc_attr( $o['key'] ) . '">' . $mark . '<span class="lamtd-tix__txt"><b>' . esc_html( $o['name'] ) . '</b>' . $note . '</span>' . $status . '</a></li>';
		}
		$head  = 'off' === self::st( 'tix_head' ) ? '' : '<p class="lamtd-tix__title">' . esc_html( $title ) . '</p>';
		$panel = '<div class="lamtd-tix__panel lamtd-tix__panel--logos-' . esc_attr( $logos ) . '" role="dialog" aria-label="' . esc_attr( $title ) . '" hidden>'
			. '<div class="lamtd-tix__head">' . $head . '<button type="button" class="lamtd-tix__x" aria-label="' . esc_attr__( 'Close', 'laminate-tour-dates' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button></div>'
			. '<ul class="lamtd-tix__list">' . $items . '</ul></div>';
		$data  = ' data-look="' . esc_attr( $look ) . '" data-phone="' . esc_attr( self::st( 'tix_phone' ) ) . '" data-anim="' . esc_attr( self::st( 'tix_anim' ) ) . '" data-first="' . esc_url( $list[0]['url'] ) . '"';
		return '<span class="lamtd-tix lamtd-tix--' . esc_attr( $logos ) . '" data-lamtd-tix' . $data . '><button type="button" class="' . esc_attr( $cls ) . '" aria-haspopup="dialog" aria-expanded="false" data-lamtd-tix-open>' . esc_html( $label ) . '<span class="lamtd-tix__n" aria-hidden="true">' . count( $list ) . '</span><svg class="lamtd-tix__chev" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 10l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' . $panel . '</span>';
	}

	/**
	 * Edit screen rows, under the main ticket link.
	 *
	 * @param int $id Show ID.
	 */
	public static function fields( $id ) {
		$cat  = self::catalogue();
		$rows = self::stored( $id );
		$opts = function ( $cur ) use ( $cat ) {
			$h = '<option value="">' . esc_html__( 'Spot it from the link', 'laminate-tour-dates' ) . '</option>';
			foreach ( $cat as $k => $o ) {
				$h .= '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $o[0] ) . '</option>';
			}
			return $h;
		};
		$main = get_post_meta( $id, '_lamtd_ticket_outlet', true );
		?>
		<div class="lamtd-wide lamtd-outlets" data-lamtd-outlets>
			<div class="lamtd-outlets__main">
				<label><span><?php esc_html_e( 'Main link sells through', 'laminate-tour-dates' ); ?></span><select name="lamtd_tix_main[o]"><?php LAMTD_Kses::out( $opts( $main ) ); ?></select></label>
				<label><span><?php esc_html_e( 'Note', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( 'optional, e.g. "Official" or "VIP"', 'laminate-tour-dates' ); ?></em></span><input type="text" maxlength="40" name="lamtd_tix_main[note]" value="<?php echo esc_attr( get_post_meta( $id, '_lamtd_ticket_note', true ) ); ?>"></label>
			</div>
			<p class="lamtd-outlets__lead"><b><?php esc_html_e( 'More ticket outlets', 'laminate-tour-dates' ); ?></b> <?php esc_html_e( 'Selling through more than one company? Add each one. Fans then tap Tickets and pick where to buy. With only the main link, Tickets goes straight there.', 'laminate-tour-dates' ); ?></p>
			<ol class="lamtd-outlets__rows" data-lamtd-outlets-rows>
				<?php foreach ( array_merge( $rows, array( array() ) ) as $i => $r ) : ?>
					<?php
					$r = wp_parse_args(
						$r,
						array(
							'o'    => '',
							'url'  => '',
							'note' => '',
							'out'  => false,
							'name' => '',
						)
					);
					?>
					<li class="lamtd-outlets__row"<?php echo $r['url'] ? '' : ' data-blank'; ?>>
						<select name="lamtd_tix[<?php echo (int) $i; ?>][o]" aria-label="<?php esc_attr_e( 'Outlet', 'laminate-tour-dates' ); ?>"><?php LAMTD_Kses::out( $opts( $r['o'] ) ); ?></select>
						<input type="url" name="lamtd_tix[<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr( $r['url'] ); ?>" placeholder="https://" aria-label="<?php esc_attr_e( 'Ticket link', 'laminate-tour-dates' ); ?>">
						<input type="text" maxlength="40" name="lamtd_tix[<?php echo (int) $i; ?>][note]" value="<?php echo esc_attr( $r['note'] ); ?>" placeholder="<?php esc_attr_e( 'Note (optional)', 'laminate-tour-dates' ); ?>" aria-label="<?php esc_attr_e( 'Note', 'laminate-tour-dates' ); ?>">
						<label class="lamtd-check"><input type="checkbox" name="lamtd_tix[<?php echo (int) $i; ?>][out]" value="1" <?php checked( $r['out'] ); ?>> <?php esc_html_e( 'Sold out', 'laminate-tour-dates' ); ?></label>
						<button type="button" class="button-link lamtd-outlets__del" data-lamtd-outlets-del aria-label="<?php esc_attr_e( 'Remove', 'laminate-tour-dates' ); ?>">&times;</button>
					</li>
				<?php endforeach; ?>
			</ol>
			<button type="button" class="button" data-lamtd-outlets-add><?php esc_html_e( 'Add another outlet', 'laminate-tour-dates' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Save the edit screen rows.
	 *
	 * @param int $post_id Show ID.
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST['lamtd_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lamtd_nonce'] ) ), 'lamtd_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$cat = self::catalogue();
		if ( isset( $_POST['lamtd_tix_main'] ) && is_array( $_POST['lamtd_tix_main'] ) ) {
			$m = wp_unslash( $_POST['lamtd_tix_main'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
			$o = isset( $m['o'] ) ? sanitize_key( $m['o'] ) : '';
			update_post_meta( $post_id, '_lamtd_ticket_outlet', isset( $cat[ $o ] ) ? $o : '' );
			update_post_meta( $post_id, '_lamtd_ticket_note', isset( $m['note'] ) ? mb_substr( sanitize_text_field( $m['note'] ), 0, 40 ) : '' );
		}
		$in = isset( $_POST['lamtd_tix'] ) && is_array( $_POST['lamtd_tix'] ) ? wp_unslash( $_POST['lamtd_tix'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
		self::store( $post_id, $in );
	}

	/**
	 * Clean a list of extra outlets. Rows without a link are dropped.
	 *
	 * @param mixed $in Raw rows.
	 * @return array rows [ o, url, note, out ].
	 */
	public static function clean( $in ) {
		$cat  = self::catalogue();
		$rows = array();
		foreach ( is_array( $in ) ? $in : array() as $r ) {
			$url = is_array( $r ) && isset( $r['url'] ) && is_scalar( $r['url'] ) ? esc_url_raw( trim( (string) $r['url'] ) ) : '';
			if ( ! $url ) {
				continue;
			}
			$o      = isset( $r['o'] ) && is_scalar( $r['o'] ) ? sanitize_key( $r['o'] ) : '';
			$rows[] = array(
				'o'    => isset( $cat[ $o ] ) ? $o : '',
				'url'  => $url,
				'note' => isset( $r['note'] ) && is_scalar( $r['note'] ) ? mb_substr( sanitize_text_field( $r['note'] ), 0, 40 ) : '',
				'out'  => ! empty( $r['out'] ),
			);
		}
		return $rows;
	}

	/**
	 * Save a show's extra outlets.
	 *
	 * @param int   $post_id Show ID.
	 * @param mixed $in      Raw rows.
	 */
	public static function store( $post_id, $in ) {
		$rows = self::clean( $in );
		if ( $rows ) {
			update_post_meta( $post_id, self::META, wp_slash( $rows ) );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}

	/**
	 * Settings screen section.
	 *
	 * @param string $name  Option name.
	 * @param array  $s     Settings.
	 * @param array  $style Style settings.
	 */
	public static function settings_section( $name, $s, $style ) {
		$base = self::catalogue();
		?>
		<h2 id="lamtd-outlets"><?php esc_html_e( 'Ticket outlets', 'laminate-tour-dates' ); ?></h2>
		<p class="description"><?php esc_html_e( 'When a show sells through more than one ticket company, the Tickets button opens into a list of them. Add the outlets on each show\'s edit screen, under the ticket link.', 'laminate-tour-dates' ); ?></p>
		<table class="form-table" role="presentation">
			<?php foreach ( LAMTD_Settings::style_options() as $k => $opt ) : ?>
				<?php
				if ( 0 !== strpos( $k, 'tix_' ) ) {
					continue;
				}
				?>
				<tr><th><label for="lamtd-st-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $opt[0] ); ?></label></th><td>
					<select id="lamtd-st-<?php echo esc_attr( $k ); ?>" data-style="<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $name ); ?>[style][<?php echo esc_attr( $k ); ?>]">
						<?php foreach ( $opt[1] as $v => $l ) : ?>
							<option value="<?php echo esc_attr( $v ); ?>" <?php selected( (string) $style[ $k ], (string) $v ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
				</td></tr>
			<?php endforeach; ?>
			<tr><th><label for="lamtd-tix-title"><?php esc_html_e( 'Menu heading text', 'laminate-tour-dates' ); ?></label></th><td>
				<input id="lamtd-tix-title" class="regular-text" maxlength="60" name="<?php echo esc_attr( $name ); ?>[tix_title]" value="<?php echo esc_attr( $s['tix_title'] ); ?>" placeholder="<?php esc_attr_e( 'Choose where to buy', 'laminate-tour-dates' ); ?>">
			</td></tr>
			<tr><th><?php esc_html_e( 'Your outlets, logos and colours', 'laminate-tour-dates' ); ?></th><td>
				<p class="description"><?php esc_html_e( 'Each outlet shows a lettered badge in its colour. Upload an outlet\'s own logo (with its permission), change its colour or name, or add a ticket company that isn\'t listed.', 'laminate-tour-dates' ); ?></p>
				<ol class="lamtd-outlets__rows lamtd-outlets__rows--set" data-lamtd-outlets-rows>
					<?php foreach ( array_merge( array_values( (array) $s['tix_custom'] ), array( array() ) ) as $i => $c ) : ?>
						<?php
						$c   = wp_parse_args(
							(array) $c,
							array(
								'key'    => '',
								'name'   => '',
								'color'  => '',
								'logo'   => '',
								'domain' => '',
							)
						);
						$fld = $name . '[tix_custom][' . (int) $i . ']';
						?>
						<li class="lamtd-outlets__row"<?php echo $c['key'] ? '' : ' data-blank'; ?>>
							<select name="<?php echo esc_attr( $fld ); ?>[key]" aria-label="<?php esc_attr_e( 'Outlet', 'laminate-tour-dates' ); ?>">
								<option value=""><?php esc_html_e( 'Choose…', 'laminate-tour-dates' ); ?></option>
								<option value="new" <?php selected( 0 === strpos( $c['key'], 'my-' ) ); ?>><?php esc_html_e( 'A new outlet', 'laminate-tour-dates' ); ?></option>
								<?php foreach ( $base as $k => $o ) : ?>
									<?php
									if ( 0 === strpos( $k, 'my-' ) ) {
										continue;
									}
									?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $c['key'], $k ); ?>><?php echo esc_html( $o[0] ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php if ( 0 === strpos( $c['key'], 'my-' ) ) : ?>
								<input type="hidden" name="<?php echo esc_attr( $fld ); ?>[id]" value="<?php echo esc_attr( $c['key'] ); ?>">
							<?php endif; ?>
							<input type="text" maxlength="40" name="<?php echo esc_attr( $fld ); ?>[name]" value="<?php echo esc_attr( $c['name'] ); ?>" placeholder="<?php esc_attr_e( 'Name', 'laminate-tour-dates' ); ?>" aria-label="<?php esc_attr_e( 'Name', 'laminate-tour-dates' ); ?>">
							<input type="text" class="lamtd-ocolor" name="<?php echo esc_attr( $fld ); ?>[color]" value="<?php echo esc_attr( $c['color'] ); ?>" aria-label="<?php esc_attr_e( 'Colour', 'laminate-tour-dates' ); ?>">
							<input type="url" name="<?php echo esc_attr( $fld ); ?>[logo]" value="<?php echo esc_attr( $c['logo'] ); ?>" placeholder="<?php esc_attr_e( 'Logo image link', 'laminate-tour-dates' ); ?>" aria-label="<?php esc_attr_e( 'Logo', 'laminate-tour-dates' ); ?>" data-lamtd-logo>
							<button type="button" class="button" data-lamtd-logo-pick data-title="<?php esc_attr_e( 'Outlet logo', 'laminate-tour-dates' ); ?>"><?php esc_html_e( 'Upload', 'laminate-tour-dates' ); ?></button>
							<input type="text" maxlength="60" name="<?php echo esc_attr( $fld ); ?>[domain]" value="<?php echo esc_attr( $c['domain'] ); ?>" placeholder="<?php esc_attr_e( 'Website, e.g. mytickets.com', 'laminate-tour-dates' ); ?>" aria-label="<?php esc_attr_e( 'Website', 'laminate-tour-dates' ); ?>">
							<button type="button" class="button-link lamtd-outlets__del" data-lamtd-outlets-del aria-label="<?php esc_attr_e( 'Remove', 'laminate-tour-dates' ); ?>">&times;</button>
						</li>
					<?php endforeach; ?>
				</ol>
				<button type="button" class="button" data-lamtd-outlets-add><?php esc_html_e( 'Add another', 'laminate-tour-dates' ); ?></button>
			</td></tr>
		</table>
		<?php
	}

	/**
	 * Sanitize the settings this class owns.
	 *
	 * @param array $in  Raw input.
	 * @param array $out Sanitized settings so far.
	 * @return array
	 */
	public static function sanitize( $in, $out ) {
		$out['tix_title']  = isset( $in['tix_title'] ) ? mb_substr( sanitize_text_field( $in['tix_title'] ), 0, 60 ) : '';
		$out['tix_custom'] = array();
		$seen              = array();
		foreach ( isset( $in['tix_custom'] ) ? (array) $in['tix_custom'] : array() as $c ) {
			$key  = isset( $c['key'] ) ? sanitize_key( $c['key'] ) : '';
			$name = isset( $c['name'] ) ? mb_substr( sanitize_text_field( $c['name'] ), 0, 40 ) : '';
			if ( 'new' === $key ) {
				if ( '' === $name ) {
					continue;
				}
				$key = ! empty( $c['id'] ) && 0 === strpos( sanitize_key( $c['id'] ), 'my-' ) ? sanitize_key( $c['id'] ) : 'my-' . sanitize_title( $name );
			}
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ]        = 1;
			$domain              = isset( $c['domain'] ) ? strtolower( preg_replace( '#^https?://(www\.)?#i', '', trim( sanitize_text_field( $c['domain'] ) ) ) ) : '';
			$out['tix_custom'][] = array(
				'key'    => $key,
				'name'   => $name,
				'color'  => isset( $c['color'] ) && sanitize_hex_color( $c['color'] ) ? sanitize_hex_color( $c['color'] ) : '',
				'logo'   => isset( $c['logo'] ) ? esc_url_raw( $c['logo'] ) : '',
				'domain' => rtrim( $domain, '/' ),
			);
		}
		return $out;
	}
}
