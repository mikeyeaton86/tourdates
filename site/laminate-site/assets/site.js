/* Laminate Site: menu, reveal-on-scroll and the Freemius buy buttons. */
(function () {
	'use strict';

	// Mobile menu.
	var burger = document.querySelector('.gs-burger');
	if (burger) {
		burger.addEventListener('click', function () {
			var open = burger.getAttribute('aria-expanded') !== 'true';
			burger.setAttribute('aria-expanded', open ? 'true' : 'false');
			document.body.classList.toggle('gs-menu-open', open);
		});
	}

	// Sections rise in as they scroll into view (skipped for reduced motion).
	var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var items = document.querySelectorAll('.gs-reveal, .gs-sechead, .gs-card, .gs-plan, .gs-swatches li, .gs-table__row');
	if (!still && 'IntersectionObserver' in window) {
		var io = new IntersectionObserver(function (es) {
			es.forEach(function (e) {
				if (e.isIntersecting) {
					e.target.classList.add('is-in');
					io.unobserve(e.target);
				}
			});
		}, { rootMargin: '0px 0px -8% 0px' });
		items.forEach(function (el, i) {
			el.classList.add('gs-rise');
			el.style.setProperty('--d', (i % 6) * 60 + 'ms');
			io.observe(el);
		});
	}

	// Freemius overlay checkout. The checkout must be created as the page loads,
	// so Freemius's cart-recovery emails can reopen it.
	var cfg = window.lamSite && window.lamSite.checkout;
	var buttons = document.querySelectorAll('[data-gs-buy]');
	if (!buttons.length || !cfg || !cfg.product_id || !window.FS || !window.FS.Checkout) {
		return;
	}
	var checkout = new window.FS.Checkout({
		product_id: cfg.product_id,
		plan_id: cfg.plan_id,
		public_key: cfg.public_key,
		image: cfg.image
	});
	buttons.forEach(function (b) {
		b.addEventListener('click', function (e) {
			e.preventDefault();
			checkout.open({
				title: cfg.title,
				licenses: b.getAttribute('data-gs-buy'),
				billing_cycle: 'lifetime',
				purchaseCompleted: function () {},
				success: function () {
					if (cfg.thanks) {
						window.location.href = cfg.thanks;
					}
				}
			});
		});
	});
})();

// Promo video: plays in place, inside the cover, so visitors can keep scrolling and using the site.
// Nothing loads from YouTube or Vimeo until the visitor presses play.
(function () {
	'use strict';
	document.querySelectorAll('[data-gs-video]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var v;
			try { v = JSON.parse(btn.getAttribute('data-gs-video')); } catch (e) { return; }
			var card = btn.parentNode;
			var el;
			if (v.type === 'file') {
				el = document.createElement('video');
				// A taller phone cut plays only where the card has its shape (the same 640px rule as the CSS).
				// A same-shape light file goes to phones, small tablets and data-saver connections.
				var conn = navigator.connection || {};
				var small = v.tall ? window.matchMedia('(max-width: 640px)').matches : (Math.max(screen.width, screen.height) <= 1024 || conn.saveData || /(^|-)2g$|^3g$/.test(conn.effectiveType || ''));
				el.src = v.phone && small ? v.phone : v.src;
				el.controls = true;
				el.autoplay = true;
				el.playsInline = true;
				var img = btn.querySelector('img');
				if (img) {
					el.poster = img.currentSrc || img.src;
				}
				// Pause when it scrolls out of view; the visitor presses play to carry on.
				if ('IntersectionObserver' in window) {
					new IntersectionObserver(function (es) {
						es.forEach(function (x) {
							if (!x.isIntersecting && !el.paused) {
								el.pause();
							}
						});
					}, { threshold: 0.15 }).observe(el);
				}
			} else {
				el = document.createElement('iframe');
				el.src = v.src;
				el.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
				el.allowFullscreen = true;
				el.title = btn.getAttribute('aria-label') || 'Video';
			}
			el.className = 'gs-film__media';
			card.appendChild(el);
			card.classList.add('is-playing');
			btn.hidden = true;
			el.focus({ preventScroll: true });
			if (el.play) {
				var pr = el.play();
				if (pr && pr.catch) {
					pr.catch(function () {});
				}
			}
		});
	});
})();
