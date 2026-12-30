<?php
/**
 * Site options, edited in Appearance > Customize > Laminate site.
 *
 * @package LaminateSite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Defaults. Prices are suggestions until Mikey sets his own.
 *
 * @return array
 */
function lamsite_defaults() {
	return array(
		'wporg_url'      => 'https://wordpress.org/plugins/laminate-tour-dates/',
		'support_email'  => '',
		'fs_product_id'  => '48523',
		'fs_public_key'  => 'pk_7ebb4a715203a3711d7b81c10c4a9',
		'fs_plan_id'     => '85775',
		'currency'       => '$',
		'tier1_name'     => 'Artist',
		'tier1_sites'    => '1',
		'tier1_price'    => '49',
		'tier2_name'     => 'Studio',
		'tier2_sites'    => '5',
		'tier2_price'    => '299',
		'tier3_name'     => 'Roster',
		'tier3_sites'    => '10',
		'tier3_price'    => '499',
		'hot_tier'       => '1',
		'hot_label'      => 'Best for one artist',
		'label_on'       => 1,
		'label_title'    => 'Label',
		'label_text'     => 'Running sites for more than 10 artists? Label licences are priced per deal, with setup help and priority support.',
		'label_button'   => 'Contact us',
		'refund_days'    => '14',
		'updates_note'   => 'One payment. Yours for life, with lifetime updates.',
		'demo_note'      => 'Everything here is the real plugin. Change the style and nothing is saved, so play as much as you like.',
		'coming_soon'    => 1,
		'soon_text'      => 'A tour dates plugin for WordPress, made for bands, comedians and theatre companies. Launching very soon.',
		'seo_desc'       => 'Laminate Tour Dates is a WordPress plugin for bands, comedians and theatre companies: a beautiful tour list, show pages, ticket badges, a tour map and fan features. Free Lite version, one-time Pro licence.',
		'gsc_verify'     => '',
		'cf_beacon'      => '',
		'video_url'      => '',
		'video_file'     => '',
		'video_phone'    => '',
		'video_poster'   => '',
		'video_phone_poster' => '',
		'video_title'    => 'See Laminate in action',
		'video_length'   => '',
	);
}

/**
 * One option.
 *
 * @param string $key Key.
 * @return string
 */
function lamsite_opt( $key ) {
	$d = lamsite_defaults();
	return (string) get_theme_mod( 'lamsite_' . $key, isset( $d[ $key ] ) ? $d[ $key ] : '' );
}

/**
 * The three Pro tiers.
 *
 * @return array
 */
function lamsite_tiers() {
	$out = array();
	foreach ( array( 1, 2, 3 ) as $i ) {
		$sites = lamsite_opt( "tier{$i}_sites" );
		$out[] = array(
			'name'     => lamsite_opt( "tier{$i}_name" ),
			'sites'    => $sites,
			'price'    => lamsite_opt( "tier{$i}_price" ),
			'licenses' => 'unlimited' === strtolower( $sites ) ? 'unlimited' : max( 1, (int) $sites ),
		);
	}
	return $out;
}

/**
 * What the checkout script needs. Only public values: never the secret key.
 *
 * @return array
 */
function lamsite_checkout_config() {
	return array(
		'product_id' => lamsite_opt( 'fs_product_id' ),
		'plan_id'    => lamsite_opt( 'fs_plan_id' ),
		'public_key' => lamsite_opt( 'fs_public_key' ),
		'image'      => LAMSITE_URL . '/assets/logomark-200.png',
		'title'      => 'Laminate Tour Dates Pro',
		'thanks'     => lamsite_page( 'thanks' ),
	);
}

