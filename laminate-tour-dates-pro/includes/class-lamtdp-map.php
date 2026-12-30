<?php
/**
 * The tour map: a tilted 3D globe of land dots above the tour list, with a pin standing up
 * for every show, the tour's route arcing between them, and "Play the tour". It follows the list: pick a tour or a filter
 * and the map shows just those dates.
 *
 * The globe's land dots ship with the plugin (Natural Earth, public domain), so no map service is
 * contacted when fans view it. Show locations are looked up once, when a show is saved,
 * using OpenStreetMap's Nominatim service.
 *
 * @package LaminateTourDatesPro
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tour map.
 */
class LAMTDP_Map {

	const OPTION = 'lamtdp_settings';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 20, 2 );
		add_filter( 'shortcode_atts_laminate_tour_dates', array( __CLASS__, 'shortcode_atts' ), 10, 3 );
		add_filter( 'lamtd_tour_list_output', array( __CLASS__, 'output' ), 20, 2 );
		add_filter( 'register_block_type_args', array( __CLASS__, 'block_args' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_lamtdp_locate', array( __CLASS__, 'locate_all' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 25 );
		add_action( 'admin_post_lamtdp_map_save', array( __CLASS__, 'save_settings' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ), 20 );
		// The on-page Customize panel (Lite 0.1.18 and later).
		add_filter( 'lamtd_customize_scopes', array( __CLASS__, 'customize_scope' ) );
		add_filter( 'lamtd_customize_sections', array( __CLASS__, 'customize_section' ) );
		add_action( 'lamtd_customize_enqueue', array( __CLASS__, 'customize_enqueue' ) );
	}

	/**
	 * The map's look, for the Customize panel.
	 *
	 * @param array $scopes Scopes.
	 * @return array
	 */
	public static function customize_scope( $scopes ) {
		$look   = self::look();
		$values = array();
		foreach ( array( 'style', 'grid', 'land', 'dot', 'glow' ) as $k ) {
			$values[ $k ] = (string) $look[ $k ];
		}
		foreach ( $look['c'] as $k => $v ) {
			$values[ 'c_' . $k ] = $v;
		}
		$scopes['map'] = array(
			'label'  => __( 'Tour map', 'laminate-tour-dates-pro' ),
			'values' => $values,
			'save'   => array( __CLASS__, 'customize_save' ),
		);
		return $scopes;
	}

	/**
	 * Put changed map values into the stored settings.
	 *
	 * @param array $changes Changed values; an empty colour follows the design again.
	 * @return array Settings.
	 */
	private static function customize_apply( $changes ) {
		$look = self::look();
		foreach ( $changes as $k => $v ) {
			$v = is_scalar( $v ) ? (string) $v : '';
			if ( 0 === strpos( $k, 'c_' ) ) {
				$look['c'][ substr( $k, 2 ) ] = $v;
			} elseif ( in_array( $k, array( 'style', 'grid', 'land', 'dot', 'glow' ), true ) ) {
				$look[ $k ] = $v;
			}
		}
		$all             = get_option( self::OPTION, array() );
		$all             = is_array( $all ) ? $all : array();
		$all['map_look'] = self::look( $look );
		return $all;
	}

	/**
	 * Save map changes. Lite has already checked who is asking.
	 *
	 * @param array $changes Changed values.
	 */
	public static function customize_save( $changes ) {
		update_option( self::OPTION, self::customize_apply( $changes ) );
	}

	/**
	 * Draw the map with changes in this page view only.
	 *
	 * @param array $changes Changed values.
	 */
	public static function customize_preview( $changes ) {
		LAMTDP_Look::pretend( self::customize_apply( $changes ) );
	}

	/**
	 * The Tour map section of the Customize panel.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function customize_section( $sections ) {
		if ( ! self::settings()['map'] ) {
			return $sections;
		}
		$fields = array(
			array(
				'key'     => 'style',
				'type'    => 'choice',
				'label'   => __( 'Terrain', 'laminate-tour-dates-pro' ),
				'choices' => LAMTD_Customize::pairs( self::terrains() ),
			),
			array(
				'key'     => 'grid',
				'type'    => 'choice',
				'label'   => __( 'Lines of latitude and longitude', 'laminate-tour-dates-pro' ),
				'choices' => LAMTD_Customize::pairs( array( __( 'Off', 'laminate-tour-dates-pro' ), __( 'On', 'laminate-tour-dates-pro' ) ) ),
			),
		);
		foreach ( array(
			'land' => array( __( 'Land strength', 'laminate-tour-dates-pro' ), 10, 150 ),
			'dot'  => array( __( 'Dot size', 'laminate-tour-dates-pro' ), 40, 180 ),
			'glow' => array( __( 'Glow strength', 'laminate-tour-dates-pro' ), 0, 200 ),
		) as $k => $sl ) {
			$fields[] = array(
				'key'   => $k,
				'type'  => 'range',
				'label' => $sl[0],
				'min'   => $sl[1],
				'max'   => $sl[2],
				'unit'  => '%',
			);
		}
		$follows = array(
			'land'  => 'muted',
			'lit'   => 'accent',
			'globe' => 'bg',
			'glow'  => 'accent',
			'label' => 'text',
			'r1'    => 'grad1',
			'r2'    => 'grad2',
			'r3'    => 'grad3',
			'r4'    => 'grad4',
		);
		foreach ( self::colour_fields() as $k => $label ) {
			$fields[] = array(
				'key'     => 'c_' . $k,
				'type'    => 'colour',
				'label'   => $label,
				'follows' => $follows[ $k ],
			);
		}
		foreach ( $fields as $i => $f ) {
			$fields[ $i ]['scope'] = 'map';
			$fields[ $i ]['mark']  = '[data-lamtdp-map]:not([data-mini])';
		}
		$sections[] = array(
			'id'      => 'map',
			'needs'   => '[data-lamtdp-map]:not([data-mini])',
			'missing' => __( 'The map isn’t on your page. It shows once it’s switched on in Layout and Laminate has found your cities, which can take a few minutes after you add shows.', 'laminate-tour-dates-pro' ),
			'title'   => __( 'Tour map', 'laminate-tour-dates-pro' ),
			'fields'  => $fields,
		);
		return $sections;
	}

	/**
	 * Draws the map with unsaved changes while the Customize panel is open.
	 */
	public static function customize_enqueue() {
		if ( self::settings()['map'] ) {
			wp_enqueue_script( 'lamtdp-customize-map', LAMTDP_URL . 'assets/js/customize-map.js', array( 'lamtd-customize' ), LAMTDP_VERSION, true );
		}
	}

	/**
	 * Pro settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'map'      => 1,
				'map_area' => 'world',
				'map_rows' => 1,
				'map_top'  => 1,
				'map_pos'  => 'above',
				'map_unit' => 'km',
				'map_look' => array(),
				'tiles'    => array(),
			)
		);
	}

	/**
	 * Terrain styles for the land.
	 *
	 * @return array
	 */
	public static function terrains() {
		return array(
			'dots'  => __( 'Dots', 'laminate-tour-dates-pro' ),
			'round' => __( 'Round dots', 'laminate-tour-dates-pro' ),
			'lines' => __( 'Scan lines', 'laminate-tour-dates-pro' ),
			'cross' => __( 'Crosses', 'laminate-tour-dates-pro' ),
			'solid' => __( 'Solid land', 'laminate-tour-dates-pro' ),
			'real'  => __( 'Realistic', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * The map's own colours: key => label. Empty means "use my design colours".
	 *
	 * @return array
	 */
	public static function colour_fields() {
		return array(
			'land'  => __( 'Land', 'laminate-tour-dates-pro' ),
			'lit'   => __( 'Land near your dates', 'laminate-tour-dates-pro' ),
			'globe' => __( 'Globe', 'laminate-tour-dates-pro' ),
			'glow'  => __( 'Glow', 'laminate-tour-dates-pro' ),
			'label' => __( 'City names', 'laminate-tour-dates-pro' ),
			'r1'    => __( 'Route start', 'laminate-tour-dates-pro' ),
			'r2'    => __( 'Route 2', 'laminate-tour-dates-pro' ),
			'r3'    => __( 'Route 3', 'laminate-tour-dates-pro' ),
			'r4'    => __( 'Route end', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * Parts of the map the artist can switch off: key => label.
	 *
	 * @return array
	 */
	public static function parts() {
		return array(
			'stats'  => __( 'Big numbers', 'laminate-tour-dates-pro' ),
			'shows'  => __( 'Number of dates', 'laminate-tour-dates-pro' ),
			'places' => __( 'Number of countries or cities', 'laminate-tour-dates-pro' ),
			'km'     => __( 'Distance travelled', 'laminate-tour-dates-pro' ),
			'next'   => __( 'Next show', 'laminate-tour-dates-pro' ),
			'play'   => __( 'Play the tour button', 'laminate-tour-dates-pro' ),
			'zoom'   => __( 'Zoom buttons', 'laminate-tour-dates-pro' ),
			'labels' => __( 'City names', 'laminate-tour-dates-pro' ),
			'route'  => __( 'Route lines', 'laminate-tour-dates-pro' ),
			'glow'   => __( 'Glow', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * The look settings, cleaned, with defaults.
	 *
	 * @param array $in Raw.
	 * @return array
	 */
	public static function look( $in = null ) {
		$in  = is_array( $in ) ? $in : self::settings()['map_look'];
		$in  = is_array( $in ) ? $in : array();
		$out = array(
			'style' => isset( $in['style'] ) && isset( self::terrains()[ $in['style'] ] ) ? $in['style'] : 'dots',
			'grid'  => empty( $in['grid'] ) ? 0 : 1,
			'land'  => isset( $in['land'] ) ? max( 10, min( 150, (int) $in['land'] ) ) : 100,
			'glow'  => isset( $in['glow'] ) ? max( 0, min( 200, (int) $in['glow'] ) ) : 100,
			'dot'   => isset( $in['dot'] ) ? max( 40, min( 180, (int) $in['dot'] ) ) : 100,
			'off'   => array_values( array_intersect( isset( $in['off'] ) ? (array) $in['off'] : array(), array_keys( self::parts() ) ) ),
			'c'     => array(),
		);
		foreach ( array_keys( self::colour_fields() ) as $k ) {
			$v = isset( $in['c'][ $k ] ) ? self::clean_colour( $in['c'][ $k ] ) : '';
			if ( $v ) {
				$out['c'][ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * A colour as #hex or rgba(), or ''.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	public static function clean_colour( $v ) {
		$v = strtolower( preg_replace( '/\s+/', '', (string) $v ) );
		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/', $v ) ) {
			return $v;
		}
		if ( preg_match( '/^rgba?\((\d{1,3}),(\d{1,3}),(\d{1,3})(,(0|1|0?\.\d+))?\)$/', $v, $m ) && max( (int) $m[1], (int) $m[2], (int) $m[3] ) <= 255 ) {
			return $v;
		}
		return '';
	}

	/**
	 * The data-look attribute and inline colour variables for a map.
	 *
	 * @param array $look Look.
	 * @return string Attributes.
	 */
	public static function look_attrs( $look ) {
		$css = '';
		foreach ( $look['c'] as $k => $v ) {
			$css .= '--lamtdp-' . $k . ':' . $v . ';';
		}
		unset( $look['c'] );
		return ' data-look="' . esc_attr( wp_json_encode( $look ) ) . '"' . ( $css ? ' style="' . esc_attr( $css ) . '"' : '' );
	}

	/**
	 * Street map tile providers.
	 *
	 * @return array
	 */
	public static function tile_providers() {
		return array(
			'osm'    => __( 'OpenStreetMap', 'laminate-tour-dates-pro' ),
			'carto'  => __( 'CARTO (light or dark to suit your colours)', 'laminate-tour-dates-pro' ),
			'mapbox' => __( 'Mapbox (needs an access token)', 'laminate-tour-dates-pro' ),
			'custom' => __( 'Custom tile address', 'laminate-tour-dates-pro' ),
			'off'    => __( 'Off: row maps stop at the globe', 'laminate-tour-dates-pro' ),
		);
	}

	/**
	 * The street map settings, cleaned, with defaults.
	 *
	 * @param array $in Raw.
	 * @return array
	 */
	public static function tiles( $in = null ) {
		$in = is_array( $in ) ? $in : self::settings()['tiles'];
		$in = is_array( $in ) ? $in : array();
		$p  = isset( $in['provider'] ) && isset( self::tile_providers()[ $in['provider'] ] ) ? $in['provider'] : 'osm';
		$u  = isset( $in['url'] ) ? trim( (string) $in['url'] ) : '';
		return array(
			'provider' => $p,
			'key'      => isset( $in['key'] ) ? preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $in['key'] ) : '',
			'style'    => isset( $in['style'] ) ? preg_replace( '#[^A-Za-z0-9._/-]#', '', (string) $in['style'] ) : '',
			'url'      => preg_match( '#^https://[^\s"\'<>]+$#', $u ) ? $u : '',
			'attr'     => isset( $in['attr'] ) ? sanitize_text_field( $in['attr'] ) : '',
			'tint'     => isset( $in['tint'] ) ? ( $in['tint'] ? 1 : 0 ) : 1,
		);
	}

	/**
	 * The data-tiles attribute: where row maps get their street map from.
	 *
	 * @return string Attribute, or '' when street maps are off.
	 */
	public static function tiles_attr() {
		$t   = self::tiles();
		$osm = __( '© OpenStreetMap contributors', 'laminate-tour-dates-pro' );
		$cfg = array(
			'osm'    => array(
				'url'  => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
				'attr' => $osm,
				'link' => 'https://www.openstreetmap.org/copyright',
				'max'  => 19,
			),
			'carto'  => array(
				'url'  => 'https://{s}.basemaps.cartocdn.com/{v}/{z}/{x}/{y}{r}.png',
				'sub'  => 'abcd',
				'v'    => array( 'light_all', 'dark_all' ),
				'attr' => $osm . ' © CARTO',
				'link' => 'https://carto.com/attributions',
				'max'  => 20,
			),
			'mapbox' => array(
				'url'  => 'https://api.mapbox.com/styles/v1/{v}/tiles/256/{z}/{x}/{y}{r}?access_token=' . rawurlencode( $t['key'] ),
				'v'    => $t['style'] ? array( $t['style'], $t['style'] ) : array( 'mapbox/light-v11', 'mapbox/dark-v11' ),
				'attr' => '© Mapbox ' . $osm,
				'link' => 'https://www.mapbox.com/about/maps/',
				'max'  => 20,
			),
			'custom' => array(
				'url'  => $t['url'],
				'sub'  => 'abc',
				'attr' => $t['attr'],
				'max'  => 19,
			),
		);
		if ( 'off' === $t['provider'] || ! isset( $cfg[ $t['provider'] ] ) || ( 'custom' === $t['provider'] && ! $t['url'] ) || ( 'mapbox' === $t['provider'] && ! $t['key'] ) ) {
			return '';
		}
		$c         = $cfg[ $t['provider'] ];
		$c['tint'] = 'osm' === $t['provider'] || 'custom' === $t['provider'] ? $t['tint'] : 0;
		/**
		 * Filters the street map used when fans zoom into a venue on a row map.
		 *
		 * @param array $c url ({z} {x} {y}, optional {s} {r} {v}), sub, v (light, dark), attr, link, max, tint.
		 */
		$c = apply_filters( 'lamtdp_map_tiles', $c );
		return ' data-tiles="' . esc_attr( wp_json_encode( $c ) ) . '"';
	}

	/**
	 * Every map area: the world, each continent and each country.
	 *
	 * @return array { continents: [ [ id, name ] ], countries: [ [ code, name, continent ] ] }
	 */
	public static function areas() {
		static $list = null;
		if ( null === $list ) {
			$file = LAMTDP_DIR . 'assets/data/regions/index.json';
			$list = file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
			$list = wp_parse_args(
				is_array( $list ) ? $list : array(),
				array(
					'continents' => array(),
					'countries'  => array(),
				)
			);
		}
		return $list;
	}

	/**
	 * A valid map area, or "world".
	 *
	 * @param string $area Area id: world, a continent (europe) or a country code (GB).
	 * @return string
	 */
	public static function clean_area( $area ) {
		$area = trim( (string) $area );
		if ( '' === $area || 'world' === strtolower( $area ) ) {
			return 'world';
		}
		foreach ( self::areas()['continents'] as $c ) {
			if ( strtolower( $area ) === $c[0] || sanitize_title( $area ) === sanitize_title( $c[1] ) ) {
				return $c[0];
			}
		}
		$up = strtoupper( $area );
		if ( 'UK' === $up ) {
			$up = 'GB';
		}
		foreach ( self::areas()['countries'] as $c ) {
			if ( $up === $c[0] || strtolower( $area ) === strtolower( $c[1] ) ) {
				return $c[0];
			}
		}
		return 'world';
	}

	/**
	 * A show's country as a two-letter code with its continent, so a map of one country
	 * (or continent) shows only its own dates: US and Canadian shows never mix.
	 *
	 * @param string $country Country as typed on the show (code or name).
	 * @return array [ code, continent ] or empty strings.
	 */
	public static function country_code( $country ) {
		$code = self::clean_area( $country );
		if ( 'world' === $code || strlen( $code ) !== 2 ) {
			return array( '', '' );
		}
		foreach ( self::areas()['countries'] as $c ) {
			if ( $c[0] === $code ) {
				return array( $code, $c[2] );
			}
		}
		return array( $code, '' );
	}

	/**
	 * Which country continent codes belong to each continent map (Russia sits in both Europe and Asia).
	 *
	 * @return array
	 */
	public static function continent_codes() {
		return array(
			'africa'        => array( 'AF' ),
			'asia'          => array( 'AS', 'RU' ),
			'europe'        => array( 'EU' ),
			'north-america' => array( 'NA' ),
			'south-america' => array( 'SA' ),
			'oceania'       => array( 'OC' ),
		);
	}

	/**
	 * The display name of an area ("Canada", "Europe"), or empty for the world.
	 *
	 * @param string $area Area id.
	 * @return string
	 */
	public static function area_name( $area ) {
		$area = self::clean_area( $area );
		foreach ( array_merge( self::areas()['continents'], self::areas()['countries'] ) as $c ) {
			if ( $c[0] === $area ) {
				return 'GB' === $area ? __( 'the UK', 'laminate-tour-dates-pro' ) : ( 'US' === $area ? __( 'the USA', 'laminate-tour-dates-pro' ) : $c[1] );
			}
		}
		return '';
	}

	/**
	 * The dot map file for an area.
	 *
	 * @param string $area Area id.
	 * @return string
	 */
	public static function area_url( $area ) {
		$area = self::clean_area( $area );
		$file = 'world' === $area ? 'world-dots.json' : 'regions/' . $area . '.json';
		return LAMTDP_URL . 'assets/data/' . $file . '?v=' . LAMTDP_VERSION;
	}

	/**
	 * Shortcode: map="no" hides the map on one list.
	 *
	 * @param array $out   Parsed.
	 * @param array $pairs Defaults.
	 * @param array $atts  Raw.
	 * @return array
	 */
	public static function shortcode_atts( $out, $pairs, $atts ) {
		$out['map']      = isset( $atts['map'] ) ? sanitize_key( $atts['map'] ) : '';
		$out['map_area'] = isset( $atts['map_area'] ) ? sanitize_text_field( $atts['map_area'] ) : '';
		$out['map_pos']  = isset( $atts['map_pos'] ) ? sanitize_key( $atts['map_pos'] ) : '';
		return $out;
	}

	/**
	 * Block setting: show the map.
	 *
	 * @param array  $args Args.
	 * @param string $name Block.
	 * @return array
	 */
	public static function block_args( $args, $name ) {
		if ( 'laminate/tour-dates' === $name ) {
			$args['attributes']            = isset( $args['attributes'] ) ? $args['attributes'] : array();
			$args['attributes']['showMap'] = array(
				'type'    => 'boolean',
				'default' => true,
			);
			$args['attributes']['mapArea'] = array(
				'type'    => 'string',
				'default' => '',
			);
		}
		return $args;
	}

	/**
	 * Map location box on the show screen.
	 */
	public static function meta_box() {
		add_meta_box( 'lamtdp-map', __( 'Map location', 'laminate-tour-dates-pro' ), array( __CLASS__, 'meta_box_html' ), LAMTD_Post_Types::SHOW, 'side' );
	}

	/**
	 * Map location fields.
	 *
	 * @param WP_Post $post Show.
	 */
	public static function meta_box_html( $post ) {
		wp_nonce_field( 'lamtdp_map', 'lamtdp_map_nonce' );
		$lat = get_post_meta( $post->ID, '_lamtdp_lat', true );
		$lng = get_post_meta( $post->ID, '_lamtdp_lng', true );
		?>
		<p><label><?php esc_html_e( 'Latitude', 'laminate-tour-dates-pro' ); ?><br><input type="text" class="widefat" name="lamtdp_lat" value="<?php echo esc_attr( $lat ); ?>" inputmode="decimal"></label></p>
		<p><label><?php esc_html_e( 'Longitude', 'laminate-tour-dates-pro' ); ?><br><input type="text" class="widefat" name="lamtdp_lng" value="<?php echo esc_attr( $lng ); ?>" inputmode="decimal"></label></p>
		<p class="description"><?php esc_html_e( 'Leave both empty and Laminate finds the venue from its name, city and country when you save.', 'laminate-tour-dates-pro' ); ?></p>
		<?php
	}

	/**
	 * Save the location, looking it up when empty.
	 *
	 * @param int     $post_id Show.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( isset( $_POST['lamtdp_map_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['lamtdp_map_nonce'] ) ), 'lamtdp_map' ) && current_user_can( 'edit_post', $post_id ) ) {
			$lat = isset( $_POST['lamtdp_lat'] ) ? sanitize_text_field( wp_unslash( $_POST['lamtdp_lat'] ) ) : '';
			$lng = isset( $_POST['lamtdp_lng'] ) ? sanitize_text_field( wp_unslash( $_POST['lamtdp_lng'] ) ) : '';
			if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
				update_post_meta( $post_id, '_lamtdp_lat', (string) round( (float) $lat, 5 ) );
				update_post_meta( $post_id, '_lamtdp_lng', (string) round( (float) $lng, 5 ) );
				update_post_meta( $post_id, LAMTDP_Street::META, 'venue' );
				return;
			}
			delete_post_meta( $post_id, '_lamtdp_lat' );
			delete_post_meta( $post_id, '_lamtdp_lng' );
			delete_post_meta( $post_id, LAMTDP_Street::META );
		}
		if ( class_exists( 'LAMTD_Backstage' ) && LAMTD_Backstage::is_saving() ) {
			return; // LAMTDP_Backstage finds these in the background.
		}
		if ( 'publish' === $post->post_status && '' === get_post_meta( $post_id, '_lamtdp_lat', true ) ) {
			self::locate( $post_id );
		}
	}

	/**
	 * Find a show's coordinates from its venue, city and country.
	 *
	 * @param int $post_id Show.
	 * @return bool Found.
	 */
	public static function locate( $post_id ) {
		$s = LAMTD_Show::get( $post_id );
		if ( ! $s['city'] ) {
			return false;
		}
		$tries = array(
			implode( ', ', array_filter( array( $s['title'], $s['city'], $s['country'] ) ) ),
			implode( ', ', array_filter( array( $s['city'], $s['country'] ) ) ),
		);
		foreach ( $tries as $i => $q ) {
			$hit = self::geocode( $q );
			if ( $hit ) {
				update_post_meta( $post_id, '_lamtdp_lat', (string) $hit[0] );
				update_post_meta( $post_id, '_lamtdp_lng', (string) $hit[1] );
				// The second try only knows the city.
				update_post_meta( $post_id, LAMTDP_Street::META, $i ? 'city' : 'venue' );
				return true;
			}
		}
		return false;
	}

	/**
	 * Look up a place with OpenStreetMap Nominatim (cached).
	 *
	 * @param string $q Place.
	 * @return array|null [ lat, lng ].
	 */
	public static function geocode( $q ) {
		$key  = 'lamtdp_geo_' . md5( strtolower( $q ) );
		$have = get_transient( $key );
		if ( is_array( $have ) ) {
			return $have ? $have : null;
		}
		$res = wp_remote_get(
			add_query_arg(
				array(
					'format' => 'json',
					'limit'  => 1,
					'q'      => rawurlencode( $q ),
				),
				'https://nominatim.openstreetmap.org/search'
			),
			array(
				'timeout'    => 10,
				'user-agent' => 'LaminateTourDatesPro/' . LAMTDP_VERSION . ' (WordPress plugin)',
			)
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$rows = json_decode( wp_remote_retrieve_body( $res ), true );
		$out  = array();
		if ( is_array( $rows ) && ! empty( $rows[0]['lat'] ) ) {
			$out = array( round( (float) $rows[0]['lat'], 5 ), round( (float) $rows[0]['lon'], 5 ) );
		}
		set_transient( $key, $out, $out ? MONTH_IN_SECONDS : DAY_IN_SECONDS );
		return $out ? $out : null;
	}

	/**
	 * Shows not on the map yet.
	 *
	 * @return int[]
	 */
	private static function missing() {
		return get_posts(
			array(
				'post_type'      => LAMTD_Post_Types::SHOW,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin only, small list.
				'meta_query'     => array(
					array(
						'key'     => '_lamtdp_lat',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
	}

	/**
	 * Notice on the shows list when some shows have no map location.
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base || LAMTD_Post_Types::SHOW !== $screen->post_type || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['lamtdp_located'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$n = absint( $_GET['lamtdp_located'] );
			/* translators: %d: number of shows */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d show added to the map.', '%d shows added to the map.', $n, 'laminate-tour-dates-pro' ), $n ) ) . '</p></div>';
		}
		$miss = self::missing();
		if ( ! $miss ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=lamtdp_locate' ), 'lamtdp_locate' );
		/* translators: %d: number of shows */
		echo '<div class="notice notice-info"><p>' . esc_html( sprintf( _n( '%d show isn\'t on the tour map yet.', '%d shows aren\'t on the tour map yet.', count( $miss ), 'laminate-tour-dates-pro' ), count( $miss ) ) ) . ' <a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Find them on the map', 'laminate-tour-dates-pro' ) . '</a></p></div>';
	}

	/**
	 * Look up every show without a location (one per second, as Nominatim asks).
	 */
	public static function locate_all() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_locate' );
		$found = 0;
		$start = time();
		foreach ( array_slice( self::missing(), 0, 40 ) as $i => $id ) {
			if ( time() - $start > 50 ) {
				break;
			}
			if ( $i ) {
				sleep( 1 );
			}
			$found += self::locate( $id ) ? 1 : 0;
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&lamtdp_located=' . $found ) );
		exit;
	}

	/**
	 * Scripts and styles.
	 */
	public static function register_assets() {
		wp_register_style( 'lamtdp-map', LAMTDP_URL . 'assets/css/map.css', array(), LAMTDP_VERSION );
		wp_register_script( 'lamtdp-geo', LAMTDP_URL . 'assets/js/vendor/geo.min.js', array(), LAMTDP_VERSION, true );
		wp_register_script( 'lamtdp-map', LAMTDP_URL . 'assets/js/map.js', array( 'lamtdp-geo' ), LAMTDP_VERSION, true );
	}

	/**
	 * Put the map above the list.
	 *
	 * @param string $html List HTML.
	 * @param array  $atts Shortcode or block attributes.
	 * @return string
	 */
	public static function output( $html, $atts ) {
		$on = (bool) self::settings()['map'];
		if ( isset( $atts['map'] ) && '' !== $atts['map'] ) {
			$on = 'no' !== $atts['map'];
		}
		if ( isset( $atts['showMap'] ) ) {
			$on = (bool) $atts['showMap'];
		}
		if ( ! $on || ( isset( $atts['when'] ) && 'past' === $atts['when'] ) ) {
			return $html;
		}
		$pos = strpos( $html, '<div class="lamtd lamtd-list' );
		if ( false === $pos ) {
			return $html;
		}
		// The list's own style classes, so the map uses the same colours (and A/B styles).
		preg_match( '/<div class="lamtd lamtd-list ([^"]*)"/', $html, $m );
		$area = self::settings()['map_area'];
		if ( ! empty( $atts['map_area'] ) ) {
			$area = $atts['map_area'];
		} elseif ( ! empty( $atts['mapArea'] ) ) {
			$area = $atts['mapArea'];
		}
		$map = self::markup( isset( $atts['tour'] ) ? sanitize_title( $atts['tour'] ) : '', $area, isset( $m[1] ) ? $m[1] : '' );
		if ( '' === $map ) {
			return $html;
		}
		$where = self::settings()['map_pos'];
		if ( ! empty( $atts['map_pos'] ) ) {
			$where = $atts['map_pos'];
		} elseif ( ! empty( $atts['mapPos'] ) ) {
			$where = $atts['mapPos'];
		}
		$own = ! empty( $atts['map_pos'] ) || ! empty( $atts['mapPos'] );
		if ( 'below' === $where && $own ) {
			return $html . $map;
		}
		if ( 'side' === $where ) {
			// Wide screens: the list on the left, the map stays in view on the right. Narrow screens: map on top.
			$end = strpos( $html, '<!--lamtd:end-->' );
			$end = false === $end ? strlen( $html ) : $end;
			return substr( $html, 0, $pos ) . '<div class="lamtdp-mapside"><div class="lamtdp-mapside__map">' . $map . '</div><div class="lamtdp-mapside__list">' . substr( $html, $pos, $end - $pos ) . '</div></div>' . substr( $html, $end );
		}
		if ( ! $own && false !== strpos( $html, '<!--lamtd:map-->' ) ) {
			return LAMTDP_Look::place( $html, 'map', $map );
		}
		if ( 'below' === $where ) {
			return $html . $map;
		}
		return substr( $html, 0, $pos ) . $map . substr( $html, $pos );
	}

	/**
	 * The map itself.
	 *
	 * @param string $tour    Tour slug, or empty for every show.
	 * @param string $area    Map area.
	 * @param string $classes Style classes.
	 * @return string
	 */
	public static function markup( $tour, $area, $classes ) {
		$shows = LAMTD_Show::query(
			array(
				'when'  => 'upcoming',
				'tour'  => $tour,
				'limit' => 0,
			)
		);
		$pins  = array();
		foreach ( $shows as $s ) {
			$lat = get_post_meta( $s['id'], '_lamtdp_lat', true );
			$lng = get_post_meta( $s['id'], '_lamtdp_lng', true );
			if ( '' === $lat || '' === $lng ) {
				continue;
			}
			$fest   = 'festival' === $s['type'];
			$pins[] = array(
				'id'      => (int) $s['id'],
				'lat'     => (float) $lat,
				'lng'     => (float) $lng,
				'city'    => $s['city'],
				'country' => $s['country'],
				'cc'      => self::country_code( $s['country'] ),
				'venue'   => $s['title'],
				'date'    => lamtdp_date( $fest && $s['play_date'] ? $s['play_date'] : $s['date'], 'j M' ),
				'iso'     => $s['date'],
				'day'     => $fest && $s['play_date'] ? $s['play_date'] : $s['date'],
				'status'  => $s['status'],
				'fest'    => $fest,
				'tour'    => $fest ? '__fest' : ( $s['tour'] ? $s['tour']['slug'] : '' ),
				'url'     => $s['url'],
			);
		}
		if ( ! $pins ) {
			return '';
		}
		if ( self::in_editor_preview() ) {
			$n = count( $pins );
			/* translators: %d: number of dates on the map */
			$note = sprintf( _n( 'Tour map with %d date. It comes to life on your live page.', 'Tour map with %d dates. It comes to life on your live page.', $n, 'laminate-tour-dates-pro' ), $n );
			return '<div class="lamtd lamtdp-map lamtdp-map--editor ' . esc_attr( $classes ) . '" style="display:flex;align-items:center;justify-content:center;gap:12px;min-height:150px;border-radius:var(--lamtd-radius,16px);background:radial-gradient(120% 140% at 50% 120%,var(--lamtd-surface),var(--lamtd-bg));color:var(--lamtd-muted);font:600 15px/1.4 var(--lamtd-font-body,inherit)"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M2.5 12h19M12 2.5c2.6 2.8 3.9 6 3.9 9.5S14.6 18.7 12 21.5M12 2.5C9.4 5.3 8.1 8.5 8.1 12s1.3 6.7 3.9 9.5"/></svg>' . esc_html( $note ) . '</div>';
		}
		wp_enqueue_style( 'lamtdp-map' );
		wp_enqueue_script( 'lamtdp-map' );
		$labels = array(
			'play'      => __( 'Play the tour', 'laminate-tour-dates-pro' ),
			'stop'      => __( 'Stop', 'laminate-tour-dates-pro' ),
			'zoomIn'    => __( 'Zoom in', 'laminate-tour-dates-pro' ),
			'zoomOut'   => __( 'Zoom out', 'laminate-tour-dates-pro' ),
			'fit'       => __( 'Show all dates', 'laminate-tour-dates-pro' ),
			'hint'      => __( 'Click the globe, then scroll or pinch to zoom', 'laminate-tour-dates-pro' ),
			'see'       => __( 'See show', 'laminate-tour-dates-pro' ),
			'jump'      => __( 'See this date', 'laminate-tour-dates-pro' ),
			'top'       => __( 'Back to top', 'laminate-tour-dates-pro' ),
			/* translators: %d: number of dates in one map bubble */
			'nDates'    => __( '%d dates', 'laminate-tour-dates-pro' ),
			'clTap'     => __( 'Tap to see them', 'laminate-tour-dates-pro' ),
			'map'       => __( 'Tour map', 'laminate-tour-dates-pro' ),
			'show'      => __( 'Show', 'laminate-tour-dates-pro' ),
			'shows'     => __( 'Shows', 'laminate-tour-dates-pro' ),
			'country'   => __( 'Country', 'laminate-tour-dates-pro' ),
			'regions'   => __( 'World and continents', 'laminate-tour-dates-pro' ),
			'countries' => __( 'Countries', 'laminate-tour-dates-pro' ),
			'next'      => __( 'Next show', 'laminate-tour-dates-pro' ),
			'showMap'   => __( 'Map', 'laminate-tour-dates-pro' ),
			'prevShow'  => __( 'Previous show', 'laminate-tour-dates-pro' ),
			'nextShow'  => __( 'Next show', 'laminate-tour-dates-pro' ),
			/* translators: %s: country or continent */
			'datesIn'   => __( 'Dates in %s', 'laminate-tour-dates-pro' ),
			/* translators: %s: country or continent */
			'dateIn'    => __( 'Date in %s', 'laminate-tour-dates-pro' ),
			'city'      => __( 'City', 'laminate-tour-dates-pro' ),
			'cities'    => __( 'Cities', 'laminate-tour-dates-pro' ),
			'km'        => __( 'km travelled', 'laminate-tour-dates-pro' ),
			'mi'        => __( 'miles travelled', 'laminate-tour-dates-pro' ),
			'street'    => __( 'Street map', 'laminate-tour-dates-pro' ),
			'globe'     => __( 'Zoom out', 'laminate-tour-dates-pro' ),
		);
		return '<div class="lamtd lamtdp-map ' . esc_attr( $classes ) . '" data-lamtdp-map' . ( self::settings()['map_rows'] ? ' data-rowmap' : '' ) . ( self::settings()['map_top'] ? ' data-backtop' : '' ) . ' data-regions="' . esc_url( LAMTDP_URL . 'assets/data/regions/' ) . '%s.json?v=' . esc_attr( LAMTDP_VERSION ) . '" data-area="' . esc_attr( self::clean_area( $area ) ) . '" data-area-name="' . esc_attr( self::area_name( $area ) ) . '" data-unit="' . esc_attr( self::settings()['map_unit'] ) . '" data-continents="' . esc_attr( wp_json_encode( self::continent_codes() ) ) . '" data-world="' . esc_url( self::area_url( $area ) ) . '" data-pins="' . esc_attr( wp_json_encode( $pins ) ) . '"' . self::look_attrs( self::look() ) . self::tiles_attr() . ' data-land="' . esc_url( LAMTDP_URL . 'assets/data/land.json?v=' . LAMTDP_VERSION ) . '" data-labels="' . esc_attr( wp_json_encode( $labels ) ) . '" role="region" aria-label="' . esc_attr( $labels['map'] ) . '"><div class="lamtdp-map__stage" data-stage></div></div>';
	}

	/**
	 * True while the block editor asks for a server-side preview of a block.
	 *
	 * @return bool
	 */
	public static function in_editor_preview() {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return false !== strpos( $uri, 'block-renderer' );
	}

	/**
	 * Areas for the block's map setting.
	 */
	public static function editor_data() {
		$opts = array(
			array(
				'value' => '',
				'label' => __( 'Same as Tour map settings', 'laminate-tour-dates-pro' ),
			),
		);
		foreach ( self::area_options() as $group => $items ) {
			foreach ( $items as $id => $label ) {
				$opts[] = array(
					'value' => $id,
					'label' => ( 'world' === $id ? '' : $group . ': ' ) . $label,
				);
			}
		}
		wp_localize_script( 'lamtdp-editor', 'lamtdpAreas', $opts );
	}

	/**
	 * Areas grouped for a menu.
	 *
	 * @return array
	 */
	public static function area_options() {
		$a     = self::areas();
		$world = array( 'world' => __( 'The world (3D globe)', 'laminate-tour-dates-pro' ) );
		$cont  = array();
		foreach ( $a['continents'] as $c ) {
			$cont[ $c[0] ] = $c[1];
		}
		asort( $cont );
		$countries = array();
		foreach ( $a['countries'] as $c ) {
			$countries[ $c[0] ] = $c[1];
		}
		return array(
			__( 'World', 'laminate-tour-dates-pro' )      => $world,
			__( 'Continents', 'laminate-tour-dates-pro' ) => $cont,
			__( 'Countries', 'laminate-tour-dates-pro' )  => $countries,
		);
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW, __( 'Tour map', 'laminate-tour-dates-pro' ), __( 'Tour map', 'laminate-tour-dates-pro' ), 'manage_options', 'lamtdp-map', array( __CLASS__, 'page' ) );
	}

	/**
	 * Save the map settings.
	 */
	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'laminate-tour-dates-pro' ) );
		}
		check_admin_referer( 'lamtdp_map_save' );
		$all             = get_option( self::OPTION, array() );
		$all             = is_array( $all ) ? $all : array();
		$all['map']      = empty( $_POST['map'] ) ? 0 : 1;
		$all['map_rows'] = empty( $_POST['map_rows'] ) ? 0 : 1;
		$all['map_top']  = empty( $_POST['map_top'] ) ? 0 : 1;
		$all['map_pos']  = isset( $_POST['map_pos'] ) && in_array( $_POST['map_pos'], array( 'above', 'below', 'side' ), true ) ? sanitize_key( $_POST['map_pos'] ) : 'above';
		$all['map_unit'] = isset( $_POST['map_unit'] ) && 'mi' === $_POST['map_unit'] ? 'mi' : 'km';
		$all['map_area'] = self::clean_area( isset( $_POST['map_area'] ) ? sanitize_text_field( wp_unslash( $_POST['map_area'] ) ) : 'world' );
		$raw             = isset( $_POST['look'] ) && is_array( $_POST['look'] ) ? map_deep( wp_unslash( $_POST['look'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by map_deep and look().
		$on              = isset( $raw['on'] ) ? (array) $raw['on'] : array();
		$raw['off']      = array_values( array_diff( array_keys( self::parts() ), $on ) );
		$all['map_look'] = self::look( $raw );
		$traw            = isset( $_POST['tiles'] ) && is_array( $_POST['tiles'] ) ? map_deep( wp_unslash( $_POST['tiles'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by map_deep and tiles().
		$traw['tint']    = empty( $traw['tint'] ) ? 0 : 1;
		$all['tiles']    = self::tiles( $traw );
		update_option( self::OPTION, $all );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . LAMTD_Post_Types::SHOW . '&page=lamtdp-map&saved=1' ) );
		exit;
	}

	/**
	 * Terrain, colours and parts of the map.
	 *
	 * @param array $look Look.
	 */
	private static function look_fields( $look ) {
		$sliders = array(
			'land' => array( __( 'Land strength', 'laminate-tour-dates-pro' ), 10, 150 ),
			'dot'  => array( __( 'Dot size', 'laminate-tour-dates-pro' ), 40, 180 ),
			'glow' => array( __( 'Glow strength', 'laminate-tour-dates-pro' ), 0, 200 ),
		);
		?>
		<?php
		$l10n = array(
			'h'     => __( 'Hue', 'laminate-tour-dates-pro' ),
			's'     => __( 'Saturation', 'laminate-tour-dates-pro' ),
			'l'     => __( 'Lightness', 'laminate-tour-dates-pro' ),
			'a'     => __( 'Opacity', 'laminate-tour-dates-pro' ),
			'hex'   => __( 'Colour code', 'laminate-tour-dates-pro' ),
			'reset' => __( 'Use my design colour', 'laminate-tour-dates-pro' ),
			'own'   => __( 'Design colour', 'laminate-tour-dates-pro' ),
		);
		?>
		<div class="lamtdp-card" data-lamtd-key="look" data-lamtd-tab="<?php esc_attr_e( 'Colours and parts', 'laminate-tour-dates-pro' ); ?>">
		<table class="form-table lamtdp-look" role="presentation" data-lamtdp-look data-l10n="<?php echo esc_attr( wp_json_encode( $l10n ) ); ?>">
			<tr><th><?php esc_html_e( 'Terrain', 'laminate-tour-dates-pro' ); ?></th><td><div class="lamtdp-terrains">
				<?php foreach ( self::terrains() as $id => $label ) : ?>
					<label class="lamtdp-terrain lamtdp-terrain--<?php echo esc_attr( $id ); ?>"><input type="radio" name="look[style]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $look['style'], $id ); ?>><i aria-hidden="true"></i><span><?php echo esc_html( $label ); ?></span></label>
				<?php endforeach; ?>
				</div>
				<label class="lamtdp-look__check"><input type="checkbox" name="look[grid]" value="1" <?php checked( $look['grid'] ); ?>> <?php esc_html_e( 'Lines of latitude and longitude', 'laminate-tour-dates-pro' ); ?></label>
			</td></tr>
			<tr><th><?php esc_html_e( 'Strength', 'laminate-tour-dates-pro' ); ?></th><td class="lamtdp-look__sliders">
				<?php foreach ( $sliders as $k => $sl ) : ?>
					<label class="lamtdp-range"><span><?php echo esc_html( $sl[0] ); ?></span><input type="range" name="look[<?php echo esc_attr( $k ); ?>]" min="<?php echo esc_attr( $sl[1] ); ?>" max="<?php echo esc_attr( $sl[2] ); ?>" value="<?php echo esc_attr( $look[ $k ] ); ?>"><output><?php echo esc_html( $look[ $k ] ); ?>%</output></label>
				<?php endforeach; ?>
			</td></tr>
			<tr><th><?php esc_html_e( 'Colours', 'laminate-tour-dates-pro' ); ?></th><td>
				<p class="description"><?php esc_html_e( 'Each colour follows your design settings until you change it. Drag the sliders to set hue, saturation, lightness and opacity.', 'laminate-tour-dates-pro' ); ?></p>
				<div class="lamtdp-colours">
				<?php foreach ( self::colour_fields() as $k => $label ) : ?>
					<div class="lamtdp-colour" data-lamtdp-colour data-key="<?php echo esc_attr( $k ); ?>">
						<button type="button" class="lamtdp-colour__head" aria-expanded="false"><i class="lamtdp-colour__swatch"></i><span><?php echo esc_html( $label ); ?></span><em data-val></em></button>
						<input type="hidden" name="look[c][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( isset( $look['c'][ $k ] ) ? $look['c'][ $k ] : '' ); ?>">
						<div class="lamtdp-colour__panel" hidden></div>
					</div>
				<?php endforeach; ?>
				</div>
			</td></tr>
			<tr><th><?php esc_html_e( 'Show on the map', 'laminate-tour-dates-pro' ); ?></th><td class="lamtdp-parts">
				<?php foreach ( self::parts() as $k => $label ) : ?>
					<label class="lamtdp-switch"><input type="checkbox" name="look[on][]" value="<?php echo esc_attr( $k ); ?>" <?php checked( ! in_array( $k, $look['off'], true ) ); ?>><i aria-hidden="true"></i><span><?php echo esc_html( $label ); ?></span></label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'A number with nothing to count, like 0 dates in a country, is always hidden.', 'laminate-tour-dates-pro' ); ?></p>
			</td></tr>
		</table>
		</div>
		<?php
	}

	/**
	 * Tour map settings, with a live preview.
	 */
	public static function page() {
		$set = self::settings();
		LAMTD_Render::enqueue();
		self::register_assets();
		wp_enqueue_style( 'lamtdp-map' );
		wp_enqueue_script( 'lamtdp-map' );
		wp_enqueue_style( 'lamtdp-area-picker', LAMTDP_URL . 'assets/css/area-picker.css', array(), LAMTDP_VERSION );
		wp_enqueue_script( 'lamtdp-area-picker', LAMTDP_URL . 'assets/js/area-picker.js', array(), LAMTDP_VERSION, true );
		wp_enqueue_style( 'lamtdp-map-look', LAMTDP_URL . 'assets/css/map-look.css', array(), LAMTDP_VERSION );
		wp_enqueue_script( 'lamtdp-map-look', LAMTDP_URL . 'assets/js/map-look.js', array( 'lamtdp-map' ), LAMTDP_VERSION, true );
		$picker  = array(
			'search'    => __( 'Search countries and continents', 'laminate-tour-dates-pro' ),
			'close'     => __( 'Close', 'laminate-tour-dates-pro' ),
			'regions'   => __( 'World and continents', 'laminate-tour-dates-pro' ),
			'countries' => __( 'Countries', 'laminate-tour-dates-pro' ),
			'none'      => __( 'No matches', 'laminate-tour-dates-pro' ),
			'world'     => __( 'World', 'laminate-tour-dates-pro' ),
			'country'   => __( 'Country', 'laminate-tour-dates-pro' ),
			'continent' => __( 'Continent', 'laminate-tour-dates-pro' ),
			'globe'     => __( '3D globe', 'laminate-tour-dates-pro' ),
		);
		$preview = self::markup( '', $set['map_area'], LAMTD_Settings::style_classes() );
		$urls    = array();
		foreach ( self::area_options() as $items ) {
			foreach ( array_keys( $items ) as $id ) {
				$urls[ $id ] = self::area_url( $id );
			}
		}
		?>
		<div class="wrap lamtdp-wrap">
			<h1><?php esc_html_e( 'Tour map', 'laminate-tour-dates-pro' ); ?></h1>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Map settings saved.', 'laminate-tour-dates-pro' ); ?></p></div>
			<?php endif; ?>
			<div class="lamtdp-map-preview">
				<?php echo $preview ? $preview : '<p>' . esc_html__( 'Add an upcoming show with a map location to see the preview.', 'laminate-tour-dates-pro' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in markup(). ?>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lamtdp_map_save">
				<?php wp_nonce_field( 'lamtdp_map_save' ); ?>
				<div class="lamtdp-card" data-lamtd-key="map" data-lamtd-tab="<?php esc_attr_e( 'On your page', 'laminate-tour-dates-pro' ); ?>">
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'Show the map', 'laminate-tour-dates-pro' ); ?></th><td><label><input type="checkbox" name="map" value="1" <?php checked( $set['map'] ); ?>> <?php esc_html_e( 'With upcoming tour lists', 'laminate-tour-dates-pro' ); ?></label>
						<label class="lamtdp-named"><b><?php esc_html_e( 'Where the map sits', 'laminate-tour-dates-pro' ); ?></b><select name="map_pos">
							<option value="above" <?php selected( $set['map_pos'], 'above' ); ?>><?php esc_html_e( 'Above the list', 'laminate-tour-dates-pro' ); ?></option>
							<option value="side" <?php selected( $set['map_pos'], 'side' ); ?>><?php esc_html_e( 'Beside the list on wide screens (stays in view as fans scroll)', 'laminate-tour-dates-pro' ); ?></option>
							<option value="below" <?php selected( $set['map_pos'], 'below' ); ?>><?php esc_html_e( 'Below the list', 'laminate-tour-dates-pro' ); ?></option>
						</select></label>
						<em><?php esc_html_e( 'One list: [laminate_tour_dates map_pos="side"]', 'laminate-tour-dates-pro' ); ?></em><br>
						<label><input type="checkbox" name="map_rows" value="1" <?php checked( $set['map_rows'] ); ?>> <?php esc_html_e( 'Fans can open a date in the list to see its own map underneath', 'laminate-tour-dates-pro' ); ?></label><br>
						<label><input type="checkbox" name="map_top" value="1" <?php checked( $set['map_top'] ); ?>> <?php esc_html_e( 'Back to top button: glides up to the map, lighting up each date on the way', 'laminate-tour-dates-pro' ); ?></label>
						<p class="description"><?php esc_html_e( 'On computers, pointing at a date in the list also turns the map to it.', 'laminate-tour-dates-pro' ); ?></p></td></tr>
					<tr><th><label for="lamtdp-area"><?php esc_html_e( 'Map area', 'laminate-tour-dates-pro' ); ?></label></th><td>
						<select id="lamtdp-area" name="map_area" data-lamtdp-areas data-labels="<?php echo esc_attr( wp_json_encode( $picker ) ); ?>" data-urls="<?php echo esc_attr( wp_json_encode( $urls ) ); ?>">
							<?php foreach ( self::area_options() as $group => $items ) : ?>
								<optgroup label="<?php echo esc_attr( $group ); ?>">
									<?php foreach ( $items as $id => $label ) : ?>
										<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $set['map_area'], $id ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'The world shows as a 3D globe. A continent or a single country shows on its own, tilted in 3D, with nothing else around it. You can set a different area on one list with [laminate_tour_dates map_area="GB"] or map_area="europe", or in the block settings.', 'laminate-tour-dates-pro' ); ?></p>
					</td></tr>
					<tr><th><?php esc_html_e( 'Distance', 'laminate-tour-dates-pro' ); ?></th><td><label><input type="radio" name="map_unit" value="km" <?php checked( 'km', $set['map_unit'] ); ?>> <?php esc_html_e( 'Kilometres', 'laminate-tour-dates-pro' ); ?></label> &nbsp; <label><input type="radio" name="map_unit" value="mi" <?php checked( 'mi', $set['map_unit'] ); ?>> <?php esc_html_e( 'Miles', 'laminate-tour-dates-pro' ); ?></label><p class="description"><?php esc_html_e( 'The map shows how far the tour travels between the dates on it.', 'laminate-tour-dates-pro' ); ?></p></td></tr>
				</table>
				</div>
				<div class="lamtdp-card" data-lamtd-key="streets" data-lamtd-tab="<?php esc_attr_e( 'Street map', 'laminate-tour-dates-pro' ); ?>">
				<table class="form-table" role="presentation">
					<?php $tiles = self::tiles(); ?>
					<tr><th><label for="lamtdp-tiles"><?php esc_html_e( 'Street map', 'laminate-tour-dates-pro' ); ?></label></th><td>
						<select id="lamtdp-tiles" name="tiles[provider]">
							<?php foreach ( self::tile_providers() as $id => $label ) : ?>
								<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $tiles['provider'], $id ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Fans can keep zooming into a date\'s own map until they see the streets around the venue. Map pictures load from the provider you pick, which sees the fan\'s IP address, so mention it in your privacy policy. OpenStreetMap is free for light use; for a busy site pick CARTO, Mapbox or your own tile service.', 'laminate-tour-dates-pro' ); ?></p>
						<p><label><?php esc_html_e( 'Mapbox access token', 'laminate-tour-dates-pro' ); ?><br><input type="text" class="regular-text" name="tiles[key]" value="<?php echo esc_attr( $tiles['key'] ); ?>" autocomplete="off"></label><br>
						<label><?php esc_html_e( 'Mapbox style (optional, e.g. mapbox/dark-v11)', 'laminate-tour-dates-pro' ); ?><br><input type="text" class="regular-text" name="tiles[style]" value="<?php echo esc_attr( $tiles['style'] ); ?>"></label></p>
						<p><label><?php esc_html_e( 'Custom tile address, with {z}, {x} and {y}', 'laminate-tour-dates-pro' ); ?><br><input type="url" class="large-text" name="tiles[url]" value="<?php echo esc_attr( $tiles['url'] ); ?>" placeholder="https://tiles.example.com/{z}/{x}/{y}.png"></label><br>
						<label><?php esc_html_e( 'Credit line for the custom tiles', 'laminate-tour-dates-pro' ); ?><br><input type="text" class="regular-text" name="tiles[attr]" value="<?php echo esc_attr( $tiles['attr'] ); ?>"></label></p>
						<p><label><input type="checkbox" name="tiles[tint]" value="1" <?php checked( $tiles['tint'] ); ?>> <?php esc_html_e( 'Tint OpenStreetMap and custom tiles to match your colours', 'laminate-tour-dates-pro' ); ?></label></p>
					</td></tr>
				</table>
				</div>
				<?php self::look_fields( self::look() ); ?>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
		wp_add_inline_script( 'lamtdp-map', "document.getElementById('lamtdp-area').addEventListener('change',function(){var u=JSON.parse(this.getAttribute('data-urls'))[this.value],o=document.querySelector('.lamtdp-map-preview [data-lamtdp-map]');if(!u||!o){return;}var n=document.createElement('div');n.className=o.className.replace(/\\bis-[a-z-]+/g,'');['data-lamtdp-map','data-pins','data-labels','data-look','data-land','data-tiles','style','role','aria-label'].forEach(function(a){if(o.hasAttribute(a)){n.setAttribute(a,o.getAttribute(a));}});n.setAttribute('data-world',u);n.innerHTML='<div class=\"lamtdp-map__stage\" data-stage></div>';o.parentNode.replaceChild(n,o);if(window.lamtdpMapBoot){window.lamtdpMapBoot();}});" );
	}
}
