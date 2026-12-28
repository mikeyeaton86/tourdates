<?php
/**
 * Fan uploads: "I was there", fan photos and memories on show pages, with an approval queue.
 *
 * A memory is stored as a comment of type lamtdp_memory on the show (so WordPress
 * moderation, privacy export and erase all work), and its photos are attachments of the show.
 * Nothing appears on the site until the artist approves it.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fan uploads.
 */
class LAMTDP_Fans {

	const TYPE  = 'lamtdp_memory';
	const PAGE  = 'lamtdp-fans';
	const THERE = '_lamtdp_there';

	/**
	 * Hooks.
	 */
	public static function init() {
		LAMTDP_Sections::add( 'fans', __( 'Fan photos, memories and I was there (Pro)', 'laminate-tour-dates-pro' ), array( __CLASS__, 'section' ), 'end', 10 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'lamtd_gallery_items', array( __CLASS__, 'gallery_items' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_lamtdp_fans', array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_filter( 'widget_comments_args', array( __CLASS__, 'hide_from_widgets' ) );
		add_filter( 'comments_clauses', array( __CLASS__, 'hide_from_comment_lists' ), 10, 2 );
		add_action( 'transition_comment_status', array( __CLASS__, 'status_changed' ), 10, 3 );
		add_action( 'delete_comment', array( __CLASS__, 'delete_photos' ), 10, 2 );
	}

	/**
	 * Fan upload settings (kept in the shared Pro option).
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( LAMTDP_Map::OPTION, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'fans_there'  => 1,
				'fans_upload' => 1,
				'fans_days'   => 30,
				'fans_max'    => 6,
				'fans_mb'     => 10,
				'fans_notify' => 1,
			)
		);
	}

	/**
	 * Whether a show takes uploads right now: from show day until the window closes.
	 *
	 * @param array $s Show.
	 * @return bool
	 */
	public static function window_open( $s ) {
		$set = self::settings();
		if ( ! $set['fans_upload'] || empty( $s['date'] ) ) {
			return false;
		}
		$last  = ! empty( $s['end_date'] ) ? $s['end_date'] : $s['date'];
		$today = wp_date( 'Y-m-d' );
		$close = gmdate( 'Y-m-d', strtotime( $last . ' +' . (int) $set['fans_days'] . ' days' ) );
		return $today >= $s['date'] && $today <= $close;
	}

	/**
	 * Whether the show has started (show day or later).
	 *
	 * @param array $s Show.
	 * @return bool
	 */
	private static function started( $s ) {
		return ! empty( $s['past'] ) || ( ! empty( $s['date'] ) && wp_date( 'Y-m-d' ) >= $s['date'] );
	}

	/**
	 * Approved memories for a show.
	 *
	 * @param int $id Show ID.
	 * @return WP_Comment[]
	 */
	public static function memories( $id ) {
		return get_comments(
			array(
				'post_id' => $id,
				'type'    => self::TYPE,
				'status'  => 'approve',
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
				'number'  => 200,
			)
		);
	}

	/**
	 * Photo IDs saved with a memory.
	 *
	 * @param int $cid Comment ID.
	 * @return int[]
	 */
	public static function photos( $cid ) {
		$ids = get_comment_meta( $cid, '_lamtdp_photos', true );
		return is_array( $ids ) ? array_filter( array_map( 'absint', $ids ) ) : array();
	}

	/**
	 * Add approved fan photos to the show's photo gallery, tagged Fan, mixed in with the
	 * band's own photos.
	 *
	 * @param array $items Band photos.
	 * @param array $s     Show.
	 * @return array
	 */
	public static function gallery_items( $items, $s ) {
		/**
		 * Whether fan photos join the band's photos on a past show. The social wall
		 * turns this off when it shows fan photos itself.
		 *
		 * @param bool  $mix Mix them in.
		 * @param array $s   Show.
		 */
		if ( ! self::settings()['fans_upload'] || ! self::started( $s ) || ! apply_filters( 'lamtdp_fans_in_gallery', true, $s ) ) {
			return $items;
		}
		$fans = array();
		foreach ( self::memories( (int) $s['id'] ) as $c ) {
			$ig = (string) get_comment_meta( $c->comment_ID, '_lamtdp_ig', true );
			foreach ( self::photos( $c->comment_ID ) as $pid ) {
				$it = LAMTD_Render::photo_item( $pid, $c->comment_author, $ig, 'fan' );
				if ( $it ) {
					$fans[] = $it;
				}
			}
		}
		if ( ! $fans ) {
			return $items;
		}
		// Mix them: one band photo, then two fan photos, and so on.
		$out = array();
		while ( $items || $fans ) {
			if ( $items ) {
				$out[] = array_shift( $items );
			}
			for ( $i = 0; $i < 2 && $fans; $i++ ) {
				$out[] = array_shift( $fans );
			}
		}
		return $out;
	}

	/**
	 * The fan section at the end of a show page.
	 *
	 * @param string $html Extra HTML so far.
	 * @param array  $s    Show.
	 * @return string
	 */
	public static function section( $html, $s ) {
		$set = self::settings();
		if ( ! self::started( $s ) || ( ! $set['fans_there'] && ! $set['fans_upload'] ) ) {
			return $html;
		}
		$id     = (int) $s['id'];
		$open   = self::window_open( $s );
		$mem    = self::memories( $id );
		$quotes = '';
		foreach ( $mem as $c ) {
			if ( '' !== trim( $c->comment_content ) ) {
				$ig      = (string) get_comment_meta( $c->comment_ID, '_lamtdp_ig', true );
				$hue     = absint( crc32( $c->comment_author ) ) % 360;
				$by      = '<span class="lamtdp-memory__face" style="--h:' . (int) $hue . '" aria-hidden="true">' . esc_html( function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $c->comment_author, 0, 1 ) ) : strtoupper( substr( $c->comment_author, 0, 1 ) ) ) . '</span><b>' . esc_html( $c->comment_author ) . '</b>';
				$by     .= $ig ? ' ' . LAMTD_Render::ig_pill( $ig, 'is-sm' ) : '';
				$quotes .= '<li class="lamtdp-memory"><blockquote>' . wpautop( esc_html( $c->comment_content ) ) . '</blockquote><p class="lamtdp-memory__by">' . $by . '</p></li>';
			}
		}
		if ( ! $set['fans_there'] && ! $open && '' === $quotes ) {
			return $html;
		}
		$today  = ! $s['past'];
		$artist = LAMTD_Settings::value( 'artist' );
		$artist = $artist ? $artist : get_bloginfo( 'name' );

		$out  = '<section class="lamtdp-fans" data-lamtdp-fans="' . esc_attr( $id ) . '">';
		$out .= '<div class="lamtdp-fans__head"><div><h2>' . esc_html( $today ? __( 'At the show?', 'laminate-tour-dates-pro' ) : LAMTDP_Look::name( 'fans', __( 'Were you there?', 'laminate-tour-dates-pro' ) ) ) . '</h2>';
		if ( $open ) {
			$out .= '<p class="lamtdp-fans__sub">' . esc_html__( 'Add your photos and memories of the night.', 'laminate-tour-dates-pro' ) . '</p>';
		}
		$out .= '</div><div class="lamtdp-fans__btns">';
		if ( $set['fans_there'] ) {
			$n    = (int) get_post_meta( $id, self::THERE, true );
			$out .= '<button type="button" class="lamtd-btn lamtd-btn--line" data-lamtdp-there="' . esc_attr( $id ) . '" aria-pressed="false"><span data-lamtdp-there-label>' . esc_html__( 'I was there', 'laminate-tour-dates-pro' ) . '</span> <b data-lamtdp-there-n>' . esc_html( number_format_i18n( $n ) ) . '</b></button>';
		}
		if ( $open ) {
			$out .= '<button type="button" class="lamtd-btn" data-lamtdp-add aria-expanded="false">' . esc_html__( 'Add your photos', 'laminate-tour-dates-pro' ) . '</button>';
		}
		$out .= '</div></div>';

		if ( $open ) {
			$max  = (int) $set['fans_max'];
			$fid  = 'lamtdp-f' . $id;
			$out .= '<form class="lamtdp-up" data-lamtdp-form hidden novalidate data-max="' . esc_attr( $max ) . '" data-mb="' . esc_attr( (int) $set['fans_mb'] ) . '">';
			$out .= '<div class="lamtdp-up__drop" data-lamtdp-drop><input type="file" id="' . esc_attr( $fid ) . '-p" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-lamtdp-files><label for="' . esc_attr( $fid ) . '-p"><span class="lamtdp-up__icon" aria-hidden="true"></span><b>' . esc_html__( 'Choose photos', 'laminate-tour-dates-pro' ) . '</b>';
			/* translators: 1: number of photos, 2: size in MB */
			$out .= '<span>' . esc_html( sprintf( __( 'Up to %1$d photos, %2$d MB each', 'laminate-tour-dates-pro' ), $max, (int) $set['fans_mb'] ) ) . '</span></label></div>';
			$out .= '<ul class="lamtdp-up__thumbs" data-lamtdp-thumbs></ul>';
			$out .= '<label class="lamtdp-up__f"><span>' . esc_html__( 'Your name', 'laminate-tour-dates-pro' ) . '</span><input class="lamtd-input" name="name" maxlength="60" autocomplete="name" required></label>';
			$out .= '<label class="lamtdp-up__f"><span>' . esc_html__( 'Your Instagram', 'laminate-tour-dates-pro' ) . ' <em>' . esc_html__( '(optional, shown with your photos)', 'laminate-tour-dates-pro' ) . '</em></span><input class="lamtd-input" name="ig" maxlength="40" placeholder="@" autocapitalize="off" autocorrect="off" spellcheck="false"></label>';
			$out .= '<label class="lamtdp-up__f"><span>' . esc_html__( 'Your memory of the night', 'laminate-tour-dates-pro' ) . ' <em>' . esc_html__( '(optional)', 'laminate-tour-dates-pro' ) . '</em></span><textarea class="lamtd-input" name="text" rows="3" maxlength="1000"></textarea></label>';
			$out .= '<label class="lamtdp-up__hp" aria-hidden="true">Website <input name="website" tabindex="-1" autocomplete="off"></label>';
			/* translators: %s: artist name */
			$out .= '<label class="lamtdp-up__ok"><input type="checkbox" name="consent" value="1" required> <span>' . esc_html( sprintf( __( 'I took these photos, and %s can show them and my first name on this site.', 'laminate-tour-dates-pro' ), $artist ) ) . '</span></label>';
			$out .= '<p class="lamtdp-up__msg" data-lamtdp-msg role="status" aria-live="polite"></p>';
			$out .= '<div class="lamtdp-up__acts"><button type="submit" class="lamtd-btn">' . esc_html__( 'Send', 'laminate-tour-dates-pro' ) . '</button><button type="button" class="lamtd-btn lamtd-btn--line" data-lamtdp-cancel>' . esc_html__( 'Cancel', 'laminate-tour-dates-pro' ) . '</button></div>';
			$out .= '<p class="lamtdp-up__note">' . esc_html__( 'Photos appear here once the band has had a look.', 'laminate-tour-dates-pro' ) . '</p>';
			$out .= '</form>';
		}

		if ( $quotes ) {
			$out .= '<h3 class="lamtdp-fans__h">' . esc_html__( 'Memories', 'laminate-tour-dates-pro' ) . '</h3><ul class="lamtdp-memories">' . $quotes . '</ul>';
		}
		$out .= '</section>';

		wp_enqueue_style( 'lamtdp-fans' );
		wp_enqueue_script( 'lamtdp-fans' );
		return $html . $out;
	}

