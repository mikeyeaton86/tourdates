<?php
/**
 * Admin screens: show fields, tour fields, list columns, settings, Pro page and the badge notice.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class LAMTD_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . LAMTD_Post_Types::SHOW, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'photo_fields' ), 10, 2 );
		add_filter( 'wp_prepare_attachment_for_js', array( __CLASS__, 'photo_js' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( __CLASS__, 'photo_fields_save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_' . LAMTD_Post_Types::SHOW . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . LAMTD_Post_Types::SHOW . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'manage_edit-' . LAMTD_Post_Types::SHOW . '_sortable_columns', array( __CLASS__, 'sortable' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'admin_order' ) );
		add_action( LAMTD_Post_Types::TOUR . '_add_form_fields', array( __CLASS__, 'tour_add_fields' ) );
		add_action( LAMTD_Post_Types::TOUR . '_edit_form_fields', array( __CLASS__, 'tour_edit_fields' ) );
		add_action( 'created_' . LAMTD_Post_Types::TOUR, array( __CLASS__, 'tour_save' ) );
		add_action( 'edited_' . LAMTD_Post_Types::TOUR, array( __CLASS__, 'tour_save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LAMTD_FILE ), array( __CLASS__, 'action_links' ) );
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
	 * Admin CSS on Laminate screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( $screen && ( in_array( $screen->post_type, array( LAMTD_Post_Types::SHOW, LAMTD_Merch::TYPE ), true ) || false !== strpos( $hook, 'lamtd' ) ) ) {
			wp_enqueue_style( 'lamtd-admin', LAMTD_URL . 'assets/css/admin.css', array(), LAMTD_VERSION );
			wp_enqueue_style( 'wp-color-picker' );
			if ( LAMTD_Post_Types::SHOW === $screen->post_type && 'post' === $screen->base ) {
				wp_enqueue_media();
			}
			wp_enqueue_script( 'lamtd-admin', LAMTD_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable', 'wp-color-picker' ), LAMTD_VERSION, true );
			if ( LAMTD_Post_Types::SHOW === $screen->post_type && 'post' === $screen->base ) {
				wp_enqueue_script( 'lamtd-setlist-paste', LAMTD_URL . 'assets/js/setlist-paste.js', array(), LAMTD_VERSION, true );
				wp_localize_script(
					'lamtd-setlist-paste',
					'lamtdPaste',
					array(
						'open'        => __( 'Paste set list', 'laminate-tour-dates' ),
						'hint'        => __( 'Paste a song list copied from anywhere: your notes, a set list website, a spreadsheet or an email. Numbers, times and bullets are removed, "Encore" lines start the encore, and words in brackets become notes. Nothing is sent anywhere.', 'laminate-tour-dates' ),
						'label'       => __( 'Pasted set list', 'laminate-tour-dates' ),
						'placeholder' => __( "1. Kites (acoustic)\n2. Paper Moon 4:12\n...\nEncore:\n12. Satellite", 'laminate-tour-dates' ),
						'replace'     => __( 'Use this set list', 'laminate-tour-dates' ),
						'append'      => __( 'Add to the end', 'laminate-tour-dates' ),
						'cancel'      => __( 'Cancel', 'laminate-tour-dates' ),
						'encore'      => __( 'Encore', 'laminate-tour-dates' ),
						/* translators: 1: number of songs, 2: songs in the encore, 3: songs with notes */
						'found'       => __( '%1$s songs, %2$s in the encore, %3$s with notes. Check the list, then use it.', 'laminate-tour-dates' ),
						'confirm'     => __( 'Replace the set list that is already there?', 'laminate-tour-dates' ),
					)
				);
			}
			if ( LAMTD_Post_Types::SHOW === $screen->post_type && 'post' === $screen->base ) {
				// The notice and badge previews use the real front-end styles.
				wp_enqueue_style( 'lamtd', LAMTD_URL . 'assets/css/laminate.css', array(), LAMTD_VERSION );
				wp_add_inline_style( 'lamtd', wp_strip_all_tags( LAMTD_Settings::font_face_css() ) );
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
		array_unshift( $links, '<a href="' . esc_url( LAMTD_Backstage::url( 'prefs' ) ) . '">' . esc_html__( 'Settings', 'laminate-tour-dates' ) . '</a>' );
		return $links;
	}

	/**
	 * Meta boxes.
	 */
	public static function meta_boxes() {
		add_meta_box( 'lamtd_details', __( 'Show details', 'laminate-tour-dates' ), array( __CLASS__, 'box_details' ), LAMTD_Post_Types::SHOW, 'normal', 'high' );
		add_meta_box( 'lamtd_notice', __( 'Notice', 'laminate-tour-dates' ), array( 'LAMTD_Notices', 'box' ), LAMTD_Post_Types::SHOW, 'normal', 'high' );
		add_meta_box( 'lamtd_tour', __( 'Tour', 'laminate-tour-dates' ), array( __CLASS__, 'box_tour' ), LAMTD_Post_Types::SHOW, 'side' );
		add_meta_box( 'lamtd_running', __( 'Running order', 'laminate-tour-dates' ), array( 'LAMTD_Running', 'box' ), LAMTD_Post_Types::SHOW, 'normal' );
		add_meta_box( 'lamtd_media', __( 'Photos and video (before the show)', 'laminate-tour-dates' ), array( __CLASS__, 'box_media' ), LAMTD_Post_Types::SHOW, 'normal' );
		add_meta_box( 'lamtd_setlist', __( 'Set list (after the show)', 'laminate-tour-dates' ), array( __CLASS__, 'box_setlist' ), LAMTD_Post_Types::SHOW, 'normal' );
		add_meta_box( 'lamtd_gallery', __( 'Photos (after the show)', 'laminate-tour-dates' ), array( __CLASS__, 'box_gallery' ), LAMTD_Post_Types::SHOW, 'normal' );
	}

	/**
	 * Read a field for the form.
	 *
	 * @param int    $id  Post ID.
	 * @param string $key Field.
	 * @return mixed
	 */
	private static function v( $id, $key ) {
		return get_post_meta( $id, '_lamtd_' . $key, true );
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
		wp_nonce_field( 'lamtd_save', 'lamtd_nonce' );
		$id   = $post->ID;
		$type = self::v( $id, 'type' ) ? self::v( $id, 'type' ) : 'show';
		$acc  = (array) self::v( $id, 'access' );
		?>
		<p class="lamtd-hint"><?php esc_html_e( 'The title is the venue or festival name, for example "Wembley Stadium" or "Glastonbury Festival".', 'laminate-tour-dates' ); ?></p>
		<div class="lamtd-grid">
			<label><span><?php esc_html_e( 'Type', 'laminate-tour-dates' ); ?></span>
				<select name="lamtd[type]" data-lamtd-type>
					<?php
					self::options(
						array(
							'show'     => __( 'Show', 'laminate-tour-dates' ),
							'festival' => __( 'Festival appearance', 'laminate-tour-dates' ),
						),
						$type
					);
					?>
				</select></label>
			<label><span><?php esc_html_e( 'Date', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( '(first day for festivals)', 'laminate-tour-dates' ); ?></em></span><input type="date" name="lamtd[date]" value="<?php echo esc_attr( self::v( $id, 'date' ) ); ?>" required></label>
			<label class="lamtd-fest"><span><?php esc_html_e( 'Last day', 'laminate-tour-dates' ); ?></span><input type="date" name="lamtd[end_date]" value="<?php echo esc_attr( self::v( $id, 'end_date' ) ); ?>"></label>
			<label class="lamtd-fest"><span><?php esc_html_e( 'The day you play', 'laminate-tour-dates' ); ?></span><input type="date" name="lamtd[play_date]" value="<?php echo esc_attr( self::v( $id, 'play_date' ) ); ?>"></label>
			<div class="lamtd-fest lamtd-playmore" data-lamtd-playmore><span><?php esc_html_e( 'Other days you play', 'laminate-tour-dates' ); ?></span>
				<?php
				$more = self::v( $id, 'play_more' );
				foreach ( array_merge( is_array( $more ) ? $more : array(), array( '' ) ) as $pm ) :
					?>
					<input type="date" name="lamtd[play_more][]" value="<?php echo esc_attr( $pm ); ?>" aria-label="<?php esc_attr_e( 'Another day you play', 'laminate-tour-dates' ); ?>">
				<?php endforeach; ?>
				<button type="button" class="button-link" data-lamtd-addday><?php esc_html_e( '+ Add another day', 'laminate-tour-dates' ); ?></button>
			</div>
			<label class="lamtd-fest"><span><?php esc_html_e( 'Stage', 'laminate-tour-dates' ); ?></span><input type="text" name="lamtd[stage]" value="<?php echo esc_attr( self::v( $id, 'stage' ) ); ?>" placeholder="<?php esc_attr_e( 'Main stage', 'laminate-tour-dates' ); ?>"></label>
			<label class="lamtd-show"><span><?php esc_html_e( 'Doors', 'laminate-tour-dates' ); ?></span><input type="time" name="lamtd[doors]" value="<?php echo esc_attr( self::v( $id, 'doors' ) ); ?>"></label>
			<label><span><?php esc_html_e( 'Show time', 'laminate-tour-dates' ); ?> <em class="lamtd-fest"><?php esc_html_e( '(leave empty for "Set time TBA")', 'laminate-tour-dates' ); ?></em></span><input type="time" name="lamtd[time]" value="<?php echo esc_attr( self::v( $id, 'time' ) ); ?>"></label>
			<label><span><?php esc_html_e( 'City', 'laminate-tour-dates' ); ?></span><input type="text" name="lamtd[city]" value="<?php echo esc_attr( self::v( $id, 'city' ) ); ?>" placeholder="London"></label>
			<label><span><?php esc_html_e( 'Country', 'laminate-tour-dates' ); ?></span><input type="text" name="lamtd[country]" value="<?php echo esc_attr( self::v( $id, 'country' ) ); ?>" placeholder="UK"></label>
			<label><span><?php esc_html_e( 'Region', 'laminate-tour-dates' ); ?></span>
				<select name="lamtd[region]"><?php self::options( array( '' => '—' ) + LAMTD_Show::regions(), self::v( $id, 'region' ) ); ?></select></label>
			<label><span><?php esc_html_e( 'Tickets', 'laminate-tour-dates' ); ?></span>
				<select name="lamtd[status]"><?php self::options( LAMTD_Show::statuses(), self::v( $id, 'status' ) ); ?></select></label>
			<label><span><?php esc_html_e( 'On-sale date and time', 'laminate-tour-dates' ); ?> <em><?php esc_html_e( 'shows a countdown', 'laminate-tour-dates' ); ?></em></span><input type="datetime-local" name="lamtd[onsale]" value="<?php echo esc_attr( self::v( $id, 'onsale' ) ); ?>"></label>
			<?php LAMTD_Notices::near_fields( $id ); ?>
			<label class="lamtd-wide"><span><?php esc_html_e( 'Ticket link', 'laminate-tour-dates' ); ?> <em class="lamtd-fest"><?php esc_html_e( '(the festival\'s own ticket page)', 'laminate-tour-dates' ); ?></em></span><input type="url" name="lamtd[ticket_url]" value="<?php echo esc_attr( self::v( $id, 'ticket_url' ) ); ?>" placeholder="https://"></label>
			<?php LAMTD_Outlets::fields( $id ); ?>
			<label class="lamtd-show"><span><?php esc_html_e( 'Price text', 'laminate-tour-dates' ); ?></span><input type="text" name="lamtd[price]" value="<?php echo esc_attr( self::v( $id, 'price' ) ); ?>" placeholder="From £45"></label>
			<label><span><?php esc_html_e( 'Lowest price (number, for the price filter)', 'laminate-tour-dates' ); ?></span><input type="number" step="0.01" min="0" name="lamtd[price_from]" value="<?php echo esc_attr( self::v( $id, 'price_from' ) ); ?>"></label>
			<label><span><?php esc_html_e( 'Venue size', 'laminate-tour-dates' ); ?></span>
				<select name="lamtd[size]"><?php self::options( array( '' => '—' ) + LAMTD_Show::sizes(), self::v( $id, 'size' ) ); ?></select></label>
			<label><span><?php esc_html_e( 'Age', 'laminate-tour-dates' ); ?></span>
				<select name="lamtd[age]"><?php self::options( LAMTD_Show::ages(), self::v( $id, 'age' ) ); ?></select></label>
			<fieldset class="lamtd-wide"><legend><?php esc_html_e( 'Accessibility', 'laminate-tour-dates' ); ?></legend>
				<?php foreach ( LAMTD_Show::access() as $k => $label ) : ?>
					<label class="lamtd-check"><input type="checkbox" name="lamtd[access][]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $acc, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<label class="lamtd-check lamtd-wide"><input type="checkbox" name="lamtd[secret]" value="1" <?php checked( (bool) self::v( $id, 'secret' ) ); ?>> <?php esc_html_e( 'Secret show: only fans with the passcode can see it', 'laminate-tour-dates' ); ?></label>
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
				'taxonomy'   => LAMTD_Post_Types::TOUR,
				'hide_empty' => false,
			)
		);
		$current = wp_get_object_terms( $post->ID, LAMTD_Post_Types::TOUR, array( 'fields' => 'ids' ) );
		$current = $current && ! is_wp_error( $current ) ? (int) $current[0] : 0;
		echo '<select name="lamtd_tour" style="width:100%"><option value="0">' . esc_html__( 'No tour', 'laminate-tour-dates' ) . '</option>';
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				printf( '<option value="%d"%s>%s</option>', (int) $t->term_id, selected( $current, (int) $t->term_id, false ), esc_html( $t->name ) );
			}
		}
		echo '</select>';
		printf( '<p><a href="%s">%s</a></p>', esc_url( admin_url( 'edit-tags.php?taxonomy=' . LAMTD_Post_Types::TOUR . '&post_type=' . LAMTD_Post_Types::SHOW ) ), esc_html__( 'Add or edit tours', 'laminate-tour-dates' ) );
	}

	/**
	 * The photographer's Instagram handle, in the image details.
	 *
	 * @param array   $fields Fields.
	 * @param WP_Post $post   Attachment.
	 * @return array
	 */
	public static function photo_fields( $fields, $post ) {
		if ( ! wp_attachment_is_image( $post ) ) {
			return $fields;
		}
		$fields['lamtd_ig'] = array(
			'label' => __( 'Photographer\'s Instagram', 'laminate-tour-dates' ),
			'input' => 'text',
			'value' => self::ig( get_post_meta( $post->ID, '_lamtd_ig', true ) ),
			'helps' => __( 'Shown with the photo on show pages, such as @anaruiz.photo', 'laminate-tour-dates' ),
		);
		return $fields;
	}

	/**
	 * Save the Instagram handle.
	 *
	 * @param array $post       Attachment data.
	 * @param array $attachment Submitted fields.
	 * @return array
	 */
	public static function photo_fields_save( $post, $attachment ) {
		if ( isset( $attachment['lamtd_ig'] ) && current_user_can( 'edit_post', $post['ID'] ) ) {
			$ig = self::ig( $attachment['lamtd_ig'] );
			if ( $ig ) {
				update_post_meta( $post['ID'], '_lamtd_ig', $ig );
			} else {
				delete_post_meta( $post['ID'], '_lamtd_ig' );
			}
		}
		return $post;
	}

	/**
	 * Clean an Instagram handle: letters, numbers, dots and underscores, without the @
	 * or a pasted instagram.com address.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	public static function ig( $v ) {
		$v = trim( (string) $v );
		$v = preg_replace( '#^(https?://)?(www\.)?instagram\.com/#i', '', $v );
		$v = ltrim( strtok( $v, '/?#' ) ? strtok( $v, '/?#' ) : '', '@' );
		return substr( preg_replace( '/[^A-Za-z0-9._]/', '', $v ), 0, 30 );
	}

	/**
	 * Tell the media picker a photo's focus point, so adding it to another show keeps its crop.
	 *
	 * @param array   $data Attachment data.
	 * @param WP_Post $post Attachment.
	 * @return array
	 */
	public static function photo_js( $data, $post ) {
		$data['lamtdFocus'] = self::focus( get_post_meta( $post->ID, '_lamtd_focus', true ) );
		return $data;
	}

	/**
	 * Clean a photo's focus point: "x,y" in whole % from the left and top.
	 *
	 * @param mixed $v Value.
	 * @return string "x,y", or an empty string for the automatic crop.
	 */
	public static function focus( $v ) {
		if ( ! is_string( $v ) || ! preg_match( '/^(\d{1,3}),(\d{1,3})$/', trim( $v ), $m ) ) {
			return '';
		}
		return min( 100, (int) $m[1] ) . ',' . min( 100, (int) $m[2] );
	}

	/**
	 * Set list box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_setlist( $post ) {
		echo '<p class="lamtd-hint">' . esc_html__( 'One song per line. Add a line with "Encore" before the encore songs. To add a note, put it after a | sign, such as "Kites | Live debut".', 'laminate-tour-dates' ) . '</p>';
		printf( '<textarea name="lamtd[setlist]" rows="14" style="width:100%%">%s</textarea>', esc_textarea( self::v( $post->ID, 'setlist' ) ) );
		printf( '<p><label><strong>%s</strong><br><input type="url" name="lamtd[playlist]" value="%s" placeholder="https://open.spotify.com/playlist/..." style="width:100%%"></label></p>', esc_html__( 'Playlist link (Spotify, Apple Music…)', 'laminate-tour-dates' ), esc_attr( self::v( $post->ID, 'playlist' ) ) );
	}

	/**
	 * What fans see before the show.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_media( $post ) {
		$ids = array_filter( array_map( 'absint', explode( ',', (string) self::v( $post->ID, 'media' ) ) ) );
		echo '<p class="lamtd-hint">' . esc_html__( 'Shown on this show\'s page until it has happened. Leave these empty to use the photos and video from Backstage > Settings. Drag photos into order. Best size: 2400 × 1350 pixels, landscape.', 'laminate-tour-dates' ) . '</p>';
		echo '<ul class="lamtd-thumbs" data-lamtd-medialist>';
		foreach ( $ids as $id ) {
			echo '<li data-id="' . (int) $id . '">' . wp_get_attachment_image( $id, 'thumbnail' ) . '<button type="button" class="lamtd-thumb-x" aria-label="' . esc_attr__( 'Remove photo', 'laminate-tour-dates' ) . '">×</button></li>';
		}
		echo '</ul>';
		printf( '<input type="hidden" name="lamtd[media]" value="%s" data-lamtd-media>', esc_attr( implode( ',', $ids ) ) );
		printf( '<p><button type="button" class="button" data-lamtd-addmedia data-title="%1$s" data-remove="%2$s">%3$s</button></p>', esc_attr__( 'Photos for this show\'s page', 'laminate-tour-dates' ), esc_attr__( 'Remove photo', 'laminate-tour-dates' ), esc_html__( 'Add photos', 'laminate-tour-dates' ) );
		printf( '<p><label for="lamtd-video"><strong>%1$s</strong></label><br><input type="url" class="large-text" id="lamtd-video" name="lamtd[video]" value="%2$s" placeholder="https://"><br><span class="description">%3$s</span></p>', esc_html__( 'Video', 'laminate-tour-dates' ), esc_attr( self::v( $post->ID, 'video' ) ), esc_html__( 'A YouTube or Vimeo link, or a video file from your site.', 'laminate-tour-dates' ) );
	}

	/**
	 * Photo gallery box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_gallery( $post ) {
		$ids = array_filter( array_map( 'absint', explode( ',', (string) self::v( $post->ID, 'gallery' ) ) ) );
		echo '<p class="lamtd-hint">' . esc_html__( 'Photos from the night, shown on the show page once it has passed. Pick as many as you like at once, drag them into order (the first is shown largest), use each image\'s caption as the photo credit, and add the photographer\'s Instagram handle in the image details. Choose the layout in Settings.', 'laminate-tour-dates' ) . '</p>';
		echo '<p class="lamtd-photosize"><strong>' . esc_html__( 'Best size: 2400 × 1350 pixels, landscape (16:9).', 'laminate-tour-dates' ) . '</strong> ' . esc_html__( 'Photos fill the full width of the slideshow. Other shapes work too and are cropped to fit: anything 1600 pixels wide or more stays sharp. Phones show a taller crop, so keep faces away from the left and right edges. Press Crop on a photo to choose the part that always stays in view.', 'laminate-tour-dates' ) . '</p>';
		echo '<ul class="lamtd-thumbs" data-lamtd-thumbs>';
		foreach ( $ids as $id ) {
			$meta = wp_get_attachment_metadata( $id );
			$auto = LAMTD_Render::photo_focus( 0, isset( $meta['width'] ) ? (int) $meta['width'] : 0, isset( $meta['height'] ) ? (int) $meta['height'] : 0 );
			$crop = '';
			if ( current_user_can( 'edit_post', $id ) ) {
				$crop  = '<button type="button" class="lamtd-thumb-crop" data-src="' . esc_url( (string) wp_get_attachment_image_url( $id, 'large' ) ) . '" data-auto="' . esc_attr( $auto['x'] . ',' . $auto['y'] ) . '">' . esc_html__( 'Crop', 'laminate-tour-dates' ) . '</button>';
				$crop .= '<input type="hidden" name="lamtd_focus[' . (int) $id . ']" value="' . esc_attr( self::focus( get_post_meta( $id, '_lamtd_focus', true ) ) ) . '">';
			}
			echo '<li data-id="' . (int) $id . '">' . wp_get_attachment_image( $id, 'thumbnail' ) . $crop . '<button type="button" class="lamtd-thumb-x" aria-label="' . esc_attr__( 'Remove photo', 'laminate-tour-dates' ) . '">×</button></li>';
		}
		echo '</ul>';
		?>
		<div class="lamtd-crop" data-lamtd-crop hidden>
			<div class="lamtd-crop__pick">
				<p><strong><?php esc_html_e( 'Click the part of the photo to keep in view', 'laminate-tour-dates' ); ?></strong></p>
				<div class="lamtd-crop__photo"><img alt="" data-crop-img><button type="button" class="lamtd-crop__dot" data-crop-dot aria-label="<?php esc_attr_e( 'Focus point. Move it with the arrow keys.', 'laminate-tour-dates' ); ?>"></button></div>
			</div>
			<div class="lamtd-crop__views">
				<figure><div class="is-wide"><img alt="" data-crop-view></div><figcaption><?php esc_html_e( 'Computers and tablets', 'laminate-tour-dates' ); ?></figcaption></figure>
				<figure><div class="is-phone"><img alt="" data-crop-view></div><figcaption><?php esc_html_e( 'Phones', 'laminate-tour-dates' ); ?></figcaption></figure>
			</div>
			<p class="lamtd-crop__acts"><button type="button" class="button button-primary" data-crop-done><?php esc_html_e( 'Done', 'laminate-tour-dates' ); ?></button> <button type="button" class="button" data-crop-auto><?php esc_html_e( 'Back to automatic', 'laminate-tour-dates' ); ?></button> <span class="description"><?php esc_html_e( 'Saved when you update the show.', 'laminate-tour-dates' ); ?></span></p>
		</div>
		<?php
		printf( '<input type="hidden" name="lamtd[gallery]" value="%s" data-lamtd-gallery>', esc_attr( implode( ',', $ids ) ) );
		printf( '<p><button type="button" class="button" data-lamtd-addphotos data-title="%s" data-button="%s" data-crop="%s">%s</button></p>', esc_attr__( 'Photos from the night (best size: 2400 × 1350 pixels, landscape)', 'laminate-tour-dates' ), esc_attr__( 'Add to show', 'laminate-tour-dates' ), esc_attr__( 'Crop', 'laminate-tour-dates' ), esc_html__( 'Add photos', 'laminate-tour-dates' ) );
	}

	/**
	 * Save fields.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['lamtd_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lamtd_nonce'] ) ), 'lamtd_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['lamtd'] ) && is_array( $_POST['lamtd'] ) ? wp_unslash( $_POST['lamtd'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		foreach ( LAMTD_Post_Types::fields() as $key => $type ) {
			$raw = isset( $in[ $key ] ) ? $in[ $key ] : ( 'bool' === $type ? '' : ( 0 === strpos( $type, 'list' ) ? array() : '' ) );
			update_post_meta( $post_id, '_lamtd_' . $key, LAMTD_Post_Types::sanitize( $raw, $type ) );
		}
		$focus = isset( $_POST['lamtd_focus'] ) && is_array( $_POST['lamtd_focus'] ) ? map_deep( wp_unslash( $_POST['lamtd_focus'] ), 'sanitize_text_field' ) : array();
		foreach ( $focus as $id => $v ) {
			$id = absint( $id );
			if ( ! $id || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$v = self::focus( $v );
			if ( '' !== $v ) {
				update_post_meta( $id, '_lamtd_focus', $v );
			} else {
				delete_post_meta( $id, '_lamtd_focus' );
			}
		}
		if ( isset( $_POST['lamtd_tour'] ) ) {
			$tour = absint( $_POST['lamtd_tour'] );
			wp_set_object_terms( $post_id, $tour ? array( $tour ) : array(), LAMTD_Post_Types::TOUR );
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
				$new['lamtd_date']   = __( 'Show date', 'laminate-tour-dates' );
				$new['lamtd_city']   = __( 'City', 'laminate-tour-dates' );
				$new['lamtd_status'] = __( 'Tickets', 'laminate-tour-dates' );
				$new['lamtd_going']  = __( 'Going', 'laminate-tour-dates' );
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
		$s = LAMTD_Show::get( $post_id );
		switch ( $col ) {
			case 'lamtd_date':
				echo esc_html( $s['date'] ? wp_date( get_option( 'date_format' ), LAMTD_Show::ts( $s['date'] ) ) : '—' );
				if ( 'festival' === $s['type'] ) {
					echo ' <span class="lamtd-pill">' . esc_html__( 'Festival', 'laminate-tour-dates' ) . '</span>';
				}
				if ( $s['secret'] ) {
					echo ' <span class="lamtd-pill">' . esc_html__( 'Secret', 'laminate-tour-dates' ) . '</span>';
				}
				break;
			case 'lamtd_city':
				echo esc_html( LAMTD_Show::place( $s ) );
				break;
			case 'lamtd_status':
				$st = LAMTD_Show::statuses();
				echo esc_html( isset( $st[ $s['status'] ] ) ? $st[ $s['status'] ] : '' );
				if ( 'near' === $s['status'] && 'text' === $s['near_mode'] && '' !== $s['near_text'] ) {
					echo ' · ' . esc_html( $s['near_text'] );
				}
				$n = 'cancelled' === $s['status'] ? null : LAMTD_Notices::get( $s );
				if ( $n ) {
					echo ' <span class="lamtd-pill">' . esc_html( $n['text'] ) . '</span>';
				}
				break;
			case 'lamtd_going':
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
		$cols['lamtd_date'] = 'lamtd_date';
		return $cols;
	}

	/**
	 * Admin list sorted by show date (soonest first).
	 *
	 * @param WP_Query $q Query.
	 */
	public static function admin_order( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || LAMTD_Post_Types::SHOW !== $q->get( 'post_type' ) ) {
			return;
		}
		$orderby = $q->get( 'orderby' );
		if ( ! $orderby || 'lamtd_date' === $orderby ) {
			$q->set( 'meta_key', '_lamtd_date' );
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
		<div class="form-field"><label for="lamtd_subtitle"><?php esc_html_e( 'Subtitle', 'laminate-tour-dates' ); ?></label><input type="text" id="lamtd_subtitle" name="lamtd_subtitle" placeholder="<?php esc_attr_e( 'Stadiums 2027', 'laminate-tour-dates' ); ?>"></div>
		<div class="form-field"><label for="lamtd_color"><?php esc_html_e( 'Tag colour', 'laminate-tour-dates' ); ?></label><input type="text" id="lamtd_color" name="lamtd_color" class="lamtd-color" value="#FFC93C"></div>
		<?php
		wp_nonce_field( 'lamtd_tour', 'lamtd_tour_nonce' );
	}

	/**
	 * Tour fields on the edit form.
	 *
	 * @param WP_Term $term Term.
	 */
	public static function tour_edit_fields( $term ) {
		?>
		<tr class="form-field"><th><label for="lamtd_subtitle"><?php esc_html_e( 'Subtitle', 'laminate-tour-dates' ); ?></label></th><td><input type="text" id="lamtd_subtitle" name="lamtd_subtitle" value="<?php echo esc_attr( get_term_meta( $term->term_id, 'lamtd_subtitle', true ) ); ?>"></td></tr>
		<tr class="form-field"><th><label for="lamtd_color"><?php esc_html_e( 'Tag colour', 'laminate-tour-dates' ); ?></label></th><td><input type="text" id="lamtd_color" name="lamtd_color" class="lamtd-color" value="<?php echo esc_attr( get_term_meta( $term->term_id, 'lamtd_color', true ) ); ?>"><?php wp_nonce_field( 'lamtd_tour', 'lamtd_tour_nonce' ); ?></td></tr>
		<?php
	}

	/**
	 * Save tour fields.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function tour_save( $term_id ) {
		if ( ! isset( $_POST['lamtd_tour_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lamtd_tour_nonce'] ) ), 'lamtd_tour' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		if ( isset( $_POST['lamtd_subtitle'] ) ) {
			update_term_meta( $term_id, 'lamtd_subtitle', sanitize_text_field( wp_unslash( $_POST['lamtd_subtitle'] ) ) );
		}
		if ( isset( $_POST['lamtd_color'] ) ) {
			update_term_meta( $term_id, 'lamtd_color', (string) sanitize_hex_color( wp_unslash( $_POST['lamtd_color'] ) ) );
		}
	}

	/**
	 * Submenu pages.
	 */
	public static function menu() {
		$parent = 'edit.php?post_type=' . LAMTD_Post_Types::SHOW;
		// Settings are part of Backstage. The old address still works, so bookmarks and add-ons find them.
		$old = add_submenu_page( $parent, __( 'Laminate settings', 'laminate-tour-dates' ), __( 'Settings', 'laminate-tour-dates' ), 'manage_options', 'lamtd-settings', '__return_null' );
		if ( $old ) {
			add_action(
				'load-' . $old,
				static function () {
					wp_safe_redirect( LAMTD_Backstage::url( 'prefs' ) );
					exit;
				}
			);
		}
		if ( ! has_action( 'lamtd_pro_loaded' ) ) {
			add_submenu_page( $parent, __( 'Laminate Pro', 'laminate-tour-dates' ), __( 'Upgrade to Pro', 'laminate-tour-dates' ), 'manage_options', 'lamtd-pro', array( __CLASS__, 'pro_page' ) );
		}
	}

	/**
	 * Laminate Pro page: an advert for the Pro add-on. Contains no Pro code.
	 */
	public static function pro_page() {
		$features = array(
			__( 'Animated tour map', 'laminate-tour-dates' ) => __( 'Pins, routes and Play the tour.', 'laminate-tour-dates' ),
			__( 'Near me and My shows filters', 'laminate-tour-dates' ) => __( 'Fans find the closest show.', 'laminate-tour-dates' ),
			__( 'Alerts and email list', 'laminate-tour-dates' ) => __( 'On-sale and near-you emails, with Mailchimp and Klaviyo sync.', 'laminate-tour-dates' ),
			__( 'Waitlist for sold-out shows', 'laminate-tour-dates' ) => __( 'Returned tickets offered in order.', 'laminate-tour-dates' ),
			__( 'Super-fan tiers', 'laminate-tour-dates' ) => __( 'One-time codes, verified fans and Patreon members.', 'laminate-tour-dates' ),
			__( 'Bring us to your city', 'laminate-tour-dates' ) => __( 'Fan votes on a demand map.', 'laminate-tour-dates' ),
			__( 'Set list voting', 'laminate-tour-dates' ) => __( 'Fans pick songs for upcoming shows.', 'laminate-tour-dates' ),
			__( 'I was there and memories', 'laminate-tour-dates' ) => __( 'Gig history and shareable fan memories.', 'laminate-tour-dates' ),
			__( 'Fan photo uploads', 'laminate-tour-dates' ) => __( 'Per-show uploads with an approval queue.', 'laminate-tour-dates' ),
			__( 'Merch shop', 'laminate-tour-dates' )      => __( 'Shopify and WooCommerce sync, with discounts.', 'laminate-tour-dates' ),
			__( 'Photo share cards', 'laminate-tour-dates' ) => __( 'Your live photos and logo on share cards.', 'laminate-tour-dates' ),
			__( 'Fan insights', 'laminate-tour-dates' )    => __( 'Where fans are, where to add a date, smart emails and promoter reports.', 'laminate-tour-dates' ),
			__( 'One-click import', 'laminate-tour-dates' ) => __( 'From Bandsintown, Songkick, Ticketmaster or Eventbrite.', 'laminate-tour-dates' ),
			__( 'Roster mode', 'laminate-tour-dates' )     => __( 'Many artists on one site.', 'laminate-tour-dates' ),
		);
		?>
		<div class="wrap lamtd-wrap">
			<h1><?php esc_html_e( 'Laminate Pro', 'laminate-tour-dates' ); ?></h1>
			<p class="lamtd-lead"><?php esc_html_e( 'Pro is an add-on that sits on top of Laminate. It is a separate plugin that adds these features. Everything in this plugin stays free and fully working without it.', 'laminate-tour-dates' ); ?></p>
			<div class="lamtd-pro-grid">
				<?php foreach ( $features as $t => $d ) : ?>
					<div class="lamtd-pro-card"><strong><?php echo esc_html( $t ); ?></strong><span><?php echo esc_html( $d ); ?></span></div>
				<?php endforeach; ?>
			</div>
			<?php $lamtd_pro_url = apply_filters( 'lamtd_pro_url', '' ); // The release build fills in the Laminate website. ?>
			<?php if ( $lamtd_pro_url ) : ?>
				<p><a class="button button-primary button-hero" href="<?php echo esc_url( $lamtd_pro_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Laminate Pro', 'laminate-tour-dates' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
