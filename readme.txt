=== Parsi Date | بسته فارسی ساز وردپرس و ووکامرس پارسی دیت ===
Contributors: lord_viper, man4toman, parselearn, yazdaniwp, saeedfard, iehsanir, wordpress-parsi
Donate link: https://wp-parsi.com/support/
Tags: Shamsi, Persian, Jalali, WooCommerce, ووکامرس
Requires at least: 5.3
Tested up to: 7.1
Stable tag: 6.6.2
Requires PHP: 7.4
License: GPLv3

Persian date support for WordPress and WooCommerce

== Description ==

ParsiDate is a powerful plugin developed by Persian contributors to enhance the WordPress experience for Farsi users. It provides full support for the Shamsi (Jalali) calendar across the WordPress dashboard and front-end, fixes character display issues, and improves Right-to-Left (RTL) compatibility. With seamless integration into core features and popular plugins like WooCommerce and Gravity Forms, ParsiDate makes managing Persian websites easier and more professional.

= Key Features: =

= Date & Calendar Functionality =
* Shamsi (شمسی) Calendar - Complete Solar Hijri calendar support
* Date Conversion - Automatic conversion throughout WordPress
* Archive Widgets - Shamsi date-based post archives
* Calendar Widget - Interactive Persian calendar widget
* Permalink Support - Shamsi dates in custom permalinks

= Editor & Admin Integration =
* Gutenberg Support - Shamsi date picker in Block Editor
* ACF Integration - Persian date field type for Advanced Custom Fields
* Admin Dates - Shamsi dates throughout WordPress admin dashboard
* Content Dates - Automatic Persian dates in posts, pages, comments, and archives

