<?php
/**
 * Emails an artist writes to their fans: in plain words in Laminate's own design, or in their own HTML.
 * Both can hold things that differ for each fan, and both always carry an unsubscribe link.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * The email composer.
 */
class LAMTDP_Mail {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Routes.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/mail',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'act' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'do'      => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'preview', 'source', 'test', 'send' ),
					),
					'who'     => array( 'type' => 'string' ),
					'km'      => array( 'type' => 'integer' ),
					'subject' => array( 'type' => 'string' ),
					'how'     => array( 'type' => 'string' ),
					'text'    => array( 'type' => 'string' ),
					'html'    => array( 'type' => 'string' ),
					'dates'   => array( 'type' => 'boolean' ),
					'expect'  => array( 'type' => 'integer' ),
				),
			)
		);
	}

	/**
	 * What an email can hold that's different for each fan, or filled in when it's sent.
	 *
	 * @return array token => label.
	 */
	private static function tokens() {
		return array(
			'first_name'  => __( 'First name', 'laminate-tour-dates-pro' ),
			'city'        => __( 'Their city', 'laminate-tour-dates-pro' ),
			'dates'       => __( 'Your next dates', 'laminate-tour-dates-pro' ),
			'unsubscribe' => __( 'Unsubscribe link', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * Who an email can go to.
	 *
	 * @return array List of [ value, label ].
	 */
	private static function groups() {
		$out = array( array( 'all', __( 'Everyone on your list', 'laminate-tour-dates-pro' ) ) );
		foreach ( LAMTD_Show::query( array( 'when' => 'upcoming' ) ) as $s ) {
			if ( get_post_meta( $s['id'], '_lamtdp_lat', true ) && ! $s['secret'] ) {
				/* translators: 1: city, 2: date */
				$out[] = array( 'show-' . $s['id'], sprintf( __( 'Fans near %1$s, %2$s', 'laminate-tour-dates-pro' ), $s['city'], lamtdp_date( $s['date'], 'j M' ) ) );
			}
		}
		$club = LAMTDP_Club::settings();
		if ( $club['on'] ) {
			foreach ( $club['tiers'] as $i => $t ) {
				if ( $i ) {
					/* translators: %s: name of a super-fan tier */
					$out[] = array( 'tier-' . $i, sprintf( __( '%s and above', 'laminate-tour-dates-pro' ), $t['name'] ) );
				}
			}
		}
		return $out;
	}

	/**
	 * The fans a choice stands for.
	 *
	 * @param string $who all, show-ID or tier-N.
	 * @param int    $km  Radius around a show.
	 * @return int[]
	 */
	private static function fans( $who, $km ) {
		if ( 0 === strpos( $who, 'show-' ) ) {
			return LAMTDP_Alerts::audience( absint( substr( $who, 5 ) ), $km );
		}
		if ( 0 === strpos( $who, 'tier-' ) ) {
			return array_values( array_intersect( LAMTDP_Alerts::audience(), LAMTDP_Club::above( absint( substr( $who, 5 ) ) ) ) );
		}
		return LAMTDP_Alerts::audience();
	}

	/**
	 * What was written, cleaned, as a job for LAMTDP_Alerts::queue().
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array
	 */
	private static function job( $req ) {
		$who  = sanitize_key( (string) $req['who'] );
		$who  = '' === $who ? 'all' : $who;
		$km   = min( 2000, max( 5, $req['km'] ? (int) $req['km'] : 100 ) );
		$show = 0 === strpos( $who, 'show-' ) ? absint( substr( $who, 5 ) ) : 0;
		$s    = $show && LAMTD_Post_Types::SHOW === get_post_type( $show ) ? LAMTD_Show::get( $show ) : null;
		$own  = 'html' === $req['how'];
		$sub  = trim( sanitize_text_field( (string) $req['subject'] ) );
		$name = __( 'everyone', 'laminate-tour-dates-pro' );
		if ( $s ) {
			/* translators: 1: km, 2: city */
			$name = sprintf( __( 'within %1$d km of %2$s', 'laminate-tour-dates-pro' ), $km, $s['city'] );
		} elseif ( 'all' !== $who ) {
			foreach ( self::groups() as $g ) {
				$name = $g[0] === $who ? $g[1] : $name;
			}
		}
		return array(
			'kind'    => 'manual',
			'subject' => $sub,
			'head'    => $sub,
			'body'    => $own ? '' : trim( sanitize_textarea_field( (string) $req['text'] ) ),
			'html'    => $own ? self::clean( (string) $req['html'] ) : '',
			'dates'   => ! $own && $req['dates'],
			'show'    => $s ? $show : 0,
			'btn'     => $s ? array( __( 'See the show', 'laminate-tour-dates-pro' ), $s['url'] ) : null,
			'fans'    => self::fans( $who, $km ),
			'label'   => $name,
		);
	}

	/**
	 * Take out what email apps never run. The rest of the artist's HTML stays exactly as it is.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function clean( $html ) {
		$html = wp_check_invalid_utf8( $html, true );
		$html = preg_replace( '#<(script|iframe|object|embed|applet)\b.*?(</\1\s*>|$)#is', '', $html );
		return (string) preg_replace_callback(
			'/<[a-z][^>]*>/i',
			static function ( $m ) {
				$tag = preg_replace( '/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $m[0] );
				return preg_replace( '/(href|src)\s*=\s*(["\']?)\s*javascript:[^"\'>]*/i', '$1=$2#', $tag );
			},
			$html
		);
	}

	/**
	 * A fan's first name, if they have told us.
	 *
	 * @param object $fan Fan.
	 * @return string
	 */
	private static function first_name( $fan ) {
		$name = isset( $fan->name ) ? $fan->name : ( empty( $fan->id ) ? '' : LAMTDP_Profile::row( (int) $fan->id )->name );
		$name = trim( strtok( (string) $name . ' ', ' ' ) );
		/* translators: in place of a fan's first name, as in "Hi there" */
		return '' === $name ? __( 'there', 'laminate-tour-dates-pro' ) : $name;
	}

	/**
	 * Fill in the words that differ for each fan. For text: escape the result as usual.
	 *
	 * @param string $text Text.
	 * @param object $fan  Fan.
	 * @return string
	 */
	public static function words( $text, $fan ) {
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		return str_ireplace(
			array( '{first_name}', '{city}' ),
			array( self::first_name( $fan ), empty( $fan->city ) ? __( 'your city', 'laminate-tour-dates-pro' ) : $fan->city ),
			$text
		);
	}

	/**
	 * The next three dates, as a table that works in every email app.
	 *
	 * @param bool $own Inside the artist's own HTML, where their colours apply.
	 * @return string
	 */
	private static function dates( $own ) {
		$p    = LAMTD_Settings::palette();
		$rows = '';
		$n    = 0;
		$text = $own ? 'inherit' : $p['text'];
		$line = $own ? 'rgba(128,128,128,.35)' : $p['line'];
		foreach ( LAMTD_Show::query( array( 'when' => 'upcoming' ) ) as $s ) {
			if ( $s['secret'] || 'cancelled' === $s['status'] || $n > 2 ) {
				continue;
			}
			++$n;
			$cell  = 'padding:12px 12px 12px 0;border-top:1px solid ' . $line . ';font-size:16px;line-height:1.4;vertical-align:top;';
			$rows .= '<tr><td style="' . esc_attr( $cell . 'width:76px;font-weight:700;color:' . ( $own ? 'inherit' : $p['accent'] ) ) . '">' . esc_html( lamtdp_date( $s['date'], 'j M' ) ) . '</td>'
				. '<td style="' . esc_attr( $cell . 'color:' . $text ) . '"><a href="' . esc_url( $s['url'] ) . '" style="color:' . esc_attr( $text ) . ';font-weight:700;text-decoration:none">' . esc_html( $s['title'] ) . '</a><br>' . esc_html( trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ) ) . '</td></tr>';
		}
		return $rows ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 18px">' . $rows . '</table>' : '';
	}

	/**
	 * One fan's email.
	 *
	 * @param object     $fan  Fan.
	 * @param array      $job  Job.
	 * @param array|null $show Show, or null.
	 * @return string HTML.
	 */
	public static function build( $fan, $job, $show ) {
		if ( empty( $job['html'] ) ) {
			return LAMTDP_Alerts::render(
				$fan,
				self::words( $job['head'], $fan ),
				self::words( $job['body'], $fan ),
				$show,
				empty( $job['btn'] ) ? null : $job['btn'],
				isset( $job['code'] ) ? (string) $job['code'] : '',
				'',
				empty( $job['dates'] ) ? '' : self::dates( false )
			);
		}
		$url  = 'confirmed' === $fan->status ? add_query_arg( 'lamtdp_unsub', $fan->token, home_url( '/' ) ) : home_url( '/' );
		$html = $job['html'];
		if ( ! preg_match( '/\{unsubscribe(_url)?\}/i', $html ) ) {
			// Every email to fans has a way off the list.
			$line = '<p style="margin:0;padding:20px;text-align:center;font:13px/1.5 Arial,sans-serif">{unsubscribe}</p>';
			$html = preg_match( '#</body>#i', $html ) ? preg_replace( '#</body>#i', $line . '</body>', $html, 1 ) : $html . $line;
		}
		// The word on its own is a link. Inside an address, it's just the address.
		$html = preg_replace( '/(href\s*=\s*["\']?)\{unsubscribe\}/i', '$1{unsubscribe_url}', $html );
		$link = '<a href="' . esc_url( $url ) . '" style="color:inherit">' . esc_html__( 'Unsubscribe', 'laminate-tour-dates-pro' ) . '</a>';
		$html = str_ireplace( array( '{unsubscribe}', '{unsubscribe_url}', '{dates}' ), array( $link, esc_url( $url ), self::dates( true ) ), $html );
		return str_ireplace(
			array( '{first_name}', '{city}' ),
			array( esc_html( self::first_name( $fan ) ), esc_html( empty( $fan->city ) ? __( 'your city', 'laminate-tour-dates-pro' ) : $fan->city ) ),
			$html
		);
	}

	/**
	 * Things worth knowing about the artist's HTML before it goes out.
	 *
	 * @param string $html What they pasted.
	 * @return array Sentences.
	 */
	private static function notes( $html ) {
		$n = array();
		if ( '' === trim( $html ) ) {
			return $n;
		}
		if ( ! preg_match( '/\{unsubscribe(_url)?\}/i', $html ) ) {
			$n[] = __( 'There’s no unsubscribe link in there, so one goes at the bottom. Every fan email needs it.', 'laminate-tour-dates-pro' );
		}
		if ( preg_match( '/<script/i', $html ) ) {
			$n[] = __( 'Email apps block scripts, so yours is taken out.', 'laminate-tour-dates-pro' );
		}
		if ( preg_match( '/<(form|iframe|video|object|embed)\b/i', $html ) ) {
			$n[] = __( 'Forms, videos and embeds don’t work in most email apps. Link to them instead.', 'laminate-tour-dates-pro' );
		}
		if ( preg_match( '/<img[^>]+src\s*=\s*["\']?(?!https?:|data:|cid:|\{)/i', $html ) ) {
			$n[] = __( 'One of your pictures has no full web address, so fans won’t see it. Use a link that starts with https://', 'laminate-tour-dates-pro' );
		}
		if ( strlen( $html ) > 100000 ) {
			$n[] = __( 'Gmail cuts off emails this long. Shorter is safer.', 'laminate-tour-dates-pro' );
		}
		preg_match_all( '/\{([a-z_]+)\}/i', $html, $m );
		foreach ( array_unique( array_map( 'strtolower', $m[1] ) ) as $t ) {
			if ( 'unsubscribe_url' !== $t && ! isset( self::tokens()[ $t ] ) ) {
				/* translators: %s: a word in curly brackets */
				$n[] = sprintf( __( 'We don’t know %s, so it shows as it is.', 'laminate-tour-dates-pro' ), '{' . $t . '}' );
				break;
			}
		}
		return $n;
	}

	/**
	 * Preview, test or send.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function act( $req ) {
		$job  = self::job( $req );
		$show = $job['show'] ? LAMTD_Show::get( $job['show'] ) : null;
		$me   = (object) array(
			'email'  => wp_get_current_user()->user_email,
			'token'  => 'preview',
			'status' => 'confirmed',
			'name'   => wp_get_current_user()->first_name ? wp_get_current_user()->first_name : 'Maya',
			'city'   => $show ? $show['city'] : 'London',
		);
		if ( 'source' === $req['do'] ) {
			// The written email as HTML, with everything that differs for each fan still in its place.
			$raw          = $job;
			$raw['dates'] = false;
			$fan          = (object) array(
				'token'  => 'token-goes-here',
				'status' => 'confirmed',
			);
			$html         = LAMTDP_Alerts::render( $fan, $raw['head'], $raw['body'], $show, $raw['btn'], '', '', $job['dates'] ? '{dates}' : '' );
			$url          = add_query_arg( 'lamtdp_unsub', $fan->token, home_url( '/' ) );
			$html         = str_replace( esc_url( $url ), '{unsubscribe_url}', $html );
			return rest_ensure_response( array( 'html' => preg_replace( '#(<(?:table|tr|td|p|h1|body|head|div)\b|</(?:table|body)>)#i', "\n$1", $html ) ) );
		}
		$empty = '' === $job['body'] && '' === trim( $job['html'] );
		if ( 'preview' === $req['do'] ) {
			return rest_ensure_response(
				array(
					'subject' => self::words( $job['subject'], $me ),
					'html'    => $empty ? '' : self::build( $me, $job, $show ),
					'notes'   => 'html' === $req['how'] ? self::notes( (string) $req['html'] ) : array(),
					'count'   => count( $job['fans'] ),
				)
			);
		}
		if ( $empty || '' === $job['subject'] ) {
			return new WP_Error( 'lamtdp_empty', __( 'Write a subject and a message first.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		if ( 'test' === $req['do'] ) {
			$me->status = 'test';
			/* translators: %s: subject of an email */
			$ok = LAMTDP_Alerts::mail( $me, sprintf( __( '[Test] %s', 'laminate-tour-dates-pro' ), self::words( $job['subject'], $me ) ), self::build( $me, $job, $show ) );
			/* translators: %s: email address */
			return $ok ? rest_ensure_response( array( 'say' => sprintf( __( 'Test sent to %s', 'laminate-tour-dates-pro' ), $me->email ) ) ) : new WP_Error( 'lamtdp_mail', __( 'Your site couldn’t send the email. An email sending plugin (SMTP) usually fixes this.', 'laminate-tour-dates-pro' ), array( 'status' => 500 ) );
		}
		if ( (int) $req['expect'] !== count( $job['fans'] ) ) {
			return new WP_Error( 'lamtdp_changed', __( 'Your list just changed. Check the number of fans and press Send again.', 'laminate-tour-dates-pro' ), array( 'status' => 409 ) );
		}
		$n = LAMTDP_Alerts::queue( $job );
		return rest_ensure_response(
			array(
				'sent' => $n,
				/* translators: %s: number of fans */
				'say'  => $n ? sprintf( _n( 'On its way to %s fan', 'On its way to %s fans. Big lists go out over a few minutes', $n, 'laminate-tour-dates-pro' ), number_format_i18n( $n ) ) : __( 'Nobody matched, so nothing was sent.', 'laminate-tour-dates-pro' ),
			)
		);
	}

	/**
	 * The composer.
	 */
	public static function screen() {
		wp_enqueue_script( 'lamtdp-mail', LAMTDP_URL . 'assets/js/mail.js', array( 'wp-api-fetch', 'wp-i18n', 'lamtd-shell' ), LAMTDP_VERSION, true );
		wp_set_script_translations( 'lamtdp-mail', 'laminate-tour-dates-pro', LAMTDP_DIR . 'languages' );
		$set = LAMTDP_Alerts::settings();
		?>
		<div class="lamtdp-mail" id="lamtdp-mail" data-from="<?php echo esc_attr( LAMTDP_Alerts::sender()['name'] ); ?>">
			<div class="lamtdp-card">
				<h2><?php esc_html_e( 'Write to your fans', 'laminate-tour-dates-pro' ); ?></h2>
				<div class="lamtdp-mail__who">
					<label><span><?php esc_html_e( 'Who gets it?', 'laminate-tour-dates-pro' ); ?></span>
						<select data-mail="who">
							<?php foreach ( self::groups() as $g ) : ?>
								<option value="<?php echo esc_attr( $g[0] ); ?>"><?php echo esc_html( $g[1] ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label data-mail-km hidden><span><?php esc_html_e( 'Within, in km', 'laminate-tour-dates-pro' ); ?></span><input type="number" data-mail="km" min="5" max="2000" value="<?php echo esc_attr( $set['alerts_km'] ); ?>"></label>
				</div>
				<label><span><?php esc_html_e( 'Subject', 'laminate-tour-dates-pro' ); ?></span><input type="text" data-mail="subject" maxlength="150" placeholder="<?php esc_attr_e( 'We just added a night', 'laminate-tour-dates-pro' ); ?>"></label>
				<div class="lamtd-tabs is-full" role="group" aria-label="<?php esc_attr_e( 'How to write it', 'laminate-tour-dates-pro' ); ?>">
					<button type="button" data-mail-how="write" aria-pressed="true"><?php esc_html_e( 'Write it', 'laminate-tour-dates-pro' ); ?></button>
					<button type="button" data-mail-how="html" aria-pressed="false"><?php esc_html_e( 'Use HTML', 'laminate-tour-dates-pro' ); ?></button>
				</div>
				<div data-mail-pane="write">
					<label><span><?php esc_html_e( 'Message', 'laminate-tour-dates-pro' ); ?></span><textarea data-mail="text" rows="9" placeholder="<?php echo esc_attr( __( 'Hi {first_name},', 'laminate-tour-dates-pro' ) . "\n\n" . __( 'You asked, so we’re coming back. Tickets go on sale Friday at 10.', 'laminate-tour-dates-pro' ) ); ?>"></textarea></label>
					<label><input type="checkbox" data-mail="dates"> <?php esc_html_e( 'Add your next three dates', 'laminate-tour-dates-pro' ); ?></label>
				</div>
				<div data-mail-pane="html" hidden>
					<label><span><?php esc_html_e( 'Your HTML', 'laminate-tour-dates-pro' ); ?></span><textarea class="code" data-mail="html" rows="16" spellcheck="false" autocapitalize="off" autocorrect="off" placeholder="<?php esc_attr_e( 'Paste your HTML here', 'laminate-tour-dates-pro' ); ?>"></textarea></label>
					<div class="lamtdp-mail__acts">
						<label class="button lamtdp-mail__file"><?php esc_html_e( 'Open an .html file', 'laminate-tour-dates-pro' ); ?><input type="file" class="screen-reader-text" data-mail-file accept=".html,.htm,text/html"></label>
						<button type="button" class="button" data-mail-do="source"><?php esc_html_e( 'Start from my written email', 'laminate-tour-dates-pro' ); ?></button>
					</div>
				</div>
				<div class="lamtdp-mail__drop"><span><?php esc_html_e( 'Drop in', 'laminate-tour-dates-pro' ); ?></span>
					<?php foreach ( self::tokens() as $k => $l ) : ?>
						<button type="button" class="button button-small" data-mail-token="<?php echo esc_attr( $k ); ?>"<?php echo in_array( $k, array( 'dates', 'unsubscribe' ), true ) ? ' data-mail-htmlonly hidden' : ''; ?>>+ <?php echo esc_html( $l ); ?></button>
					<?php endforeach; ?>
				</div>
				<ul class="lamtdp-mail__notes" data-mail-notes aria-live="polite"></ul>
				<div class="lamtdp-mail__go">
					<span data-mail-say role="status"></span>
					<button type="button" class="button" data-mail-do="test"><?php esc_html_e( 'Send me a test', 'laminate-tour-dates-pro' ); ?></button>
					<button type="button" class="button button-primary" data-mail-do="send" disabled><?php esc_html_e( 'Send', 'laminate-tour-dates-pro' ); ?></button>
				</div>
			</div>
			<div class="lamtdp-mail__see">
				<div class="lamtdp-mail__hd"><h2><?php esc_html_e( 'What fans get', 'laminate-tour-dates-pro' ); ?></h2>
					<div class="lamtd-tabs" role="group" aria-label="<?php esc_attr_e( 'Preview size', 'laminate-tour-dates-pro' ); ?>">
						<button type="button" data-mail-size="phone" aria-pressed="true"><?php esc_html_e( 'Phone', 'laminate-tour-dates-pro' ); ?></button>
						<button type="button" data-mail-size="wide" aria-pressed="false"><?php esc_html_e( 'Computer', 'laminate-tour-dates-pro' ); ?></button>
					</div>
				</div>
				<div class="lamtdp-mail__box"><p><b><?php echo esc_html( LAMTDP_Alerts::sender()['name'] ); ?></b><span data-mail-subject></span></p><div class="lamtdp-mail__frame"><iframe title="<?php esc_attr_e( 'Email preview', 'laminate-tour-dates-pro' ); ?>" sandbox=""></iframe></div></div>
			</div>
		</div>
		<?php
	}
}
