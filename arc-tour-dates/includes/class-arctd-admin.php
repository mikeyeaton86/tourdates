<?php
/**
 * Admin screens: show fields, tour fields, list columns, settings, Pro page and the badge notice.
 *
 * @package ArcTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class ARCTD_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . ARCTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_' . ARCTD_Post_Types::SHOW . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . ARCTD_Post_Types::SHOW . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'manage_edit-' . ARCTD_Post_Types::SHOW . '_sortable_columns', array( __CLASS__, 'sortable' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'admin_order' ) );
		add_action( ARCTD_Post_Types::TOUR . '_add_form_fields', array( __CLASS__, 'tour_add_fields' ) );
		add_action( ARCTD_Post_Types::TOUR . '_edit_form_fields', array( __CLASS__, 'tour_edit_fields' ) );
		add_action( 'created_' . ARCTD_Post_Types::TOUR, array( __CLASS__, 'tour_save' ) );
		add_action( 'edited_' . ARCTD_Post_Types::TOUR, array( __CLASS__, 'tour_save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'badge_notice' ) );
		add_action( 'admin_post_arctd_badge', array( __CLASS__, 'badge_answer' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ARCTD_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'upload_mimes', array( __CLASS__, 'font_mimes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'font_filetype' ), 10, 3 );
	}

	/**
	 * Font file types admins can upload, for custom fonts.
	 *
	 * @return array
	 */
	private static function font_types() {
		return array(
			'woff2' => 'font/woff2',
			'woff'  => 'font/woff',
			'ttf'   => 'font/ttf',
			'otf'   => 'font/otf',
		);
	}

	/**
	 * Let admins upload font files.
	 *
	 * @param array $mimes Allowed types.
	 * @return array
	 */
	public static function font_mimes( $mimes ) {
		if ( current_user_can( 'manage_options' ) ) {
			$mimes = array_merge( $mimes, self::font_types() );
		}
		return $mimes;
	}

	/**
	 * Servers report font files under several MIME types, so trust the extension for admins.
	 *
	 * @param array  $data     File data.
	 * @param string $file     Path.
	 * @param string $filename File name.
	 * @return array
	 */
	public static function font_filetype( $data, $file, $filename ) {
		$ext   = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		$types = self::font_types();
		if ( empty( $data['ext'] ) && isset( $types[ $ext ] ) && current_user_can( 'manage_options' ) ) {
			$data['ext']  = $ext;
			$data['type'] = $types[ $ext ];
		}
		return $data;
	}

	/**
	 * Admin CSS on Arc screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( $screen && ( in_array( $screen->post_type, array( ARCTD_Post_Types::SHOW, ARCTD_Merch::TYPE ), true ) || false !== strpos( $hook, 'arctd' ) ) ) {
			wp_enqueue_style( 'arctd-admin', ARCTD_URL . 'assets/css/admin.css', array(), ARCTD_VERSION );
			wp_enqueue_style( 'wp-color-picker' );
			$is_settings = false !== strpos( $hook, 'arctd-settings' );
			if ( $is_settings || ( ARCTD_Post_Types::SHOW === $screen->post_type && 'post' === $screen->base ) ) {
				wp_enqueue_media();
			}
			wp_enqueue_script( 'arctd-admin', ARCTD_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), ARCTD_VERSION, true );
			if ( $is_settings ) {
				wp_enqueue_style( 'arctd', ARCTD_URL . 'assets/css/arc.css', array(), ARCTD_VERSION );
				$palettes = array();
				foreach ( array_keys( ARCTD_Settings::presets() ) as $key ) {
					$palettes[ $key ] = ARCTD_Settings::palette( $key, array() );
				}
				wp_localize_script( 'arctd-admin', 'arctdAdmin', array( 'palettes' => $palettes ) );
			}
		}
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . ARCTD_Post_Types::SHOW . '&page=arctd-settings' ) ) . '">' . esc_html__( 'Settings', 'arc-tour-dates' ) . '</a>' );
		return $links;
	}

	/**
	 * Meta boxes.
	 */
	public static function meta_boxes() {
		add_meta_box( 'arctd_details', __( 'Show details', 'arc-tour-dates' ), array( __CLASS__, 'box_details' ), ARCTD_Post_Types::SHOW, 'normal', 'high' );
		add_meta_box( 'arctd_tour', __( 'Tour', 'arc-tour-dates' ), array( __CLASS__, 'box_tour' ), ARCTD_Post_Types::SHOW, 'side' );
		add_meta_box( 'arctd_setlist', __( 'Set list (after the show)', 'arc-tour-dates' ), array( __CLASS__, 'box_setlist' ), ARCTD_Post_Types::SHOW, 'normal' );
		add_meta_box( 'arctd_gallery', __( 'Photos (after the show)', 'arc-tour-dates' ), array( __CLASS__, 'box_gallery' ), ARCTD_Post_Types::SHOW, 'normal' );
	}

	/**
	 * Read a field for the form.
	 *
	 * @param int    $id  Post ID.
	 * @param string $key Field.
	 * @return mixed
	 */
	private static function v( $id, $key ) {
		return get_post_meta( $id, '_arctd_' . $key, true );
	}

	/**
	 * Select options helper.
	 *
	 * @param array  $opts    value => label.
	 * @param string $current Current value.
	 */
	private static function options( $opts, $current ) {
		foreach ( $opts as $val => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $val ), selected( (string) $current, (string) $val, false ), esc_html( $label ) );
		}
	}

	/**
	 * Main details box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_details( $post ) {
		wp_nonce_field( 'arctd_save', 'arctd_nonce' );
		$id   = $post->ID;
		$type = self::v( $id, 'type' ) ? self::v( $id, 'type' ) : 'show';
		$acc  = (array) self::v( $id, 'access' );
		?>
		<p class="arctd-hint"><?php esc_html_e( 'The title is the venue or festival name, for example "Wembley Stadium" or "Glastonbury Festival".', 'arc-tour-dates' ); ?></p>
		<div class="arctd-grid">
			<label><span><?php esc_html_e( 'Type', 'arc-tour-dates' ); ?></span>
				<select name="arctd[type]" data-arctd-type>
					<?php
					self::options(
						array(
							'show'     => __( 'Show', 'arc-tour-dates' ),
							'festival' => __( 'Festival appearance', 'arc-tour-dates' ),
						),
						$type
					);
					?>
				</select></label>
			<label><span><?php esc_html_e( 'Date', 'arc-tour-dates' ); ?> <em><?php esc_html_e( '(first day for festivals)', 'arc-tour-dates' ); ?></em></span><input type="date" name="arctd[date]" value="<?php echo esc_attr( self::v( $id, 'date' ) ); ?>" required></label>
			<label class="arctd-fest"><span><?php esc_html_e( 'Last day', 'arc-tour-dates' ); ?></span><input type="date" name="arctd[end_date]" value="<?php echo esc_attr( self::v( $id, 'end_date' ) ); ?>"></label>
			<label class="arctd-fest"><span><?php esc_html_e( 'The day you play', 'arc-tour-dates' ); ?></span><input type="date" name="arctd[play_date]" value="<?php echo esc_attr( self::v( $id, 'play_date' ) ); ?>"></label>
			<label class="arctd-fest"><span><?php esc_html_e( 'Stage', 'arc-tour-dates' ); ?></span><input type="text" name="arctd[stage]" value="<?php echo esc_attr( self::v( $id, 'stage' ) ); ?>" placeholder="<?php esc_attr_e( 'Main stage', 'arc-tour-dates' ); ?>"></label>
			<label class="arctd-show"><span><?php esc_html_e( 'Doors', 'arc-tour-dates' ); ?></span><input type="time" name="arctd[doors]" value="<?php echo esc_attr( self::v( $id, 'doors' ) ); ?>"></label>
			<label><span><?php esc_html_e( 'Show time', 'arc-tour-dates' ); ?> <em class="arctd-fest"><?php esc_html_e( '(leave empty for "Set time TBA")', 'arc-tour-dates' ); ?></em></span><input type="time" name="arctd[time]" value="<?php echo esc_attr( self::v( $id, 'time' ) ); ?>"></label>
			<label><span><?php esc_html_e( 'City', 'arc-tour-dates' ); ?></span><input type="text" name="arctd[city]" value="<?php echo esc_attr( self::v( $id, 'city' ) ); ?>" placeholder="London"></label>
			<label><span><?php esc_html_e( 'Country', 'arc-tour-dates' ); ?></span><input type="text" name="arctd[country]" value="<?php echo esc_attr( self::v( $id, 'country' ) ); ?>" placeholder="UK"></label>
			<label><span><?php esc_html_e( 'Region', 'arc-tour-dates' ); ?></span>
				<select name="arctd[region]"><?php self::options( array( '' => '—' ) + ARCTD_Show::regions(), self::v( $id, 'region' ) ); ?></select></label>
			<label><span><?php esc_html_e( 'Tickets', 'arc-tour-dates' ); ?></span>
				<select name="arctd[status]"><?php self::options( ARCTD_Show::statuses(), self::v( $id, 'status' ) ); ?></select></label>
			<label><span><?php esc_html_e( 'Tickets left (%)', 'arc-tour-dates' ); ?> <em><?php esc_html_e( 'for "Nearly sold out"', 'arc-tour-dates' ); ?></em></span><input type="number" min="0" max="100" name="arctd[left]" value="<?php echo esc_attr( self::v( $id, 'left' ) ); ?>"></label>
			<label><span><?php esc_html_e( 'On-sale date and time', 'arc-tour-dates' ); ?> <em><?php esc_html_e( 'shows a countdown', 'arc-tour-dates' ); ?></em></span><input type="datetime-local" name="arctd[onsale]" value="<?php echo esc_attr( self::v( $id, 'onsale' ) ); ?>"></label>
			<label class="arctd-wide"><span><?php esc_html_e( 'Ticket link', 'arc-tour-dates' ); ?> <em class="arctd-fest"><?php esc_html_e( '(the festival\'s own ticket page)', 'arc-tour-dates' ); ?></em></span><input type="url" name="arctd[ticket_url]" value="<?php echo esc_attr( self::v( $id, 'ticket_url' ) ); ?>" placeholder="https://"></label>
			<label class="arctd-show"><span><?php esc_html_e( 'Price text', 'arc-tour-dates' ); ?></span><input type="text" name="arctd[price]" value="<?php echo esc_attr( self::v( $id, 'price' ) ); ?>" placeholder="From £45"></label>
			<label><span><?php esc_html_e( 'Lowest price (number, for the price filter)', 'arc-tour-dates' ); ?></span><input type="number" step="0.01" min="0" name="arctd[price_from]" value="<?php echo esc_attr( self::v( $id, 'price_from' ) ); ?>"></label>
			<label><span><?php esc_html_e( 'Venue size', 'arc-tour-dates' ); ?></span>
				<select name="arctd[size]"><?php self::options( array( '' => '—' ) + ARCTD_Show::sizes(), self::v( $id, 'size' ) ); ?></select></label>
			<label><span><?php esc_html_e( 'Age', 'arc-tour-dates' ); ?></span>
				<select name="arctd[age]"><?php self::options( ARCTD_Show::ages(), self::v( $id, 'age' ) ); ?></select></label>
			<fieldset class="arctd-wide"><legend><?php esc_html_e( 'Accessibility', 'arc-tour-dates' ); ?></legend>
				<?php foreach ( ARCTD_Show::access() as $k => $label ) : ?>
					<label class="arctd-check"><input type="checkbox" name="arctd[access][]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $acc, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<label class="arctd-check arctd-wide"><input type="checkbox" name="arctd[secret]" value="1" <?php checked( (bool) self::v( $id, 'secret' ) ); ?>> <?php esc_html_e( 'Secret show: only fans with the passcode can see it', 'arc-tour-dates' ); ?></label>
		</div>
		<?php
	}

	/**
	 * Tour picker box (one tour per show).
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_tour( $post ) {
		$terms   = get_terms(
			array(
				'taxonomy'   => ARCTD_Post_Types::TOUR,
				'hide_empty' => false,
			)
		);
		$current = wp_get_object_terms( $post->ID, ARCTD_Post_Types::TOUR, array( 'fields' => 'ids' ) );
		$current = $current && ! is_wp_error( $current ) ? (int) $current[0] : 0;
		echo '<select name="arctd_tour" style="width:100%"><option value="0">' . esc_html__( 'No tour', 'arc-tour-dates' ) . '</option>';
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				printf( '<option value="%d"%s>%s</option>', (int) $t->term_id, selected( $current, (int) $t->term_id, false ), esc_html( $t->name ) );
			}
		}
		echo '</select>';
		printf( '<p><a href="%s">%s</a></p>', esc_url( admin_url( 'edit-tags.php?taxonomy=' . ARCTD_Post_Types::TOUR . '&post_type=' . ARCTD_Post_Types::SHOW ) ), esc_html__( 'Add or edit tours', 'arc-tour-dates' ) );
	}

	/**
	 * Set list box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_setlist( $post ) {
		echo '<p class="arctd-hint">' . esc_html__( 'One song per line. Add a line with "Encore" before the encore songs.', 'arc-tour-dates' ) . '</p>';
		printf( '<textarea name="arctd[setlist]" rows="8" style="width:100%%">%s</textarea>', esc_textarea( self::v( $post->ID, 'setlist' ) ) );
		printf( '<p><label><strong>%s</strong><br><input type="url" name="arctd[playlist]" value="%s" placeholder="https://open.spotify.com/playlist/..." style="width:100%%"></label></p>', esc_html__( 'Playlist link (Spotify, Apple Music…)', 'arc-tour-dates' ), esc_attr( self::v( $post->ID, 'playlist' ) ) );
	}

	/**
	 * Photo gallery box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_gallery( $post ) {
		$ids = array_filter( array_map( 'absint', explode( ',', (string) self::v( $post->ID, 'gallery' ) ) ) );
		echo '<p class="arctd-hint">' . esc_html__( 'Photos from the night, shown on the show page once it has passed. The image caption is used as the photo credit.', 'arc-tour-dates' ) . '</p>';
		echo '<ul class="arctd-thumbs" data-arctd-thumbs>';
		foreach ( $ids as $id ) {
			echo '<li data-id="' . (int) $id . '">' . wp_get_attachment_image( $id, 'thumbnail' ) . '<button type="button" class="arctd-thumb-x" aria-label="' . esc_attr__( 'Remove photo', 'arc-tour-dates' ) . '">×</button></li>';
		}
		echo '</ul>';
		printf( '<input type="hidden" name="arctd[gallery]" value="%s" data-arctd-gallery>', esc_attr( implode( ',', $ids ) ) );
		printf( '<p><button type="button" class="button" data-arctd-addphotos data-title="%s" data-button="%s">%s</button></p>', esc_attr__( 'Photos from the night', 'arc-tour-dates' ), esc_attr__( 'Add to show', 'arc-tour-dates' ), esc_html__( 'Add photos', 'arc-tour-dates' ) );
	}

	/**
	 * Save fields.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['arctd_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['arctd_nonce'] ) ), 'arctd_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['arctd'] ) && is_array( $_POST['arctd'] ) ? wp_unslash( $_POST['arctd'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		foreach ( ARCTD_Post_Types::fields() as $key => $type ) {
			$raw = isset( $in[ $key ] ) ? $in[ $key ] : ( 'bool' === $type ? '' : ( 0 === strpos( $type, 'list' ) ? array() : '' ) );
			update_post_meta( $post_id, '_arctd_' . $key, ARCTD_Post_Types::sanitize( $raw, $type ) );
		}
		if ( isset( $_POST['arctd_tour'] ) ) {
			$tour = absint( $_POST['arctd_tour'] );
			wp_set_object_terms( $post_id, $tour ? array( $tour ) : array(), ARCTD_Post_Types::TOUR );
		}
	}

	/**
	 * List table columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $label ) {
			if ( 'date' === $k ) {
				continue;
			}
			$new[ $k ] = $label;
			if ( 'title' === $k ) {
				$new['arctd_date']   = __( 'Show date', 'arc-tour-dates' );
				$new['arctd_city']   = __( 'City', 'arc-tour-dates' );
				$new['arctd_status'] = __( 'Tickets', 'arc-tour-dates' );
				$new['arctd_going']  = __( 'Going', 'arc-tour-dates' );
			}
		}
		return $new;
	}

	/**
	 * Column content.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Post ID.
	 */
	public static function column( $col, $post_id ) {
		$s = ARCTD_Show::get( $post_id );
		switch ( $col ) {
			case 'arctd_date':
				echo esc_html( $s['date'] ? date_i18n( get_option( 'date_format' ), ARCTD_Show::ts( $s['date'] ) ) : '—' );
				if ( 'festival' === $s['type'] ) {
					echo ' <span class="arctd-pill">' . esc_html__( 'Festival', 'arc-tour-dates' ) . '</span>';
				}
				if ( $s['secret'] ) {
					echo ' <span class="arctd-pill">' . esc_html__( 'Secret', 'arc-tour-dates' ) . '</span>';
				}
				break;
			case 'arctd_city':
				echo esc_html( trim( $s['city'] . ( $s['country'] ? ', ' . $s['country'] : '' ), ', ' ) );
				break;
			case 'arctd_status':
				$st = ARCTD_Show::statuses();
				echo esc_html( isset( $st[ $s['status'] ] ) ? $st[ $s['status'] ] : '' );
				break;
			case 'arctd_going':
				echo esc_html( number_format_i18n( $s['going'] ) );
				break;
		}
	}

	/**
	 * Sortable columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function sortable( $cols ) {
		$cols['arctd_date'] = 'arctd_date';
		return $cols;
	}

	/**
	 * Admin list sorted by show date (soonest first).
	 *
	 * @param WP_Query $q Query.
	 */
	public static function admin_order( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || ARCTD_Post_Types::SHOW !== $q->get( 'post_type' ) ) {
			return;
		}
		$orderby = $q->get( 'orderby' );
		if ( ! $orderby || 'arctd_date' === $orderby ) {
			$q->set( 'meta_key', '_arctd_date' );
			$q->set( 'orderby', 'meta_value' );
			if ( ! $q->get( 'order' ) || ! $orderby ) {
				$q->set( 'order', $orderby ? $q->get( 'order' ) : 'ASC' );
			}
		}
	}

	/**
	 * Tour fields on the add form.
	 */
	public static function tour_add_fields() {
		?>
		<div class="form-field"><label for="arctd_subtitle"><?php esc_html_e( 'Subtitle', 'arc-tour-dates' ); ?></label><input type="text" id="arctd_subtitle" name="arctd_subtitle" placeholder="<?php esc_attr_e( 'Stadiums 2027', 'arc-tour-dates' ); ?>"></div>
		<div class="form-field"><label for="arctd_color"><?php esc_html_e( 'Tag colour', 'arc-tour-dates' ); ?></label><input type="text" id="arctd_color" name="arctd_color" class="arctd-color" value="#FFC93C"></div>
		<?php
		wp_nonce_field( 'arctd_tour', 'arctd_tour_nonce' );
	}

	/**
	 * Tour fields on the edit form.
	 *
	 * @param WP_Term $term Term.
	 */
	public static function tour_edit_fields( $term ) {
		?>
		<tr class="form-field"><th><label for="arctd_subtitle"><?php esc_html_e( 'Subtitle', 'arc-tour-dates' ); ?></label></th><td><input type="text" id="arctd_subtitle" name="arctd_subtitle" value="<?php echo esc_attr( get_term_meta( $term->term_id, 'arctd_subtitle', true ) ); ?>"></td></tr>
		<tr class="form-field"><th><label for="arctd_color"><?php esc_html_e( 'Tag colour', 'arc-tour-dates' ); ?></label></th><td><input type="text" id="arctd_color" name="arctd_color" class="arctd-color" value="<?php echo esc_attr( get_term_meta( $term->term_id, 'arctd_color', true ) ); ?>"><?php wp_nonce_field( 'arctd_tour', 'arctd_tour_nonce' ); ?></td></tr>
		<?php
	}

	/**
	 * Save tour fields.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function tour_save( $term_id ) {
		if ( ! isset( $_POST['arctd_tour_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['arctd_tour_nonce'] ) ), 'arctd_tour' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		if ( isset( $_POST['arctd_subtitle'] ) ) {
			update_term_meta( $term_id, 'arctd_subtitle', sanitize_text_field( wp_unslash( $_POST['arctd_subtitle'] ) ) );
		}
		if ( isset( $_POST['arctd_color'] ) ) {
			update_term_meta( $term_id, 'arctd_color', (string) sanitize_hex_color( wp_unslash( $_POST['arctd_color'] ) ) );
		}
	}

	/**
	 * Submenu pages.
	 */
	public static function menu() {
		$parent = 'edit.php?post_type=' . ARCTD_Post_Types::SHOW;
		add_submenu_page( $parent, __( 'Arc settings', 'arc-tour-dates' ), __( 'Settings', 'arc-tour-dates' ), 'manage_options', 'arctd-settings', array( __CLASS__, 'settings_page' ) );
		if ( ! has_action( 'arctd_pro_loaded' ) ) {
			add_submenu_page( $parent, __( 'Arc Pro', 'arc-tour-dates' ), __( 'Upgrade to Pro', 'arc-tour-dates' ), 'manage_options', 'arctd-pro', array( __CLASS__, 'pro_page' ) );
		}
	}

	/**
	 * Settings page.
	 */
	public static function settings_page() {
		$s       = ARCTD_Settings::get();
		$name    = ARCTD_Settings::OPTION;
		$presets = ARCTD_Settings::presets();
		$pal     = ARCTD_Settings::palette();
		$style   = wp_parse_args( (array) $s['style'], ARCTD_Settings::style_defaults() );
		$fonts   = array(
			'head' => __( 'Headlines', 'arc-tour-dates' ),
			'body' => __( 'Text', 'arc-tour-dates' ),
			'btn'  => __( 'Buttons', 'arc-tour-dates' ),
		);
		$sizes   = array(
			'size_venue' => array( __( 'Venue name size', 'arc-tour-dates' ), 14, 48 ),
			'size_date'  => array( __( 'Date number size', 'arc-tour-dates' ), 20, 72 ),
			'size_body'  => array( __( 'Text size', 'arc-tour-dates' ), 12, 22 ),
		);
		?>
		<div class="wrap arctd-wrap">
			<h1><?php esc_html_e( 'Arc settings', 'arc-tour-dates' ); ?></h1>
			<p>
			<?php
				/* translators: %s: shortcode */
				printf( esc_html__( 'Add the tour list to any page with the Arc tour dates block, or the shortcode %s.', 'arc-tour-dates' ), '<code>[arc_tour_dates]</code>' );
			?>
			</p>
			<form method="post" action="options.php" class="arctd-settings" data-arctd-settings>
				<?php settings_fields( 'arctd_settings_group' ); ?>
				<div class="arctd-split">
				<div class="arctd-split__form">
				<h2><?php esc_html_e( 'Look', 'arc-tour-dates' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="arctd-artist"><?php esc_html_e( 'Artist name', 'arc-tour-dates' ); ?></label></th><td><input id="arctd-artist" class="regular-text" name="<?php echo esc_attr( $name ); ?>[artist]" value="<?php echo esc_attr( $s['artist'] ); ?>"><p class="description"><?php esc_html_e( 'Used in show pages and Google event data.', 'arc-tour-dates' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Preset', 'arc-tour-dates' ); ?></th><td class="arctd-presets">
						<?php foreach ( $presets as $key => $p ) : ?>
							<label class="arctd-preset"><input type="radio" name="<?php echo esc_attr( $name ); ?>[preset]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $s['preset'], $key ); ?>><span style="background:<?php echo esc_attr( $p['bg'] ); ?>;color:<?php echo esc_attr( $p['text'] ); ?>"><i style="background:linear-gradient(90deg,<?php echo esc_attr( $p['grad1'] . ',' . $p['grad2'] . ',' . $p['grad3'] . ',' . $p['grad4'] ); ?>)"></i><?php echo esc_html( $p['label'] ); ?></span></label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'A preset is a starting point. Every colour, font and button below can be changed.', 'arc-tour-dates' ); ?></p>
					</td></tr>
				</table>

				<h2><?php esc_html_e( 'Colours', 'arc-tour-dates' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Leave a colour empty to follow the preset.', 'arc-tour-dates' ); ?> <button type="button" class="button-link" data-arctd-reset><?php esc_html_e( 'Clear all my colours', 'arc-tour-dates' ); ?></button></p>
				<?php foreach ( ARCTD_Settings::color_groups() as $group => $keys ) : ?>
					<details class="arctd-group" open><summary><?php echo esc_html( $group ); ?></summary>
						<div class="arctd-colors">
						<?php
						foreach ( $keys as $k => $label ) :
							$val = isset( $s['colors'][ $k ] ) ? $s['colors'][ $k ] : '';
							?>
							<label class="arctd-colorrow"><span><?php echo esc_html( $label ); ?></span> <input type="text" class="arctd-color" data-key="<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $name ); ?>[colors][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $val ); ?>" data-default-color="<?php echo esc_attr( $pal[ $k ] ); ?>"></label>
						<?php endforeach; ?>
						</div>
					</details>
				<?php endforeach; ?>

				<h2><?php esc_html_e( 'Fonts', 'arc-tour-dates' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( $fonts as $k => $label ) : ?>
						<tr><th><label for="arctd-font-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></label></th><td>
							<input id="arctd-font-<?php echo esc_attr( $k ); ?>" data-font="<?php echo esc_attr( $k ); ?>" class="regular-text" name="<?php echo esc_attr( $name ); ?>[font_<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $s[ 'font_' . $k ] ); ?>" placeholder="<?php echo 'head' === $k ? 'Inter Tight' : 'Inter'; ?>">
							<p class="arctd-fontfile">
								<input type="url" class="regular-text" data-fontfile="<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $name ); ?>[font_files][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( isset( $s['font_files'][ $k ] ) ? $s['font_files'][ $k ] : '' ); ?>" placeholder="<?php esc_attr_e( 'Font file URL (optional)', 'arc-tour-dates' ); ?>">
								<button type="button" class="button" data-arctd-fontupload="<?php echo esc_attr( $k ); ?>" data-title="<?php esc_attr_e( 'Choose a font file', 'arc-tour-dates' ); ?>" data-button="<?php esc_attr_e( 'Use this font', 'arc-tour-dates' ); ?>"><?php esc_html_e( 'Upload font', 'arc-tour-dates' ); ?></button>
							</p>
						</td></tr>
					<?php endforeach; ?>
					<tr><th></th><td>
						<p class="description"><?php esc_html_e( 'Empty uses your theme\'s fonts. To use your own font, give it a name above and upload a .woff2, .woff, .ttf or .otf file. Otherwise type a font your theme already loads, or turn on Google Fonts.', 'arc-tour-dates' ); ?></p>
						<p><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[google_fonts]" value="1" <?php checked( $s['google_fonts'] ); ?>> <?php esc_html_e( 'Load fonts without an uploaded file from Google Fonts', 'arc-tour-dates' ); ?></label></p>
						<p class="description"><?php esc_html_e( 'This sends visitors\' IP addresses to Google when the tour list loads. Mention it in your privacy policy.', 'arc-tour-dates' ); ?></p>
					</td></tr>
					<?php foreach ( $sizes as $k => $sz ) : ?>
						<tr><th><label for="arctd-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $sz[0] ); ?></label></th><td><input type="number" id="arctd-<?php echo esc_attr( $k ); ?>" class="small-text" data-style="<?php echo esc_attr( $k ); ?>" min="<?php echo esc_attr( $sz[1] ); ?>" max="<?php echo esc_attr( $sz[2] ); ?>" name="<?php echo esc_attr( $name ); ?>[style][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $style[ $k ] ); ?>"> px</td></tr>
					<?php endforeach; ?>
				</table>

				<h2><?php esc_html_e( 'Buttons, badges and headlines', 'arc-tour-dates' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php foreach ( ARCTD_Settings::style_options() as $k => $opt ) : ?>
						<tr><th><label for="arctd-st-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $opt[0] ); ?></label></th><td>
							<select id="arctd-st-<?php echo esc_attr( $k ); ?>" data-style="<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $name ); ?>[style][<?php echo esc_attr( $k ); ?>]">
								<?php foreach ( $opt[1] as $v => $l ) : ?>
									<option value="<?php echo esc_attr( $v ); ?>" <?php selected( (string) $style[ $k ], (string) $v ); ?>><?php echo esc_html( $l ); ?></option>
								<?php endforeach; ?>
							</select>
						</td></tr>
					<?php endforeach; ?>
					<tr><th><?php esc_html_e( 'Sold out style', 'arc-tour-dates' ); ?></th><td>
						<label><input type="radio" data-soldout name="<?php echo esc_attr( $name ); ?>[soldout]" value="stamp" <?php checked( $s['soldout'], 'stamp' ); ?>> <?php esc_html_e( 'Bold stamp', 'arc-tour-dates' ); ?></label>&nbsp;&nbsp;
						<label><input type="radio" data-soldout name="<?php echo esc_attr( $name ); ?>[soldout]" value="badge" <?php checked( $s['soldout'], 'badge' ); ?>> <?php esc_html_e( 'Quiet badge', 'arc-tour-dates' ); ?></label>
					</td></tr>
					<tr><th><label for="arctd-cur"><?php esc_html_e( 'Currency for the price filter', 'arc-tour-dates' ); ?></label></th><td><input id="arctd-cur" class="small-text" name="<?php echo esc_attr( $name ); ?>[currency]" value="<?php echo esc_attr( $s['currency'] ); ?>"></td></tr>
				</table>

				<h2><?php esc_html_e( 'Fans', 'arc-tour-dates' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="arctd-pass"><?php esc_html_e( 'Passcode for secret shows', 'arc-tour-dates' ); ?></label></th><td><input id="arctd-pass" class="regular-text" name="<?php echo esc_attr( $name ); ?>[passcode]" value="<?php echo esc_attr( $s['passcode'] ); ?>" autocomplete="off"><p class="description"><?php esc_html_e( 'Share it with super fans. Shows marked "Secret" appear once they enter it. Changing it locks everyone out again.', 'arc-tour-dates' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'I\'m going', 'arc-tour-dates' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[going]" value="1" <?php checked( $s['going'] ); ?>> <?php esc_html_e( 'Show an "I\'m going" button and count on show pages', 'arc-tour-dates' ); ?></label></td></tr>
					<tr><th><?php esc_html_e( 'Filters', 'arc-tour-dates' ); ?></th><td>
						<?php foreach ( ARCTD_Settings::filter_list() as $k => $label ) : ?>
							<label class="arctd-inline"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[filters][]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $s['filters'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'A filter only appears when your shows have more than one option for it.', 'arc-tour-dates' ); ?></p>
					</td></tr>
				</table>

				<h2><?php esc_html_e( 'Merch', 'arc-tour-dates' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="arctd-md"><?php esc_html_e( 'Discounts', 'arc-tour-dates' ); ?></label></th><td>
						<select id="arctd-md" name="<?php echo esc_attr( $name ); ?>[merch_discount]">
							<option value="percent" <?php selected( $s['merch_discount'], 'percent' ); ?>><?php esc_html_e( 'Show % off', 'arc-tour-dates' ); ?></option>
							<option value="amount" <?php selected( $s['merch_discount'], 'amount' ); ?>><?php esc_html_e( 'Show amount saved', 'arc-tour-dates' ); ?></option>
							<option value="off" <?php selected( $s['merch_discount'], 'off' ); ?>><?php esc_html_e( 'Only show the old price crossed out', 'arc-tour-dates' ); ?></option>
						</select>
						<p class="description">
						<?php
							/* translators: %s: shortcode */
							printf( esc_html__( 'Add merch under Arc > Merch, then show it with the Arc merch block or %s. Selling through Shopify or WooCommerce? Arc Pro syncs your store.', 'arc-tour-dates' ), '<code>[arc_merch]</code>' );
						?>
						</p>
					</td></tr>
				</table>

				<h2><?php esc_html_e( 'Branding', 'arc-tour-dates' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( '"Made with Arc" badge', 'arc-tour-dates' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[badge]" value="1" <?php checked( $s['badge'] ); ?>> <?php esc_html_e( 'Show a small "Made with Arc" badge under the tour list', 'arc-tour-dates' ); ?></label><p class="description"><?php esc_html_e( 'Off unless you switch it on. It helps other artists find Arc. Thank you!', 'arc-tour-dates' ); ?></p></td></tr>
				</table>
				<?php submit_button(); ?>
				</div>
				<aside class="arctd-split__preview" aria-label="<?php esc_attr_e( 'Preview', 'arc-tour-dates' ); ?>">
					<p class="arctd-preview-label"><?php esc_html_e( 'Live preview', 'arc-tour-dates' ); ?></p>
					<?php self::preview_sample(); ?>
				</aside>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Sample tour list for the settings preview. Static markup that uses the real front-end CSS.
	 */
	private static function preview_sample() {
		$stamp = 'stamp' === ARCTD_Settings::value( 'soldout' );
		$rows  = array(
			array( 'MAR', '14', 'Sat', 'Wembley Stadium', 'London, UK', 'on', __( 'On sale', 'arc-tour-dates' ), '' ),
			array( 'MAR', '18', 'Wed', 'Ziggo Dome', 'Amsterdam, NL', 'near', __( '12% left', 'arc-tour-dates' ), '' ),
			array( 'APR', '02', 'Thu', 'Madison Square Garden', 'New York, US', 'out', __( 'Sold out', 'arc-tour-dates' ), '' ),
			array( 'JUN', '26', 'Fri', 'Glastonbury', 'Pilton, UK · Pyramid Stage', 'pre', __( 'Pre-sale', 'arc-tour-dates' ), 'fest' ),
		);
		?>
		<style data-arctd-preview-fonts><?php echo ARCTD_Settings::font_face_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from sanitized URLs and names. ?></style>
		<div class="arctd arctd-preview <?php echo esc_attr( ARCTD_Settings::style_classes() ); ?>" data-arctd-preview style="<?php echo esc_attr( ARCTD_Settings::css_vars() ); ?>">
			<div class="arctd-chips"><button type="button" class="arctd-chip is-on"><?php esc_html_e( 'Everything', 'arc-tour-dates' ); ?></button><button type="button" class="arctd-chip"><?php esc_html_e( 'World tour', 'arc-tour-dates' ); ?></button><button type="button" class="arctd-chip"><?php esc_html_e( 'Festivals', 'arc-tour-dates' ); ?></button></div>
			<ul class="arctd-list">
				<?php foreach ( $rows as $r ) : ?>
					<li class="arctd-row<?php echo $r[7] ? ' is-fest' : ''; ?>">
						<span class="arctd-date"><span class="arctd-mon"><?php echo esc_html( $r[0] ); ?></span><span class="arctd-dnum"><?php echo esc_html( $r[1] ); ?></span><span class="arctd-dow"><?php echo esc_html( $r[2] ); ?></span></span>
						<div class="arctd-main"><h3 class="arctd-venue"><a href="#"><?php echo esc_html( $r[3] ); ?></a>
						<?php if ( $r[7] ) : ?>
							<span class="arctd-tag arctd-tag--fest"><?php esc_html_e( 'Festival', 'arc-tour-dates' ); ?></span>
						<?php elseif ( 'on' === $r[5] ) : ?>
							<span class="arctd-tag arctd-tag--secret"><?php esc_html_e( 'Secret show', 'arc-tour-dates' ); ?></span>
						<?php endif; ?>
						</h3><p class="arctd-meta"><?php echo esc_html( $r[4] ); ?></p>
						<?php if ( $r[7] ) : ?>
							<div class="arctd-days"><span class="arctd-day">Wed</span><span class="arctd-day">Thu</span><span class="arctd-day is-play">Fri</span><span class="arctd-day">Sat</span></div>
						<?php endif; ?>
						</div>
						<div class="arctd-acts">
							<?php if ( 'near' === $r[5] ) : ?>
								<span class="arctd-badge arctd-badge--near arctd-fill" style="--arctd-fill:88%"><span><?php echo esc_html( $r[6] ); ?></span></span>
							<?php else : ?>
								<span class="arctd-badge arctd-badge--<?php echo esc_attr( $r[5] ); ?><?php echo ( 'out' === $r[5] && $stamp ) ? ' arctd-stamp' : ''; ?>" <?php echo 'out' === $r[5] ? 'data-arctd-outbadge' : ''; ?>><span><?php echo esc_html( $r[6] ); ?></span></span>
							<?php endif; ?>
							<?php if ( 'out' === $r[5] ) : ?>
								<a class="arctd-btn arctd-btn--line" href="#"><?php esc_html_e( 'Details', 'arc-tour-dates' ); ?></a>
							<?php else : ?>
								<a class="arctd-btn" href="#"><?php esc_html_e( 'Tickets', 'arc-tour-dates' ); ?></a>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Arc Pro page: an advert for the Pro add-on. Contains no Pro code.
	 */
	public static function pro_page() {
		$features = array(
			__( 'Animated tour map', 'arc-tour-dates' ) => __( 'Pins, routes and Play the tour.', 'arc-tour-dates' ),
			__( 'Near me and My shows filters', 'arc-tour-dates' ) => __( 'Fans find the closest show.', 'arc-tour-dates' ),
			__( 'Alerts and email list', 'arc-tour-dates' ) => __( 'On-sale and near-you emails, with Mailchimp and Klaviyo sync.', 'arc-tour-dates' ),
			__( 'Waitlist for sold-out shows', 'arc-tour-dates' ) => __( 'Returned tickets offered in order.', 'arc-tour-dates' ),
			__( 'Super-fan tiers', 'arc-tour-dates' )   => __( 'One-time codes, verified fans and Patreon members.', 'arc-tour-dates' ),
			__( 'Bring us to your city', 'arc-tour-dates' ) => __( 'Fan votes on a demand map.', 'arc-tour-dates' ),
			__( 'Set list voting', 'arc-tour-dates' )   => __( 'Fans pick songs for upcoming shows.', 'arc-tour-dates' ),
			__( 'I was there and memories', 'arc-tour-dates' ) => __( 'Gig history and shareable fan memories.', 'arc-tour-dates' ),
			__( 'Fan photo uploads', 'arc-tour-dates' ) => __( 'Per-show uploads with an approval queue.', 'arc-tour-dates' ),
			__( 'Merch shop', 'arc-tour-dates' )        => __( 'Shopify and WooCommerce sync, with discounts.', 'arc-tour-dates' ),
			__( 'Photo share cards', 'arc-tour-dates' ) => __( 'Your live photos and logo, with no Arc mark.', 'arc-tour-dates' ),
			__( 'Fan insights', 'arc-tour-dates' )      => __( 'Where fans are, where to add a date, smart emails and promoter reports.', 'arc-tour-dates' ),
			__( 'One-click import', 'arc-tour-dates' )  => __( 'From Bandsintown, Songkick, Ticketmaster or Eventbrite.', 'arc-tour-dates' ),
			__( 'Roster mode', 'arc-tour-dates' )       => __( 'Many artists on one site.', 'arc-tour-dates' ),
		);
		?>
		<div class="wrap arctd-wrap">
			<h1><?php esc_html_e( 'Arc Pro', 'arc-tour-dates' ); ?></h1>
			<p class="arctd-lead"><?php esc_html_e( 'Pro is an add-on that sits on top of Arc. It removes all Arc branding and adds these features.', 'arc-tour-dates' ); ?></p>
			<div class="arctd-pro-grid">
				<?php foreach ( $features as $t => $d ) : ?>
					<div class="arctd-pro-card"><strong><?php echo esc_html( $t ); ?></strong><span><?php echo esc_html( $d ); ?></span></div>
				<?php endforeach; ?>
			</div>
			<p><a class="button button-primary button-hero" href="<?php echo esc_url( apply_filters( 'arctd_pro_url', 'https://codecanyon.net/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Arc Pro', 'arc-tour-dates' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * One-time, dismissible notice on Arc screens asking whether to show the badge.
	 */
	public static function badge_notice() {
		$screen = get_current_screen();
		if ( ! $screen || ARCTD_Post_Types::SHOW !== $screen->post_type || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_option( 'arctd_notice_dismissed' ) || ARCTD_Settings::value( 'badge' ) || has_action( 'arctd_pro_loaded' ) ) {
			return;
		}
		$count = wp_count_posts( ARCTD_Post_Types::SHOW );
		if ( empty( $count->publish ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=arctd_badge' ), 'arctd_badge' );
		?>
		<div class="notice notice-info arctd-notice">
			<p><strong><?php esc_html_e( 'Thanks for using Arc!', 'arc-tour-dates' ); ?></strong> <?php esc_html_e( 'Would you like to show a small "Made with Arc" badge under your tour list? It stays off unless you say yes, and it helps other artists find us.', 'arc-tour-dates' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'answer', 'yes', $url ) ); ?>"><?php esc_html_e( 'Show the badge', 'arc-tour-dates' ); ?></a> <a class="button" href="<?php echo esc_url( add_query_arg( 'answer', 'no', $url ) ); ?>"><?php esc_html_e( 'No thanks', 'arc-tour-dates' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Handle the notice answer.
	 */
	public static function badge_answer() {
		check_admin_referer( 'arctd_badge' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'arc-tour-dates' ) );
		}
		update_option( 'arctd_notice_dismissed', 1, false );
		if ( isset( $_GET['answer'] ) && 'yes' === $_GET['answer'] ) {
			$s          = ARCTD_Settings::get();
			$s['badge'] = 1;
			update_option( ARCTD_Settings::OPTION, $s );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . ARCTD_Post_Types::SHOW ) );
		exit;
	}
}
