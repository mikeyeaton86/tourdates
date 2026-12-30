<?php
/**
 * Home page.
 *
 * @package LaminateSite
 */

get_header();
$demo    = lamsite_page( 'demo' );
$pricing = lamsite_page( 'pricing' );
$wporg   = lamsite_opt( 'wporg_url' );
$cur     = lamsite_opt( 'currency' );
$tiers   = lamsite_tiers();
?>
<section class="gs-hero">
	<div class="gs-wrap gs-hero__in">
		<p class="gs-label gs-reveal"><?php esc_html_e( 'A WordPress plugin for touring artists', 'laminate-site' ); ?></p>
		<h1 class="gs-display gs-reveal"><?php esc_html_e( 'Your tour dates, on your site, looking like you.', 'laminate-site' ); ?></h1>
		<p class="gs-lede gs-reveal"><?php esc_html_e( 'Laminate turns a plain list of shows into something fans actually tap: ticket badges, show pages, a tour map, alerts and photos. Every colour and font is yours to change.', 'laminate-site' ); ?></p>
		<p class="gs-hero__cta gs-reveal">
			<a class="gs-btn gs-btn--grad" href="<?php echo esc_url( $demo ); ?>"><?php esc_html_e( 'Try the live demo', 'laminate-site' ); ?></a>
			<a class="gs-btn gs-btn--line" href="<?php echo esc_url( $wporg ); ?>"><?php esc_html_e( 'Get Laminate free', 'laminate-site' ); ?></a>
		</p>
		<dl class="gs-credits gs-credits--hero gs-reveal">
			<div><dt><?php esc_html_e( 'Made for', 'laminate-site' ); ?></dt><dd><?php esc_html_e( 'Bands, solo artists, comedians, theatre companies, DJs', 'laminate-site' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Works with', 'laminate-site' ); ?></dt><dd><?php esc_html_e( 'Blocks, Elementor, shortcodes, any theme', 'laminate-site' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Price', 'laminate-site' ); ?></dt><dd>
				<?php
				/* translators: 1: currency, 2: lowest Pro price */
				printf( esc_html__( 'Lite is free. Pro from %1$s%2$s, once.', 'laminate-site' ), esc_html( $cur ), esc_html( $tiers[0]['price'] ) );
				?>
			</dd></div>
		</dl>
	</div>
	<div class="gs-strip gs-strip--big" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
</section>

<?php $lamsite_vid = lamsite_video(); ?>
<?php if ( $lamsite_vid ) : ?>
<section class="gs-film" id="video">
	<div class="gs-wrap">
		<?php $lamsite_tall = ! empty( $lamsite_vid['ratio'] ); ?>
		<div class="gs-film__card gs-reveal<?php echo $lamsite_tall ? ' gs-film__card--tall' : ''; ?>"<?php echo $lamsite_tall ? ' style="--gs-film-rp: ' . esc_attr( $lamsite_vid['ratio'] ) . '"' : ''; ?>>
		<button type="button" class="gs-film__btn" data-gs-video="<?php echo esc_attr( wp_json_encode( array( 'type' => $lamsite_vid['type'], 'src' => $lamsite_vid['src'], 'phone' => isset( $lamsite_vid['phone'] ) ? $lamsite_vid['phone'] : '', 'tall' => $lamsite_tall ) ) ); ?>" aria-label="<?php echo esc_attr( lamsite_opt( 'video_title' ) ); ?>">
			<?php if ( $lamsite_tall ) : ?>
			<picture>
				<source media="(max-width: 640px)" srcset="<?php echo esc_url( $lamsite_vid['phone_poster'] ); ?>">
				<img src="<?php echo esc_url( $lamsite_vid['poster'] ); ?>" alt="" loading="lazy" decoding="async">
			</picture>
			<?php else : ?>
			<img src="<?php echo esc_url( $lamsite_vid['poster'] ); ?>" alt="" loading="lazy" decoding="async">
			<?php endif; ?>
			<span class="gs-film__play" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5.5v13l11-6.5z"/></svg></span>
			<span class="gs-film__txt">
				<b><?php echo esc_html( lamsite_opt( 'video_title' ) ); ?></b>
				<?php
				// Uploaded files show their own running time; the typed length is for YouTube and Vimeo links.
				$lamsite_len  = ! empty( $lamsite_vid['length'] ) ? $lamsite_vid['length'] : lamsite_opt( 'video_length' );
				$lamsite_plen = $lamsite_tall && ! empty( $lamsite_vid['phone_length'] ) ? $lamsite_vid['phone_length'] : '';
				?>
				<?php if ( $lamsite_len ) : ?>
					<em class="<?php echo $lamsite_plen ? 'gs-film__len--wide' : ''; ?>"><?php echo esc_html( $lamsite_len ); ?></em>
				<?php endif; ?>
				<?php if ( $lamsite_plen ) : ?>
					<em class="gs-film__len--phone"><?php echo esc_html( $lamsite_plen ); ?></em>
				<?php endif; ?>
			</span>
		</button>
		</div>
	</div>
