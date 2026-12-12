<?php
/**
 * Launch tools: the coming soon page, search and share tags, and analytics.
 *
 * Coming soon: visitors who aren't logged in see templates/coming-soon.php (status 200,
 * noindex) until "Coming soon page" is unticked in Customize > Gobo site. Logged-in
 * editors, and anyone who opened the preview link, see the real site.
 *
 * @package GoboSite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Coming soon page switched on?
 *
 * @return bool
 */
function gobosite_soon_on() {
	return (bool) (int) gobosite_opt( 'coming_soon' );
}

/**
 * The secret for the preview link. Stable for this site, unguessable from outside.
 *
 * @return string
 */
function gobosite_preview_key() {
	return substr( wp_hash( 'gobosite-preview' ), 0, 12 );
}

/**
 * The link to send to friends so they can see the real site before launch.
 *
 * @return string
 */
function gobosite_preview_url() {
	return add_query_arg( 'preview-site', gobosite_preview_key(), home_url( '/' ) );
}

/**
 * Whether this visitor sees the real site while coming soon is on.
 *
 * @return bool
 */
function gobosite_soon_bypass() {
	if ( current_user_can( 'edit_posts' ) ) {
		return true;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a shared preview link, compared to a secret.
	$q = isset( $_GET['preview-site'] ) ? sanitize_text_field( wp_unslash( $_GET['preview-site'] ) ) : '';
	if ( $q && hash_equals( gobosite_preview_key(), $q ) ) {
		setcookie( 'gobosite_preview', $q, time() + 30 * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		return true;
	}
	$c = isset( $_COOKIE['gobosite_preview'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['gobosite_preview'] ) ) : '';
	return $c && hash_equals( gobosite_preview_key(), $c );
}

add_action(
	'template_redirect',
	function () {
		if ( ! gobosite_soon_on() || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_robots() || get_query_var( 'sitemap' ) || gobosite_soon_bypass() ) {
			return;
		}
		// The checkout's thank-you page must keep working for test purchases.
		if ( is_page( 'thanks' ) ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		status_header( 200 );
		include GOBOSITE_DIR . '/templates/coming-soon.php';
		exit;
	},
	0
);

/**
 * Keep the core sitemap and search engines away from pages that shouldn't rank.
 */
add_filter(
	'wp_sitemaps_add_provider',
	function ( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	},
	10,
	2
);
add_filter(
	'wp_sitemaps_posts_query_args',
	function ( $args, $type ) {
		if ( 'page' === $type ) {
			$skip = array();
			foreach ( array( 'thanks', 'privacy', 'terms' ) as $slug ) {
				$p = get_page_by_path( $slug );
				if ( $p ) {
					$skip[] = $p->ID;
				}
			}
			$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $skip );
		}
		return $args;
	},
	10,
	2
);
add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( is_page( array( 'thanks' ) ) || is_search() || is_404() ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}
);

/**
 * A full SEO plugin (Yoast, Rank Math, SEOPress, AIOSEO) takes over the tags below.
 *
 * @return bool
 */
function gobosite_seo_plugin() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'AIOSEO_VERSION' );
}

add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( is_front_page() ) {
			$parts['title']   = 'Gobo Tour Dates';
			$parts['tagline'] = __( 'Tour dates plugin for WordPress', 'gobo-site' );
		} elseif ( gobosite_is_demo() && ! is_singular( 'gobotd_show' ) ) {
			$parts['title'] = sprintf( /* translators: %s: page */ __( '%s – Live demo', 'gobo-site' ), $parts['title'] );
		}
		return $parts;
	}
);

/**
 * The description for this page: the home setting, a page's excerpt, or a show's details.
 *
 * @return string
 */
function gobosite_meta_desc() {
	if ( is_front_page() ) {
		return gobosite_opt( 'seo_desc' );
	}
	if ( is_singular( 'gobotd_show' ) && class_exists( 'GOBOTD_Show' ) ) {
		$s = GOBOTD_Show::get( get_queried_object_id() );
		/* translators: 1: venue, 2: city, 3: date */
		return sprintf( __( 'Paper Satellites at %1$s, %2$s on %3$s. A sample show page from the Gobo Tour Dates live demo.', 'gobo-site' ), $s['title'], $s['city'], wp_date( 'j F Y', strtotime( $s['date'] . ' 12:00' ) ) );
	}
	if ( is_singular() ) {
		$p = get_queried_object();
		$e = has_excerpt( $p ) ? get_the_excerpt( $p ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $p->post_content ) ), 28, '…' );
		if ( '' !== trim( $e ) ) {
			return $e;
		}
	}
	return gobosite_opt( 'seo_desc' );
}

