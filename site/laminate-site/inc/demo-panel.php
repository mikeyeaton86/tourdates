<?php
/**
 * The live demo's style panel. Visitors restyle the real plugin in their own browser:
 * the panel only changes CSS variables on the page, so nothing is ever saved on the site.
 *
 * @package LaminateSite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Does this page get the style panel? The demo pages and every show page.
 *
 * @return bool
 */
function lamsite_is_demo() {
	if ( is_singular( 'lamtd_show' ) ) {
		return true;
	}
	if ( ! is_page() ) {
		return false;
	}
	$demo = get_page_by_path( 'demo' );
	if ( ! $demo ) {
		return false;
	}
	$id = get_queried_object_id();
	return $id === $demo->ID || in_array( $demo->ID, get_post_ancestors( $id ), true );
}

/**
 * Every preset's full palette and gradient, straight from the plugin, so the panel
 * always matches what an artist would get.
 *
 * @return array
 */
function lamsite_presets() {
	if ( ! class_exists( 'LAMTD_Settings' ) ) {
		return array();
	}
	$out = array();
	$st  = LAMTD_Settings::style_defaults();
	foreach ( LAMTD_Settings::presets() as $key => $p ) {
		$pal         = LAMTD_Settings::palette( $key, array() );
		$out[ $key ] = array(
			'label' => $p['label'],
			'pal'   => $pal,
			'grad'  => LAMTD_Settings::gradient( $pal, $st ),
		);
	}
	return $out;
}

/**
 * Fonts offered in the panel. The plugin itself offers every Google font; this is a short list.
 *
 * @return array
 */
function lamsite_demo_fonts() {
	return array( 'Inter Tight', 'Inter', 'Archivo', 'Space Grotesk', 'DM Sans', 'Manrope', 'Syne', 'Anton', 'Bebas Neue', 'Bodoni Moda', 'Playfair Display', 'Fraunces', 'Jost', 'Outfit', 'Space Mono', 'IBM Plex Mono' );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! lamsite_is_demo() ) {
			return;
		}
		wp_enqueue_script( 'laminate-site-dates', LAMSITE_URL . '/assets/dates.js', array(), LAMSITE_VER, true );
		wp_enqueue_script( 'laminate-site-panel', LAMSITE_URL . '/assets/panel.js', array( 'laminate-site-dates' ), LAMSITE_VER, true );
		wp_localize_script(
			'laminate-site-panel',
			'laminatePanel',
			array(
				'presets' => lamsite_presets(),
				'fonts'   => lamsite_demo_fonts(),
				'start'   => class_exists( 'LAMTD_Settings' ) ? LAMTD_Settings::value( 'preset' ) : 'stadium',
				'demo'    => get_permalink( get_page_by_path( 'demo' ) ),
				'dates'   => lamsite_date_style(),
				'show'    => is_singular( 'lamtd_show' ) && class_exists( 'LAMTD_Show' ) ? lamsite_show_days( LAMTD_Show::get( get_queried_object_id() ) ) : null,
			)
		);
	},
	20
);

/**
 * The site's own date settings, which the panel starts from. Null when the plugin is too old to have them.
 *
 * @return array|null
 */
function lamsite_date_style() {
	if ( ! class_exists( 'LAMTD_Dates' ) || ! class_exists( 'LAMTD_Settings' ) ) {
		return null;
	}
	$st  = wp_parse_args( (array) LAMTD_Settings::value( 'style' ), LAMTD_Settings::style_defaults() );
	$out = array();
	foreach ( array( 'date_fmt', 'date_custom', 'date_sep', 'date_layout', 'date_dow', 'date_year', 'date_case', 'size_date', 'size_dtext' ) as $k ) {
		$out[ $k ] = $st[ $k ];
	}
	return $out;
}

/**
 * A show's dates as plain data, so assets/dates.js can write them in the format a visitor picks.
 *
 * @param array $s Show, from LAMTD_Show::get().
 * @return array date, and end, play and was where the show has them.
 */
function lamsite_show_days( $s ) {
	$out = array( 'date' => $s['date'] );
	if ( 'festival' === $s['type'] ) {
		if ( $s['end_date'] && $s['end_date'] !== $s['date'] ) {
			$out['end'] = $s['end_date'];
		}
		if ( $s['play_days'] ) {
			$out['play'] = implode( ' ', $s['play_days'] );
		}
	}
	$notice = class_exists( 'LAMTD_Notices' ) ? LAMTD_Notices::get( $s ) : null;
	if ( $notice && $notice['old_date'] ) {
		$out['was'] = $notice['old_date'];
	}
	return $out;
}

