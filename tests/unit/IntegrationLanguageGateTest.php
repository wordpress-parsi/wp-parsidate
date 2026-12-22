<?php

namespace WPParsidate\Tests\Unit;

use ReflectionClass;
use WP_UnitTestCase;
use WPParsidate\App\Integration\ACF as AcfAddon;
use WPParsidate\App\Integration\Booked as BookedAddon;
use WPParsidate\App\Integration\Bookly as BooklyAddon;
use WPParsidate\App\Integration\Brizy as BrizyAddon;
use WPParsidate\App\Integration\BulkyBulkEditProductsWooCommerce;
use WPParsidate\App\Integration\Directories as DirectoriesAddon;
use WPParsidate\App\Integration\Dokan as DokanAddon;
use WPParsidate\App\Integration\EDD as EddAddon;
use WPParsidate\App\Integration\Elementor as ElementorAddon;
use WPParsidate\App\Integration\Formello;
use WPParsidate\App\Integration\JetEngine;
use WPParsidate\App\Integration\LimitLoginAttempts;
use WPParsidate\App\Integration\MonsterInsights;
use WPParsidate\App\Integration\ParsigateDemo;
use WPParsidate\App\Integration\Pods as PodsAddon;
use WPParsidate\App\Integration\RankMath as RankMathAddon;
use WPParsidate\App\Integration\SchemaPro;
use WPParsidate\App\Integration\TeraWallet as TeraWalletAddon;
use WPParsidate\App\Integration\UltimateMember;
use WPParsidate\App\Integration\WooCommerce as WooCommerceAddon;
use WPParsidate\Helper\Number;

/**
 * Tests that integration init gates follow the Multilingual language condition
 * instead of the hard-coded fa_IR locale.
 */
class IntegrationLanguageGateTest extends WP_UnitTestCase {

  /**
   * Hooks touched by WooCommerce::initAction() with the test settings.
   *
   * @var string[]
   */
  private const WOO_HOOKS = array(
    'woocommerce_reports_get_order_report_query',
    'woocommerce_checkout_process',
    'woocommerce_checkout_posted_data',
    'woocommerce_format_postcode',
    'woocommerce_order_get_shipping_phone',
    'wp_enqueue_scripts',
    'woocommerce_mail_content',
    'wp_parsidate_wp_admin_notice',
    'admin_enqueue_scripts',
  );

  /**
   * Hooks touched by JetEngine::initAction() with the test settings.
   *
   * @var string[]
   */
  private const JET_HOOKS = array(
    'jet-engine/listings/dynamic-field/custom-value',
    'jet-engine/listing/data/get-post-meta',
    'jet-engine/listing/data/get-term-meta',
    'jet-engine/listing/data/get-user-meta',
    'jet-engine/listing/data/get-comment-meta',
    'wp_parsidate_posts_types_ignore_list',
    'admin_enqueue_scripts',
    'save_post',
    'cx_post_meta/pre_get_meta',
    'cx_post_meta/date',
    'cx_post_meta/strtotime',
    'cx_term_meta/date',
    'cx_term_meta/strtotime',
    'cx_user_meta/date',
    'cx_user_meta/strtotime',
    'jet-engine/options-pages/date',
    'jet-engine/options-pages/strtotime',
  );

  /**
   * Hooks touched by Dokan::initAction() with the test settings.
   *
   * @var string[]
   */
  private const DOKAN_HOOKS = array(
    'wp_enqueue_scripts',
    'admin_enqueue_scripts',
    'init',
    'dokan_pre_product_listing_args',
    'months_dropdown_results',
    'dokan_withdraw_amount',
    'dokan_withdraw_method_field_value',
  );

  /**
   * @var array<int, array{string, callable}>
   */
  private array $filters = array();

  public function set_up(): void {
    parent::set_up();

    require_once dirname( __DIR__ ) . '/stubs/polylang.php';
    require_once dirname( __DIR__ ) . '/stubs/pods.php';
    require_once dirname( __DIR__ ) . '/stubs/woocommerce.php';

    $GLOBALS['wppd_test_pll_language'] = false;
  }

  public function tear_down(): void {
    foreach ( $this->filters as $filter ) {
      remove_filter( $filter[0], $filter[1], 1000000 );
    }

    unset( $GLOBALS['wppd_test_pll_language'] );

    parent::tear_down();
  }

  private function applySetting( string $key, $value ): void {
    $filter = static function ( $current, $setting ) use ( $key, $value ) {
      return $setting === $key ? $value : $current;
    };

    add_filter( 'wp_parsidate_get_setting', $filter, 1000000, 2 );
    $this->filters[] = array( 'wp_parsidate_get_setting', $filter );
  }

  private function applyLocale( string $locale ): void {
    $filter = static function () use ( $locale ) {
      return $locale;
    };

    add_filter( 'locale', $filter, 1000000 );
    $this->filters[] = array( 'locale', $filter );
  }

  private function applyEmailDateSettings(): void {
    $this->applySetting( 'persian_date', false );
    $this->applySetting( 'conv_dates', false );
    $this->applySetting( 'months_name_type', 'persian' );
    $this->applySetting( 'dual_date', false );
    $this->applySetting( 'fix_email_content_dates', true );
  }

  /**
   * @param string[] $hooks
   *
   * @return array<string, mixed>
   */
  private function captureHooks( array $hooks ): array {
    $saved = array();

    foreach ( $hooks as $hook ) {
      $saved[ $hook ] = $GLOBALS['wp_filter'][ $hook ] ?? null;
      unset( $GLOBALS['wp_filter'][ $hook ] );
    }

    return $saved;
  }

  /**
   * @param array<string, mixed> $saved
   */
  private function restoreHooks( array $saved ): void {
    foreach ( $saved as $hook => $value ) {
      if ( null === $value ) {
        unset( $GLOBALS['wp_filter'][ $hook ] );
      } else {
        $GLOBALS['wp_filter'][ $hook ] = $value;
      }
    }
  }