	/**
	 * Register front-end assets.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-fans', LAMTDP_URL . 'assets/css/fans.css', array( 'lamtd' ), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-fans', LAMTDP_URL . 'assets/js/fans.js', array(), LAMTDP_VERSION, true );
		wp_localize_script(
			'lamtdp-fans',
			'LAMTDP_FANS',
			array(
				'rest' => esc_url_raw( rest_url( 'laminate-pro/v1/' ) ),
				'i18n' => array(
					'there'    => __( 'You were there', 'laminate-tour-dates-pro' ),
					'tooMany'  => __( 'That\'s the most photos you can add at once.', 'laminate-tour-dates-pro' ),
					'tooBig'   => __( 'One photo was too big and was left out.', 'laminate-tour-dates-pro' ),
					'needName' => __( 'Please add your name.', 'laminate-tour-dates-pro' ),
					'needSome' => __( 'Add a photo or a memory.', 'laminate-tour-dates-pro' ),
					'needOk'   => __( 'Please tick the box to say these are your photos.', 'laminate-tour-dates-pro' ),
					'sending'  => __( 'Sending…', 'laminate-tour-dates-pro' ),
					'thanks'   => __( 'Thanks! The band will have a look, and your photos will appear here soon.', 'laminate-tour-dates-pro' ),
					'failed'   => __( 'That didn\'t send. Please try again.', 'laminate-tour-dates-pro' ),
					'remove'   => __( 'Remove photo', 'laminate-tour-dates-pro' ),
				),
			)
		);
	}

	/**
	 * REST routes.
	 */
	public static function routes() {
		register_rest_route(
			'laminate-pro/v1',
			'/there/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'there' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'laminate-pro/v1',
			'/memory/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'memory' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * A published show that has started, or an error.
	 *
	 * @param int $id Show ID.
	 * @return array|WP_Error
	 */
	private static function show( $id ) {
		$post = get_post( $id );
		if ( ! $post || LAMTD_Post_Types::SHOW !== $post->post_type || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
			return new WP_Error( 'lamtdp_not_found', __( 'Show not found.', 'laminate-tour-dates-pro' ), array( 'status' => 404 ) );
		}
		$s = LAMTD_Show::get( $post );
		if ( ! self::started( $s ) ) {
			return new WP_Error( 'lamtdp_not_yet', __( 'This show hasn\'t happened yet.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		return $s;
	}

	/**
	 * Allow a few actions per visitor per hour (IP is hashed, never stored).
	 *
	 * @param string $what  Action.
	 * @param int    $limit Max per hour.
	 * @return bool
	 */
	private static function allow( $what, $limit ) {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'lamtdp_rl_' . $what . '_' . substr( wp_hash( $ip ), 0, 16 );
		$n   = (int) get_transient( $key );
		if ( $n >= $limit ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Add or remove one "I was there".
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function there( $req ) {
		$s = self::show( (int) $req['id'] );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		if ( ! self::settings()['fans_there'] ) {
			return new WP_Error( 'lamtdp_off', __( 'This is switched off.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		if ( ! self::allow( 'there', 60 ) ) {
			return new WP_Error( 'lamtdp_slow_down', __( 'Please wait a few minutes.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
		}
		$id     = (int) $s['id'];
		$cookie = 'lamtdp_there_' . $id;
		$has    = ! empty( $_COOKIE[ $cookie ] );
		$n      = (int) get_post_meta( $id, self::THERE, true );
		$path   = COOKIEPATH ? COOKIEPATH : '/';
		if ( $req->get_param( 'undo' ) ) {
			if ( $has ) {
				$n = max( 0, $n - 1 );
				update_post_meta( $id, self::THERE, $n );
				setcookie( $cookie, '', time() - HOUR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true );
			}
			return rest_ensure_response(
				array(
					'there' => false,
					'count' => $n,
				)
			);
		}
		if ( ! $has ) {
			++$n;
			update_post_meta( $id, self::THERE, $n );
			setcookie( $cookie, '1', time() + 5 * YEAR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true );
		}
		return rest_ensure_response(
			array(
				'there' => true,
				'count' => $n,
			)
		);
	}

	/**
	 * Save a fan's photos and memory, waiting for approval.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function memory( $req ) {
		$s = self::show( (int) $req['id'] );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		if ( ! self::window_open( $s ) ) {
			return new WP_Error( 'lamtdp_closed', __( 'Uploads for this show have closed.', 'laminate-tour-dates-pro' ), array( 'status' => 403 ) );
		}
		if ( '' !== (string) $req->get_param( 'website' ) ) {
			// Honeypot filled in: pretend it worked.
			return rest_ensure_response( array( 'ok' => true ) );
		}
		$set  = self::settings();
		$name = sanitize_text_field( (string) $req->get_param( 'name' ) );
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 60 ) : substr( $name, 0, 60 );
		$text = sanitize_textarea_field( (string) $req->get_param( 'text' ) );
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 1000 ) : substr( $text, 0, 1000 );
		if ( '' === $name ) {
			return new WP_Error( 'lamtdp_name', __( 'Please add your name.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		if ( ! $req->get_param( 'consent' ) ) {
			return new WP_Error( 'lamtdp_consent', __( 'Please tick the box to say these are your photos.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		$files = self::files( $req->get_file_params(), (int) $set['fans_max'] );
		if ( ! $files && '' === $text ) {
			return new WP_Error( 'lamtdp_empty', __( 'Add a photo or a memory.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}
		if ( ! self::allow( 'memory', 5 ) ) {
			return new WP_Error( 'lamtdp_slow_down', __( 'Please wait a little before sending more.', 'laminate-tour-dates-pro' ), array( 'status' => 429 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$ids = array();
		foreach ( $files as $f ) {
			if ( $f['size'] > (int) $set['fans_mb'] * MB_IN_BYTES ) {
				continue;
			}
			$type = wp_check_filetype_and_ext(
				$f['tmp_name'],
				$f['name'],
				array(
					'jpg|jpeg|jpe' => 'image/jpeg',
					'png'          => 'image/png',
					'webp'         => 'image/webp',
				)
			);
			if ( empty( $type['type'] ) ) {
				continue;
			}
			self::clean( $f['tmp_name'], $type['type'] );
			$f['name'] = sanitize_file_name( 'fan-' . $s['id'] . '-' . wp_generate_password( 8, false ) . '.' . $type['ext'] );
			$aid       = media_handle_sideload( $f, (int) $s['id'], $name );
			if ( is_wp_error( $aid ) ) {
				continue;
			}
			update_post_meta( $aid, '_lamtdp_fan', 1 );
			$ids[] = $aid;
		}
		if ( ! $ids && '' === $text ) {
			return new WP_Error( 'lamtdp_files', __( 'Those photos couldn\'t be used. Try JPG, PNG or WebP files.', 'laminate-tour-dates-pro' ), array( 'status' => 400 ) );
		}

		$cid = wp_insert_comment(
			array(
				'comment_post_ID'   => (int) $s['id'],
				'comment_author'    => $name,
				'comment_content'   => $text,
				'comment_type'      => self::TYPE,
				'comment_approved'  => 0,
				'comment_agent'     => '',
				'comment_author_IP' => '',
			)
		);
		if ( ! $cid ) {
			foreach ( $ids as $aid ) {
				wp_delete_attachment( $aid, true );
			}
			return new WP_Error( 'lamtdp_failed', __( 'That didn\'t send. Please try again.', 'laminate-tour-dates-pro' ), array( 'status' => 500 ) );
		}
		update_comment_meta( $cid, '_lamtdp_photos', $ids );
		$ig = LAMTD_Admin::ig( (string) $req->get_param( 'ig' ) );
		if ( $ig ) {
			update_comment_meta( $cid, '_lamtdp_ig', $ig );
		}
		foreach ( $ids as $aid ) {
			update_post_meta( $aid, '_lamtdp_fan', $cid );
		}
		self::notify( $s );
		return rest_ensure_response(
			array(
				'ok'     => true,
				'photos' => count( $ids ),
			)
		);
	}

	/**
	 * Flatten uploaded files (photos[] or photos) into a list, at most $max.
	 *
	 * @param array $params File params.
	 * @param int   $max    Most photos.
	 * @return array
	 */
	private static function files( $params, $max ) {
		$out = array();
		foreach ( array( 'photos', 'photos[]' ) as $key ) {
			if ( empty( $params[ $key ]['name'] ) ) {
				continue;
			}
			$p = $params[ $key ];
			if ( is_array( $p['name'] ) ) {
				foreach ( array_keys( $p['name'] ) as $i ) {
					if ( UPLOAD_ERR_OK === (int) $p['error'][ $i ] ) {
						$out[] = array(
							'name'     => $p['name'][ $i ],
							'type'     => $p['type'][ $i ],
							'tmp_name' => $p['tmp_name'][ $i ],
							'error'    => 0,
							'size'     => (int) $p['size'][ $i ],
						);
					}
				}
			} elseif ( UPLOAD_ERR_OK === (int) $p['error'] ) {
				$out[] = $p;
			}
		}
		return array_slice( $out, 0, max( 1, $max ) );
	}

	/**
	 * Re-save a photo so it is no larger than 2400px and carries no hidden data
	 * (phone photos can hold the exact place they were taken).
	 *
	 * @param string $file Temp file.
	 * @param string $mime Type.
	 */
	private static function clean( $file, $mime ) {
		$ed = wp_get_image_editor( $file );
		if ( is_wp_error( $ed ) ) {
			return;
		}
		if ( method_exists( $ed, 'maybe_exif_rotate' ) ) {
			$ed->maybe_exif_rotate();
		}
		$ed->resize( 2400, 2400 );
		$ed->set_quality( 86 );
		$ed->save( $file, $mime );
		// Saving can add an extension; keep the original temp path.
		foreach ( array( 'jpg', 'jpeg', 'png', 'webp' ) as $ext ) {
			if ( file_exists( $file . '.' . $ext ) ) {
				rename( $file . '.' . $ext, $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			}
		}
	}

	/**
	 * Email the site admin about new uploads, at most once an hour.
	 *
	 * @param array $s Show.
	 */
	private static function notify( $s ) {
		if ( ! self::settings()['fans_notify'] || get_transient( 'lamtdp_fans_mailed' ) ) {
			return;
		}
		set_transient( 'lamtdp_fans_mailed', 1, HOUR_IN_SECONDS );
		/* translators: %s: show name */
		$subject = sprintf( __( 'New fan photos for %s', 'laminate-tour-dates-pro' ), $s['title'] );
		$body    = __( 'Fans have sent new photos or memories. They\'ll appear on your site once you approve them:', 'laminate-tour-dates-pro' ) . "\n\n" . self::url();
		$from    = LAMTDP_Alerts::sender();
		wp_mail( get_option( 'admin_email' ), $subject, $body, array( 'From: "' . str_replace( array( '"', "\r", "\n" ), '', $from['name'] ) . '" <' . $from['email'] . '>' ) );
	}

	/**
	 * Keep fan memories out of the Recent Comments widget.
	 *
	 * @param array $args Args.
	 * @return array
	 */
	public static function hide_from_widgets( $args ) {
		$args['type__not_in'] = array_merge( isset( $args['type__not_in'] ) ? (array) $args['type__not_in'] : array(), array( self::TYPE ) );
		return $args;
	}

	/**
	 * Keep fan memories out of normal comment lists on the site.
	 *
	 * @param array            $clauses Clauses.
	 * @param WP_Comment_Query $q       Query.
	 * @return array
	 */
	public static function hide_from_comment_lists( $clauses, $q ) {
		if ( is_admin() || self::TYPE === $q->query_vars['type'] || in_array( self::TYPE, (array) $q->query_vars['type__in'], true ) ) {
			return $clauses;
		}
		global $wpdb;
		$clauses['where'] .= $wpdb->prepare( ' AND comment_type != %s', self::TYPE );
		return $clauses;
	}

	/**
	 * Deleting a memory deletes its photos.
	 *
	 * @param int        $cid     Comment ID.
	 * @param WP_Comment $comment Comment.
	 */
	public static function delete_photos( $cid, $comment ) {
		if ( self::TYPE !== $comment->comment_type ) {
			return;
		}
		foreach ( self::photos( $cid ) as $aid ) {
			wp_delete_attachment( $aid, true );
		}
	}

	/**
	 * Clear the cached pending count when a memory changes.
	 *
	 * @param string     $to      New status.
	 * @param string     $from    Old status.
	 * @param WP_Comment $comment Comment.
	 */
	public static function status_changed( $to, $from, $comment ) {
		if ( self::TYPE === $comment->comment_type ) {
			delete_transient( 'lamtdp_fans_waiting' );
		}
	}

	/**
	 * Number of memories waiting for approval.
	 *
	 * @return int
	 */
	public static function waiting() {
		return (int) get_comments(
			array(
				'type'   => self::TYPE,
				'status' => 'hold',
				'count'  => true,
			)
		);
	}

	/**
	 * Admin URL of the queue.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => LAMTD_Post_Types::SHOW,
					'page'      => self::PAGE,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Admin menu, with a bubble for waiting uploads.
	 */
	public static function menu() {
		$n     = self::waiting();
		$label = __( 'Fan uploads', 'laminate-tour-dates-pro' ) . ( $n ? ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . number_format_i18n( $n ) . '</span></span>' : '' );
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'Fan uploads', 'laminate-tour-dates-pro' ), $label, 'moderate_comments', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Admin styles.
	 *
	 * @param string $hook Screen.
	 */
	public static function admin_assets( $hook ) {
		if ( false !== strpos( (string) $hook, self::PAGE ) ) {
			wp_enqueue_style( 'lamtdp-admin', LAMTDP_URL . 'assets/css/admin.css', array(), LAMTDP_VERSION );
		}
	}

	/**
	 * The approval queue screen.
	 */
	public static function page() {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$tab   = isset( $_GET['tab'] ) && 'approved' === $_GET['tab'] ? 'approved' : 'waiting';
		$items = get_comments(
			array(
				'type'    => self::TYPE,
				'status'  => 'approved' === $tab ? 'approve' : 'hold',
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
				'number'  => 100,
			)
		);
		$n     = self::waiting();
		$set   = self::settings();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$msgs = array(
			'approve'     => __( 'Approved. It\'s on the show page now.', 'laminate-tour-dates-pro' ),
			'approve_all' => __( 'All approved.', 'laminate-tour-dates-pro' ),
			'reject'      => __( 'Removed, with its photos.', 'laminate-tour-dates-pro' ),
			'unapprove'   => __( 'Hidden from the site and moved back to Waiting.', 'laminate-tour-dates-pro' ),
			'settings'    => __( 'Settings saved.', 'laminate-tour-dates-pro' ),
		);
		?>
		<div class="wrap lamtdp-wrap">
			<h1><?php esc_html_e( 'Fan uploads', 'laminate-tour-dates-pro' ); ?></h1>
			<p class="lamtdp-lede"><?php esc_html_e( 'Photos and memories fans add to your show pages wait here. Nothing appears on your site until you approve it.', 'laminate-tour-dates-pro' ); ?></p>
			<?php if ( isset( $msgs[ $done ] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $msgs[ $done ] ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper lamtdp-tabs">
				<a class="nav-tab <?php echo 'waiting' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url() ); ?>">
					<?php
					/* translators: %s: number waiting */
					echo esc_html( sprintf( __( 'Waiting (%s)', 'laminate-tour-dates-pro' ), number_format_i18n( $n ) ) );
					?>
				</a>
				<a class="nav-tab <?php echo 'approved' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( array( 'tab' => 'approved' ) ) ); ?>"><?php esc_html_e( 'On the site', 'laminate-tour-dates-pro' ); ?></a>
			</nav>

			<?php if ( 'waiting' === $tab && count( $items ) > 1 ) : ?>
				<p><a class="button" href="<?php echo esc_url( self::action_url( 'approve_all', 0 ) ); ?>"><?php esc_html_e( 'Approve all', 'laminate-tour-dates-pro' ); ?></a></p>
			<?php endif; ?>

			<?php if ( ! $items ) : ?>
				<div class="lamtdp-card lamtdp-empty"><p><?php echo esc_html( 'waiting' === $tab ? __( 'Nothing waiting. New fan photos will show up here.', 'laminate-tour-dates-pro' ) : __( 'No fan photos on the site yet.', 'laminate-tour-dates-pro' ) ); ?></p></div>
			<?php endif; ?>

			<div class="lamtdp-fanlist">
				<?php foreach ( $items as $c ) : ?>
					<?php $show = get_post( $c->comment_post_ID ); ?>
					<div class="lamtdp-card lamtdp-fan">
						<div class="lamtdp-fan__top">
							<div>
								<p class="lamtdp-fan__show"><?php echo esc_html( $show ? get_the_title( $show ) : '' ); ?></p>
								<p class="lamtdp-fan__by">
									<b><?php echo esc_html( $c->comment_author ); ?></b> ·
									<?php
									/* translators: %s: time ago */
									echo esc_html( sprintf( __( '%s ago', 'laminate-tour-dates-pro' ), human_time_diff( strtotime( $c->comment_date_gmt . ' UTC' ) ) ) );
									?>
								</p>
							</div>
							<div class="lamtdp-fan__acts">
								<?php if ( 'waiting' === $tab ) : ?>
									<a class="button button-primary" href="<?php echo esc_url( self::action_url( 'approve', $c->comment_ID ) ); ?>"><?php esc_html_e( 'Approve', 'laminate-tour-dates-pro' ); ?></a>
									<a class="button lamtdp-danger" href="<?php echo esc_url( self::action_url( 'reject', $c->comment_ID ) ); ?>"><?php esc_html_e( 'Remove', 'laminate-tour-dates-pro' ); ?></a>
								<?php else : ?>
									<?php if ( $show ) : ?>
										<a class="button" href="<?php echo esc_url( get_permalink( $show ) ); ?>"><?php esc_html_e( 'View show page', 'laminate-tour-dates-pro' ); ?></a>
									<?php endif; ?>
									<a class="button" href="<?php echo esc_url( self::action_url( 'unapprove', $c->comment_ID ) ); ?>"><?php esc_html_e( 'Hide', 'laminate-tour-dates-pro' ); ?></a>
									<a class="button lamtdp-danger" href="<?php echo esc_url( self::action_url( 'reject', $c->comment_ID ) ); ?>"><?php esc_html_e( 'Remove', 'laminate-tour-dates-pro' ); ?></a>
								<?php endif; ?>
							</div>
						</div>
						<?php if ( '' !== trim( $c->comment_content ) ) : ?>
							<blockquote class="lamtdp-fan__text"><?php echo wp_kses_post( wpautop( esc_html( $c->comment_content ) ) ); ?></blockquote>
						<?php endif; ?>
						<?php $ph = self::photos( $c->comment_ID ); ?>
						<?php if ( $ph ) : ?>
							<ul class="lamtdp-fan__photos">
								<?php foreach ( $ph as $pid ) : ?>
									<li><a href="<?php echo esc_url( (string) wp_get_attachment_image_url( $pid, 'large' ) ); ?>" target="_blank" rel="noopener"><?php echo wp_get_attachment_image( $pid, 'medium' ); ?></a></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>

			<form class="lamtdp-card lamtdp-fanset" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<h2><?php esc_html_e( 'Settings', 'laminate-tour-dates-pro' ); ?></h2>
				<input type="hidden" name="action" value="lamtdp_fans">
				<input type="hidden" name="do" value="settings">
				<?php wp_nonce_field( 'lamtdp_fans' ); ?>
				<label><input type="checkbox" name="fans_there" value="1" <?php checked( $set['fans_there'] ); ?>> <?php esc_html_e( 'Show an "I was there" button on show pages', 'laminate-tour-dates-pro' ); ?></label>
				<label><input type="checkbox" name="fans_upload" value="1" <?php checked( $set['fans_upload'] ); ?>> <?php esc_html_e( 'Let fans add photos and memories', 'laminate-tour-dates-pro' ); ?></label>
				<div class="lamtdp-fanset__row">
					<label><?php esc_html_e( 'Open for', 'laminate-tour-dates-pro' ); ?> <input type="number" name="fans_days" min="1" max="3650" value="<?php echo esc_attr( $set['fans_days'] ); ?>" class="small-text"> <?php esc_html_e( 'days after the show', 'laminate-tour-dates-pro' ); ?></label>
					<label><?php esc_html_e( 'Up to', 'laminate-tour-dates-pro' ); ?> <input type="number" name="fans_max" min="1" max="20" value="<?php echo esc_attr( $set['fans_max'] ); ?>" class="small-text"> <?php esc_html_e( 'photos at a time', 'laminate-tour-dates-pro' ); ?></label>
					<label><?php esc_html_e( 'Up to', 'laminate-tour-dates-pro' ); ?> <input type="number" name="fans_mb" min="1" max="50" value="<?php echo esc_attr( $set['fans_mb'] ); ?>" class="small-text"> <?php esc_html_e( 'MB a photo', 'laminate-tour-dates-pro' ); ?></label>
				</div>
				<label><input type="checkbox" name="fans_notify" value="1" <?php checked( $set['fans_notify'] ); ?>> <?php esc_html_e( 'Email me when new photos arrive (at most once an hour)', 'laminate-tour-dates-pro' ); ?></label>
				<p class="description"><?php esc_html_e( 'Photos are resized to 2400px and saved without hidden location data. Fans give only a first name, and their IP address isn\'t kept.', 'laminate-tour-dates-pro' ); ?></p>
				<p><button class="button button-primary"><?php esc_html_e( 'Save settings', 'laminate-tour-dates-pro' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Signed link for a queue action.
	 *
	 * @param string $what Action.
	 * @param int    $id   Comment ID.
	 * @return string
	 */
	private static function action_url( $what, $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'lamtdp_fans',
					'do'     => $what,
					'id'     => (int) $id,
				),
				admin_url( 'admin-post.php' )
			),
			'lamtdp_fans'
		);
	}

	/**
	 * Queue actions and settings.
	 */
	public static function handle() {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_fans' );
		// phpcs:disable WordPress.Security.NonceVerification -- checked above.
		$do  = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$id  = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		$tab = array();
		$c   = $id ? get_comment( $id ) : null;
		if ( $c && self::TYPE !== $c->comment_type ) {
			$c = null;
		}
		switch ( $do ) {
			case 'approve':
				if ( $c ) {
					wp_set_comment_status( $c, 'approve' );
				}
				break;
			case 'approve_all':
				foreach ( get_comments(
					array(
						'type'   => self::TYPE,
						'status' => 'hold',
						'fields' => 'ids',
						'number' => 500,
					)
				) as $cid ) {
					wp_set_comment_status( $cid, 'approve' );
				}
				break;
			case 'unapprove':
				if ( $c ) {
					wp_set_comment_status( $c, 'hold' );
				}
				$tab = array( 'tab' => 'approved' );
				break;
			case 'reject':
				if ( $c ) {
					$tab = '1' === $c->comment_approved ? array( 'tab' => 'approved' ) : array();
					wp_delete_comment( $c, true );
				}
				break;
			case 'settings':
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( esc_html__( 'Sorry, you can\'t do that.', 'laminate-tour-dates-pro' ) );
				}
				$all = get_option( LAMTDP_Map::OPTION, array() );
				$all = is_array( $all ) ? $all : array();
				foreach ( array( 'fans_there', 'fans_upload', 'fans_notify' ) as $k ) {
					$all[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1;
				}
				$all['fans_days'] = isset( $_POST['fans_days'] ) ? min( 3650, max( 1, absint( $_POST['fans_days'] ) ) ) : 30;
				$all['fans_max']  = isset( $_POST['fans_max'] ) ? min( 20, max( 1, absint( $_POST['fans_max'] ) ) ) : 6;
				$all['fans_mb']   = isset( $_POST['fans_mb'] ) ? min( 50, max( 1, absint( $_POST['fans_mb'] ) ) ) : 10;
				update_option( LAMTDP_Map::OPTION, $all );
				break;
			default:
				$do = '';
		}
		// phpcs:enable
		wp_safe_redirect( self::url( array_merge( $tab, array( 'done' => $do ) ) ) );
		exit;
	}
}