</section>
<?php endif; ?>

<?php if ( lamsite_has( 'lite' ) ) : ?>
<section class="gs-live">
	<div class="gs-wrap">
		<header class="gs-sechead">
			<p class="gs-num"><?php esc_html_e( 'Live demo', 'laminate-site' ); ?></p>
			<h2 class="gs-h2"><?php esc_html_e( 'This is the real plugin, not a screenshot.', 'laminate-site' ); ?></h2>
			<p><?php esc_html_e( 'Tap a date, filter by city, press I\'m going. It\'s a fictional band, but every button works.', 'laminate-site' ); ?></p>
		</header>
		<div class="gs-live__frame"><?php echo do_shortcode( '[laminate_tour_dates limit="6" filters="no" map="no"]' ); ?></div>
		<p class="gs-center"><a class="gs-btn" href="<?php echo esc_url( $demo ); ?>"><?php esc_html_e( 'Open the full demo, with the map and style panel', 'laminate-site' ); ?></a></p>
	</div>
</section>
<?php endif; ?>

<section class="gs-features" id="features">
	<div class="gs-wrap">
		<header class="gs-sechead">
			<p class="gs-num"><?php esc_html_e( 'Features', 'laminate-site' ); ?></p>
			<h2 class="gs-h2"><?php esc_html_e( 'Everything a tour page needs.', 'laminate-site' ); ?></h2>
			<p><?php esc_html_e( 'All the usual details, plus the things fans keep asking for.', 'laminate-site' ); ?></p>
		</header>
		<ol class="gs-grid">
			<?php
			$features = array(
				array( __( 'Ticket status that sells', 'laminate-site' ), __( 'Coming soon, pre-sale, on sale, nearly sold out with a live % left bar, and a bold sold out stamp.', 'laminate-site' ), '' ),
				array( __( 'Tours and festivals', 'laminate-site' ), __( 'Name each tour, tag festival appearances with your play days, and keep one tidy chronological list.', 'laminate-site' ), '' ),
				array( __( 'A page for every show', 'laminate-site' ), __( 'Times, prices, venue, on-sale countdown, add to calendar, share cards and Google event listings.', 'laminate-site' ), '' ),
				array( __( 'Secret shows', 'laminate-site' ), __( 'Hide dates behind a passcode so super fans see them first.', 'laminate-site' ), '' ),
				array( __( 'Filters fans understand', 'laminate-site' ), __( 'A shop-style location menu plus month, price, venue size, age and accessibility. Switch any of them off.', 'laminate-site' ), '' ),
				array( __( 'Past shows', 'laminate-site' ), __( 'Set lists, encores, playlists and photo galleries with photographer credits.', 'laminate-site' ), '' ),
				array( __( 'Animated tour map', 'laminate-site' ), __( 'A globe that flies city to city, with street maps around every venue and a Play the tour button.', 'laminate-site' ), 'pro' ),
				array( __( 'Alerts and an email list', 'laminate-site' ), __( 'Fans get an email when you add a show near them or tickets go on sale. Double opt-in, GDPR ready.', 'laminate-site' ), 'pro' ),
				array( __( 'Fan club and presales', 'laminate-site' ), __( 'Super-fan levels, a fan pass, presale codes and VIP packages.', 'laminate-site' ), 'pro' ),
				array( __( 'Fan photos and memories', 'laminate-site' ), __( 'Fans post photos and "I was there" memories. You approve every one.', 'laminate-site' ), 'pro' ),
				array( __( 'Votes and set lists', 'laminate-site' ), __( 'Bring us to your city votes, set list voting and a songbook with play counts.', 'laminate-site' ), 'pro' ),
				array( __( 'Fan insights', 'laminate-site' ), __( 'A demand map, show pulse and promoter-ready reports. The data stays in your own database.', 'laminate-site' ), 'pro' ),
			);
			foreach ( $features as $i => $f ) :
				?>
				<li class="gs-card<?php echo $f[2] ? ' gs-card--pro' : ''; ?>">
					<span class="gs-card__n"><?php echo esc_html( str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ) ); ?></span>
					<?php if ( $f[2] ) : ?>
						<i class="gs-pro">Pro</i>
					<?php endif; ?>
					<h3><?php echo esc_html( $f[0] ); ?></h3>
					<p><?php echo esc_html( $f[1] ); ?></p>
				</li>
			<?php endforeach; ?>
		</ol>
	</div>
