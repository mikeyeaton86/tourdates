<?php
/**
 * Every Laminate screen in the dashboard looks and works like one place: the Backstage side rail, a row
 * of tabs for the screens that belong together, and Laminate's own type, colours and controls.
 *
 * The screens stay ordinary WordPress screens underneath, so their forms, permissions and add-ons work
 * as they always have. Only the block editor is left alone.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The frame around Laminate's screens.
 */
class LAMTD_Shell {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_head', array( __CLASS__, 'tidy_menu' ), 20 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 5 );
		add_action( 'in_admin_header', array( __CLASS__, 'frame' ) );
	}

	/**
	 * Is this a Laminate screen that gets the frame?
	 *
	 * @return bool
	 */
	public static function here() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->is_block_editor() ) {
			return false;
		}
		return 0 === strpos( (string) $screen->post_type, 'lamtd' ) || false !== strpos( (string) $screen->id, 'lamtd' );
	}

	/**
	 * The menu every Laminate screen sits under.
	 *
	 * @return string
	 */
	private static function parent() {
		return 'edit.php?post_type=' . LAMTD_Post_Types::SHOW;
	}

	/**
	 * Which place each screen belongs to: menu slug => place, in the order of its tabs.
	 *
	 * @return array
	 */
	private static function map() {
		$map = array(
			self::parent()                            => 'shows',
			'edit-tags.php?taxonomy=' . LAMTD_Post_Types::TOUR . '&amp;post_type=' . LAMTD_Post_Types::SHOW => 'shows',
			'edit.php?post_type=' . LAMTD_Merch::TYPE => 'merch',
			'lamtd-settings'                          => 'prefs',
			'lamtd-pro'                               => 'prefs',
		);
		/**
		 * Filters which place in the side rail a Laminate screen belongs to. The order is the order of the tabs.
		 *
		 * @param array $map Menu slug => place (shows, fans, music, merch, look or prefs).
		 */
		return (array) apply_filters( 'lamtd_shell_places', $map );
	}

	/**
	 * Every screen this person may open, by place. Read from WordPress's own menu, so permissions are
	 * whatever each screen asked for.
	 *
	 * @return array place => list of [ slug, label, url ].
	 */
	private static function places() {
		global $submenu;
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		$out   = array();
		$items = array();
		foreach ( isset( $submenu[ self::parent() ] ) ? $submenu[ self::parent() ] : array() as $item ) {
			if ( current_user_can( $item[1] ) ) {
				$items[ $item[2] ] = trim( wp_strip_all_tags( preg_replace( '/<span.*$/s', '', $item[0] ) ) );
			}
		}
		$map = self::map();
		// A screen nobody placed, from another add-on, still needs a way in.
		foreach ( array_keys( $items ) as $slug ) {
			if ( ! isset( $map[ $slug ] ) && 0 !== strpos( $slug, 'post-new.php' ) && LAMTD_Backstage::PAGE !== $slug ) {
				$map[ $slug ] = 'prefs';
			}
		}
		foreach ( $map as $slug => $place ) {
			if ( isset( $items[ $slug ] ) ) {
				$plain           = html_entity_decode( $slug );
				$out[ $place ][] = array( $slug, $items[ $slug ], admin_url( false === strpos( $plain, '.php' ) ? self::parent() . '&page=' . $plain : $plain ) );
			}
		}
		return $out;
	}

	/**
	 * The slug of the screen being shown.
	 *
	 * @return string
	 */
	private static function current() {
		global $plugin_page;
		$screen = get_current_screen();
		if ( $plugin_page ) {
			return $plugin_page;
		}
		if ( $screen->taxonomy ) {
			return 'edit-tags.php?taxonomy=' . $screen->taxonomy . '&amp;post_type=' . LAMTD_Post_Types::SHOW;
		}
		return 'edit.php?post_type=' . $screen->post_type;
	}

	/**
	 * WordPress's own menu lists the places, not every screen. Done late, after WordPress has used the
	 * full list to check who may open what.
	 */
	public static function tidy_menu() {
		global $submenu, $submenu_file, $plugin_page;
		$parent = self::parent();
		if ( empty( $submenu[ $parent ] ) ) {
			return;
		}
		$places = self::places();
		if ( ! $places ) {
			return;
		}
		$here = self::here() ? self::current() : '';
		$menu = array();
		foreach ( LAMTD_Backstage::nav() as $n ) {
			$url    = isset( $n['url'] ) ? $n['url'] : LAMTD_Backstage::url();
			$menu[] = array( esc_html( $n['label'] ), 'read', $url );
			foreach ( isset( $places[ $n['key'] ] ) ? $places[ $n['key'] ] : array() as $p ) {
				if ( $p[0] === $here ) {
					$submenu_file = $url; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- marks the place this screen belongs to.
				}
			}
		}
		$submenu[ $parent ] = $menu; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- only this plugin's own menu.
	}

	/**
	 * Mark the page, so the styles only touch Laminate's screens.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		return self::here() ? $classes . ' lamtd-shell ' : $classes;
	}

	/**
	 * Styles and helpers for the frame.
	 */
	public static function assets() {
		if ( self::here() ) {
			wp_enqueue_script( 'lamtd-shell', LAMTD_URL . 'assets/js/shell.js', array(), LAMTD_VERSION, true );
			wp_localize_script(
				'lamtd-shell',
				'lamtdShell',
				array(
					'no'   => __( 'Cancel', 'laminate-tour-dates' ),
					'own'  => __( 'Follow my design', 'laminate-tour-dates' ),
					'auto' => __( 'Automatic', 'laminate-tour-dates' ),
				)
			);
			wp_enqueue_style( 'lamtd-shell', LAMTD_URL . 'assets/css/shell.css', array( 'common', 'forms' ), LAMTD_VERSION );
		}
	}

	/**
	 * An icon.
	 *
	 * @param string $name Place, "back", "plus" or "dots".
	 * @return string
	 */
	private static function icon( $name ) {
		$paths = array(
			'shows' => 'M4 6.5h16v13H4zM4 10.5h16M8.5 4v4M15.5 4v4',
			'fans'  => 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M2.8 20c.4-3.6 2.8-5.6 6.2-5.6s5.8 2 6.2 5.6M16 4.3a3.5 3.5 0 0 1 0 6.4M18 14.8c1.9.8 3 2.6 3.2 5.2',
			'music' => 'M9 18V5.5l11-2V16M9 18a2.8 2.8 0 1 1-5.6 0A2.8 2.8 0 0 1 9 18M20 16a2.8 2.8 0 1 1-5.6 0A2.8 2.8 0 0 1 20 16',
			'merch' => 'M8 4L3 7l2 4 2-1v10h10V10l2 1 2-4-5-3c-.8 1.7-2.2 2.5-4 2.5S8.8 5.7 8 4',
			'look'  => 'M12 3.5a8.5 8.5 0 1 0 0 17c1.6 0 2.2-1 1.8-2.2-.5-1.6.4-2.8 2-2.8H18c1.6 0 2.5-1.2 2.5-3 0-5-3.8-9-8.5-9M7.5 12v.1M9.5 8v.1M14.5 8v.1',
			'prefs' => 'M4 7h9M17 7h3M4 17h3M11 17h9M15 4.8a2.2 2.2 0 1 0 0 4.4 2.2 2.2 0 0 0 0-4.4M9 14.8a2.2 2.2 0 1 0 0 4.4 2.2 2.2 0 0 0 0-4.4',
			'help'  => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M9.6 9.4a2.5 2.5 0 1 1 3.4 2.3c-.7.3-1 .8-1 1.7M12 16.6v.1',
			'plus'  => 'M12 5v14M5 12h14',
			'back'  => 'M19 12H5M11 6l-6 6 6 6',
			'dots'  => 'M5 12v.1M12 12v.1M19 12v.1',
		);
		$d     = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['prefs'];
		return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>';
	}

	/**
	 * One place in the rail.
	 *
	 * @param array $n  Place from LAMTD_Backstage::nav().
	 * @param bool  $on Is this where we are?
	 * @return string
	 */
	private static function link( $n, $on ) {
		$url = isset( $n['url'] ) ? $n['url'] : LAMTD_Backstage::url();
		return '<a href="' . esc_url( $url ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . self::icon( $n['key'] ) . '<span>' . esc_html( $n['label'] ) . '</span>' . ( empty( $n['count'] ) ? '' : '<b class="n">' . (int) $n['count'] . '</b>' ) . '</a>';
	}

	/**
	 * Print the side rail, the bar for phones and the tabs.
	 */
	public static function frame() {
		if ( ! self::here() ) {
			return;
		}
		$places = self::places();
		$slug   = self::current();
		$at     = '';
		foreach ( $places as $place => $items ) {
			if ( in_array( $slug, wp_list_pluck( $items, 0 ), true ) ) {
				$at = $place;
			}
		}
		if ( LAMTD_More::PAGE === $slug ) {
			$at = 'shows';
		}
		$nav   = LAMTD_Backstage::nav();
		$label = esc_attr__( 'Laminate', 'laminate-tour-dates' );
		$links = array();
		foreach ( $nav as $n ) {
			$links[ $n['key'] ] = self::link( $n, $n['key'] === $at );
		}
		$wp   = '<a href="' . esc_url( admin_url() ) . '">' . self::icon( 'back' ) . '<span>WordPress</span></a>';
		$help = '<a href="https://laminatetourdates.com/docs/" target="_blank" rel="noopener">' . self::icon( 'help' ) . '<span>' . esc_html__( 'Help', 'laminate-tour-dates' ) . '</span></a>';
		$html = '<nav class="lamtd-rail" aria-label="' . $label . '"><span class="lamtd-rail__logo">' . LAMTD_Render::logomark( 48 ) . '</span>' . implode( '', $links ) . '<span class="lamtd-rail__gap"></span>' . $help . $wp . '</nav>';

		// Phones: the same bar as Backstage, with everything else behind More.
		$first = array_slice( array_diff_key( $links, array_flip( array( 'shows', 'look' ) ) ), 0, 1, true );
		$rest  = array_diff_key( $links, $first, array_flip( array( 'shows', 'look' ) ) );
		$html .= '<nav class="lamtd-mob" aria-label="' . $label . '">' . ( isset( $links['shows'] ) ? $links['shows'] : '<i></i>' ) . implode( '', $first )
			. '<a class="lamtd-mob__add" href="' . esc_url( LAMTD_Backstage::url( 'add' ) ) . '" aria-label="' . esc_attr__( 'Add shows', 'laminate-tour-dates' ) . '"><span>' . self::icon( 'plus' ) . '</span></a>'
			. ( isset( $links['look'] ) ? $links['look'] : '<i></i>' )
			. '<details class="lamtd-mob__more"><summary>' . self::icon( 'dots' ) . '<span>' . esc_html__( 'More', 'laminate-tour-dates' ) . '</span></summary><div>' . implode( '', $rest ) . $help . $wp . '</div></details></nav>';

		if ( 'look' === $at ) {
			array_unshift( $places['look'], array( 'look', __( 'Look', 'laminate-tour-dates' ), LAMTD_Backstage::url( 'look' ) ) );
		}
		if ( $at && LAMTD_More::PAGE !== $slug && count( $places[ $at ] ) > 1 ) {
			$html .= '<nav class="lamtd-subs" aria-label="' . esc_attr__( 'More in this place', 'laminate-tour-dates' ) . '"><div>';
			foreach ( $places[ $at ] as $p ) {
				$html .= '<a href="' . esc_url( $p[2] ) . '"' . ( $p[0] === $slug ? ' aria-current="page"' : '' ) . '>' . esc_html( $p[1] ) . '</a>';
			}
			$html .= '</div></nav>';
		}
		LAMTD_Kses::out( $html );
	}
}
