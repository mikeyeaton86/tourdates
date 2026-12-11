<?php
/**
 * Home page.
 *
 * @package GoboSite
 */

get_header();
$demo    = gobosite_page( 'demo' );
$pricing = gobosite_page( 'pricing' );
$wporg   = gobosite_opt( 'wporg_url' );
$cur     = gobosite_opt( 'currency' );
$tiers   = gobosite_tiers();
?>
<section class="gs-hero">
	<div class="gs-wrap gs-hero__in">
		<p class="gs-label gs-reveal"><?php esc_html_e( 'A WordPress plugin for touring artists', 'gobo-site' ); ?></p>
		<h1 class="gs-display gs-reveal"><?php esc_html_e( 'Your tour dates, on your site, looking like you.', 'gobo-site' ); ?></h1>
		<p class="gs-lede gs-reveal"><?php esc_html_e( 'Gobo turns a plain list of shows into something fans actually tap: ticket badges, show pages, a tour map, alerts and photos. Every colour and font is yours to change.', 'gobo-site' ); ?></p>
		<p class="gs-hero__cta gs-reveal">
			<a class="gs-btn gs-btn--grad" href="<?php echo esc_url( $demo ); ?>"><?php esc_html_e( 'Try the live demo', 'gobo-site' ); ?></a>
			<a class="gs-btn gs-btn--line" href="<?php echo esc_url( $wporg ); ?>"><?php esc_html_e( 'Get Gobo free', 'gobo-site' ); ?></a>
		</p>
		<dl class="gs-credits gs-credits--hero gs-reveal">
			<div><dt><?php esc_html_e( 'Made for', 'gobo-site' ); ?></dt><dd><?php esc_html_e( 'Bands, solo artists, comedians, theatre companies, DJs', 'gobo-site' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Works with', 'gobo-site' ); ?></dt><dd><?php esc_html_e( 'Blocks, Elementor, shortcodes, any theme', 'gobo-site' ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Price', 'gobo-site' ); ?></dt><dd>
				<?php
				/* translators: 1: currency, 2: lowest Pro price */
				printf( esc_html__( 'Lite is free. Pro from %1$s%2$s, once.', 'gobo-site' ), esc_html( $cur ), esc_html( $tiers[0]['price'] ) );
				?>
			</dd></div>
		</dl>
	</div>
	<div class="gs-strip gs-strip--big" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
</section>

<?php if ( gobosite_has( 'lite' ) ) : ?>
<section class="gs-live">
	<div class="gs-wrap">
		<header class="gs-sechead">
			<p class="gs-num"><?php esc_html_e( 'Live demo', 'gobo-site' ); ?></p>
			<h2 class="gs-h2"><?php esc_html_e( 'This is the real plugin, not a screenshot.', 'gobo-site' ); ?></h2>
			<p><?php esc_html_e( 'Tap a date, filter by city, press I\'m going. It\'s a fictional band, but every button works.', 'gobo-site' ); ?></p>
		</header>
		<div class="gs-live__frame"><?php echo do_shortcode( '[gobo_tour_dates limit="6" filters="no" map="no"]' ); ?></div>
		<p class="gs-center"><a class="gs-btn" href="<?php echo esc_url( $demo ); ?>"><?php esc_html_e( 'Open the full demo, with the map and style panel', 'gobo-site' ); ?></a></p>
	</div>
</section>
<?php endif; ?>

