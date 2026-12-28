<?php
/**
 * The plugin's own Customize button on this site.
 *
 * The public pages already have the demo's style panel, and the plugin's button saves for every
 * visitor. So the plugin's button is off everywhere here except on one private page, where it
 * works on a separate copy of the settings. Nothing done there can change the public demo.
 *
 * @package LaminateSite
 */

defined( 'ABSPATH' ) || exit;

const LAMSITE_TRY_SLUG = 'try-customize';
const LAMSITE_TRY_COPY = 'lamsite_try_customize';

/**
 * The settings the panel can save: the main look, saved styles, earlier looks, downloaded fonts and Pro's map.
 *
 * @return string[]
 */
function lamsite_try_options() {
	return array( 'lamtd_settings', 'lamtd_styles', 'lamtd_earlier_looks', 'lamtd_local_fonts', 'lamtdp_settings' );
}

/**
 * Is this the private page for trying the plugin's button?
 *
 * @return bool
 */
function lamsite_is_try() {
	return is_page( LAMSITE_TRY_SLUG ) && current_user_can( 'manage_options' );
}

/**
 * From here to the end of the request, read and save the copy instead of the site's own settings.
 */
function lamsite_try_start() {
	static $on = false;
	if ( $on ) {
		return;
	}
	$on = true;
	// The page is pointless without the button, whatever the site's own switch says.
	$show = static function ( $value ) {
		if ( is_array( $value ) ) {
			$value['customize'] = 1;
		}
		return $value;
	};
	add_filter( 'pre_option_lamtd_settings', $show, 20 );
	add_filter( 'option_lamtd_settings', $show );
	foreach ( lamsite_try_options() as $name ) {
		add_filter(
			'pre_option_' . $name,
			static function ( $value ) use ( $name ) {
				$copy = get_option( LAMSITE_TRY_COPY, array() );
				return isset( $copy[ $name ] ) ? $copy[ $name ] : $value;
			}
		);
		add_filter(
			'pre_update_option_' . $name,
			static function ( $value, $old ) use ( $name ) {
				$copy          = get_option( LAMSITE_TRY_COPY, array() );
				$copy          = is_array( $copy ) ? $copy : array();
				$copy[ $name ] = $value;
				update_option( LAMSITE_TRY_COPY, $copy, false );
				if ( 'lamtd_settings' === $name && class_exists( 'LAMTD_Fonts' ) ) {
					LAMTD_Fonts::on_save(); // Fetches the chosen fonts, as a normal save would.
				}
				return $old; // Unchanged, so WordPress writes nothing.
			},
			PHP_INT_MAX,
			2
		);
	}
}

/**
 * The button is only ever shown on the private page, so every save from it goes to the copy.
 */
add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		if ( '/laminate/v1/look' === untrailingslashit( strtolower( $request->get_route() ) ) ) {
			lamsite_try_start();
		}
		return $result;
	},
	1,
	3
);

/**
 * Before the plugin reads anything for the page: the copy on the private page, no button anywhere else.
 */
add_action(
	'wp',
	static function () {
		if ( is_admin() ) {
			return;
		}
		if ( lamsite_is_try() ) {
			lamsite_try_start();
			return;
		}
		$off = static function ( $value ) {
			if ( is_array( $value ) ) {
				$value['customize'] = 0;
			}
			return $value;
		};
		add_filter( 'option_lamtd_settings', $off );
		add_filter( 'default_option_lamtd_settings', static fn( $value ) => $off( is_array( $value ) ? $value : array() ) );
		// The plugin's Settings screen links to the tour page with this: go where the button is.
		if ( isset( $_GET['lamtd_customize'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a page.
			$page = get_page_by_path( LAMSITE_TRY_SLUG );
			if ( $page ) {
				wp_safe_redirect( add_query_arg( 'lamtd_customize', '1', get_permalink( $page ) ) );
				exit;
			}
		}
	},
	1
);

/**
 * Make the private page once, the first time an admin opens the dashboard with this theme.
 */
add_action(
	'admin_init',
	static function () {
		if ( wp_doing_ajax() || get_option( 'lamsite_try_page' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = get_page_by_path( LAMSITE_TRY_SLUG );
		$id   = $page ? $page->ID : wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'private',
				'post_name'    => LAMSITE_TRY_SLUG,
				'post_title'   => __( 'Try the Customize button', 'laminate-site' ),
				'post_excerpt' => __( 'Only you can see this page. Save as often as you like: it never changes the live demo.', 'laminate-site' ),
				'post_content' => '[laminate_tour_dates]',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_option( 'lamsite_try_page', (int) $id, false );
		}
	}
);

/**
 * A way to the page from the toolbar.
 */
add_action(
	'admin_bar_menu',
	static function ( $bar ) {
		$page = current_user_can( 'manage_options' ) ? get_page_by_path( LAMSITE_TRY_SLUG ) : null;
		if ( $page && 'private' === $page->post_status ) {
			$bar->add_node(
				array(
					'id'    => 'lamsite-try',
					'title' => __( 'Try Customize', 'laminate-site' ),
					'href'  => get_permalink( $page ),
				)
			);
		}
	},
	90
);
