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