add_action(
	'customize_register',
	function ( $wp ) {
		$wp->add_section(
			'lamsite',
			array(
				'title'       => __( 'Laminate site', 'laminate-site' ),
				'description' => __( 'Links, prices and the Freemius checkout. The Freemius numbers are on your product\'s Settings page in the Freemius dashboard. Never paste the secret key here.', 'laminate-site' ),
				'priority'    => 30,
			)
		);
		$fields = array(
			'wporg_url'     => array( __( 'Laminate Lite on WordPress.org (link)', 'laminate-site' ), 'url' ),
			'support_email' => array( __( 'Support email', 'laminate-site' ), 'email' ),
			'fs_product_id' => array( __( 'Freemius product ID', 'laminate-site' ), 'text' ),
			'fs_public_key' => array( __( 'Freemius public key (starts pk_)', 'laminate-site' ), 'text' ),
			'fs_plan_id'    => array( __( 'Freemius plan ID (the Pro plan)', 'laminate-site' ), 'text' ),
			'currency'      => array( __( 'Currency symbol', 'laminate-site' ), 'text' ),
		);
		foreach ( array( 1, 2, 3 ) as $i ) {
			/* translators: %d: 1, 2 or 3 */
			$fields[ "tier{$i}_name" ] = array( sprintf( __( 'Licence %d: name', 'laminate-site' ), $i ), 'text' );
			/* translators: %d: 1, 2 or 3 */
			$fields[ "tier{$i}_sites" ] = array( sprintf( __( 'Licence %d: sites (a number, or "unlimited")', 'laminate-site' ), $i ), 'text' );
			/* translators: %d: 1, 2 or 3 */
			$fields[ "tier{$i}_price" ] = array( sprintf( __( 'Licence %d: price (one-time)', 'laminate-site' ), $i ), 'text' );
		}
		$fields['hot_tier']     = array( __( 'Which licence gets the flag (1, 2 or 3; 0 for none)', 'laminate-site' ), 'text' );
		$fields['hot_label']    = array( __( 'Flag text (keep it true: say "Most popular" only once it is)', 'laminate-site' ), 'text' );
		$fields['label_on']     = array( __( 'Show the "Label: contact us" strip under the prices', 'laminate-site' ), 'checkbox' );
		$fields['label_title']  = array( __( 'Label strip: title', 'laminate-site' ), 'text' );
		$fields['label_text']   = array( __( 'Label strip: text', 'laminate-site' ), 'textarea' );
		$fields['label_button'] = array( __( 'Label strip: button (emails your support address)', 'laminate-site' ), 'text' );
		$fields['refund_days']  = array( __( 'Refund window (days)', 'laminate-site' ), 'text' );
		$fields['updates_note'] = array( __( 'Line under the prices', 'laminate-site' ), 'text' );
		$fields['demo_note']    = array( __( 'Note on the live demo', 'laminate-site' ), 'textarea' );
		$fields['coming_soon']  = array( __( 'Coming soon page: visitors see a teaser until you untick this (you always see the full site while logged in)', 'laminate-site' ), 'checkbox' );
		$fields['soon_text']    = array( __( 'Coming soon: line under the logo', 'laminate-site' ), 'textarea' );
		$fields['seo_desc']     = array( __( 'Search and share description for the home page (about 155 characters)', 'laminate-site' ), 'textarea' );
		$fields['gsc_verify']   = array( __( 'Google Search Console: HTML tag code (only the content="..." value). Not needed if you verify with Cloudflare DNS', 'laminate-site' ), 'text' );
		$fields['cf_beacon']    = array( __( 'Cloudflare Web Analytics token (from the JS snippet: the "token" value)', 'laminate-site' ), 'text' );
		$d                      = lamsite_defaults();
		foreach ( $fields as $key => $f ) {
			$wp->add_setting(
				'lamsite_' . $key,
				array(
					'default'           => $d[ $key ],
					'sanitize_callback' => 'checkbox' === $f[1] ? 'absint' : ( 'url' === $f[1] ? 'esc_url_raw' : ( 'email' === $f[1] ? 'sanitize_email' : ( 'textarea' === $f[1] ? 'sanitize_textarea_field' : 'sanitize_text_field' ) ) ),
				)
			);
			$wp->add_control(
				'lamsite_' . $key,
				array(
					'label'   => $f[0],
					'section' => 'lamsite',
					'type'    => $f[1],
				)
			);
		}

		// Promo video on the home page. A YouTube or Vimeo link wins over an uploaded file.
		$wp->add_setting( 'lamsite_video_url', array( 'default' => '', 'sanitize_callback' => 'esc_url_raw' ) );
		$wp->add_control(
			'lamsite_video_url',
			array(
				'label'       => __( 'Promo video: YouTube or Vimeo link', 'laminate-site' ),
				'description' => __( 'Best for long videos: they stream fast and don\'t use your hosting. Leave empty to use an uploaded file instead.', 'laminate-site' ),
				'section'     => 'lamsite',
				'type'        => 'url',
			)
		);
		$wp->add_setting( 'lamsite_video_file', array( 'default' => '', 'sanitize_callback' => 'absint' ) );
		$wp->add_control(
			new WP_Customize_Media_Control(
				$wp,
				'lamsite_video_file',
				array(
					'label'     => __( 'Promo video: MP4 from your Media Library (the big one, for computers)', 'laminate-site' ),
					'section'   => 'lamsite',
					'mime_type' => 'video',
				)
			)
		);
		$wp->add_setting( 'lamsite_video_phone', array( 'default' => '', 'sanitize_callback' => 'absint' ) );
		$wp->add_control(
			new WP_Customize_Media_Control(
				$wp,
				'lamsite_video_phone',
				array(
					'label'       => __( 'Promo video: MP4 for phones (optional)', 'laminate-site' ),
					'description' => __( 'Either a lighter copy of the main video, or a cut in a taller shape such as 3:4 or 4:5. A taller video plays on phones in its own shape. Leave empty and phones get the main video.', 'laminate-site' ),
					'section'     => 'lamsite',
					'mime_type'   => 'video',
				)
			)
		);
		$wp->add_setting( 'lamsite_video_poster', array( 'default' => '', 'sanitize_callback' => 'absint' ) );
		$wp->add_control(
			new WP_Customize_Media_Control(
				$wp,
				'lamsite_video_poster',
				array(
					'label'       => __( 'Promo video: cover image', 'laminate-site' ),
					'description' => __( 'Shown with a play button, heading and length, so use a picture without those drawn in. Leave empty for the built-in cover.', 'laminate-site' ),
					'section'     => 'lamsite',
					'mime_type'   => 'image',
				)
			)
		);
		$wp->add_setting( 'lamsite_video_phone_poster', array( 'default' => '', 'sanitize_callback' => 'absint' ) );
		$wp->add_control(
			new WP_Customize_Media_Control(
				$wp,
				'lamsite_video_phone_poster',
				array(
					'label'       => __( 'Promo video: cover image for phones (optional)', 'laminate-site' ),
					'description' => __( 'Only used with a taller phone video. Use the same shape as that video. Leave empty for the built-in tall cover.', 'laminate-site' ),
					'section'     => 'lamsite',
					'mime_type'   => 'image',
				)
			)
		);
		$wp->add_setting( 'lamsite_video_title', array( 'default' => $d['video_title'], 'sanitize_callback' => 'sanitize_text_field' ) );
		$wp->add_control( 'lamsite_video_title', array( 'label' => __( 'Promo video: heading', 'laminate-site' ), 'section' => 'lamsite', 'type' => 'text' ) );
		$wp->add_setting( 'lamsite_video_length', array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ) );
		$wp->add_control( 'lamsite_video_length', array( 'label' => __( 'Promo video: length on the button, for a YouTube or Vimeo link (e.g. 3:08)', 'laminate-site' ), 'description' => __( 'Uploaded videos show their own length, read from the file, so you can leave this empty.', 'laminate-site' ), 'section' => 'lamsite', 'type' => 'text' ) );
	}
);

