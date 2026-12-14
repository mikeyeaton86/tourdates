<?php
/**
 * Coming soon: shown to visitors while Customize > Laminate site > Coming soon page is ticked.
 * Stand-alone on purpose: no plugin scripts, nothing to break, loads in one go.
 *
 * @package LaminateSite
 */

defined( 'ABSPATH' ) || exit;
$css   = LAMSITE_URL . '/assets/site.css?ver=' . LAMSITE_VER;
$email = lamsite_opt( 'support_email' );
$email = $email ? $email : 'support@' . wp_parse_url( home_url(), PHP_URL_HOST );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php esc_html_e( 'Laminate Tour Dates: coming soon', 'laminate-site' ); ?></title>
<meta name="description" content="<?php echo esc_attr( lamsite_opt( 'soon_text' ) ); ?>">
<meta property="og:title" content="<?php esc_attr_e( 'Laminate Tour Dates: coming soon', 'laminate-site' ); ?>">
<meta property="og:description" content="<?php echo esc_attr( lamsite_opt( 'soon_text' ) ); ?>">
<meta property="og:image" content="<?php echo esc_url( LAMSITE_URL . '/assets/og-card.png' ); ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="<?php echo esc_url( LAMSITE_URL . '/assets/logomark.svg' ); ?>" type="image/svg+xml">
<link rel="preload" href="<?php echo esc_url( LAMSITE_URL . '/assets/fonts/inter-tight.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?php echo esc_url( $css ); ?>">
<style>
	body.gs-soon { min-height: 100svh; display: flex; flex-direction: column; color: #fff; background: var(--gs-night); overflow-x: hidden; }
	.gs-soon__main { flex: 1; display: grid; grid-template-columns: minmax(0, 1fr); align-content: center; gap: 0; padding: clamp(32px, 8vh, 96px) var(--gs-pad); max-width: var(--gs-wrap); width: 100%; margin: 0 auto; position: relative; }
	.gs-soon__glow { position: fixed; inset: auto -20vw -40vh auto; width: 80vw; height: 80vw; border-radius: 50%; background: var(--gs-grad); filter: blur(120px); opacity: .22; pointer-events: none; animation: gs-soon-drift 14s ease-in-out infinite alternate; }
	@keyframes gs-soon-drift { to { transform: translate(-12vw, -10vh) rotate(40deg); } }
	.gs-soon__brand { display: flex; align-items: center; gap: 14px; font: 800 22px/1 var(--gs-head); letter-spacing: -.03em; margin: 0 0 clamp(40px, 9vh, 90px); }
	.gs-soon__brand .gs-mark { animation: gs-soon-spin 9s linear infinite; }
	@keyframes gs-soon-spin { to { transform: rotate(360deg); } }
	.gs-soon__label { font: 800 15px/1 var(--gs-head); padding-top: 14px; border-top: 3px solid currentColor; width: max-content; margin: 0 0 22px; }
	.gs-soon h1 { font: 800 clamp(48px, 11vw, 168px)/.98 var(--gs-head); letter-spacing: -.055em; margin: 0 0 .25em; }
	.gs-soon h1 span { padding-bottom: .06em; background: var(--gs-grad); -webkit-background-clip: text; background-clip: text; color: transparent; }
	.gs-soon__text { font-size: clamp(18px, 2vw, 24px); line-height: 1.45; max-width: 30em; color: var(--gs-mist); margin: 0 0 1.6em; }
	.gs-soon__credits { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(150px, 40vw), 1fr)); gap: 18px 28px; max-width: 760px; font-size: 15px; }
	.gs-soon__credits b { display: block; font: 800 13px/1.3 var(--gs-head); margin-bottom: 4px; }
	.gs-soon__credits span, .gs-soon__credits a { color: var(--gs-mist); text-decoration: none; }
	.gs-soon__credits a:hover { color: #fff; }
	@media (prefers-reduced-motion: reduce) { .gs-soon__glow, .gs-soon__brand .gs-mark { animation: none; } }
</style>
</head>
<body class="gs-soon">
<div class="gs-soon__glow" aria-hidden="true"></div>
<main class="gs-soon__main">
	<p class="gs-soon__brand"><?php echo lamsite_mark( 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?><span>Laminate Tour Dates</span></p>
	<p class="gs-soon__label"><?php esc_html_e( 'Coming soon', 'laminate-site' ); ?></p>
	<h1><?php esc_html_e( 'Your tour,', 'laminate-site' ); ?><br><span><?php esc_html_e( 'on your site.', 'laminate-site' ); ?></span></h1>
	<p class="gs-soon__text"><?php echo esc_html( lamsite_opt( 'soon_text' ) ); ?></p>
	<div class="gs-soon__credits">
		<p><b><?php esc_html_e( 'For', 'laminate-site' ); ?></b><span><?php esc_html_e( 'Bands, comedians, theatre companies', 'laminate-site' ); ?></span></p>
		<p><b><?php esc_html_e( 'Runs on', 'laminate-site' ); ?></b><span>WordPress</span></p>
		<p><b><?php esc_html_e( 'Editions', 'laminate-site' ); ?></b><span><?php esc_html_e( 'Lite (free) and Pro', 'laminate-site' ); ?></span></p>
		<p><b><?php esc_html_e( 'Say hello', 'laminate-site' ); ?></b><a href="mailto:<?php echo esc_attr( antispambot( $email ) ); ?>"><?php echo esc_html( antispambot( $email ) ); ?></a></p>
	</div>
</main>
<div class="gs-strip gs-strip--big" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
<?php echo lamsite_analytics_tag(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function. ?>
</body>
</html>
