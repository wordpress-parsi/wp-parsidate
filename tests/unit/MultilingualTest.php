<?php

namespace WPParsidate\Tests\Unit;

use WP_UnitTestCase;
use WPParsidate\Helper\Multilingual;
use WPParsidate\Helper\WordPress;

/**
 * Tests for the multilingual plugin helper.
 */
class MultilingualTest extends WP_UnitTestCase {

  /**
   * @var callable[]
   */
  private array $settingsFilters = array();

  public function set_up(): void {
    parent::set_up();

    require_once dirname( __DIR__ ) . '/stubs/polylang.php';
    $GLOBALS['wppd_test_pll_language'] = false;
  }

  public function tear_down(): void {
    foreach ( $this->settingsFilters as $filter ) {
      remove_filter( 'wp_parsidate_get_setting', $filter, 1000000 );
    }

    unset( $GLOBALS['wppd_test_pll_language'] );

    parent::tear_down();
  }

  private function setMultilingualSupport( bool $enabled ): void {
    $filter = static function ( $value, $key ) use ( $enabled ) {
      return 'multilingual_support' === $key ? $enabled : $value;
    };

    add_filter( 'wp_parsidate_get_setting', $filter, 1000000, 2 );
    $this->settingsFilters[] = $filter;
  }

  /**
   * @return array<string, array{string|false, bool}>
   */
  public function persian_language_provider(): array {
    return array(
      'polylang slug' => array( 'fa', true ),
      'iran locale'   => array( 'fa_IR', true ),
      'afghan locale' => array( 'fa_AF', true ),
      'hyphen locale' => array( 'fa-IR', true ),
      'uppercase'     => array( 'FA', true ),
      'english'       => array( 'en', false ),
      'us english'    => array( 'en_US', false ),
      'other fa locale' => array( 'fa_TJ', false ),
      'fa prefix only' => array( 'fa_XX', false ),
      'fa word'        => array( 'farsi', false ),
      'empty'         => array( '', false ),
      'false'         => array( false, false ),
    );
  }

  /**
   * @dataProvider persian_language_provider
   *
   * @param string|false $language
   */
  public function test_is_persian_language( $language, bool $expected ): void {
    $this->assertSame( $expected, Multilingual::isPersianLanguage( $language ) );
  }

  public function test_reads_polylang_current_language(): void {
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $this->assertSame( 'en', Multilingual::getCurrentLanguage() );
    $this->assertTrue( Multilingual::isNonPersian() );
    $this->assertFalse( Multilingual::isPersianLanguage() );

    $GLOBALS['wppd_test_pll_language'] = 'fa';

    $this->assertSame( 'fa', Multilingual::getCurrentLanguage() );
    $this->assertFalse( Multilingual::isNonPersian() );
    $this->assertTrue( Multilingual::isPersianLanguage() );

    $GLOBALS['wppd_test_pll_language'] = false;

    $this->assertFalse( Multilingual::getCurrentLanguage() );
    $this->assertFalse( Multilingual::isNonPersian() );
    $this->assertFalse( Multilingual::isPersianLanguage() );
  }

  public function test_reads_wpml_current_language_filter(): void {
    $activePlugins = (array) get_option( 'active_plugins', array() );
    update_option( 'active_plugins', array_merge( $activePlugins, array( 'sitepress-multilingual-cms/sitepress.php' ) ) );

    try {
      $this->assertTrue( Multilingual::isWpmlActive() );

      $persian = static function () {
        return 'fa_IR';
      };

      add_filter( 'wpml_current_language', $persian );

      try {
        $this->assertSame( 'fa_IR', Multilingual::getCurrentLanguage() );
        $this->assertFalse( Multilingual::isNonPersian() );
      } finally {
        remove_filter( 'wpml_current_language', $persian );
      }

      $english = static function () {
        return 'en';
      };

      add_filter( 'wpml_current_language', $english );

      try {
        $this->assertSame( 'en', Multilingual::getCurrentLanguage() );
        $this->assertTrue( Multilingual::isNonPersian() );
      } finally {
        remove_filter( 'wpml_current_language', $english );
      }
    } finally {
      update_option( 'active_plugins', $activePlugins );
    }
  }

  public function test_wpml_active_without_filter_or_constant_has_no_language(): void {
    $activePlugins = (array) get_option( 'active_plugins', array() );
    update_option( 'active_plugins', array_merge( $activePlugins, array( 'sitepress-multilingual-cms/sitepress.php' ) ) );

    $this->setMultilingualSupport( true );

    try {
      $this->assertTrue( Multilingual::isWpmlActive() );
      $this->assertFalse( Multilingual::getCurrentLanguage() );
      $this->assertFalse( Multilingual::isNonPersian() );
      $this->assertFalse( Multilingual::shouldSkipBootstrap() );
    } finally {
      update_option( 'active_plugins', $activePlugins );
    }
  }

  public function test_wpml_filter_without_wpml_is_not_detected(): void {
    $english = static function () {
      return 'en';
    };

    add_filter( 'wpml_current_language', $english );

    try {
      $this->assertFalse( Multilingual::isWpmlActive() );
      $this->assertFalse( Multilingual::getCurrentLanguage() );
      $this->assertFalse( Multilingual::isNonPersian() );
    } finally {
      remove_filter( 'wpml_current_language', $english );
    }
  }

  public function test_bootstrap_gate_skips_non_persian_polylang_pages(): void {
    $this->setMultilingualSupport( true );

    $GLOBALS['wppd_test_pll_language'] = 'en';
    $this->assertTrue( Multilingual::shouldSkipBootstrap() );

    $GLOBALS['wppd_test_pll_language'] = 'fa';
    $this->assertFalse( Multilingual::shouldSkipBootstrap() );

    $GLOBALS['wppd_test_pll_language'] = false;
    $this->assertFalse( Multilingual::shouldSkipBootstrap() );
  }

  public function test_bootstrap_gate_skips_non_persian_wpml_pages(): void {
    $activePlugins = (array) get_option( 'active_plugins', array() );
    update_option( 'active_plugins', array_merge( $activePlugins, array( 'sitepress-multilingual-cms/sitepress.php' ) ) );

    $this->setMultilingualSupport( true );

    $language = 'en';
    $wpml     = static function () use ( &$language ) {
      return $language;
    };

    add_filter( 'wpml_current_language', $wpml );

    try {
      $this->assertTrue( Multilingual::shouldSkipBootstrap() );

      $language = 'fa_IR';
      $this->assertFalse( Multilingual::shouldSkipBootstrap() );
    } finally {
      remove_filter( 'wpml_current_language', $wpml );
      update_option( 'active_plugins', $activePlugins );
    }
  }

  public function test_bootstrap_gate_runs_non_persian_pages_when_multilingual_support_disabled(): void {
    $this->setMultilingualSupport( false );
    $GLOBALS['wppd_test_pll_language'] = 'en';

    $this->assertFalse( Multilingual::shouldSkipBootstrap() );
  }

  public function test_detects_polylang_and_wordpress_wrapper(): void {
    $this->assertTrue( Multilingual::isPolylangActive() );
    $this->assertTrue( Multilingual::isActive() );
    $this->assertTrue( WordPress::isMultilingualActive() );
    $this->assertFalse( Multilingual::isWpmlActive() );
  }
}
