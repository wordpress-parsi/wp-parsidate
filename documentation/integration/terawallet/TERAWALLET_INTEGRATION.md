# TeraWallet Integration for WP-Parsidate

## Overview

ParsiDate integration for TeraWallet (`woo-wallet`). This addon is registered in `inc/App/Integration/Integration.php` and implemented by `TeraWallet`.

TeraWallet renders the account-statement date range, the admin referral-report date filters and the admin export date filters as native `<input type="date">` fields. Browsers always display native date inputs in the Gregorian calendar, so the addon replaces them with Jalali datepickers while keeping the submitted and stored values Gregorian.

## Activation

- **Group:** E-commerce
- **Addon ID:** `terawallet`
- **Detection:** Requires `woo-wallet/woo-wallet.php`, function `woo_wallet` or constant `WOO_WALLET_PLUGIN_VERSION`.
- **Activation mode:** Requires internal addon opt-in.

## Settings

`datepicker=true`.

## Behavior

- **Account statement (frontend):** The `From` and `To` fields on the statement tab use the Jalali datepicker. The hidden Gregorian inputs keep the original `from` / `to` names, so `WooWallet_Statement_Service::resolve_range()` continues to receive `Y-m-d` Gregorian dates and the statement, pagination and CSV export are unchanged.
- **Referral report (admin):** `referral_after` and `referral_before` use the Jalali datepicker while the report query still receives Gregorian dates.
- **Export (admin):** The exporter's From/To date fields use the Jalali datepicker. The original hidden input keeps the `terawallet-exporter-from-date` / `terawallet-exporter-to-date` classes and a Gregorian value, so the exporter AJAX request still posts Gregorian `start_date` / `end_date`.
- **Displayed dates:** Statement periods/rows, dashboard transactions, admin transaction details, the referral report and wallet emails already go through `date_i18n()` / `WC_DateTime::date_i18n()`, which WP-Parsidate converts when the `persian_date` setting is enabled. Exported CSV values stay Gregorian.
- **Language gate:** Hooks and callbacks use `Multilingual::isNonPersian()`: they run in any WordPress locale when no Polylang/WPML language is set and skip only when a non-Persian language is reported. Callbacks re-check at call time because Polylang can resolve the language after init.

## Files and assets

- Implementation: `inc/App/Integration/TeraWallet.php`
- Assets: `assets/js/terawallet-jalali-date{,.min}.js`, `assets/js-admin/terawallet-jalali-date{,.min}.js`, `assets/css-admin/terawallet.css`, shared `jalali-date.js` engine, `jalalidatepicker.min.js` and picker CSS.
- Tests: `tests/js/terawallet-jalali-date.test.js`, `tests/unit/IntegrationLanguageGateTest.php`, `tests/unit/AddonRegistryTest.php`.
- Documentation: This document.

## Notes

- Stored and submitted dates remain Gregorian.
- The statement page is detected through the `woo-wallet` query var (`statement`) on the My Account endpoint, or `wallet_action=statement` for the `[woo-wallet]` shortcode.
- Admin assets load only on the `terawallet-exporter` and `woo-wallet-referral-report` screens.

## See also

- [Integration index](../INTEGRATIONS.md)
- [Issue #367](https://github.com/wordpress-parsi/wp-parsidate/issues/367)

## License

GPL v2 or later.
