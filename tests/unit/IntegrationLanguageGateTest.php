<?php

namespace WPParsidate\Tests\Unit;

use ReflectionClass;
use WP_UnitTestCase;
use WPParsidate\App\Integration\JetEngine;
use WPParsidate\App\Integration\ParsigateDemo;
use WPParsidate\App\Integration\WooCommerce as WooCommerceAddon;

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
   * @var array<int, array{string, callable}>
   */
  private array $filters = array();

  public function set_up(): void {
    parent::set_up();

    require_once dirname( __DIR__ ) . '/stubs/polylang.php';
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
