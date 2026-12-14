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

// Promo video: plays in a lightbox. Nothing loads from YouTube or Vimeo until the visitor presses play.
(function () {
	'use strict';
	var cards = document.querySelectorAll('[data-gs-video]');
	if (!cards.length) {
		return;
	}
	var dlg = document.createElement('dialog');
	dlg.className = 'gs-film__dlg';
	dlg.setAttribute('aria-label', 'Video');
	dlg.innerHTML = '<button type="button" class="gs-film__x" aria-label="Close">×</button><div class="gs-film__box"></div>';
	document.body.appendChild(dlg);
	var box = dlg.querySelector('.gs-film__box');
	var from = null;
	function close() {
		if (dlg.open) {
			dlg.close();
		}
	}
	dlg.addEventListener('close', function () {
		box.innerHTML = '';
		document.documentElement.classList.remove('gs-film-open');
		if (from) {
			from.focus();
		}
	});
	dlg.querySelector('.gs-film__x').addEventListener('click', close);
	dlg.addEventListener('click', function (e) {
		if (e.target === dlg) {
			close();
		}
	});
	cards.forEach(function (c) {
		c.addEventListener('click', function () {
			var v;
			try { v = JSON.parse(c.getAttribute('data-gs-video')); } catch (e) { return; }
			from = c;
			var el;
			if (v.type === 'file') {
				el = document.createElement('video');
				// Phones, small tablets and data-saver connections get the light file when there is one.
				var conn = navigator.connection || {};
				var small = Math.max(screen.width, screen.height) <= 1024 || conn.saveData || /(^|-)2g$|^3g$/.test(conn.effectiveType || '');
				el.src = v.phone && small ? v.phone : v.src;
				el.controls = true;
				el.autoplay = true;
				el.playsInline = true;
			} else {
				el = document.createElement('iframe');
				el.src = v.src;
				el.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
				el.allowFullscreen = true;
				el.title = 'Video';
			}
			box.appendChild(el);
			document.documentElement.classList.add('gs-film-open');
			dlg.showModal();
		});
	});
})();