add_filter(
	'lamtd_row_attr',
	function ( $attr, $s ) {
		if ( lamsite_is_demo() ) {
			foreach ( lamsite_show_days( $s ) as $k => $v ) {
				$attr[ 'gs-' . $k ] = $v;
			}
		}
		return $attr;
	},
	10,
	2
);

/**
 * The preset that matches the home page's own colours, so choosing it puts the page back to normal.
 *
 * @return string
 */
function lamsite_home_look() {
	return 'stadium';
}

/**
 * Home page: the preset cards restyle the page itself (assets/home-look.js).
 */
add_action(
	'wp_enqueue_scripts',
	function () {
		$presets = lamsite_presets();
		if ( ! is_front_page() || ! $presets ) {
			return;
		}
		wp_enqueue_script( 'laminate-site-home-look', LAMSITE_URL . '/assets/home-look.js', array(), LAMSITE_VER, true );
		wp_localize_script(
			'laminate-site-home-look',
			'laminateHome',
			array(
				'presets' => $presets,
				'start'   => lamsite_home_look(),
				/* translators: %s: preset name */
				'on'      => __( 'This whole page is now in %s. Scroll up to see the tour dates.', 'laminate-site' ),
			)
		);
	},
	20
);

/**
 * Home page: paint the look chosen earlier in this tab before the page renders.
 */
add_action(
	'wp_head',
	function () {
		if ( ! is_front_page() ) {
			return;
		}
		?>
<script id="gs-home-look-early">
(function () {
	try {
		var d = JSON.parse(sessionStorage.getItem('laminate-home-look') || 'null');
		if (!d || !d.css) { return; }
		var st = document.createElement('style');
		st.id = 'gs-look';
		st.textContent = d.css;
		document.head.appendChild(st);
		document.documentElement.classList.add('gs-look');
	} catch (e) { /* storage blocked */ }
})();
</script>
		<?php
	},
	1
);

/**
 * Paint the visitor's saved look before the page renders, so changing demo pages
 * never flashes the default colours. panel.js saves the finished CSS for this.
 */
add_action(
	'wp_head',
	function () {
		if ( ! lamsite_is_demo() ) {
			return;
		}
		?>
<script id="gs-look-early">
(function () {
	try {
		if (/[?&]look=/.test(location.search)) { return; }
		var d = JSON.parse(localStorage.getItem('laminate-demo-look-css') || 'null');
		if (!d || !d.css) { return; }
		var st = document.createElement('style');
		st.id = 'gs-look';
		st.textContent = d.css;
		document.head.appendChild(st);
		if (d.dates) {
			// The dates are rewritten by panel.js at the end of the page: keep them out of sight until then.
			var root = document.documentElement;
			root.classList.add('gs-dates-wait');
			setTimeout(function () { root.classList.remove('gs-dates-wait'); }, 3000);
		}
		Object.keys(d.fonts || {}).forEach(function (f) {
			var l = document.createElement('link');
			l.rel = 'stylesheet'; l.href = d.fonts[f]; l.setAttribute('data-gs-font', f);
			document.head.appendChild(l);
		});
		var cls = d.cls || [];
		var fix = function (el) {
			if (!cls.length) { return; } // A preset picked on the home page: colours only.
			Array.prototype.slice.call(el.classList).forEach(function (c) {
				if (/^lamtd--(line|fill|badge)-/.test(c)) { el.classList.remove(c); }
			});
			cls.forEach(function (c) { el.classList.add(c); });
		};
		var mo = new MutationObserver(function (ms) {
			ms.forEach(function (m) {
				m.addedNodes.forEach(function (n) {
					if (n.nodeType === 1 && n.classList.contains('lamtd')) { fix(n); }
					// The visitor's map style, set before the Pro map starts so it never flashes the default.
					if (n.nodeType === 1 && d.map && (d.map.style || d.map.grid !== '') && n.hasAttribute('data-lamtdp-map')) {
						var raw = n.getAttribute('data-look') || '{}', lk = {};
						try { lk = JSON.parse(raw) || {}; } catch (e2) {}
						n.setAttribute('data-gs-base', raw);
						if (d.map.style) { lk.style = d.map.style; }
						if (d.map.grid !== '' && d.map.grid !== undefined) { lk.grid = +d.map.grid; }
						n.setAttribute('data-look', JSON.stringify(lk));
					}
				});
			});
		});
		mo.observe(document.documentElement, { childList: true, subtree: true });
		document.addEventListener('DOMContentLoaded', function () { mo.disconnect(); });
	} catch (e) { /* storage blocked */ }
})();
</script>
		<?php
	},
	1
);

