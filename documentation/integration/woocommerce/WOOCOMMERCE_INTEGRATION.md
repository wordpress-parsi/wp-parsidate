# WooCommerce Integration for WP-Parsidate

## Overview

ParsiDate integration for WooCommerce. This addon is registered in `inc/App/Integration/Integration.php` and implemented by `WooCommerce`.

## Activation

- **Group:** E-commerce
- **Addon ID:** `woocommerce`
- **Detection:** Requires `woocommerce/woocommerce.php` and class `WooCommerce`. Integration hooks run in any WordPress locale when no Polylang/WPML language is set. The language-gated hooks are skipped only when Polylang or WPML reports a non-Persian language.
- **Activation mode:** Auto-enabled when required plugin is detected.

## Settings

`fix_prices`, `fix_persian_postcode`, `fix_persian_phone`, `dropdown_cities`, `validate_postcode`, `validate_phone`, `analytics_shamsi_date`, `fix_email_content_dates`, `fix_email_content_numbers` — all default `false`. Settings via `addTabSettings()`.

## Behavior

- Persian/English digits in prices, checkout, postcode and phone; Iranian phone/postcode validation; city dropdown (classic + block checkout); Jalali admin dates/datepickers; analytics overlay; email number and date handling; legacy gateway support and ParsiGate migration via `WcGateways`.

## Files and assets

- Implementation: `inc/App/Integration/WooCommerce.php`
- Assets: `assets/js/woocommerce-checkout-block-city{,.min}.js`, `assets/js/city-select.js`, `assets/js-admin/woocommerce{,.min}.js`, `assets/css-admin/woocommerce{,.min}.css`, `assets/js-admin/woocommerce-analytics{,.min}.js`, `assets/js-admin/wc-pg-blocks/wpp-wc-*-pg{,.min}.js`.
- Tests: `tests/unit/WooCommerceEmailDateTest.php`, `tests/unit/IntegrationLanguageGateTest.php`.
- Documentation: This document.

## Notes

- The language gate uses `Multilingual::isNonPersian()`. A site without Polylang or WPML has no multilingual language set, so the integration runs in any WordPress locale (for example `en_US`). It is skipped only when Polylang or WPML reports a non-Persian language.
- `fix_email_content_dates` converts Gregorian dates in visible email text to Shamsi for both HTML and plain-text emails (`woocommerce_mail_content`, priority 9, before the number conversion at priority 10). It recognizes English month names plus the configured `months_name_type` set, and digits follow `conv_dates`. Markup, `script`/`style` blocks and plain-text URLs (`http://`, `https://`, `www.`) are protected. A named date may wrap onto one new line between its parts, so dates wrapped by WooCommerce's 70-character plain-text wrapping still convert. Dates are skipped when both `persian_date` and `dual_date` are enabled because they already show both calendars.
- Declares HPOS/product caching compatibility.
- Gateway code lives under `inc/App/Integration/WooCommerce/`.

## See also

- [Integration index](../INTEGRATIONS.md)

## License

GPL v2 or later.