/**
 * The promo video, ready to embed, or null when none is set.
 *
 * @return array|null [ type => youtube|vimeo|file, src, poster ].
 */
function lamsite_video() {
	$url    = trim( lamsite_opt( 'video_url' ) );
	$file   = (int) lamsite_opt( 'video_file' );
	$poster = (int) lamsite_opt( 'video_poster' );
	$poster = $poster ? wp_get_attachment_image_url( $poster, 'full' ) : '';
	$poster = $poster ? $poster : LAMSITE_URL . '/assets/video-poster.jpg';
	if ( $url ) {
		if ( preg_match( '~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m ) ) {
			return array( 'type' => 'youtube', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0&playsinline=1&modestbranding=1', 'poster' => $poster );
		}
		if ( preg_match( '~vimeo\.com/(?:video/)?(\d+)(?:/([a-f0-9]+))?~', $url, $m ) ) {
			return array( 'type' => 'vimeo', 'src' => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1' . ( ! empty( $m[2] ) ? '&h=' . $m[2] : '' ), 'poster' => $poster );
		}
		if ( preg_match( '~\.(mp4|webm|mov)(\?|$)~i', $url ) ) {
			return array( 'type' => 'file', 'src' => $url, 'poster' => $poster );
		}
	}
	if ( $file && wp_get_attachment_url( $file ) ) {
		$phone = (int) lamsite_opt( 'video_phone' );
		$out   = array(
			'type'   => 'file',
			'src'    => wp_get_attachment_url( $file ),
			'phone'  => $phone ? (string) wp_get_attachment_url( $phone ) : '',
			'poster' => $poster,
			'ratio'  => '',
		);
		// A phone cut in its own shape (taller than the main video): phones show it in that shape.
		if ( $out['phone'] ) {
			$pm = wp_get_attachment_metadata( $phone );
			$dm = wp_get_attachment_metadata( $file );
			$pw = isset( $pm['width'] ) ? (int) $pm['width'] : 0;
			$ph = isset( $pm['height'] ) ? (int) $pm['height'] : 0;
			$dr = ( ! empty( $dm['width'] ) && ! empty( $dm['height'] ) ) ? $dm['width'] / $dm['height'] : 16 / 9;
			if ( $pw && $ph && abs( $pw / $ph - $dr ) > 0.05 ) {
				$pp                    = (int) lamsite_opt( 'video_phone_poster' );
				$pp                    = $pp ? wp_get_attachment_image_url( $pp, 'full' ) : '';
				$out['ratio']          = $pw . ' / ' . $ph;
				$out['phone_poster']   = $pp ? $pp : LAMSITE_URL . '/assets/video-poster-tall.jpg';
			}
		}
		$out['length']       = lamsite_video_length( $file );
		$out['phone_length'] = $phone ? lamsite_video_length( $phone ) : '';
		return $out;
	}
	return null;
}

/**
 * A Media Library video's running time as m:ss (from the file itself), or '' when unknown.
 *
 * @param int $id Attachment ID.
 * @return string
 */
function lamsite_video_length( $id ) {
	$m   = wp_get_attachment_metadata( (int) $id );
	$sec = isset( $m['length'] ) ? (int) round( (float) $m['length'] ) : 0;
	return $sec > 0 ? sprintf( '%d:%02d', intdiv( $sec, 60 ), $sec % 60 ) : '';
}
