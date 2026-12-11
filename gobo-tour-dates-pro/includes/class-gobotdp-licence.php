<?php
/**
 * Licence: the CodeCanyon purchase code.
 *
 * The code turns on one-click updates and support. Every Pro feature works without it,
 * as Envato's rules require. Codes are checked by your own licence server
 * (tools/licence-server/), which asks Envato with your private API token, so no token
 * ever ships inside the plugin.
 *
 * @package GoboTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Licence and updates.
 */
class GOBOTDP_Licence {

	const OPTION = 'gobotdp_licence';
	const PAGE   = 'gobotdp-licence';

	/**
	 * Your licence server, filled in by release/build.py --licence-api when the release zip is made.
	 * A site can still override it with GOBOTDP_LICENCE_API in wp-config.php or the gobotdp_licence_api filter.
	 */
	const DEFAULT_API = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 40 );
		add_action(
			'admin_enqueue_scripts',
			function ( $hook ) {
				if ( false !== strpos( (string) $hook, self::PAGE ) ) {
					wp_enqueue_style( 'gobotdp-admin', GOBOTDP_URL . 'assets/css/admin.css', array(), GOBOTDP_VERSION );
				}
			}
		);
		add_action( 'admin_post_gobotdp_licence', array( __CLASS__, 'handle' ) );
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 10, 3 );
		add_filter( 'plugin_action_links_' . plugin_basename( GOBOTDP_FILE ), array( __CLASS__, 'action_link' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'gobotdp_licence_recheck', array( __CLASS__, 'recheck' ) );
		if ( ! wp_next_scheduled( 'gobotdp_licence_recheck' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'gobotdp_licence_recheck' );
		}
	}

	/**
	 * The licence server's address: GOBOTDP_LICENCE_API if set, else the one built into the release.
	 *
	 * @return string
	 */
	public static function api() {
		$url = defined( 'GOBOTDP_LICENCE_API' ) ? (string) GOBOTDP_LICENCE_API : self::DEFAULT_API;
		/**
		 * The licence server URL (the folder with verify.php, update.php and download.php).
		 *
		 * @param string $url URL.
		 */
		return untrailingslashit( (string) apply_filters( 'gobotdp_licence_api', $url ) );
	}

	/**
	 * Saved licence.
	 *
	 * @return array { code, state: none|valid|invalid|unchecked, buyer, until, checked, msg }
	 */
	public static function get() {
		return wp_parse_args(
			(array) get_option( self::OPTION, array() ),
			array(
				'code'    => '',
				'state'   => 'none',
				'buyer'   => '',
				'until'   => '',
				'checked' => 0,
				'msg'     => '',
			)
		);
	}

	/**
	 * Is the purchase code shaped like an Envato one (8-4-4-4-12 hex)?
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public static function looks_right( $code ) {
		return (bool) preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', (string) $code );
	}

	/**
	 * Show part of the code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function mask( $code ) {
		return $code ? substr( $code, 0, 4 ) . str_repeat( '•', 8 ) . substr( $code, -4 ) : '';
	}

	/**
	 * Ask the licence server about a code.
	 *
	 * @param string $code   Code.
	 * @param string $action verify|release.
	 * @return array|WP_Error Server reply.
	 */
	private static function ask( $code, $action = 'verify' ) {
		$api = self::api();
		if ( '' === $api ) {
			return new WP_Error( 'no_server', __( 'No licence server is set up yet, so the code was saved but not checked.', 'gobo-tour-dates-pro' ) );
		}
		$r = wp_safe_remote_post(
			$api . '/verify.php',
			array(
				'timeout' => 15,
				'body'    => array(
					'code'    => $code,
					'site'    => home_url( '/' ),
					'action'  => $action,
					'version' => GOBOTDP_VERSION,
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return new WP_Error( 'offline', __( 'Couldn\'t reach the licence server. Please try again in a minute.', 'gobo-tour-dates-pro' ) );
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		return is_array( $j ) ? $j : new WP_Error( 'bad_reply', __( 'The licence server sent an answer we couldn\'t read.', 'gobo-tour-dates-pro' ) );
	}

	/**
	 * Check a code and save the result.
	 *
	 * @param string $code Code.
	 * @return array Saved licence.
	 */
	public static function activate( $code ) {
		$code = strtolower( trim( (string) $code ) );
		$lic  = array(
			'code'    => $code,
			'state'   => 'invalid',
			'buyer'   => '',
			'until'   => '',
			'checked' => time(),
			'msg'     => '',
		);
		if ( ! self::looks_right( $code ) ) {
			$lic['code'] = '';
			$lic['msg']  = __( 'That doesn\'t look like a purchase code. It\'s 36 characters, like 1a2b3c4d-1234-5678-9abc-1a2b3c4d5e6f. Find it in your CodeCanyon Downloads, under "License certificate & purchase code".', 'gobo-tour-dates-pro' );
			update_option( self::OPTION, $lic, false );
			return $lic;
		}
		$r = self::ask( $code );
		if ( is_wp_error( $r ) ) {
			$lic['state'] = 'unchecked';
			$lic['msg']   = $r->get_error_message();
		} elseif ( ! empty( $r['valid'] ) ) {
			$lic['state'] = 'valid';
			$lic['buyer'] = isset( $r['buyer'] ) ? sanitize_text_field( $r['buyer'] ) : '';
			$lic['until'] = isset( $r['supported_until'] ) ? sanitize_text_field( $r['supported_until'] ) : '';
		} else {
			$lic['msg'] = isset( $r['message'] ) ? sanitize_text_field( $r['message'] ) : __( 'That purchase code isn\'t valid for Gobo Pro.', 'gobo-tour-dates-pro' );
		}
		update_option( self::OPTION, $lic, false );
		delete_site_transient( 'update_plugins' );
		return $lic;
	}

	/**
	 * Weekly re-check (support end dates change when buyers extend support).
	 */
	public static function recheck() {
		$lic = self::get();
		if ( $lic['code'] && in_array( $lic['state'], array( 'valid', 'unchecked' ), true ) ) {
			$r = self::ask( $lic['code'] );
			if ( ! is_wp_error( $r ) ) {
				$lic['state']   = ! empty( $r['valid'] ) ? 'valid' : 'invalid';
				$lic['until']   = isset( $r['supported_until'] ) ? sanitize_text_field( $r['supported_until'] ) : $lic['until'];
				$lic['checked'] = time();
				update_option( self::OPTION, $lic, false );
			}
		}
	}

	/* ---------------------------------------------------------------- Updates */

	/**
	 * Latest release from the licence server (cached for 12 hours).
	 *
	 * @return array|null { version, package, requires, tested, changelog }
	 */
	private static function latest() {
		$lic = self::get();
		if ( 'valid' !== $lic['state'] || '' === self::api() ) {
			return null;
		}
		$c = get_site_transient( 'gobotdp_latest' );
		if ( is_array( $c ) ) {
			return $c;
		}
		$r = wp_safe_remote_get(
			add_query_arg(
				array(
					'code' => rawurlencode( $lic['code'] ),
					'site' => rawurlencode( home_url( '/' ) ),
				),
				self::api() . '/update.php'
			),
			array( 'timeout' => 10 )
		);
		$j = is_wp_error( $r ) ? null : json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$j = is_array( $j ) && ! empty( $j['version'] ) ? $j : array( 'version' => '' );
		set_site_transient( 'gobotdp_latest', $j, 12 * HOUR_IN_SECONDS );
		return $j;
	}

	/**
	 * Offer an update on the Plugins screen.
	 *
	 * @param object $t Transient.
	 * @return object
	 */
	public static function check_update( $t ) {
		if ( ! is_object( $t ) ) {
			return $t;
		}
		$l = self::latest();
		if ( $l && ! empty( $l['version'] ) && version_compare( $l['version'], GOBOTDP_VERSION, '>' ) && ! empty( $l['package'] ) ) {
			$file                   = plugin_basename( GOBOTDP_FILE );
			$t->response[ $file ] = (object) array(
				'slug'        => 'gobo-tour-dates-pro',
				'plugin'      => $file,
				'new_version' => sanitize_text_field( $l['version'] ),
				'package'     => esc_url_raw( $l['package'] ),
				'requires'    => isset( $l['requires'] ) ? sanitize_text_field( $l['requires'] ) : '',
				'tested'      => isset( $l['tested'] ) ? sanitize_text_field( $l['tested'] ) : '',
				'url'         => '',
			);
		}
		return $t;
	}

	/**
	 * "View details" in the update row.
	 *
	 * @param false|object $res    Result.
	 * @param string       $action Action.
	 * @param object       $args   Args.
	 * @return false|object
	 */
	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'gobo-tour-dates-pro' !== $args->slug ) {
			return $res;
		}
		$l = self::latest();
		if ( ! $l || empty( $l['version'] ) ) {
			return $res;
		}
		return (object) array(
			'name'     => 'Gobo Tour Dates Pro',
			'slug'     => 'gobo-tour-dates-pro',
			'version'  => sanitize_text_field( $l['version'] ),
			'requires' => isset( $l['requires'] ) ? sanitize_text_field( $l['requires'] ) : '',
			'tested'   => isset( $l['tested'] ) ? sanitize_text_field( $l['tested'] ) : '',
			'sections' => array( 'changelog' => isset( $l['changelog'] ) ? wp_kses_post( $l['changelog'] ) : '' ),
		);
	}

	/* ---------------------------------------------------------------- Admin */

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW, __( 'Pro licence', 'gobo-tour-dates-pro' ), __( 'Pro licence', 'gobo-tour-dates-pro' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * "Licence" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Licence', 'gobo-tour-dates-pro' ) . '</a>' );
		return $links;
	}

	/**
	 * Screen URL.
	 *
	 * @return string
	 */
	private static function url() {
		return admin_url( 'edit.php?post_type=' . GOBOTD_Post_Types::SHOW . '&page=' . self::PAGE );
	}

	/**
	 * A gentle reminder on the Plugins screen only, until a code is added.
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_options' ) || 'valid' === self::get()['state'] ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Add your Gobo Pro purchase code to get one-click updates and support. Every Pro feature already works without it.', 'gobo-tour-dates-pro' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Add purchase code', 'gobo-tour-dates-pro' ) . '</a></p></div>';
	}

	/**
	 * Licence screen.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$lic    = self::get();
		$states = array(
			'none'      => array( '', __( 'No purchase code yet', 'gobo-tour-dates-pro' ) ),
			'valid'     => array( 'is-ok', __( 'Active', 'gobo-tour-dates-pro' ) ),
			'invalid'   => array( 'is-bad', __( 'Not valid', 'gobo-tour-dates-pro' ) ),
			'unchecked' => array( 'is-wait', __( 'Saved, not checked yet', 'gobo-tour-dates-pro' ) ),
		);
		$st     = isset( $states[ $lic['state'] ] ) ? $states[ $lic['state'] ] : $states['none'];
		?>
		<div class="wrap gobotdp-wrap gobotdp-lic">
			<h1><?php esc_html_e( 'Gobo Pro licence', 'gobo-tour-dates-pro' ); ?></h1>
			<p class="gobotdp-lede"><?php esc_html_e( 'Your purchase code turns on one-click updates and support. Every Pro feature works with or without it.', 'gobo-tour-dates-pro' ); ?></p>
			<div class="gobotdp-card">
				<p><span class="gobotdp-lic__state <?php echo esc_attr( $st[0] ); ?>"><?php echo esc_html( $st[1] ); ?></span>
				<?php if ( $lic['code'] ) : ?>
					<code><?php echo esc_html( self::mask( $lic['code'] ) ); ?></code>
				<?php endif; ?>
				</p>
				<?php if ( 'valid' === $lic['state'] ) : ?>
					<p>
					<?php
					if ( $lic['until'] ) {
						/* translators: %s: date */
						echo esc_html( sprintf( __( 'Support until %s.', 'gobo-tour-dates-pro' ), $lic['until'] ) ) . ' ';
					}
					if ( $lic['buyer'] ) {
						/* translators: %s: CodeCanyon username */
						echo esc_html( sprintf( __( 'Bought by %s.', 'gobo-tour-dates-pro' ), $lic['buyer'] ) );
					}
					?>
					</p>
				<?php endif; ?>
				<?php if ( $lic['msg'] ) : ?>
					<p class="gobotdp-lic__msg"><?php echo esc_html( $lic['msg'] ); ?></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gobotdp_licence">
					<?php wp_nonce_field( 'gobotdp_licence' ); ?>
					<?php if ( 'valid' === $lic['state'] ) : ?>
						<button class="button" name="do" value="recheck"><?php esc_html_e( 'Check again', 'gobo-tour-dates-pro' ); ?></button>
						<button class="button button-link-delete" name="do" value="remove"><?php esc_html_e( 'Remove from this site', 'gobo-tour-dates-pro' ); ?></button>
						<p class="description"><?php esc_html_e( 'Moving to a new site? Remove the code here first, then add it on the new site.', 'gobo-tour-dates-pro' ); ?></p>
					<?php else : ?>
						<p><label for="gobotdp-code"><b><?php esc_html_e( 'Purchase code', 'gobo-tour-dates-pro' ); ?></b></label><br>
						<input type="text" id="gobotdp-code" name="code" class="regular-text code" autocomplete="off" spellcheck="false" placeholder="1a2b3c4d-1234-5678-9abc-1a2b3c4d5e6f" value=""></p>
						<p><button class="button button-primary" name="do" value="activate"><?php esc_html_e( 'Activate', 'gobo-tour-dates-pro' ); ?></button></p>
						<p class="description">
						<?php
						printf(
							/* translators: %s: link to CodeCanyon downloads */
							esc_html__( 'Find it on %s: click Download next to Gobo Pro, then "License certificate & purchase code".', 'gobo-tour-dates-pro' ),
							'<a href="https://codecanyon.net/downloads" target="_blank" rel="noopener">' . esc_html__( 'your CodeCanyon Downloads page', 'gobo-tour-dates-pro' ) . '</a>'
						);
						?>
						</p>
					<?php endif; ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Save the form.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'gobotdp_licence' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'gobo-tour-dates-pro' ) );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'activate' === $do ) {
			self::activate( isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '' );
		} elseif ( 'recheck' === $do ) {
			self::activate( self::get()['code'] );
		} elseif ( 'remove' === $do ) {
			$code = self::get()['code'];
			if ( $code ) {
				self::ask( $code, 'release' );
			}
			delete_option( self::OPTION );
			delete_site_transient( 'gobotdp_latest' );
		}
		wp_safe_redirect( self::url() );
		exit;
	}
}