</section>

<section class="gs-style">
	<div class="gs-wrap gs-style__in">
		<header class="gs-sechead">
			<p class="gs-num"><?php esc_html_e( 'Styling', 'laminate-site' ); ?></p>
			<h2 class="gs-h2"><?php esc_html_e( 'Nothing is hard-coded. Make it yours.', 'laminate-site' ); ?></h2>
			<p><?php esc_html_e( 'Start from a preset, then change every colour, gradient, badge, button and font. Use any Google font or upload your own, and see it change live.', 'laminate-site' ); ?></p>
			<p><a class="gs-btn gs-btn--grad" href="<?php echo esc_url( add_query_arg( 'customize', '1', $demo ) ); ?>"><?php esc_html_e( 'Restyle the demo yourself', 'laminate-site' ); ?></a></p>
		</header>
		<div class="gs-looks">
			<ul class="gs-swatches" aria-label="<?php esc_attr_e( 'Style presets', 'laminate-site' ); ?>">
				<?php foreach ( lamsite_presets() as $key => $p ) : ?>
					<li style="<?php echo esc_attr( '--bg:' . $p['pal']['bg'] . ';--tx:' . $p['pal']['text'] . ';--g:' . $p['grad'] ); ?>">
						<button type="button" data-gs-look="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo lamsite_home_look() === $key ? 'true' : 'false'; ?>"><b aria-hidden="true">Aa</b><span><?php echo esc_html( $p['label'] ); ?></span><i></i></button>
					</li>
				<?php endforeach; ?>
			</ul>
			<div class="gs-looks__bar">
				<p data-gs-look-note role="status"><?php esc_html_e( 'Tap a style and this whole page changes, tour dates and all.', 'laminate-site' ); ?></p>
				<button type="button" class="gs-btn gs-btn--line gs-btn--sm" data-gs-look-reset hidden><?php esc_html_e( 'Reset', 'laminate-site' ); ?></button>
			</div>
		</div>
	</div>
</section>

