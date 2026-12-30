<?php
/**
 * Shows and tours.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the show post type, the tour taxonomy and their fields.
 */
class LAMTD_Post_Types {

	const SHOW = 'lamtd_show';
	const TOUR = 'lamtd_tour';

	/**
	 * Field definitions: key => sanitize type.
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			'type'         => 'choice:show,festival',
			'date'         => 'date',
			'end_date'     => 'date',
			'play_date'    => 'date',
			'play_more'    => 'dates',
			'doors'        => 'time',
			'time'         => 'time',
			'city'         => 'text',
			'country'      => 'text',
			'region'       => 'choice:,eu,na,la,as,oc,af',
			'stage'        => 'text',
			'status'       => 'choice:on,soon,pre,near,out,cancelled',
			'left'         => 'int',
			'near_mode'    => 'choice:pct,text',
			'near_text'    => 'text:40',
			'near_fill'    => 'percent',
			'ticket_url'   => 'url',
			'price'        => 'text',
			'price_from'   => 'number',
			'onsale'       => 'datetime',
			'size'         => 'choice:,club,theatre,arena,stadium,outdoor',
			'access'       => 'list:stepfree,bsl,captions,relaxed',
			'age'          => 'choice:all,14,16,18,21',
			'secret'       => 'bool',
			'setlist'      => 'textarea',
			'gallery'      => 'ids',
			'media'        => 'ids',
			'video'        => 'url',
			'playlist'     => 'url',
			'running'      => 'running',
			'run_show'     => 'choice:,now,week,eve,day,after,off',
			'run_times'    => 'choice:,now,week,eve,day,after,off',
			'run_past'     => 'choice:,keep,hide',
			'notice'       => 'choice:,added,extra,demand,matinee,final_tix,postponed,rescheduled,venue,bigger,last,home,guest,free,custom',
			'notice_text'  => 'text:80',
			'notice_tone'  => 'choice:new,change,moment',
			'notice_note'  => 'text:120',
			'notice_until' => 'date',
			'old_date'     => 'date',
			'old_venue'    => 'text:80',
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
					'name'          => __( 'Shows', 'laminate-tour-dates' ),
					'singular_name' => __( 'Show', 'laminate-tour-dates' ),
					'add_new'       => __( 'Add show', 'laminate-tour-dates' ),
					'add_new_item'  => __( 'Add show or festival', 'laminate-tour-dates' ),
					'edit_item'     => __( 'Edit show', 'laminate-tour-dates' ),
					'all_items'     => __( 'All shows', 'laminate-tour-dates' ),
					'menu_name'     => __( 'Laminate', 'laminate-tour-dates' ),
					'search_items'  => __( 'Search shows', 'laminate-tour-dates' ),
					'not_found'     => __( 'No shows yet.', 'laminate-tour-dates' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'menu_icon'    => 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="20 8 60 84"><path fill="#a7aaad" fill-rule="evenodd" d="M37.35 13.2H62.65A11.5 11.5 0 0 1 74.15 24.7V75.3A11.5 11.5 0 0 1 62.65 86.8H37.35A11.5 11.5 0 0 1 25.85 75.3V24.7A11.5 11.5 0 0 1 37.35 13.2ZM44.6 21.25H55.4A2.65 2.65 0 0 1 55.4 26.54H44.6A2.65 2.65 0 0 1 44.6 21.25ZM37.35 36.2H45.4V67.25H62.65V75.3H37.35Z"/></svg>' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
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
					'name'          => __( 'Tours', 'laminate-tour-dates' ),
					'singular_name' => __( 'Tour', 'laminate-tour-dates' ),
					'add_new_item'  => __( 'Add tour', 'laminate-tour-dates' ),
					'menu_name'     => __( 'Tours', 'laminate-tour-dates' ),
				),
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'tour' ),
				'meta_box_cb'       => false,
			)
		);

		foreach ( self::fields() as $key => $type ) {
			$rest = 0 === strpos( $type, 'list' ) ? array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) : true;
			register_post_meta(
				self::SHOW,
				'_lamtd_' . $key,
				array(
					'single'            => true,
					'type'              => 0 === strpos( $type, 'list' ) || 'running' === $type ? 'array' : ( 'bool' === $type ? 'boolean' : ( 'int' === $type ? 'integer' : 'string' ) ),
					// Stage times the artist is holding back must not be readable through the REST API.
					'show_in_rest'      => 'running' === $type ? false : $rest,
					'sanitize_callback' => static function ( $value ) use ( $type ) {
						return LAMTD_Post_Types::sanitize( $value, $type );
					},
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}

		register_post_meta(
			self::SHOW,
			'_lamtd_going',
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
			'lamtd_color',
			array(
				'single'            => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_hex_color',
			)
		);
		register_term_meta(
			self::TOUR,
			'lamtd_subtitle',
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
		if ( 0 === strpos( $type, 'text:' ) ) {
			return mb_substr( sanitize_text_field( (string) $value ), 0, (int) substr( $type, 5 ) );
		}
		switch ( $type ) {
			case 'running':
				return LAMTD_Running::sanitize( $value );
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
			case 'percent':
				// Like int, but "not chosen yet" stays different from 0.
				return is_numeric( $value ) ? (string) max( 0, min( 100, (int) $value ) ) : '';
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
