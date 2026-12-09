<?php
/**
 * Shows and tours.
 *
 * @package GoboTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the show post type, the tour taxonomy and their fields.
 */
class GOBOTD_Post_Types {

	const SHOW = 'gobotd_show';
	const TOUR = 'gobotd_tour';

	/**
	 * Field definitions: key => sanitize type.
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			'type'       => 'choice:show,festival',
			'date'       => 'date',
			'end_date'   => 'date',
			'play_date'  => 'date',
			'play_more'  => 'dates',
			'doors'      => 'time',
			'time'       => 'time',
			'city'       => 'text',
			'country'    => 'text',
			'region'     => 'choice:,eu,na,la,as,oc,af',
			'stage'      => 'text',
			'status'     => 'choice:on,soon,pre,near,out,cancelled',
			'left'       => 'int',
			'ticket_url' => 'url',
			'price'      => 'text',
			'price_from' => 'number',
			'onsale'     => 'datetime',
			'size'       => 'choice:,club,theatre,arena,stadium,outdoor',
			'access'     => 'list:stepfree,bsl,captions,relaxed',
			'age'        => 'choice:all,14,16,18',
			'secret'     => 'bool',
			'setlist'    => 'textarea',
			'gallery'    => 'ids',
			'playlist'   => 'url',
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * On activation.
	 */
	public static function activate() {
		self::register();
		flush_rewrite_rules();
	}

	/**
	 * Register post type, taxonomy and meta.
	 */
	public static function register() {
		register_post_type(
			self::SHOW,
			array(
				'labels'       => array(
					'name'          => __( 'Shows', 'gobo-tour-dates' ),
					'singular_name' => __( 'Show', 'gobo-tour-dates' ),
					'add_new'       => __( 'Add show', 'gobo-tour-dates' ),
					'add_new_item'  => __( 'Add show or festival', 'gobo-tour-dates' ),
					'edit_item'     => __( 'Edit show', 'gobo-tour-dates' ),
					'all_items'     => __( 'All shows', 'gobo-tour-dates' ),
					'menu_name'     => __( 'Gobo', 'gobo-tour-dates' ),
					'search_items'  => __( 'Search shows', 'gobo-tour-dates' ),
					'not_found'     => __( 'No shows yet.', 'gobo-tour-dates' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'menu_icon'    => 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="none" stroke="#a7aaad" stroke-width="3" stroke-linecap="round" d="M5.5 15.8a6.5 6.5 0 0 1 13 0"/><circle cx="18.5" cy="15.8" r="2.7" fill="#a7aaad"/></svg>' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
				'rewrite'      => array( 'slug' => 'shows' ),
				'has_archive'  => false,
			)
		);

		register_taxonomy(
			self::TOUR,
			self::SHOW,
			array(
				'labels'            => array(
					'name'          => __( 'Tours', 'gobo-tour-dates' ),
					'singular_name' => __( 'Tour', 'gobo-tour-dates' ),
					'add_new_item'  => __( 'Add tour', 'gobo-tour-dates' ),
					'menu_name'     => __( 'Tours', 'gobo-tour-dates' ),
				),
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'tour' ),
				'meta_box_cb'       => false,
			)
		);

		foreach ( self::fields() as $key => $type ) {
			register_post_meta(
				self::SHOW,
				'_gobotd_' . $key,
				array(
					'single'            => true,
					'type'              => 0 === strpos( $type, 'list' ) ? 'array' : ( 'bool' === $type ? 'boolean' : ( 'int' === $type ? 'integer' : 'string' ) ),
					'show_in_rest'      => 0 === strpos( $type, 'list' ) ? array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) : true,
					'sanitize_callback' => static function ( $value ) use ( $type ) {
						return GOBOTD_Post_Types::sanitize( $value, $type );
					},
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}

		register_post_meta(
			self::SHOW,
			'_gobotd_going',
			array(
				'single'        => true,
				'type'          => 'integer',
				'show_in_rest'  => true,
				'auth_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);

		register_term_meta(
			self::TOUR,
			'gobotd_color',
			array(
				'single'            => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_hex_color',
			)
		);
		register_term_meta(
			self::TOUR,
			'gobotd_subtitle',
			array(
				'single'            => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
	}

	/**
	 * Sanitize a field value by type.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  Field type.
	 * @return mixed
	 */
	public static function sanitize( $value, $type ) {
		if ( 0 === strpos( $type, 'choice:' ) ) {
			$opts = explode( ',', substr( $type, 7 ) );
			return in_array( (string) $value, $opts, true ) ? (string) $value : $opts[0];
		}
		if ( 0 === strpos( $type, 'list:' ) ) {
			$opts = explode( ',', substr( $type, 5 ) );
			return array_values( array_intersect( $opts, array_map( 'strval', (array) $value ) ) );
		}
		switch ( $type ) {
			case 'dates':
				$out = array();
				foreach ( (array) $value as $v ) {
					if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $v ) ) {
						$out[] = (string) $v;
					}
				}
				$out = array_values( array_unique( $out ) );
				sort( $out );
				return $out;
			case 'date':
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value ) ? (string) $value : '';
			case 'time':
				return preg_match( '/^\d{2}:\d{2}$/', (string) $value ) ? (string) $value : '';
			case 'datetime':
				return preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string) $value ) ? (string) $value : '';
			case 'int':
				return max( 0, min( 100, absint( $value ) ) );
			case 'number':
				return is_numeric( $value ) ? (string) (float) $value : '';
			case 'url':
				return esc_url_raw( (string) $value );
			case 'ids':
				return implode( ',', array_filter( array_map( 'absint', explode( ',', (string) $value ) ) ) );
			case 'bool':
				return ! empty( $value );
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			default:
				return sanitize_text_field( (string) $value );
		}
	}
}