/**
 * Demo sub-navigation: one link per demo page.
 */
function lamsite_demo_nav() {
	$demo = get_page_by_path( 'demo' );
	if ( ! $demo ) {
		return;
	}
	$kids = get_pages(
		array(
			'parent'      => $demo->ID,
			'sort_column' => 'menu_order',
		)
	);
	$cur  = get_queried_object_id();
	echo '<nav class="gs-demonav" aria-label="' . esc_attr__( 'Demo pages', 'laminate-site' ) . '"><div class="gs-wrap gs-demonav__in">';
	echo '<a href="' . esc_url( get_permalink( $demo ) ) . '"' . ( $cur === $demo->ID ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Tour dates', 'laminate-site' ) . '</a>';
	foreach ( $kids as $k ) {
		$pro = get_post_meta( $k->ID, '_lamsite_pro', true );
		echo '<a href="' . esc_url( get_permalink( $k ) ) . '"' . ( $cur === $k->ID ? ' aria-current="page"' : '' ) . '>' . esc_html( $k->post_title ) . ( $pro ? ' <i class="gs-pro">Pro</i>' : '' ) . '</a>';
	}
	if ( defined( 'LAMTDP_VERSION' ) ) {
		// Pro opens the tour alerts pop-up from any link ending in #laminate-alerts (and on load with that hash).
		echo '<a class="gs-demonav__alerts" href="' . esc_url( get_permalink( $demo ) . '#laminate-alerts' ) . '"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15L6 16Zm4 3.5a2 2 0 0 0 4 0" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>' . esc_html__( 'Tour alerts', 'laminate-site' ) . ' <i class="gs-pro">Pro</i></a>';
	}
	echo '</div>';
	$arrow = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.5 6 8.5 12l6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	echo '<button type="button" class="gs-demonav__arrow is-prev" data-dir="-1" aria-label="' . esc_attr__( 'Scroll demo pages left', 'laminate-site' ) . '" hidden>' . $arrow . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
	echo '<button type="button" class="gs-demonav__arrow is-next" data-dir="1" aria-label="' . esc_attr__( 'Scroll demo pages right', 'laminate-site' ) . '" hidden>' . $arrow . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
	echo '</nav>';
	// Runs straight after the menu is parsed: put it back where the visitor left it, before it paints.
	?>
<script>
(function () {
	var nav = document.querySelector('.gs-demonav'), row = nav && nav.querySelector('.gs-demonav__in');
	if (!row) { return; }
	var KEY = 'laminate-demonav-x', cur = row.querySelector('[aria-current]');
	try { var x = sessionStorage.getItem(KEY); if (x !== null) { row.scrollLeft = +x; } } catch (e) {}
	function centre(smooth) {
		if (!cur) { return; }
		var to = cur.offsetLeft - (row.clientWidth - cur.offsetWidth) / 2;
		row.scrollTo({ left: Math.max(0, to), behavior: smooth ? 'smooth' : 'auto' });
	}
	function ends() {
		var max = row.scrollWidth - row.clientWidth;
		nav.classList.toggle('can-prev', row.scrollLeft > 4);
		nav.classList.toggle('can-next', row.scrollLeft < max - 4);
		nav.querySelectorAll('.gs-demonav__arrow').forEach(function (b) { b.hidden = max <= 4; });
	}
	row.addEventListener('scroll', ends, { passive: true });
	window.addEventListener('resize', ends);
	nav.addEventListener('click', function (e) {
		var b = e.target.closest('.gs-demonav__arrow');
		if (b) {
			row.scrollBy({ left: +b.getAttribute('data-dir') * row.clientWidth * 0.7, behavior: 'smooth' });
			return;
		}
		if (e.target.closest('a')) {
			try { sessionStorage.setItem(KEY, row.scrollLeft); } catch (err) {}
		}
	});
	ends();
	requestAnimationFrame(function () { centre(true); });
})();
</script>
	<?php
}
