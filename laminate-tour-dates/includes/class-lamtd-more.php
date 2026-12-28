<?php
/**
 * More for one show: your own text on its page, and whatever add-ons bring, on a Laminate screen
 * instead of the WordPress editor. Each part keeps its own fields and its own way of saving.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The screen for a show's extras.
 */
class LAMTD_More {

	const PAGE = 'lamtd-more';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_head', array( __CLASS__, 'hide_menu_item' ) );
		add_action( 'admin_post_lamtd_more', array( __CLASS__, 'handle' ) );
	}

	/**
	 * The screen's address.
	 *
	 * @param int    $show Show.
	 * @param string $part Part to open.
	 * @return string
	 */
	public static function url( $show, $part = '' ) {
		return admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=' . self::PAGE . '&show=' . (int) $show ) . ( $part ? '#' . $part : '' );
	}

	/**
	 * Register the screen.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'More for this show', 'laminate-tour-dates' ), __( 'More for this show', 'laminate-tour-dates' ), 'edit_posts', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * It's opened from a show, so the menu doesn't list it.
	 */
	public static function hide_menu_item() {
		remove_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, self::PAGE );
	}

	/**
	 * What a show can have here.
	 *
	 * @return array key => [ label, help, draw callable ].
	 */
	public static function parts() {
		/**
		 * Filters what a show has on its "more" screen.
		 *
		 * A part draws its fields when it's given the show (a WP_Post), nonce included, and saves them on
		 * "save_post", the same way a box in the WordPress editor does.
		 *
		 * @param array $parts key => [ label, help, callable ].
		 */
		$parts = (array) apply_filters( 'lamtd_more_parts', array() );
		return $parts + array(
			'text' => array( __( 'Your own text', 'laminate-tour-dates' ), __( 'Anything you want to say on this show’s page', 'laminate-tour-dates' ), array( __CLASS__, 'text' ) ),
		);
	}

	/**
	 * The parts by name, for the show form in Backstage.
	 *
	 * @return array List of [ key, label, help ].
	 */
	public static function listed() {
		$out = array();
		foreach ( self::parts() as $k => $p ) {
			$out[] = array( $k, $p[0], $p[1] );
		}
		return $out;
	}

	/**
	 * The show asked for, if this person may edit it.
	 *
	 * @param int $id Show.
	 * @return WP_Post
	 */
	private static function show( $id ) {
		$post = get_post( $id );
		if ( ! $post || LAMTD_Post_Types::SHOW !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			wp_die( esc_html__( 'That show isn’t there, or your account can’t change it.', 'laminate-tour-dates' ) );
		}
		return $post;
	}

	/**
	 * The screen.
	 */
	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only says which show to open, and permission is checked.
		$post  = self::show( isset( $_GET['show'] ) ? absint( $_GET['show'] ) : 0 );
		$saved = isset( $_GET['saved'] );
		// phpcs:enable
		$s    = LAMTD_Show::get( $post );
		$line = array_filter( array( $s['date'] ? wp_date( get_option( 'date_format' ), LAMTD_Show::ts( $s['date'] ) ) : '', $s['city'] ) );
		?>
		<div class="wrap lamtd-more">
			<p class="lamtd-back"><a href="<?php echo esc_url( LAMTD_Backstage::url( 'show/' . $post->ID ) ); ?>"><?php esc_html_e( 'Back to the show', 'laminate-tour-dates' ); ?></a></p>
			<h1><?php echo esc_html( '' === $post->post_title ? __( 'Venue to come', 'laminate-tour-dates' ) : $post->post_title ); ?></h1>
			<p class="lamtd-more__when"><?php echo esc_html( implode( ' · ', $line ) ); ?></p>
			<?php if ( $saved ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Saved.', 'laminate-tour-dates' ); ?>
				<?php if ( 'publish' === $post->post_status ) : ?>
					<a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See the show page', 'laminate-tour-dates' ); ?></a>
				<?php endif; ?>
				</p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lamtd_more">
				<input type="hidden" name="show" value="<?php echo (int) $post->ID; ?>">
				<?php wp_nonce_field( 'lamtd_more_' . $post->ID ); ?>
				<?php foreach ( self::parts() as $k => $p ) : ?>
					<div class="card lamtd-part" data-lamtd-key="<?php echo esc_attr( $k ); ?>" data-lamtd-tab="<?php echo esc_attr( $p[0] ); ?>">
						<h2><?php echo esc_html( $p[0] ); ?></h2>
						<?php call_user_func( $p[2], $post ); ?>
					</div>
				<?php endforeach; ?>
				<div class="lamtdp-savebar"><button class="button button-primary"><?php esc_html_e( 'Save', 'laminate-tour-dates' ); ?></button></div>
			</form>
		</div>
		<?php
	}

	/**
	 * Your own text for the show page.
	 *
	 * @param WP_Post $post Show.
	 */
	public static function text( $post ) {
		echo '<p class="description">' . esc_html__( 'Fans see it on this show’s own page.', 'laminate-tour-dates' ) . '</p>';
		if ( has_blocks( $post ) ) {
			// Text made with blocks stays with the editor that knows them.
			echo '<div class="lamtd-part__was">' . wp_kses_post( wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 40 ) ) . '</div>';
			echo '<p><a class="button" href="' . esc_url( get_edit_post_link( $post, 'raw' ) ) . '">' . esc_html__( 'Change it in the WordPress editor', 'laminate-tour-dates' ) . '</a></p>';
			return;
		}
		wp_editor(
			$post->post_content,
			'lamtd_text',
			array(
				'textarea_rows' => 12,
				'teeny'         => true,
				'media_buttons' => current_user_can( 'upload_files' ),
			)
		);
	}

	/**
	 * Save. Updating the show runs "save_post", where every part stores its own fields.
	 */
	public static function handle() {
		$id = isset( $_POST['show'] ) ? absint( $_POST['show'] ) : 0;
		check_admin_referer( 'lamtd_more_' . $id );
		$post = self::show( $id );
		$data = array( 'ID' => $post->ID );
		if ( isset( $_POST['lamtd_text'] ) && ! has_blocks( $post ) ) {
			$data['post_content'] = wp_kses_post( wp_unslash( $_POST['lamtd_text'] ) );
			$data                 = wp_slash( $data );
		}
		wp_update_post( $data );
		wp_safe_redirect( add_query_arg( 'saved', 1, self::url( $post->ID ) ) );
		exit;
	}
}