  /**
   * @return array<string, array{string|false}>
   */
  public function allowed_languages(): array {
    return array(
      'persian' => array( 'fa' ),
      'unset'   => array( false ),
    );
  }

  /**
   * @dataProvider allowed_languages
   *
   * @param string|false $language
   */
  public function test_woocommerce_gate_runs_in_english_locale_for_persian_or_unset_language( $language ): void {
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'persian_date', false );
    $this->applySetting( 'fix_email_content_dates', true );
    $GLOBALS['wppd_test_pll_language'] = $language;

    $saved = $this->captureHooks( self::WOO_HOOKS );

    try {
      $addon = ( new ReflectionClass( WooCommerceAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_filter( 'woocommerce_checkout_posted_data', array( $addon, 'convertNonPersianValuesInCheckout' ) ) );
      $this->assertNotFalse( has_filter( 'woocommerce_mail_content', array( $addon, 'convertEmailContentDates' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_woocommerce_gate_is_skipped_for_non_persian_language(): void {
    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'persian_date', false );
    $this->applySetting( 'fix_email_content_dates', true );
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $saved = $this->captureHooks( self::WOO_HOOKS );

    try {
      $addon = ( new ReflectionClass( WooCommerceAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_filter( 'woocommerce_checkout_posted_data', array( $addon, 'convertNonPersianValuesInCheckout' ) ) );
      $this->assertFalse( has_filter( 'woocommerce_mail_content', array( $addon, 'convertEmailContentDates' ) ) );
      $this->assertNotFalse( has_filter( 'woocommerce_reports_get_order_report_query', array( $addon, 'fixOrderReportQueryDate' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  /**
   * @dataProvider allowed_languages
   *
   * @param string|false $language
   */
  public function test_jetengine_gate_runs_in_english_locale_for_persian_or_unset_language( $language ): void {
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'persian_date', true );
    $GLOBALS['wppd_test_pll_language'] = $language;

    $saved = $this->captureHooks( self::JET_HOOKS );

    try {
      $addon = ( new ReflectionClass( JetEngine::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_filter( 'cx_post_meta/date', array( $addon, 'convertMetaDateToJalali' ) ) );
      $this->assertNotFalse( has_filter( 'admin_enqueue_scripts', array( $addon, 'adminEnqueueScripts' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_jetengine_gate_is_skipped_for_non_persian_language(): void {
    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'persian_date', true );
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $saved = $this->captureHooks( self::JET_HOOKS );

    try {
      $addon = ( new ReflectionClass( JetEngine::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_filter( 'cx_post_meta/date', array( $addon, 'convertMetaDateToJalali' ) ) );
      $this->assertFalse( has_filter( 'admin_enqueue_scripts', array( $addon, 'adminEnqueueScripts' ) ) );
      $this->assertNotFalse( has_filter( 'jet-engine/listings/dynamic-field/custom-value', array( $addon, 'convertDateMeta' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  /**
   * @return array<string, array{string, string|false, bool}>
   */
  public function parsigate_notice_cases(): array {
    return array(
      'no language, fa_IR locale'    => array( 'fa_IR', false, true ),
      'no language, en_US locale'    => array( 'en_US', false, false ),
      'Polylang fa, en_US locale'    => array( 'en_US', 'fa', true ),
      'Polylang en, fa_IR locale'    => array( 'fa_IR', 'en', false ),
      'Polylang unset, fa_IR locale' => array( 'fa_IR', false, true ),
    );
  }

  /**
   * @dataProvider parsigate_notice_cases
   *
   * @param string|false $language
   */
  public function test_parsigate_notice_shows_only_for_persian_language_or_fa_IR_locale_fallback( string $locale, $language, bool $expected ): void {
    $activePlugins = (array) get_option( 'active_plugins', array() );
    update_option( 'active_plugins', array_values( array_unique( array_merge( $activePlugins, array( 'woocommerce/woocommerce.php' ) ) ) ) );

    $this->applyLocale( $locale );
    $GLOBALS['wppd_test_pll_language'] = $language;

    try {
      $addon   = ( new ReflectionClass( ParsigateDemo::class ) )->newInstanceWithoutConstructor();
      $notices = $addon->adminNotice( array() );
      $ids     = array_column( $notices, 'id' );

      if ( $expected ) {
        $this->assertContains( 'parsigate_demo_install', $ids );
      } else {
        $this->assertNotContains( 'parsigate_demo_install', $ids );
      }
    } finally {
      update_option( 'active_plugins', $activePlugins );
    }
  }

  public function test_woocommerce_gated_callbacks_skip_when_language_resolves_after_init(): void {
    $this->applyLocale( 'en_US' );
    $this->applyEmailDateSettings();

    $GLOBALS['wppd_test_pll_language'] = false;

    $saved = $this->captureHooks( self::WOO_HOOKS );

    try {
      $addon = ( new ReflectionClass( WooCommerceAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $sample         = 'Order date: 21 December 2026';
      $expected       = 'Order date: ' . parsidate( 'j F Y', '2026-12-21', 'eng' );
      $checkout       = array( 'billing_city' => 'علي' );
      $checkoutParsed = array( 'billing_city' => 'علی' );

      // The language is unknown at init priority 9, so hooks register and run.
      $this->assertSame( $expected, apply_filters( 'woocommerce_mail_content', $sample ) );
      $this->assertSame( $checkoutParsed, apply_filters( 'woocommerce_checkout_posted_data', $checkout ) );

      // Polylang resolves a non-Persian language later, for example on wp priority 5.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $this->assertSame( $sample, apply_filters( 'woocommerce_mail_content', $sample ) );
      $this->assertSame( $checkout, apply_filters( 'woocommerce_checkout_posted_data', $checkout ) );
      $this->assertSame( array(), apply_filters( 'wp_parsidate_wp_admin_notice', array() ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $this->assertSame( $expected, apply_filters( 'woocommerce_mail_content', $sample ) );
      $this->assertSame( $checkoutParsed, apply_filters( 'woocommerce_checkout_posted_data', $checkout ) );
      $notices = apply_filters( 'wp_parsidate_wp_admin_notice', array() );
      $this->assertContains( 'wc_analytics_shamsi_date', array_column( $notices, 'id' ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_woocommerce_email_callback_skips_when_wpml_language_resolves_after_init(): void {
    $activePlugins = (array) get_option( 'active_plugins', array() );
    update_option( 'active_plugins', array_values( array_unique( array_merge( $activePlugins, array( 'sitepress-multilingual-cms/sitepress.php' ) ) ) ) );

    $language = false;
    $wpml     = static function () use ( &$language ) {
      return $language;
    };
    add_filter( 'wpml_current_language', $wpml );

    $this->applyLocale( 'en_US' );
    $this->applyEmailDateSettings();

    $GLOBALS['wppd_test_pll_language'] = false;
    $saved = $this->captureHooks( self::WOO_HOOKS );

    try {
      $addon = ( new ReflectionClass( WooCommerceAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $sample   = 'Order date: 21 December 2026';
      $expected = 'Order date: ' . parsidate( 'j F Y', '2026-12-21', 'eng' );

      $this->assertSame( $expected, apply_filters( 'woocommerce_mail_content', $sample ) );

      $language = 'en';

      $this->assertSame( $sample, apply_filters( 'woocommerce_mail_content', $sample ) );

      $language = 'fa';

      $this->assertSame( $expected, apply_filters( 'woocommerce_mail_content', $sample ) );
    } finally {
      $this->restoreHooks( $saved );
      remove_filter( 'wpml_current_language', $wpml );
      update_option( 'active_plugins', $activePlugins );
    }
  }

  public function test_jetengine_gated_callbacks_skip_when_language_resolves_after_init(): void {
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'persian_date', true );
    $this->applySetting( 'datepicker', true );
    $this->applySetting( 'date_to_shamsi', true );

    $GLOBALS['wppd_test_pll_language'] = false;

    $saved = $this->captureHooks( self::JET_HOOKS );

    try {
      $addon = ( new ReflectionClass( JetEngine::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $timestamp = strtotime( '2026-12-21 00:00:00' );
      $formatted = '2026-12-21';
      $expected  = parsidate( 'Y-m-d', $timestamp, 'eng' );
      $fallback  = 123;
      $post      = (object) array( 'ID' => 0 );
      $field     = array( 'input_type' => 'date' );

      // The language is unknown at init priority 9, so hooks register and run.
      $this->assertSame( $expected, apply_filters( 'cx_post_meta/date', $formatted, $timestamp, 'Y-m-d' ) );
      $this->assertSame( $expected, apply_filters( 'cx_post_meta/pre_get_meta', false, $post, 'wppd_test_date', $timestamp, $field ) );
      $this->assertSame( $expected, apply_filters( 'jet-engine/options-pages/date', $formatted, $timestamp, 'Y-m-d' ) );

      // Polylang resolves a non-Persian language later, for example on wp priority 5.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $this->assertSame( $formatted, apply_filters( 'cx_post_meta/date', $formatted, $timestamp, 'Y-m-d' ) );
      $this->assertSame( $fallback, apply_filters( 'cx_post_meta/strtotime', $fallback, '1405-09-30' ) );
      $this->assertFalse( apply_filters( 'cx_post_meta/pre_get_meta', false, $post, 'wppd_test_date', $timestamp, $field ) );
      $this->assertSame( $formatted, apply_filters( 'jet-engine/options-pages/date', $formatted, $timestamp, 'Y-m-d' ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $this->assertSame( $expected, apply_filters( 'cx_post_meta/date', $formatted, $timestamp, 'Y-m-d' ) );
      $this->assertSame( strtotime( gregdate( 'Y-m-d', '1405-09-30' ) ), apply_filters( 'cx_post_meta/strtotime', $fallback, '1405-09-30' ) );
      $this->assertSame( $expected, apply_filters( 'cx_post_meta/pre_get_meta', false, $post, 'wppd_test_date', $timestamp, $field ) );
      $this->assertSame( $expected, apply_filters( 'jet-engine/options-pages/date', $formatted, $timestamp, 'Y-m-d' ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  /**
   * @dataProvider allowed_languages
   *
   * @param string|false $language
   */
  public function test_dokan_gate_runs_in_english_locale_for_persian_or_unset_language( $language ): void {
    if ( ! defined( 'DOKAN_PLUGIN_VERSION' ) ) {
      define( 'DOKAN_PLUGIN_VERSION', '3.8.0' );
    }

    $this->applyLocale( 'en_US' );
    $this->applySetting( 'fix_withdraw_numbers', true );
    $GLOBALS['wppd_test_pll_language'] = $language;

    $saved = $this->captureHooks( self::DOKAN_HOOKS );

    try {
      $addon = ( new ReflectionClass( DokanAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_filter( 'dokan_pre_product_listing_args', array( $addon, 'convertJalaliMonthFilter' ) ) );
      $this->assertNotFalse( has_filter( 'dokan_withdraw_amount', array( $addon, 'fixWithdrawAmountDisplay' ) ) );
      $this->assertNotFalse( has_action( 'init', array( $addon, 'convertPostedDatesToGregorian' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_dokan_gate_is_skipped_for_non_persian_language(): void {
    if ( ! defined( 'DOKAN_PLUGIN_VERSION' ) ) {
      define( 'DOKAN_PLUGIN_VERSION', '3.8.0' );
    }

    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'fix_withdraw_numbers', true );
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $saved = $this->captureHooks( self::DOKAN_HOOKS );

    try {
      $addon = ( new ReflectionClass( DokanAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_filter( 'dokan_pre_product_listing_args', array( $addon, 'convertJalaliMonthFilter' ) ) );
      $this->assertFalse( has_filter( 'dokan_withdraw_amount', array( $addon, 'fixWithdrawAmountDisplay' ) ) );
      $this->assertFalse( has_action( 'init', array( $addon, 'convertPostedDatesToGregorian' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_dokan_gated_callbacks_skip_when_language_resolves_after_init(): void {
    if ( ! defined( 'DOKAN_PLUGIN_VERSION' ) ) {
      define( 'DOKAN_PLUGIN_VERSION', '3.8.0' );
    }

    $this->applyLocale( 'en_US' );
    $this->applySetting( 'fix_withdraw_numbers', true );

    $GLOBALS['wppd_test_pll_language'] = false;

    $saved = $this->captureHooks( self::DOKAN_HOOKS );

    try {
      $addon = ( new ReflectionClass( DokanAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $args     = array( 'm' => '140509' );
      $expected = gregdate( 'Y-m-d H:i:s', '1405-09-01 00:00:00' );
      $amount   = '12345';
      $expectedAmount = Number::fixNumber( $amount );

      // The language is unknown at init priority 9, so hooks register and run.
      $converted = apply_filters( 'dokan_pre_product_listing_args', $args );
      $this->assertArrayHasKey( 'date_query', $converted );
      $this->assertSame( $expected, $converted['date_query'][0]['after'] );
      $this->assertSame( $expectedAmount, apply_filters( 'dokan_withdraw_amount', $amount ) );
      $this->assertSame( $expectedAmount, apply_filters( 'dokan_withdraw_method_field_value', $amount ) );

      $_POST['_sale_price_dates_from'] = '1405-09-30';
      $addon->convertPostedDatesToGregorian();
      $this->assertSame( gregdate( 'Y-m-d', '1405-09-30' ), $_POST['_sale_price_dates_from'] );

      $_POST['withdraw_amount'] = '۱۲۳۴۵';
      $addon->convertPersianNumbersInPost();
      $this->assertSame( '12345', $_POST['withdraw_amount'] );

      // Polylang resolves a non-Persian language later, for example on wp priority 5.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $this->assertSame( $args, apply_filters( 'dokan_pre_product_listing_args', $args ) );
      $this->assertSame( $amount, apply_filters( 'dokan_withdraw_amount', $amount ) );
      $this->assertSame( $amount, apply_filters( 'dokan_withdraw_method_field_value', $amount ) );

      $_POST['_sale_price_dates_from'] = '1405-09-30';
      $addon->convertPostedDatesToGregorian();
      $this->assertSame( '1405-09-30', $_POST['_sale_price_dates_from'] );

      $_POST['withdraw_amount'] = '۱۲۳۴۵';
      $addon->convertPersianNumbersInPost();
      $this->assertSame( '۱۲۳۴۵', $_POST['withdraw_amount'] );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $converted = apply_filters( 'dokan_pre_product_listing_args', $args );
      $this->assertSame( $expected, $converted['date_query'][0]['after'] );
      $this->assertSame( $expectedAmount, apply_filters( 'dokan_withdraw_amount', $amount ) );
      $this->assertSame( $expectedAmount, apply_filters( 'dokan_withdraw_method_field_value', $amount ) );

      $_POST['_sale_price_dates_from'] = '1405-09-30';
      $addon->convertPostedDatesToGregorian();
      $this->assertSame( gregdate( 'Y-m-d', '1405-09-30' ), $_POST['_sale_price_dates_from'] );

      $_POST['withdraw_amount'] = '۱۲۳۴۵';
      $addon->convertPersianNumbersInPost();
      $this->assertSame( '12345', $_POST['withdraw_amount'] );
    } finally {
      unset( $_POST['_sale_price_dates_from'], $_POST['withdraw_amount'] );
      $this->restoreHooks( $saved );
    }
  }

  public function test_bookly_actions_skip_for_non_persian_language(): void {
    $this->applyLocale( 'fa_IR' );
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $contexts = array();
    $listener = static function ( $context = '' ) use ( &$contexts ) {
      $contexts[] = $context;
    };
    add_action( 'wp_parsidate_jalali_datepicker_enqueue', $listener );

    wp_enqueue_script( 'bookly-calendar.js', 'https://example.com/bookly-calendar.js' );
    wp_enqueue_script( 'bookly-bookly.min.js', 'https://example.com/bookly-bookly.min.js' );

    try {
      $addon = ( new ReflectionClass( BooklyAddon::class ) )->newInstanceWithoutConstructor();
      $addon->adminEnqueueScriptsAction();

      $this->assertFalse( has_action( 'admin_footer', array( $addon, 'adminFooterAction' ) ) );

      $addon->adminFooterAction();
      $addon->wpFooterAction();

      $this->assertSame( array(), $contexts );
    } finally {
      remove_action( 'wp_parsidate_jalali_datepicker_enqueue', $listener );
    }
  }

  public function test_bookly_actions_skip_when_language_resolves_after_init(): void {
    $this->applyLocale( 'en_US' );
    $GLOBALS['wppd_test_pll_language'] = false;

    $contexts = array();
    $listener = static function ( $context = '' ) use ( &$contexts ) {
      $contexts[] = $context;
    };
    add_action( 'wp_parsidate_jalali_datepicker_enqueue', $listener );

    wp_enqueue_script( 'bookly-calendar.js', 'https://example.com/bookly-calendar.js' );
    wp_enqueue_script( 'bookly-bookly.min.js', 'https://example.com/bookly-bookly.min.js' );

    $addon = ( new ReflectionClass( BooklyAddon::class ) )->newInstanceWithoutConstructor();

    try {
      // The language is unknown at admin_enqueue_scripts/wp_footer time, so hooks register.
      $addon->adminEnqueueScriptsAction();
      $this->assertNotFalse( has_action( 'admin_footer', array( $addon, 'adminFooterAction' ) ) );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $addon->adminFooterAction();
      $addon->wpFooterAction();
      $this->assertSame( array(), $contexts );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $addon->adminFooterAction();
      $addon->wpFooterAction();
      $this->assertSame( array( 'bookly-admin', 'bookly' ), $contexts );
    } finally {
      remove_action( 'admin_footer', array( $addon, 'adminFooterAction' ), PHP_INT_MAX );
      remove_action( 'wp_parsidate_jalali_datepicker_enqueue', $listener );
    }
  }

  public function test_pods_gate_is_skipped_for_non_persian_language(): void {
    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'jalali_date_fields', true );
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $saved = $this->captureHooks( array(
      'pods_field_date_validate',
      'pods_field_datetime_validate',
      'pods_api_pre_save_pod_item',
      'admin_enqueue_scripts',
      'wp_enqueue_scripts',
    ) );

    try {
      $addon = ( new ReflectionClass( PodsAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_filter( 'pods_field_date_validate', array( $addon, 'validateDateField' ) ) );
      $this->assertFalse( has_filter( 'pods_api_pre_save_pod_item', array( $addon, 'preparePodItemDates' ) ) );
      $this->assertFalse( has_action( 'wp_enqueue_scripts', array( $addon, 'enqueueAssets' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_pods_gate_runs_in_english_locale_and_callbacks_skip_after_delayed_non_persian_language(): void {
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'jalali_date_fields', true );
    $GLOBALS['wppd_test_pll_language'] = false;

    $saved = $this->captureHooks( array(
      'pods_field_date_validate',
      'pods_field_datetime_validate',
      'pods_api_pre_save_pod_item',
      'admin_enqueue_scripts',
      'wp_enqueue_scripts',
    ) );

    $pieces      = array( 'fields' => array( 'date' => array( 'type' => 'date', 'value' => '1405-07-14' ) ) );
    $assetHandle = WP_PARSI_KEY . '_pods-jalali-datepicker';

    wp_dequeue_script( $assetHandle );

    try {
      $addon = ( new ReflectionClass( PodsAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_filter( 'pods_field_date_validate', array( $addon, 'validateDateField' ) ) );
      $this->assertNotFalse( has_action( 'wp_enqueue_scripts', array( $addon, 'enqueueAssets' ) ) );

      // The language is unknown, so callbacks run.
      $this->assertFalse( $addon->validateDateField( true, '1405-13-01' ) );
      $this->assertSame( '2026-10-06', $addon->preparePodItemDates( $pieces )['fields']['date']['value'] );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $this->assertTrue( $addon->validateDateField( true, '1405-13-01' ) );
      $this->assertSame( $pieces, $addon->preparePodItemDates( $pieces ) );
      $addon->enqueueAssets();
      $this->assertFalse( wp_script_is( $assetHandle, 'enqueued' ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $this->assertFalse( $addon->validateDateField( true, '1405-13-01' ) );
      $this->assertSame( '2026-10-06', $addon->preparePodItemDates( $pieces )['fields']['date']['value'] );
      $addon->enqueueAssets();
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );
    } finally {
      wp_dequeue_script( $assetHandle );
      $this->restoreHooks( $saved );
    }
  }

  public function test_acf_gate_is_skipped_for_non_persian_language(): void {
    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'fix_date', true );
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $saved = $this->captureHooks( array(
      'acf/include_field_types',
      'acf/update_value',
      'acf/load_value',
      'admin_enqueue_scripts',
      'wp_parsidate_hook_deactivator_raw_list',
    ) );

    try {
      $addon = ( new ReflectionClass( AcfAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initM1Action();

      $this->assertFalse( has_action( 'acf/include_field_types', array( $addon, 'includeField' ) ) );
      $this->assertFalse( has_filter( 'acf/update_value', array( $addon, 'updateDatePickerValue' ) ) );
      $this->assertFalse( has_filter( 'wp_parsidate_hook_deactivator_raw_list', array( $addon, 'addDateHooksToDeactivator' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_acf_gate_runs_in_english_locale_and_callbacks_skip_after_delayed_non_persian_language(): void {
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'fix_date', true );
    $GLOBALS['wppd_test_pll_language'] = false;

    $saved = $this->captureHooks( array(
      'acf/include_field_types',
      'acf/update_value',
      'acf/load_value',
      'admin_enqueue_scripts',
      'wp_parsidate_hook_deactivator_raw_list',
    ) );

    $field = array( 'type' => 'date_picker', 'display_format' => 'd/m/Y', 'return_format' => 'Y-m-d', 'jalali_date' => true );

    try {
      $addon = ( new ReflectionClass( AcfAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initM1Action();

      $this->assertNotFalse( has_filter( 'acf/update_value', array( $addon, 'updateDatePickerValue' ) ) );
      $this->assertNotFalse( has_filter( 'wp_parsidate_hook_deactivator_raw_list', array( $addon, 'addDateHooksToDeactivator' ) ) );

      // The language is unknown, so callbacks run.
      $this->assertSame( '20261006', $addon->updateDatePickerValue( '1405-07-14', 0, $field ) );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $this->assertSame( '1405-07-14', $addon->updateDatePickerValue( '1405-07-14', 0, $field ) );
      $this->assertSame( 'd/m/Y', $addon->loadDatePickerField( $field )['display_format'] );
      $this->assertSame( '20261006', $addon->loadDatePickerValue( '20261006', 0, $field ) );
      $this->assertSame( 'current', $addon->formatDatePickerValue( 'current', 'raw', 0, $field, false ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $this->assertSame( '20261006', $addon->updateDatePickerValue( '1405-07-14', 0, $field ) );
      $this->assertNotSame( '20261006', $addon->loadDatePickerValue( '20261006', 0, $field ) );
      $this->assertSame( 'raw', $addon->formatDatePickerValue( 'current', 'raw', 0, $field, false ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_brizy_gate_is_skipped_for_non_persian_language(): void {
    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'persian_date', true );
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $saved = $this->captureHooks( array( 'brizy_content' ) );

    try {
      $addon = ( new ReflectionClass( BrizyAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_filter( 'brizy_content', array( $addon, 'filterContent' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_brizy_gate_runs_in_english_locale_and_callback_skips_after_delayed_non_persian_language(): void {
    $this->applyLocale( 'en_US' );
    $this->applyEmailDateSettings();
    $this->applySetting( 'persian_date', true );
    $this->applySetting( 'conv_contents', false );
    $this->applySetting( 'convert_dates', true );
    $this->applySetting( 'convert_numbers', false );
    $GLOBALS['wppd_test_pll_language'] = false;

    $saved = $this->captureHooks( array( 'brizy_content', 'wp_enqueue_scripts' ) );

    try {
      $addon = ( new ReflectionClass( BrizyAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_filter( 'brizy_content', array( $addon, 'filterContent' ) ) );

      $sample    = 'Date: 21 December 2026';
      $converted = apply_filters( 'brizy_content', $sample, null, null, 'body' );

      $this->assertNotSame( $sample, $converted );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $this->assertSame( $sample, apply_filters( 'brizy_content', $sample, null, null, 'body' ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $this->assertSame( $converted, apply_filters( 'brizy_content', $sample, null, null, 'body' ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  /**
   * @return array<string, array{string}>
   */
  public function deactivator_addons(): array {
    return array(
      'booked'               => array( BookedAddon::class ),
      'bulky'                => array( BulkyBulkEditProductsWooCommerce::class ),
      'formello'             => array( Formello::class ),
      'limit login attempts' => array( LimitLoginAttempts::class ),
      'monster insights'     => array( MonsterInsights::class ),
      'schema pro'           => array( SchemaPro::class ),
      'ultimate member'      => array( UltimateMember::class ),
    );
  }

  /**
   * @dataProvider deactivator_addons
   *
   * @param string $class
   */
  public function test_deactivator_only_gate_is_skipped_for_non_persian_language( string $class ): void {
    $this->applyLocale( 'fa_IR' );
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $saved = $this->captureHooks( array( 'wp_parsidate_hook_deactivator_raw_list' ) );

    try {
      $addon = ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_filter( 'wp_parsidate_hook_deactivator_raw_list', array( $addon, 'addDateHooksToDeactivator' ) ) );
      $this->assertSame( 'raw', $addon->addDateHooksToDeactivator( 'raw' ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  /**
   * @dataProvider deactivator_addons
   *
   * @param string $class
   */
  public function test_deactivator_only_callback_skips_after_delayed_non_persian_language( string $class ): void {
    $this->applyLocale( 'en_US' );
    $GLOBALS['wppd_test_pll_language'] = false;

    $saved = $this->captureHooks( array( 'wp_parsidate_hook_deactivator_raw_list' ) );

    try {
      $addon = ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_filter( 'wp_parsidate_hook_deactivator_raw_list', array( $addon, 'addDateHooksToDeactivator' ) ) );

      $added = apply_filters( 'wp_parsidate_hook_deactivator_raw_list', 'raw' );
      $this->assertNotSame( 'raw', $added );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $this->assertSame( 'raw', apply_filters( 'wp_parsidate_hook_deactivator_raw_list', 'raw' ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $this->assertSame( $added, apply_filters( 'wp_parsidate_hook_deactivator_raw_list', 'raw' ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_directories_gate_and_callbacks_follow_language(): void {
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'datepicker', true );

    $hooks      = array( 'drts_form_scripts', 'wp_print_footer_scripts', 'admin_print_footer_scripts' );
    $assetHandle = WP_PARSI_KEY . '_directories-jalali-datepicker';

    wp_dequeue_script( $assetHandle );

    $GLOBALS['wppd_test_pll_language'] = 'en';
    $saved = $this->captureHooks( $hooks );

    try {
      $addon = ( new ReflectionClass( DirectoriesAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_action( 'drts_form_scripts', array( $addon, 'registerFormScripts' ) ) );
      $this->assertFalse( has_action( 'wp_print_footer_scripts', array( $addon, 'enqueueWhenDirectoriesLoaded' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }

    $GLOBALS['wppd_test_pll_language'] = false;
    $saved = $this->captureHooks( $hooks );

    try {
      $addon = ( new ReflectionClass( DirectoriesAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_action( 'drts_form_scripts', array( $addon, 'registerFormScripts' ) ) );
      $this->assertNotFalse( has_action( 'wp_print_footer_scripts', array( $addon, 'enqueueWhenDirectoriesLoaded' ) ) );

      // The language is unknown, so the callback runs.
      $addon->registerFormScripts( array( 'datepicker' ) );
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );

      wp_enqueue_script( 'drts', 'https://example.com/drts.js' );
      wp_dequeue_script( $assetHandle );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $addon->enqueueWhenDirectoriesLoaded();
      $this->assertFalse( wp_script_is( $assetHandle, 'enqueued' ) );
      $addon->registerFormScripts( array( 'datepicker' ) );
      $this->assertFalse( wp_script_is( $assetHandle, 'enqueued' ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $addon->enqueueWhenDirectoriesLoaded();
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );
      wp_dequeue_script( $assetHandle );
      $addon->registerFormScripts( array( 'datepicker' ) );
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );
    } finally {
      wp_dequeue_script( 'drts' );
      wp_dequeue_script( $assetHandle );
      $this->restoreHooks( $saved );
    }
  }

  public function test_elementor_gate_and_callbacks_follow_language(): void {
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'fix_editor_date_time', true );
    $this->applySetting( 'fix_front_date_fields', true );
    $this->applySetting( 'fix_submissions_dates', true );

    $hooks        = array( 'elementor/editor/after_enqueue_styles', 'elementor/editor/after_enqueue_scripts', 'wp_enqueue_scripts', 'admin_enqueue_scripts' );
    $assetHandle  = WP_PARSI_KEY . '_elementor-jalali-date';
    $editorHandle = WP_PARSI_KEY . '_elementor-jalali-date-editor';
    $adminHandle  = WP_PARSI_KEY . '_elementor-jalali-date-admin';

    wp_dequeue_script( $assetHandle );
    wp_dequeue_script( $editorHandle );
    wp_dequeue_script( $adminHandle );
    wp_register_style( 'elementor-editor', 'https://example.com/elementor-editor.css' );

    $GLOBALS['wppd_test_pll_language'] = 'en';
    $saved = $this->captureHooks( $hooks );

    try {
      $addon = ( new ReflectionClass( ElementorAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_action( 'wp_enqueue_scripts', array( $addon, 'enqueueFrontAssets' ) ) );
      $this->assertFalse( has_action( 'elementor/editor/after_enqueue_styles', array( $addon, 'fixEditorStyle' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }

    $GLOBALS['wppd_test_pll_language'] = false;
    $saved = $this->captureHooks( $hooks );

    try {
      $addon = ( new ReflectionClass( ElementorAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_action( 'wp_enqueue_scripts', array( $addon, 'enqueueFrontAssets' ) ) );

      // The language is unknown, so the callback runs.
      $addon->enqueueFrontAssets();
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );

      wp_dequeue_script( $assetHandle );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $addon->enqueueFrontAssets();
      $this->assertFalse( wp_script_is( $assetHandle, 'enqueued' ) );
      $addon->enqueueEditorAssets();
      $this->assertFalse( wp_script_is( $editorHandle, 'enqueued' ) );
      $addon->enqueueAdminAssets( 'elementor_page_e-form-submissions' );
      $this->assertFalse( wp_script_is( $adminHandle, 'enqueued' ) );
      $addon->fixEditorStyle();
      $this->assertEmpty( wp_styles()->get_data( 'elementor-editor', 'after' ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $addon->enqueueFrontAssets();
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );
      $addon->enqueueEditorAssets();
      $this->assertTrue( wp_script_is( $editorHandle, 'enqueued' ) );
      $addon->enqueueAdminAssets( 'elementor_page_e-form-submissions' );
      $this->assertTrue( wp_script_is( $adminHandle, 'enqueued' ) );
      $addon->fixEditorStyle();
      $this->assertNotEmpty( wp_styles()->get_data( 'elementor-editor', 'after' ) );
    } finally {
      wp_dequeue_script( $assetHandle );
      wp_dequeue_script( $editorHandle );
      wp_dequeue_script( $adminHandle );
      wp_deregister_style( 'elementor-editor' );
      $this->restoreHooks( $saved );
    }
  }

  public function test_edd_gate_and_callbacks_follow_language(): void {
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'add_toman_currency', true );
    $this->applySetting( 'fix_prices', true );
    $this->applySetting( 'fix_currency', true );
    $this->applySetting( 'remove_decimals', true );

    $hooks = array( 'edd_currencies', 'edd_rial_currency_filter_after', 'edd_toman_currency_filter_after', 'edd_format_amount_decimals' );

    $GLOBALS['wppd_test_pll_language'] = 'en';
    $saved = $this->captureHooks( $hooks );

    try {
      $addon = ( new ReflectionClass( EddAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_filter( 'edd_currencies', array( $addon, 'addTomanCurrency' ) ) );
      $this->assertFalse( has_filter( 'edd_rial_currency_filter_after', array( $addon, 'fixNumbersToPersian' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }

    $GLOBALS['wppd_test_pll_language'] = false;
    $saved = $this->captureHooks( $hooks );
    $expected = Number::fixNumber( '123' );

    try {
      $addon = ( new ReflectionClass( EddAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_filter( 'edd_currencies', array( $addon, 'addTomanCurrency' ) ) );

      // The language is unknown, so callbacks run.
      $this->assertSame( $expected, apply_filters( 'edd_rial_currency_filter_after', '123', 0 ) );
      $this->assertArrayHasKey( 'TOMAN', apply_filters( 'edd_currencies', array() ) );
      $this->assertSame( 'ریال', apply_filters( 'edd_toman_currency_filter_after', 'RIAL', 0 ) );
      $this->assertSame( 0, apply_filters( 'edd_format_amount_decimals', 2, 10, 'RIAL' ) );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $this->assertSame( '123', apply_filters( 'edd_rial_currency_filter_after', '123', 0 ) );
      $this->assertArrayNotHasKey( 'TOMAN', apply_filters( 'edd_currencies', array() ) );
      $this->assertSame( 'RIAL', apply_filters( 'edd_toman_currency_filter_after', 'RIAL', 0 ) );
      $this->assertSame( 2, apply_filters( 'edd_format_amount_decimals', 2, 10, 'RIAL' ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $this->assertSame( $expected, apply_filters( 'edd_rial_currency_filter_after', '123', 0 ) );
      $this->assertArrayHasKey( 'TOMAN', apply_filters( 'edd_currencies', array() ) );
      $this->assertSame( 'ریال', apply_filters( 'edd_toman_currency_filter_after', 'RIAL', 0 ) );
      $this->assertSame( 0, apply_filters( 'edd_format_amount_decimals', 2, 10, 'RIAL' ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_rankmath_gate_and_callbacks_follow_language(): void {
    $this->applyLocale( 'en_US' );

    $hooks = array(
      'rank_math/opengraph/facebook/article_published_time',
      'rank_math/opengraph/facebook/article_modified_time',
      'rank_math/json_ld',
      'rank_math/snippet/rich_snippet_product_entity',
    );

    $GLOBALS['wppd_test_pll_language'] = 'en';
    $saved = $this->captureHooks( $hooks );

    try {
      $addon = ( new ReflectionClass( RankMathAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_filter( 'rank_math/opengraph/facebook/article_published_time', array( $addon, 'convert_date_time' ) ) );
      $this->assertFalse( has_filter( 'rank_math/snippet/rich_snippet_product_entity', array( $addon, 'fix_price_currency' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }

    $GLOBALS['wppd_test_pll_language'] = false;
    $saved = $this->captureHooks( $hooks );

    try {
      $addon = ( new ReflectionClass( RankMathAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_filter( 'rank_math/opengraph/facebook/article_published_time', array( $addon, 'convert_date_time' ) ) );

      $jalali   = '1405-07-14';
      $expected = gregdate( 'c', $jalali );
      $entity   = array( 'offers' => array( 'priceCurrency' => 'IRT', 'price' => '10' ) );

      $jsonld        = array( array( '@type' => 'Product', 'datePublished' => '1405-07-14 10:00:00' ) );
      $convertedData = apply_filters( 'rank_math/json_ld', $jsonld, null );

      // The language is unknown, so callbacks run.
      $this->assertSame( $expected, apply_filters( 'rank_math/opengraph/facebook/article_published_time', $jalali ) );
      $this->assertSame( 'IRR', apply_filters( 'rank_math/snippet/rich_snippet_product_entity', $entity )['offers']['priceCurrency'] );
      $this->assertNotSame( $jsonld, $convertedData );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $this->assertSame( $jalali, apply_filters( 'rank_math/opengraph/facebook/article_published_time', $jalali ) );
      $this->assertSame( $entity, apply_filters( 'rank_math/snippet/rich_snippet_product_entity', $entity ) );
      $this->assertSame( $jsonld, apply_filters( 'rank_math/json_ld', $jsonld, null ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $this->assertSame( $expected, apply_filters( 'rank_math/opengraph/facebook/article_published_time', $jalali ) );
      $this->assertSame( 'IRR', apply_filters( 'rank_math/snippet/rich_snippet_product_entity', $entity )['offers']['priceCurrency'] );
      $this->assertSame( $convertedData, apply_filters( 'rank_math/json_ld', $jsonld, null ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }

  public function test_terawallet_gate_and_callbacks_follow_language(): void {
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'datepicker', true );

    $hooks        = array( 'wp_enqueue_scripts', 'admin_enqueue_scripts' );
    $assetHandle  = WP_PARSI_KEY . '_terawallet-jalali-date';
    $engineHandle = WP_PARSI_KEY . '_jalali_date';
    $libraryHandle = WP_PARSI_KEY . '_jalali_datepicker';
    $savedGet     = $_GET;

    foreach ( array( $assetHandle, $engineHandle, $libraryHandle ) as $handle ) {
      wp_dequeue_script( $handle );
      wp_dequeue_style( $handle );
    }

    $GLOBALS['wppd_test_pll_language'] = 'en';
    $saved = $this->captureHooks( $hooks );

    try {
      $addon = ( new ReflectionClass( TeraWalletAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_action( 'wp_enqueue_scripts', array( $addon, 'enqueueFrontAssets' ) ) );
      $this->assertFalse( has_action( 'admin_enqueue_scripts', array( $addon, 'enqueueAdminAssets' ) ) );
    } finally {
      $this->restoreHooks( $saved );
      $_GET = $savedGet;
    }

    $GLOBALS['wppd_test_pll_language'] = false;
    $saved = $this->captureHooks( $hooks );

    try {
      $addon = ( new ReflectionClass( TeraWalletAddon::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertNotFalse( has_action( 'wp_enqueue_scripts', array( $addon, 'enqueueFrontAssets' ) ) );
      $this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( $addon, 'enqueueAdminAssets' ) ) );

      // The language is unknown, so the statement callback enqueues.
      $_GET['wallet_action'] = 'statement';
      $addon->enqueueFrontAssets();
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );

      wp_dequeue_script( $assetHandle );
      wp_dequeue_style( $assetHandle );

      // Other wallet views do not load the datepicker.
      unset( $_GET['wallet_action'] );
      $addon->enqueueFrontAssets();
      $this->assertFalse( wp_script_is( $assetHandle, 'enqueued' ) );

      $_GET['page'] = 'terawallet-exporter';
      $addon->enqueueAdminAssets( 'admin_page_terawallet-exporter' );
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );

      wp_dequeue_script( $assetHandle );
      wp_dequeue_style( $assetHandle );

      // Polylang resolves a non-Persian language later.
      $GLOBALS['wppd_test_pll_language'] = 'en';

      $_GET['wallet_action'] = 'statement';
      $addon->enqueueFrontAssets();
      $this->assertFalse( wp_script_is( $assetHandle, 'enqueued' ) );

      $_GET['page'] = 'woo-wallet-referral-report';
      $addon->enqueueAdminAssets( 'terawallet_page_woo-wallet-referral-report' );
      $this->assertFalse( wp_script_is( $assetHandle, 'enqueued' ) );

      $GLOBALS['wppd_test_pll_language'] = 'fa';

      $addon->enqueueFrontAssets();
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );

      wp_dequeue_script( $assetHandle );
      wp_dequeue_style( $assetHandle );

      $addon->enqueueAdminAssets( 'terawallet_page_woo-wallet-referral-report' );
      $this->assertTrue( wp_script_is( $assetHandle, 'enqueued' ) );
    } finally {
      foreach ( array( $assetHandle, $engineHandle, $libraryHandle ) as $handle ) {
        wp_dequeue_script( $handle );
        wp_dequeue_style( $handle );
      }

      $_GET = $savedGet;
      $this->restoreHooks( $saved );
    }
  }

  public function test_jetengine_gate_still_requires_persian_date(): void {
    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'persian_date', false );
    $GLOBALS['wppd_test_pll_language'] = 'fa';

    $saved = $this->captureHooks( self::JET_HOOKS );

    try {
      $addon = ( new ReflectionClass( JetEngine::class ) )->newInstanceWithoutConstructor();
      $addon->initAction();

      $this->assertFalse( has_filter( 'cx_post_meta/date', array( $addon, 'convertMetaDateToJalali' ) ) );
    } finally {
      $this->restoreHooks( $saved );
    }
  }
}