= Commerce & E-commerce =
* WooCommerce Ready - Full WooCommerce (ووکامرس) compatibility with Persian dates
* Product Support - Persian dates for orders, products, and customer data
* Support for Iranian payment gateways with [ParsiGate](https://wordpress.org/plugins/parsigate/) addon
  - Bank gateways: Mellat, Parsian, Pasargad, Sadaad, Melli, Behpardakht, Asan Pardakht, Saman, Saderat, Eghtesad Novin, Iran Kish, Sepehr
  - Installment gateways: SnappPay, Tara, Digipay, Azki
  - Intermediary gateways: Zibal, Zarinpal, PayPing, Aghayepardakht
  - Test gateway for simulating purchases without a bank account
* Order SMS notifications through Iranian SMS panels with the free [ParsiSMS](https://wordpress.org/plugins/parsisms/) plugin
  - Panels: Kavenegar, MeliPayamak, IPPanel, Mediana, SMS.ir
  - Create and manage your panel's templates (patterns) right from WordPress, with their approval status
  - Messages for every order status, postal tracking code, and store managers (new order, low or out of stock)

= Text & Character Processing =
* Arabic to Persian - Automatic character conversion (ي/ك to ی/ک)
* Number Localization - Convert Eastern Arabic and Latin numerals
* Full RTL Support - Complete right-to-left text direction optimization
* TinyMCE Adjustments - RTL-optimized WordPress editor

= Performance =
* Lightweight - Minimal resource usage and fast performance
* Efficient - Optimized code for production environments
* WP-Planet Widget - Integration with [WP-Planet.ir](https://wp-planet.ir)

== Installation ==

1. Upload plugin folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. To use the archives widget, go to 'Widgets' and choose 'بایگانی تاریخ خورشیدی'
4. To use the calendar widget, go to 'Widgets' and choose 'گاه‌شمار تاریخ خورشیدی'

== Screenshots ==

1. Dashboard tab
2. Core settings
3. Conversions settings
4. Tools settings
5. Integration and addon settings
6. Addon tab
7. WooCommerce settings

== Upgrade Notice ==

= 6.6.2 =
Fixes order dates moved 621 years ahead (e.g. "26 Bahman 2026") when an order is saved with Persian WooCommerce active, and repairs the orders already affected. / رفع به‌هم‌ریختگی تاریخ سفارش‌ها در کنار ووکامرس فارسی و اصلاح سفارش‌های قبلی.

= 6.6.1 =
Fixes a "regular expression is too large" warning on long pages, where numbers were not converted. / رفع هشدار «regular expression is too large» در صفحه‌های طولانی.

= 6.6 =
If you use a Parsi Date bank gateway (Parsian, Pasargad, Mellat, Melli), install ParsiGate: the gateways will be removed from Parsi Date in version 7.0. / اگر از درگاه بانکی پارسی‌دیت استفاده می‌کنید، پارسی‌گیت را نصب کنید؛ درگاه‌ها در نسخه‌ی ۷.۰ حذف می‌شوند.

== Changelog ==

= 6.6.3 =
* Add: WooCommerce option to convert Gregorian dates in email content (HTML and plain text) to Shamsi
* Fix: Machine-readable dates (ISO 8601, RFC, Unix timestamp) were converted to Jalali, so the post date block's `<time datetime>` was 3.5 hours off and Rank Math's `article:published_time` was invalid. These formats now stay Gregorian and keep the site timezone [#365](https://github.com/wordpress-parsi/wp-parsidate/issues/365)
* Fix: The minified WooCommerce block-checkout city script threw `ReferenceError: WpPdWcCitySelector is not defined` in production, so the city dropdown did not load. The source now avoids Terser's `if_return` hoisting issue [#366](https://github.com/wordpress-parsi/wp-parsidate/pull/366)

= 6.6.2 =
* Fix: With Persian WooCommerce active, saving an order from the edit screen (e.g. changing its status) moved the order date 621 years ahead, shown as "26 Bahman 2026" instead of "5 Azar 1405". Persian WooCommerce reads the order date again as Jalali after Parsi Date has converted it; Parsi Date now restores the right date after every other handler
* New: A notice lists the orders whose date was already moved this way and repairs them in one click; the previous date is kept in each order's notes
* Fix: Backslash escapes in date formats were printed instead of applied, so `F j, Y \a\t g:i` rendered as `\ق.ظ\۳۰` instead of "at". Escaped characters, including Persian letters, now print literally as PHP's `date()` does

= 6.6.1 =
* Fix: "preg_split(): Compilation failed: regular expression is too large" warning on long posts and page-builder pages (about 1500 tags or more), where digits in the content were left unconverted
* Fix: Pods integration rejected dates in Pods' own display formats (e.g. 11/26/2026), which blocked saving items with date fields, and accepted invalid Jalali dates such as 1405-13-01

= 6.6 =
* Security: SQL injection through the WooCommerce reports `start_date`/`end_date` query arguments. Only a valid Jalali or Gregorian date is used now; any other value is dropped before it reaches the report query.
* Security: Melli (Sadad) gateway now also checks the amount and order id confirmed by the bank, and that the order still needs payment, before completing an order (hardens the payment-verification fix of 6.5)
* Security: Stored XSS in post content through the number converter. It rebuilt the post with DOMDocument and libxml wrote attribute text after `&{` back unescaped, so an escaped attribute inside an element such as `<title>` could turn into live markup. Digits are now converted without re-serializing the markup.
* Deprecated: The built-in bank gateways (Parsian, Pasargad, Mellat, Melli) move to [ParsiGate](https://wordpress.org/plugins/parsigate/) and will be removed in Parsi Date 7.0. Sites that use them get a notice with one-click installation of ParsiGate, which imports their gateway settings.
* Add: Pods integration for Jalali date and datetime fields. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/360)
* Add: Bookly integration. Jalali dates in the Free booking form, the Pro calendar and service forms, the AI assistant, the admin calendar and date range, and the Appearance preview, each switchable on its own under Frontend and Admin. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/326)
* Fix: WooCommerce order date became wrong (e.g. 784-04-28) after updating the order on sites with a persistent object cache
* Fix: Dashicons showed as boxes or letters in the block editor, admin bar, Yoast SEO and WooCommerce screens when the Vazir font was enabled (#280)
* Fix: Numbers inside Latin names in post titles were converted to Persian digits (e.g. S22 became S۲۲) (#357)
* Fix: wp_date() returned a wrong Unix timestamp for the "U" format and used the current daylight-saving offset for past and future dates
* Fix: Dual-date hooks (wp_parsidate_dual_date_gregorian, wp_parsidate_dual_date_separator) received a modified format instead of the original one
* Fix: Jalali day of the year (format "z") returned wrong values
* Fix: Validating Jalali dates used Gregorian month lengths and caused PHP warnings (e.g. 31 Shahrivar, 30 Esfand in leap years)
* Fix: Add-ons could stay switched off after their required plugin came back, because the activation check cached the required-plugin count permanently
* Fix: A null value reaching the number helper threw a TypeError on PHP 8
* Fix: Internal placeholders (`%%WPPTXT_…%%`) could show up in content when a block such as `<code>` sat inside an unclosed `<title>`, `<textarea>` or `<iframe>` (digit conversion, Arabic letter conversion, Brizy)
* Fix: `parsidate()` format `L` reported the Jalali leap flag with a Gregorian 4-year rule, so 1400 looked leap and 1399/1403 looked common
* Fix: The shared datepicker watcher overwrote date-only markers on fields that had opted into `data-jdp-only-datetime` or `data-jdp-only-time`, dropping their time section
* Dev: Removed CSS source maps from the release; PHPUnit (PHP 7.4-8.4) and JavaScript test suites added, run on pull requests and release tags

= 6.5.2 =
* Add: [PLoad](https://wordpress.org/plugins/pload/) demo addon
* Fix: Check type of variables

= 6.5.1 =
* Fix: Visibility issue of Jalali date picker
* Fix: PHP fatal error in dashboard widget

= 6.5 =
* Security: Stored XSS in the calendar block `theme` attribute (CVE-2026-97642). Block attributes are now sanitized and the calendar output escaped.
* Security: Escape calendar links, post titles, month names, and table attributes at the point of output.
* Security: Harden the Mellat, Parsian, and Pasargad payment gateways.
* Add: Dokan integration. Jalali date fields in Dokan admin screens and the seller dashboard.
* Add: Directories addon. Jalali datepicker for Directories date fields. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/341)
* Add: Jalali date/time picker for Elementor editor widget settings, with a new "fix_editor_date_time" option.
* Add: Optional plugins in addon requirements (e.g. Dokan Pro on top of Dokan Lite).
* Fix: WooCommerce order date saving, including server-rendered order date fields. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/351)
* Fix: Show the Jalali datepicker on the WooCommerce orders admin screen.
* Fix: Prevent WooCommerce order date corruption (year 2647) and accept Persian numerals in the date input pattern.
* Fix: Restore the WooCommerce classic city dropdown.
* Fix: Wrong Jalali year and trailing week padding in the calendar block and widget. [#PR](https://github.com/wordpress-parsi/wp-parsidate/pull/352)
* Fix: `_load_textdomain_just_in_time` notice on WordPress 6.7+. [#PR](https://github.com/wordpress-parsi/wp-parsidate/pull/353)
* Fix: PHP warnings in the ACF date/time pickers and the "access_expires" array key. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/349)
* Fix: Undefined WooCommerce function errors when WooCommerce is not loaded on a page.
* Fix: Ensure admin notices can be dismissed reliably when JavaScript is unavailable or fails.
* Perf: Build static date lookup tables once per request for faster dual-date rendering.
* Perf: Persistently cache archive, calendar, and permalink lookups to reduce repeated database queries.
* Update: Dependencies, including enshrined/svg-sanitize 1.1.1

= 6.4 =
* Add: Elementor addon. Jalali datepicker for Elementor form date fields and Jalali dates in "Form Submissions" screen.
* Add: Brizy page builder addon. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/322)
* Add: Booked addon. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/329)
* Add: TapChat addon.
* Add: English month names for Gregorian dates.
* Add: Enhanced Solar date handling and chart localization in WooCommerce Analytics.
* Fix: XSS issue in wp_title hook.
* Fix: Post quick edit date.
* Fix: Early translation loading during plugin version checks. [#PR](https://github.com/wordpress-parsi/wp-parsidate/pull/332)
* Fix: convertNonPersianValuesInCheckout return type value. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/331)
* Fix: Check input_type in cx_post_meta/pre_get_meta filter.
* Fix: FixArabic method for converting Arabic characters to Farsi.
* Fixed some bugs

= 6.3 =
* This version of the plugin is released in memory of **Mobin Ghasempoor**. Developer of the ParsiDate plugin. Rest in peace **Mobin**.
* Add: New Gutenberg editor Jalali datepicker.
* Add: Archive and Calendar block widgets for Gutenberg editor.
* Add: JetEngine date/datetime datepicker for Jalali date.
* Add: WooCommerce analytics Jalali date converter.
* Add: WooCommerce checkout block city selector for Iran cities. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/285)
* Add: WooCommerce new option for convert numbers in email content.
* Fix: Archive and Calendar classic widgets.
* Fix: WooCommerce order date problem when saving. [#WP topic](https://wordpress.org/support/topic/%d9%85%d8%b4%da%a9%d9%84-%d8%a8%d8%a7-%d9%88%d9%88%da%a9%d8%a7%d9%85%d8%b1%d8%b3-%d9%88-%d8%ac%d8%aa-%d8%a7%d9%86%d8%ac%db%8c%d9%86/)
* fix: WooCommerce declare feature compatibility unconditionally [PR](https://github.com/wordpress-parsi/wp-parsidate/pull/327)
* Fixed some bugs

= 6.2.1 =
* Fix: WooCommerce legacy report datepicker. [#WP topic](https://wordpress.org/support/topic/%d8%ae%d8%aa%d9%84%d8%a7%d9%84-%da%af%d8%b2%d8%a7%d8%b1%d8%b4%d9%87%d8%a7%db%8c-%d9%88%d9%88%da%a9%d8%a7%d9%85%d8%b1%d8%b3-%d8%a8%d8%b9%d8%af-%d8%a7%d8%b2-%d8%a2%d9%be%d8%af%db%8c%d8%aa-parsi/)
* Fix: Admin font (Vazirmatn) forced to front. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/320)

= 6.2 =
* Add: Jet Engine addon. [#WP topic](https://wordpress.org/support/topic/%d9%86%d8%ad%d9%88%d9%87-%d8%b3%d8%a7%d8%b2%da%af%d8%a7%d8%b1%db%8c-%d9%be%d8%a7%d8%b1%d8%b3%db%8c-%d8%af%db%8c%d8%aa-%d8%a8%d8%a7-%d9%85%d8%aa%d8%a7%d8%a8%d8%a7%da%a9%d8%b3-%d8%ac%d8%aa-%d8%a7%d9%86/)
* Add: Ultimate Member addon. [#WP topic](https://wordpress.org/support/topic/%d8%aa%d8%af%d8%a7%d8%ae%d9%84-%d8%a8%d8%a7-%d8%a7%d9%81%d8%b2%d9%88%d9%86%d9%87-ultimate-memner/)
* Add: MonsterInsights addon. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/189)
* Fix: Hyphen convert to raw HTML entity in post title. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/317)
* Fix: Convert Gregorian date to Jalali/Shamsi based on timezone in wp_date function. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/289)
* Fixed some bugs

= 6.1 =
* Add: Limit Login Attempts Security addon. [#WP topic](https://wordpress.org/support/topic/plugin-conflict-454/)
* Add: Bulky (Bulk Edit Products for WooCommerce) addon. [#WP topic](https://wordpress.org/support/topic/%d9%85%d8%b4%da%a9%d9%84-%d8%a8%d8%a7-%d8%a7%d9%81%d8%b2%d9%88%d9%86%d9%87-bulky-bulk-edit-products-for-woocommerce/)
* Add: Schema Pro addon. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/291)
* Add: Dual date feature. [#PR](https://github.com/wordpress-parsi/wp-parsidate/pull/304)
* Fix: Implicitly nullable parameter declarations deprecated in PHP 8.4. [#PR](https://github.com/wordpress-parsi/wp-parsidate/pull/307)
* Fix: Resolve decimal number conversion issue in Persian text. [#PR](https://github.com/wordpress-parsi/wp-parsidate/pull/303)
* Fix: Validate phone number in block type checkout (WooCommerce V11.0+). [#PR](https://github.com/woocommerce/woocommerce/pull/65817)
* Fix: ACF repeatable date field save error
* Fixed some bugs

= 6.0 =
* We have major update for code and UI of Parsi Date plugin
* We are respect to our old versions, Backward compatibility full supported.
* ParsiDate now supported Addon ability, You can enable addon to integration Jalali date with your plugins.

= 5.1.8 =
* Improved multilingual compatibility
* Added compatibility with Ultimate Dashboard
* Major update to Rank Math compatibility
* Fixed an issue with the Parsian Gateway
* Fixed Wazir font compatibility
* Made general enhancements to the core and UI

= 5.1.7 =
* Fix date format in ISO 8601
* Update dashboard.css
* Fix postalCode Validate
* Fix editor rtl
* Fix show gateway logo
* Central Gateways Method
* Fix Mellat Gateway + Support Block API
* Add Melli Gateway + Support Block API
* Fixes Media view Select box and returns in Jalali Format Date
* Compatible with Sales Countdown Timer plugin
* Fix block editor datepicker wrong date

= 5.1.6 =
* Some additional/unused options have been removed
* The sponsors widget loading mechanism has been optimized

= 5.1.5 =
* Revert 'wpp_fix_post_time' and 'wpp_fix_post_date' to fix recent date time issue

= 5.1.4 =
* Fix NuSoap Required file Path
* Fix wp_kses allowed HTML
* Fix the time hook

= 5.1.3 =
* Fix convert order date to Gregorian in edit order screen
* Update fixes-dates.php
* Warning REQUEST Params in PHP
* Fix: Translations not loading
* Fix: The posting time of posts in the block editor
* Fix some reported bugs

= 5.1.2 =
* Fix some reported bugs
* Fix security issue
* Fix translation problem in new version of WordPress

= 5.1.1 =
* Fix Woo mails dates direction
* Fix Fatal error in Woo product edit screen
* Fix in_array() fetal error in 8.1
* Remove error_log

= 5.1.0 =
* HPOS compatible
* Block-based gateways WooCommerce
* Iranian cities for WooCommerce
* Persian datepicker in Block editor
* Fixed conflict with Jetpack.
* Resolved dashboard page warning.
* Addressed conflict with DATE_W3C format.
* Fixed date problem in comments feed.
* Resolved error while saving ACF fields.
* Fixed "Undefined index: date_i18n" notice.
* Addressed notice error in archive.php pages.
* Resolved conflicts with RevSlider.
* Fixed date conversion problem in WordPress 5.3.
* Addressed conflict with get_the_modified_date.
* Fixed Parsi Widget error.
* Resolved "Undefined index: wp_date" notice in disable.php.
* Fixed WooCommerce order detail issue.
* Addressed conflict with Polylang and WPML.
* Fixed duplicate activity date in the dashboard.
* Resolved type error in editor date picker.
* Fixed direction problem in the legacy editor.
* Corrected wrong callback in get_the_time hook.
* Addressed default timezone problem.
* Displaying "@" instead of "at" in the Jalali version.
* Added Persian numbers in WooCommerce prices.
* Improved support for Persian dates in WooCommerce.
* Added Persian date picker in WooCommerce.
* Added ACF Parsi date.
* Mini support for WPML and Polylang.
* Updated calendar widgets.
* Updated attachments filter dropdown.
* New looks and feels for the settings panel.
* Added Vazir font to the admin area.
* Fix convert order date to Gregorian in edit order screen.
* Compatibility with WordPress 6.5x and WooCommerce 8.7x.

= 4.0.0 =
* This release contains huge bug fix:
  - Conflict with jetpack
  - Dashboard page warrning
  - Conflict with DATE_W3C format
  - Date problem in comments feed
  - Error while save ACF fields
  - Notice: Undefined index: date_i18n
  - Notice error in archive.php pages
  - RevSlider conflicts
  - Date conversion problem in WordPress 5.3
  - Conflict with get_the_modified_date
  - Parsi Widget error
  - Notice: Undefined index: wp_date, disable.php
  - WooCommerce order detail fix
  - Conflict with Polylang and WPML
  - Duplicate activity date in dashboard
  - Type error in editor datepicker
  - Direction problem in legacy editor
  - Wrong callback in get_the_time hook
  - Default timezone problem
* Displaying "@" instead of "at" in Jalali version
* Persian number in WooCommerce prices
* Better support of Persian date in WooCommerce
* Persian datepicker in WooCommerce
* ACF Parsi date
* Mini support of WMPL and Polylang
* Update Calendar widgets
* Update attachments filter dropdown
* New looks and feels of settings panel
* Add Vazir font to admin area

= 3.0.3 =
* Fix widgets fatal errors
* Fix get_post_modified_time output
* Replace @ with Persian character in edit posts
* Fix notice in disable section

= 3.0.2 =
* Now we support WordPress 5.3!
* Replace/add wp_date instead old function
* Small fix in WooCommerce dates
* Fix date in media files
* All core codes cleaned and beautified

= 3.0.1 =
* The WooCommerce hook has been temporarily disabled

= 3.0.0 =
* Added Shamsi (Jalali) day-picker in Block Editor (Gutenberg)
* Added Shamsi (Jalali) jQuery UI date-picker

= 2.4 =
* Fix for admin_posts_where
* Added new version of planet on dashboard
* New fixes for dates
* Fix month in permalink
* New fix for hook disabler

= 2.3.4 =
* Fix diagnosis leap year function ( WPP_ParsiDate::IsLeapYear() )

= 2.3.3 =
* Fix WooCommerce Sale Price Dates (From/To)

= 2.3.2 =
* Change date based on WordPress language (Persian/Farsi)
* Compatible with WP Multilingual plugin (WPML)

= Development Log
* Fix Wrong usage of $wp_query in posts_where filter that create "old posts" issue in WP_Query!

= 2.3.1 =
* Fix date picker's month dropdown bug in admin edit post. [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/5)

= 2.3.0.2 =
* Fix set editor font CSS

= 2.3 =
* Add [WP-Planet.ir](https://wp-planet.ir) widget
* Fix some bug

= 2.2.3 =
* Conflict timezone with WordPress default timezone [#issue](https://github.com/wordpress-parsi/wp-parsidate/issues/1)

= 2.2.2 =
* Fix error in PHP 7

= 2.2.1 =
* Compatible with WP 4.7
* Fixed: Notice error in acf group page. [#issue](https://wordpress.org/support/topic/need-a-conditional-for-posts-in-wpp_fix_post_date-function/)
* Fixed: Undefined variable `$predate` error in admin lists-fix.php [#issue](https://wordpress.org/support/topic/undefined-variable-predate-in-admin-lists-fix-php/)
* Fixed by: [Mostafa Soufi](https://profiles.wordpress.org/mostafas1990/)

= 2.2 =
* Fixed: Widgets bug causes Deprecated notices in WordPress >= 4.3
* Fixed: the_modified_date() is now in Shamsi. [Reported by Amirhossein Habibi]
* New: Added EDD support to convert prices digits in Persian digits.

= 2.1.7 =
* Fixed timezone bug [Reported by HANNANStd]
* Paragraph style returned to its previous style [Reported by WP-Parsi community]

= 2.1.6 =
* Fixed assets folder issue with community.

= 2.1.5 =
* Added "Droid Sans" & "Roboto" font family to back-end environment & editor by default, also an option for returning that
* Added an option for moving menu item to submenu
* Fixed timezone bug that was set to "Asia/Tehran" by default
* Cleaned codes and documentation

= 2.1.2 =
* Admin menu problem fixed

= 2.1.2 =
* Fix Broken Plugins Update Link (Farsi Locale)

= 2.1.1 =
* Fix Post permalink with custom structure (%category%/%postname%/)

= 2.1 =
* Post Permalink Fixed
* WordPress SEO OpenGraph Dates fixed
* WooCommerce order detail date fixed
* New option for set locale in plugin page settings
* LTR post editor text mode

= 2.0.0-alpha =
* Fully recorded!
* WordPress languages (Persian) files removed
* Persian calendar widget added
* Performance enhanced
* WooCommerce prices problem fixed

= 1.3.5 =
* WordPress 4.0 ready
* languages updated

= 1.3.4 =
* Unix timestamp problems fixed
* languages fixed
* core functions improved

= 1.3.3 =
* editor problems fixed

= 1.3.2 =
* update language files

= 1.3.1 =
* tested on WordPress 3.9
* added new language files

= 1.3 =
* core function enhanced
* some date function problem fixed

= 1.2 =
* fix memory error
* fix post_where hook

= 1.1 =
* Fix TinyMce text direction
* Fix sitemaps date problems
* New features on plugin settings
* Add Persian numbers on the_excerpt function
* Some bugfixes on core functions

= 1.0 =
* Hello world...
