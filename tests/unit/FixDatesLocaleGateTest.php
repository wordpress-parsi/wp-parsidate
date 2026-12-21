<?php

namespace WPParsidate\Tests\Unit;

use WP_Post;
use WP_UnitTestCase;
use WPParsidate\App\Core\FixDates;
use WPParsidate\Helper\Number;

/**
 * Tests for the FixDates locale gate and the Multilingual language guard.
 */
class FixDatesLocaleGateTest extends WP_UnitTestCase {

  /**
   * Hooks registered by FixDates::__construct(), with callback method and priority.
   *
   * @var array<string, array{string, int}>
   */
  private const HOOKS = array(
    'the_time'                               => array( 'fixPostTime', 10 ),
    'get_the_time'                           => array( 'fixPostTime', 10 ),
    'get_the_date'                           => array( 'fixPostDate', 100 ),
    'get_the_modified_date'                  => array( 'fixModifiedDate', 10 ),
    'get_comment_time'                       => array( 'fixCommentTime', 10 ),
    'get_comment_date'                       => array( 'fixCommentDate', 10 ),
    'media_view_settings'                    => array( 'fixMediaViewSettings', 10 ),
    'date_i18n'                              => array( 'fixDateI18n', 10 ),
    'wp_date'                                => array( 'fixWpDate', 10 ),
    'wp_parsidate_hook_deactivator_raw_list' => array( 'addDateHooksToDeactivator', 10 ),
  );

  /**
   * @var array<int, array{string, callable}>
   */
  private array $filters = array();

  /**
   * @var FixDates[]
   */
  private array $instances = array();

  public function set_up(): void {
    parent::set_up();

    require_once dirname( __DIR__ ) . '/stubs/polylang.php';
    $GLOBALS['wppd_test_pll_language'] = false;
  }

  public function tear_down(): void {
    foreach ( $this->instances as $fixDates ) {
      foreach ( self::HOOKS as $hook => $callback ) {
        remove_filter( $hook, array( $fixDates, $callback[0] ), $callback[1] );
      }
    }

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

  private function registerFixDates(): FixDates {
    $fixDates = new FixDates();
    $this->instances[] = $fixDates;

    return $fixDates;
  }

  private function createPost(): WP_Post {
    return self::factory()->post->create_and_get(
      array(
        'post_status'   => 'publish',
        'post_date'     => '2026-12-21 10:00:00',
        'post_date_gmt' => '2026-12-21 10:00:00',
      )
    );
  }

  /**
   * @return array<string, array{string}>
   */
  public function locales(): array {
    return array(
      'fa_IR' => array( 'fa_IR' ),
      'fa_AF' => array( 'fa_AF' ),
      'en_US' => array( 'en_US' ),
    );
  }

  /**
   * @dataProvider locales
   */
  public function test_registers_hooks_and_converts_dates_in_any_locale_when_shamsi_dates_enabled( string $locale ): void {
    $this->applyLocale( $locale );
    $this->applySetting( 'persian_date', true );
    $this->applySetting( 'conv_dates', false );
    $this->applySetting( 'dual_date', false );

    $fixDates = $this->registerFixDates();

    $this->assertNotFalse( has_filter( 'date_i18n', array( $fixDates, 'fixDateI18n' ) ) );
    $this->assertNotFalse( has_filter( 'wp_date', array( $fixDates, 'fixWpDate' ) ) );
    $this->assertNotFalse( has_filter( 'get_the_date', array( $fixDates, 'fixPostDate' ) ) );

    $post = $this->createPost();

    $this->assertSame( '1405-09-30', Number::toEnglish( get_the_date( 'Y-m-d', $post ) ) );
  }

  public function test_does_not_register_hooks_when_shamsi_dates_disabled(): void {
    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'persian_date', false );

    $fixDates = $this->registerFixDates();

    foreach ( self::HOOKS as $hook => $callback ) {
      $this->assertFalse( has_filter( $hook, array( $fixDates, $callback[0] ) ), $hook );
    }

    $post = $this->createPost();

    $this->assertSame( '2026-12-21', get_the_date( 'Y-m-d', $post ) );
  }

  public function test_skips_date_conversion_for_non_persian_polylang_language(): void {
    $GLOBALS['wppd_test_pll_language'] = 'en';
    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'persian_date', true );

    $fixDates = $this->registerFixDates();
    $post     = $this->createPost();

    $this->assertNotFalse( has_filter( 'date_i18n', array( $fixDates, 'fixDateI18n' ) ) );
    $this->assertSame( '2026-12-21', $fixDates->fixDateI18n( '2026-12-21', 'Y-m-d', 0, false ) );
    $this->assertSame( '2026-12-21', $fixDates->fixWpDate( '2026-12-21', 'Y-m-d', 0, 'UTC' ) );
    $this->assertSame( '2026-12-21', $fixDates->fixPostDate( '2026-12-21', 'Y-m-d', $post ) );
    $this->assertSame( '2026-12-21', get_the_date( 'Y-m-d', $post ) );
  }

  public function test_skips_date_conversion_for_non_persian_wpml_language(): void {
    $activePlugins = (array) get_option( 'active_plugins', array() );
    update_option( 'active_plugins', array_merge( $activePlugins, array( 'sitepress-multilingual-cms/sitepress.php' ) ) );

    $language = 'en';
    $wpml     = static function () use ( &$language ) {
      return $language;
    };

    add_filter( 'wpml_current_language', $wpml );

    $this->applyLocale( 'fa_IR' );
    $this->applySetting( 'persian_date', true );
    $this->applySetting( 'conv_dates', false );
    $this->applySetting( 'dual_date', false );

    try {
      $this->registerFixDates();
      $post = $this->createPost();

      $this->assertSame( '2026-12-21', get_the_date( 'Y-m-d', $post ) );

      $language = 'fa_IR';
      $this->assertSame( '1405-09-30', Number::toEnglish( get_the_date( 'Y-m-d', $post ) ) );
    } finally {
      remove_filter( 'wpml_current_language', $wpml );
      update_option( 'active_plugins', $activePlugins );
    }
  }

  /**
   * @return array<string, array{string|false}>
   */
  public function persianPolylangLanguages(): array {
    return array(
      'persian' => array( 'fa' ),
      'unset'   => array( false ),
    );
  }

  /**
   * @dataProvider persianPolylangLanguages
   *
   * @param string|false $language
   */
  public function test_converts_dates_when_polylang_language_is_persian_or_unset( $language ): void {
    $GLOBALS['wppd_test_pll_language'] = $language;
    $this->applyLocale( 'en_US' );
    $this->applySetting( 'persian_date', true );
    $this->applySetting( 'conv_dates', false );
    $this->applySetting( 'dual_date', false );

    $this->registerFixDates();
    $post = $this->createPost();

    $this->assertSame( '1405-09-30', Number::toEnglish( get_the_date( 'Y-m-d', $post ) ) );
  }
}
