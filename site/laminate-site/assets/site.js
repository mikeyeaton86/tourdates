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
