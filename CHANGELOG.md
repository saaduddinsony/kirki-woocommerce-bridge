# Changelog

## 1.0.1 (2026-12-01)

Compatibility with Kirki 6.4.4, Kirki Pro 6.4.4 and Kirki eCommerce 1.0.3.

- Targets Kirki 6.4.4 (26 November 2026, tested up to WordPress 7.1.5) and WooCommerce 11.3.1. Nothing newer than Kirki 6.4.4 or Kirki Pro 6.4.4 was published on [kirki.com/releases](https://kirki.com/releases/) or WordPress.org as of 1 December 2026.
- Element rendering also listens on `kirki_element_generator_{element name}`. Kirki 6.4.4 calls that hook when a stored block has no external `source`, which a collaboration bulk update can drop. The source hook is unchanged, and Kirki calls only one of the two.
- Editor handles are put back on `$kirki_editor_assets` at priority 99. Kirki 6.4.4 still fills that list at priority 1 and dequeues everything else at priority 100. Kirki Pro can replace the list when it loads its editor bundle.
- Insert-panel icons are passed as `svg` and `icon`. The panel reads `svg`.
- The editor script registers again only if `window.kirki.RegisterElement` is replaced, so a later Pro bundle does not lose the WooCommerce elements and does not list them twice.
- Status (`GET /kirki-woo/v1/status`) adds `compat.platform`. Existing status keys are unchanged. The bridge warns in wp-admin when Kirki is newer than 6.4.4, when Pro does not expose a version, or when free Kirki and Kirki Pro versions differ.
- Kirki eCommerce 1.0.3 still ships `var _=[]` in `site.js` on `kirki-ecommerce-site-scripts`, and its page-id helpers are unchanged. The Underscore repair and the page-conflict check still apply. `[kecom_mini_cart]` is still registered only when Kirki eCommerce is inactive.

## 1.0.0 (2026-11-22)

First release.

- 36 Kirki elements for WooCommerce: single product parts, product grid, shop filters, sorting, pagination, search, category grid, archive title and description, breadcrumbs, notices, mini cart, cart, cart totals, cross-sells, checkout, my account and order tracking.
- Starter layouts and template rules for 10 WooCommerce contexts, with conditions.
- Kirki dynamic content: 33 product fields and 11 store fields. WooCommerce collections for Kirki's Collection element.
- Shortcodes `[kirki_woo_element]`, `[kirki_woo_mini_cart]` and `[kirki_woo]`. `[kecom_mini_cart]` is served from WooCommerce when Kirki eCommerce is not active.
- REST API `kirki-woo/v1` and WordPress Abilities (`kirki-woo/*`) with 21 operations, documented in `docs/API.md`.
- Coexistence with Kirki eCommerce:
  - Everything is namespaced.
  - Page conflicts are detected.
  - Includes a fix for Kirki eCommerce 1.0.2 overwriting `window._`, which broke WooCommerce variable products.
- HPOS, cart/checkout blocks and product block editor compatibility declared.