<section class="gs-features" id="features">
	<div class="gs-wrap">
		<header class="gs-sechead">
			<p class="gs-num"><?php esc_html_e( 'Features', 'gobo-site' ); ?></p>
			<h2 class="gs-h2"><?php esc_html_e( 'Everything a tour page needs.', 'gobo-site' ); ?></h2>
			<p><?php esc_html_e( 'All the usual details, plus the things fans keep asking for.', 'gobo-site' ); ?></p>
		</header>
		<ol class="gs-grid">
			<?php
			$features = array(
				array( __( 'Ticket status that sells', 'gobo-site' ), __( 'Coming soon, pre-sale, on sale, nearly sold out with a live % left bar, and a bold sold out stamp.', 'gobo-site' ), '' ),
				array( __( 'Tours and festivals', 'gobo-site' ), __( 'Name each tour, tag festival appearances with your play days, and keep one tidy chronological list.', 'gobo-site' ), '' ),
				array( __( 'A page for every show', 'gobo-site' ), __( 'Times, prices, venue, on-sale countdown, add to calendar, share cards and Google event listings.', 'gobo-site' ), '' ),
				array( __( 'Secret shows', 'gobo-site' ), __( 'Hide dates behind a passcode so super fans see them first.', 'gobo-site' ), '' ),
				array( __( 'Filters fans understand', 'gobo-site' ), __( 'A shop-style location menu plus month, price, venue size, age and accessibility. Switch any of them off.', 'gobo-site' ), '' ),
				array( __( 'Past shows', 'gobo-site' ), __( 'Set lists, encores, playlists and photo galleries with photographer credits.', 'gobo-site' ), '' ),
				array( __( 'Animated tour map', 'gobo-site' ), __( 'A globe that flies city to city, with street maps around every venue and a Play the tour button.', 'gobo-site' ), 'pro' ),
				array( __( 'Alerts and an email list', 'gobo-site' ), __( 'Fans get an email when you add a show near them or tickets go on sale. Double opt-in, GDPR ready.', 'gobo-site' ), 'pro' ),
				array( __( 'Fan club and presales', 'gobo-site' ), __( 'Super-fan levels, a fan pass, presale codes and VIP packages.', 'gobo-site' ), 'pro' ),
				array( __( 'Fan photos and memories', 'gobo-site' ), __( 'Fans post photos and "I was there" memories. You approve every one.', 'gobo-site' ), 'pro' ),
				array( __( 'Votes and set lists', 'gobo-site' ), __( 'Bring us to your city votes, set list voting and a songbook with play counts.', 'gobo-site' ), 'pro' ),
				array( __( 'Fan insights', 'gobo-site' ), __( 'A demand map, show pulse and promoter-ready reports. The data stays in your own database.', 'gobo-site' ), 'pro' ),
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
			<p class="gs-num"><?php esc_html_e( 'Styling', 'gobo-site' ); ?></p>
			<h2 class="gs-h2"><?php esc_html_e( 'Nothing is hard-coded. Make it yours.', 'gobo-site' ); ?></h2>
			<p><?php esc_html_e( 'Start from a preset, then change every colour, gradient, badge, button and font. Use any Google font or upload your own, and see it change live.', 'gobo-site' ); ?></p>
			<p><a class="gs-btn gs-btn--grad" href="<?php echo esc_url( $demo ); ?>"><?php esc_html_e( 'Restyle the demo yourself', 'gobo-site' ); ?></a></p>
		</header>
		<ul class="gs-swatches" aria-label="<?php esc_attr_e( 'Style presets', 'gobo-site' ); ?>">
			<?php foreach ( gobosite_presets() as $key => $p ) : ?>
				<li style="<?php echo esc_attr( '--bg:' . $p['pal']['bg'] . ';--tx:' . $p['pal']['text'] . ';--g:' . $p['grad'] . ';--ac:' . $p['pal']['accent'] ); ?>">
					<a href="<?php echo esc_url( add_query_arg( 'look', $key, $demo ) ); ?>"><b>Aa</b><span><?php echo esc_html( $p['label'] ); ?></span><i></i></a>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>

<section class="gs-compare" id="compare">
	<div class="gs-wrap">
		<header class="gs-sechead">
			<p class="gs-num"><?php esc_html_e( 'Lite and Pro', 'gobo-site' ); ?></p>
			<h2 class="gs-h2"><?php esc_html_e( 'Start free. Upgrade when the tour gets bigger.', 'gobo-site' ); ?></h2>
		</header>
		<div class="gs-table" role="table">
			<?php
			$rows = array(
				array( __( 'Unlimited shows, tours and festivals', 'gobo-site' ), 1, 1 ),
				array( __( 'Ticket badges, % left bar, sold out stamp', 'gobo-site' ), 1, 1 ),
				array( __( 'Show pages, countdown, calendar, share cards', 'gobo-site' ), 1, 1 ),
				array( __( 'Location menu and filters', 'gobo-site' ), 1, 1 ),
				array( __( 'Passcode for secret shows', 'gobo-site' ), 1, 1 ),
				array( __( 'Past shows, set lists, galleries', 'gobo-site' ), 1, 1 ),
				array( __( 'Every colour and font, presets, saved styles', 'gobo-site' ), 1, 1 ),
				array( __( 'Blocks, Elementor widgets, shortcodes', 'gobo-site' ), 1, 1 ),
				array( __( 'Animated tour map and street maps', 'gobo-site' ), 0, 1 ),
				array( __( 'Near me and My shows filters', 'gobo-site' ), 0, 1 ),
				array( __( 'Alerts, email list, waitlist, presale codes', 'gobo-site' ), 0, 1 ),
				array( __( 'Fan club, fan profiles, squads, giveaways', 'gobo-site' ), 0, 1 ),
				array( __( 'Fan photos, memories, social wall', 'gobo-site' ), 0, 1 ),
				array( __( 'City votes, set list voting, songbook', 'gobo-site' ), 0, 1 ),
				array( __( 'Merch shop with Shopify and WooCommerce sync', 'gobo-site' ), 0, 1 ),
				array( __( 'Fan insights, A/B tests, import from Bandsintown or Songkick', 'gobo-site' ), 0, 1 ),
				array( __( 'No Gobo branding, priority support', 'gobo-site' ), 0, 1 ),
			);
			?>
			<div class="gs-table__row gs-table__head" role="row"><span role="columnheader"></span><span role="columnheader">Lite<small><?php esc_html_e( 'Free', 'gobo-site' ); ?></small></span><span role="columnheader">Pro<small><?php echo esc_html( sprintf( /* translators: 1: currency 2: price */ __( 'From %1$s%2$s once', 'gobo-site' ), $cur, $tiers[0]['price'] ) ); ?></small></span></div>
			<?php foreach ( $rows as $r ) : ?>
				<div class="gs-table__row" role="row">
					<span role="cell"><?php echo esc_html( $r[0] ); ?></span>
					<span role="cell" class="<?php echo $r[1] ? 'gs-yes' : 'gs-no'; ?>"><?php echo $r[1] ? '<b aria-label="' . esc_attr__( 'Included', 'gobo-site' ) . '"></b>' : '<b aria-label="' . esc_attr__( 'Not included', 'gobo-site' ) . '"></b>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span role="cell" class="gs-yes"><b aria-label="<?php esc_attr_e( 'Included', 'gobo-site' ); ?>"></b></span>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="gs-center"><a class="gs-btn gs-btn--line" href="<?php echo esc_url( $wporg ); ?>"><?php esc_html_e( 'Get Lite free', 'gobo-site' ); ?></a> <a class="gs-btn gs-btn--grad" href="<?php echo esc_url( $pricing ); ?>"><?php esc_html_e( 'See Pro pricing', 'gobo-site' ); ?></a></p>
	</div>
</section>

<section class="gs-own">
	<div class="gs-wrap gs-own__in">
		<p class="gs-num"><?php esc_html_e( 'Your data', 'gobo-site' ); ?></p>
		<h2 class="gs-display gs-display--md"><?php esc_html_e( 'Your fans. Your site. Your data.', 'gobo-site' ); ?></h2>
		<div class="gs-cols">
			<p><?php esc_html_e( 'Your dates live on your own website instead of inside someone else\'s widget, so fans stay on your pages and search engines credit you.', 'gobo-site' ); ?></p>
			<p><?php esc_html_e( 'Fan emails, votes and RSVPs are stored in your own WordPress database. Nothing is sent to us. Locations are kept at city level, with consent and double opt-in.', 'gobo-site' ); ?></p>
		</div>
	</div>
</section>

<section class="gs-final">
	<div class="gs-wrap gs-final__in">
		<h2 class="gs-display gs-display--md"><?php esc_html_e( 'Doors open now.', 'gobo-site' ); ?></h2>
		<p class="gs-hero__cta">
			<a class="gs-btn gs-btn--grad" href="<?php echo esc_url( $wporg ); ?>"><?php esc_html_e( 'Get Gobo free', 'gobo-site' ); ?></a>
			<a class="gs-btn gs-btn--line" href="<?php echo esc_url( $pricing ); ?>"><?php esc_html_e( 'Buy Pro', 'gobo-site' ); ?></a>
		</p>
	</div>
</section>
<?php
get_footer();