<section class="gs-compare" id="compare">
	<div class="gs-wrap">
		<header class="gs-sechead">
			<p class="gs-num"><?php esc_html_e( 'Lite and Pro', 'laminate-site' ); ?></p>
			<h2 class="gs-h2"><?php esc_html_e( 'Start free. Upgrade when the tour gets bigger.', 'laminate-site' ); ?></h2>
		</header>
		<div class="gs-table" role="table">
			<?php
			$rows = array(
				array( __( 'Unlimited shows, tours and festivals', 'laminate-site' ), 1, 1 ),
				array( __( 'Ticket badges, % left bar, sold out stamp', 'laminate-site' ), 1, 1 ),
				array( __( 'Show pages, countdown, calendar, share cards', 'laminate-site' ), 1, 1 ),
				array( __( 'Location menu and filters', 'laminate-site' ), 1, 1 ),
				array( __( 'Passcode for secret shows', 'laminate-site' ), 1, 1 ),
				array( __( 'Past shows, set lists, galleries', 'laminate-site' ), 1, 1 ),
				array( __( 'Every colour and font, presets, saved styles', 'laminate-site' ), 1, 1 ),
				array( __( 'Blocks, Elementor widgets, shortcodes', 'laminate-site' ), 1, 1 ),
				array( __( 'Animated tour map and street maps', 'laminate-site' ), 0, 1 ),
				array( __( 'Near me and My shows filters', 'laminate-site' ), 0, 1 ),
				array( __( 'Alerts, email list, waitlist, presale codes', 'laminate-site' ), 0, 1 ),
				array( __( 'Fan club, fan profiles, squads, giveaways', 'laminate-site' ), 0, 1 ),
				array( __( 'Fan photos, memories, social wall', 'laminate-site' ), 0, 1 ),
				array( __( 'City votes, set list voting, songbook', 'laminate-site' ), 0, 1 ),
				array( __( 'Merch shop with Shopify and WooCommerce sync', 'laminate-site' ), 0, 1 ),
				array( __( 'Fan insights, A/B tests, import from Bandsintown or Songkick', 'laminate-site' ), 0, 1 ),
				array( __( 'No Laminate branding, priority support', 'laminate-site' ), 0, 1 ),
			);
			?>
			<div class="gs-table__row gs-table__head" role="row"><span role="columnheader"></span><span role="columnheader">Lite<small><?php esc_html_e( 'Free', 'laminate-site' ); ?></small></span><span role="columnheader">Pro<small><?php echo esc_html( sprintf( /* translators: 1: currency 2: price */ __( 'From %1$s%2$s once', 'laminate-site' ), $cur, $tiers[0]['price'] ) ); ?></small></span></div>
			<?php foreach ( $rows as $r ) : ?>
				<div class="gs-table__row" role="row">
					<span role="cell"><?php echo esc_html( $r[0] ); ?></span>
					<span role="cell" class="<?php echo $r[1] ? 'gs-yes' : 'gs-no'; ?>"><?php echo $r[1] ? '<b aria-label="' . esc_attr__( 'Included', 'laminate-site' ) . '"></b>' : '<b aria-label="' . esc_attr__( 'Not included', 'laminate-site' ) . '"></b>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span role="cell" class="gs-yes"><b aria-label="<?php esc_attr_e( 'Included', 'laminate-site' ); ?>"></b></span>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="gs-center"><a class="gs-btn gs-btn--line" href="<?php echo esc_url( $wporg ); ?>"><?php esc_html_e( 'Get Lite free', 'laminate-site' ); ?></a> <a class="gs-btn gs-btn--grad" href="<?php echo esc_url( $pricing ); ?>"><?php esc_html_e( 'See Pro pricing', 'laminate-site' ); ?></a></p>
	</div>
</section>

<section class="gs-own">
	<div class="gs-wrap gs-own__in">
		<p class="gs-num"><?php esc_html_e( 'Your data', 'laminate-site' ); ?></p>
		<h2 class="gs-display gs-display--md"><?php esc_html_e( 'Your fans. Your site. Your data.', 'laminate-site' ); ?></h2>
		<div class="gs-cols">
			<p><?php esc_html_e( 'Your dates live on your own website instead of inside someone else\'s widget, so fans stay on your pages and search engines credit you.', 'laminate-site' ); ?></p>
			<p><?php esc_html_e( 'Fan emails, votes and RSVPs are stored in your own WordPress database. Nothing is sent to us. Locations are kept at city level, with consent and double opt-in.', 'laminate-site' ); ?></p>
		</div>
	</div>
</section>

<section class="gs-final">
	<div class="gs-wrap gs-final__in">
		<h2 class="gs-display gs-display--md"><?php esc_html_e( 'Doors open now.', 'laminate-site' ); ?></h2>
		<p class="gs-hero__cta">
			<a class="gs-btn gs-btn--grad" href="<?php echo esc_url( $wporg ); ?>"><?php esc_html_e( 'Get Laminate free', 'laminate-site' ); ?></a>
			<a class="gs-btn gs-btn--line" href="<?php echo esc_url( $pricing ); ?>"><?php esc_html_e( 'Buy Pro', 'laminate-site' ); ?></a>
		</p>
	</div>
</section>
<?php
get_footer();