add_action(
	'wp_head',
	function () {
		$gsc = trim( gobosite_opt( 'gsc_verify' ) );
		if ( $gsc ) {
			echo '<meta name="google-site-verification" content="' . esc_attr( $gsc ) . '">' . "\n";
		}
		if ( gobosite_seo_plugin() ) {
			return;
		}
		$desc  = wp_strip_all_tags( gobosite_meta_desc() );
		$title = wp_get_document_title();
		$url   = is_singular() ? (string) get_permalink() : home_url( '/' );
		$img   = GOBOSITE_URL . '/assets/og-card.png';
		if ( is_singular() && has_post_thumbnail() ) {
			$img = (string) get_the_post_thumbnail_url( null, 'large' );
		}
		$tags = array(
			'description'         => $desc,
			'og:type'             => is_front_page() ? 'website' : 'article',
			'og:site_name'        => 'Gobo Tour Dates',
			'og:title'            => $title,
			'og:description'      => $desc,
			'og:url'              => $url,
			'og:image'            => $img,
			'og:image:width'      => 0 === strpos( $img, GOBOSITE_URL ) ? '1200' : '',
			'og:image:height'     => 0 === strpos( $img, GOBOSITE_URL ) ? '630' : '',
			'og:image:alt'        => __( 'Gobo Tour Dates: tour dates plugin for WordPress', 'gobo-site' ),
			'twitter:card'        => 'summary_large_image',
			'twitter:title'       => $title,
			'twitter:description' => $desc,
			'twitter:image'       => $img,
		);
		foreach ( $tags as $k => $v ) {
			if ( '' === $v ) {
				continue;
			}
			$attr = 0 === strpos( $k, 'og:' ) ? 'property' : 'name';
			echo '<meta ' . $attr . '="' . esc_attr( $k ) . '" content="' . esc_attr( $v ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute name.
		}
		if ( is_front_page() ) {
			$offers = array();
			foreach ( gobosite_tiers() as $t ) {
				$offers[] = array(
					'@type'         => 'Offer',
					'name'          => 'Pro ' . $t['name'],
					'price'         => (string) $t['price'],
					'priceCurrency' => 'USD',
					'url'           => gobosite_page( 'pricing' ),
				);
			}
			$offers[] = array(
				'@type'         => 'Offer',
				'name'          => 'Lite',
				'price'         => '0',
				'priceCurrency' => 'USD',
				'url'           => gobosite_opt( 'wporg_url' ),
			);
			$ld = array(
				'@context' => 'https://schema.org',
				'@graph'   => array(
					array(
						'@type' => 'WebSite',
						'@id'   => home_url( '/#website' ),
						'name'  => 'Gobo Tour Dates',
						'url'   => home_url( '/' ),
					),
					array(
						'@type'               => 'SoftwareApplication',
						'name'                => 'Gobo Tour Dates',
						'applicationCategory' => 'BusinessApplication',
						'applicationSubCategory' => 'WordPress plugin',
						'operatingSystem'     => 'WordPress',
						'description'         => gobosite_opt( 'seo_desc' ),
						'url'                 => home_url( '/' ),
						'image'               => GOBOSITE_URL . '/assets/og-card.png',
						'offers'              => $offers,
					),
				),
			);
			echo '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
		}
	},
	2
);

/**
 * Cloudflare Web Analytics: cookie-free, so no consent banner is needed.
 */
function gobosite_analytics_tag() {
	$token = preg_replace( '/[^a-f0-9]/i', '', gobosite_opt( 'cf_beacon' ) );
	if ( ! $token || current_user_can( 'edit_posts' ) ) {
		return '';
	}
	return '<script defer src="https://static.cloudflareinsights.com/beacon.min.js" data-cf-beacon=\'' . esc_attr( wp_json_encode( array( 'token' => $token ) ) ) . '\'></script>' . "\n";
}
add_action(
	'wp_footer',
	function () {
		echo gobosite_analytics_tag(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
	},
	99
);
