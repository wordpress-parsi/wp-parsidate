<?php

namespace WPParsidate\Tests\Unit;

use ReflectionClass;
use WP_UnitTestCase;
use WPParsidate\App\Integration\WooCommerce;

/**
 * Tests for converting Gregorian dates in WooCommerce email content.
 */
class WooCommerceEmailDateTest extends WP_UnitTestCase {

  private WooCommerce $addon;

  /**
   * @var callable
   */
  private $settingsFilter;

  public function set_up(): void {
    parent::set_up();

    $this->addon = ( new ReflectionClass( WooCommerce::class ) )->newInstanceWithoutConstructor();

    $this->settingsFilter = static function ( $value, $key ) {
      if ( 'conv_dates' === $key ) {
        return false;
      }

      if ( 'months_name_type' === $key ) {
        return 'persian';
      }

      if ( 'dual_date' === $key ) {
        return false;
      }

      return $value;
    };

    add_filter( 'wp_parsidate_get_setting', $this->settingsFilter, 999999, 2 );
  }

  public function tear_down(): void {
    remove_filter( 'wp_parsidate_get_setting', $this->settingsFilter, 999999 );

    parent::tear_down();
  }

  public function test_converts_numeric_dates_and_times_in_visible_text(): void {
    $this->assertSame(
      '<p>1405-09-30</p>',
      $this->addon->convertEmailContentDates( '<p>2026-12-21</p>' )
    );

    $this->assertSame(
      '<p>1405/09/30 14:30:05</p>',
      $this->addon->convertEmailContentDates( '<p>2026/12/21 14:30:05</p>' )
    );
  }

  public function test_converts_english_and_configured_language_month_names(): void {
    $this->assertSame(
      '<p>' . parsidate( 'F j, Y', '2026-12-21', 'eng' ) . '</p>',
      $this->addon->convertEmailContentDates( '<p>December 21, 2026</p>' )
    );

    $this->assertSame(
      '<p>' . parsidate( 'j F Y', '2026-12-21', 'eng' ) . '</p>',
      $this->addon->convertEmailContentDates( '<p>21 Dec 2026</p>' )
    );

    $this->assertSame(
      '<p>' . parsidate( 'j F Y', '2026-12-21', 'eng' ) . '</p>',
      $this->addon->convertEmailContentDates( '<p>21 دسامبر 2026</p>' )
    );

    $this->assertSame(
      '<p>' . parsidate( 'F j, Y', '2026-09-15', 'eng' ) . '</p>',
      $this->addon->convertEmailContentDates( '<p>September 15th, 2026</p>' )
    );

    $this->assertSame(
      '<p>' . parsidate( 'j F Y', '2026-09-15', 'eng' ) . '</p>',
      $this->addon->convertEmailContentDates( '<p>15 Sept 2026</p>' )
    );
  }

  public function test_ignores_unconfigured_language_month_names(): void {
    $this->assertSame(
      '<p>21 دسمبر 2026</p>',
      $this->addon->convertEmailContentDates( '<p>21 دسمبر 2026</p>' )
    );
  }

  public function test_converts_configured_month_name_set_alongside_english(): void {
    $useDari = static function ( $value, $key ) {
      return 'months_name_type' === $key ? 'dari' : $value;
    };

    add_filter( 'wp_parsidate_get_setting', $useDari, 1000000, 2 );

    try {
      $this->assertSame(
        '<p>' . parsidate( 'j F Y', '2026-01-21', 'eng' ) . '</p>',
        $this->addon->convertEmailContentDates( '<p>21 جنوری 2026</p>' )
      );

      $this->assertSame(
        '<p>' . parsidate( 'F j, Y', '2026-01-21', 'eng' ) . '</p>',
        $this->addon->convertEmailContentDates( '<p>January 21, 2026</p>' )
      );

      $this->assertSame(
        '<p>21 ژانویه 2026</p>',
        $this->addon->convertEmailContentDates( '<p>21 ژانویه 2026</p>' )
      );
    } finally {
      remove_filter( 'wp_parsidate_get_setting', $useDari, 1000000 );
    }
  }

  public function test_uses_persian_digits_for_dates_when_dates_toggle_is_on(): void {
    $enablePersianDigits = static function ( $value, $key ) {
      return 'conv_dates' === $key ? true : $value;
    };

    add_filter( 'wp_parsidate_get_setting', $enablePersianDigits, 1000000, 2 );

    try {
      $this->assertSame(
        '<p>' . parsidate( 'F j, Y', '2026-12-21', 'per' ) . '</p>',
        $this->addon->convertEmailContentDates( '<p>December 21, 2026</p>' )
      );
    } finally {
      remove_filter( 'wp_parsidate_get_setting', $enablePersianDigits, 1000000 );
    }
  }

  public function test_leaves_invalid_dates_times_and_non_dates_unchanged(): void {
    $this->assertSame( '2026-02-30', $this->addon->convertEmailContentDates( '2026-02-30' ) );
    $this->assertSame( '1405-09-30', $this->addon->convertEmailContentDates( '1405-09-30' ) );
    $this->assertSame( 'May 52026', $this->addon->convertEmailContentDates( 'May 52026' ) );
    $this->assertSame( '2026-12-21 99:99', $this->addon->convertEmailContentDates( '2026-12-21 99:99' ) );
    $this->assertSame( '2026-12-21 14:30:99', $this->addon->convertEmailContentDates( '2026-12-21 14:30:99' ) );
  }

  public function test_protects_tags_attributes_styles_and_plain_text_urls(): void {
    $html = '<time datetime="2026-12-21T14:30:00+03:30">2026-12-21</time>'
            . '<style>.x{background:url(2026-12-21)}</style>'
            . '<p>https://example.com/2026/12/21/file.zip</p>';

    $this->assertSame(
      '<time datetime="2026-12-21T14:30:00+03:30">1405-09-30</time>'
      . '<style>.x{background:url(2026-12-21)}</style>'
      . '<p>https://example.com/2026/12/21/file.zip</p>',
      $this->addon->convertEmailContentDates( $html )
    );
  }

  public function test_converts_plain_text_email_body_and_keeps_urls(): void {
    $plain = "Hi Sara,\n\n"
             . "Your order was placed on December 21, 2026 at 14:30.\n"
             . "Download: https://example.com/downloads/2026/12/21/file.zip\n"
             . "Track: www.example.com/orders/2026/12/21\n";

    $expected = "Hi Sara,\n\n"
                . 'Your order was placed on ' . parsidate( 'F j, Y', '2026-12-21', 'eng' ) . " at 14:30.\n"
                . "Download: https://example.com/downloads/2026/12/21/file.zip\n"
                . "Track: www.example.com/orders/2026/12/21\n";

    $this->assertSame( $expected, $this->addon->convertEmailContentDates( $plain ) );
  }

  public function test_converts_dates_split_by_plain_text_word_wrap(): void {
    $plain = "Here are the details of your order placed on December\n21, 2026:\n\n"
             . "Order #12 (21 دسامبر\n2026)\n";

    $expected = 'Here are the details of your order placed on ' . parsidate( 'F j, Y', '2026-12-21', 'eng' ) . ":\n\n"
                . 'Order #12 (' . parsidate( 'j F Y', '2026-12-21', 'eng' ) . ")\n";

    $this->assertSame( $expected, $this->addon->convertEmailContentDates( $plain ) );
  }

  public function test_converts_html_email_body_and_keeps_markup_and_links(): void {
    $html = '<p>Order date: <strong>December 21, 2026</strong></p>'
            . '<a href="https://example.com/orders/2026/12/21?action=view">View order</a>'
            . '<img src="https://example.com/2026/12/21/logo.png" alt="2026-12-21">';

    $expected = '<p>Order date: <strong>' . parsidate( 'F j, Y', '2026-12-21', 'eng' ) . '</strong></p>'
                . '<a href="https://example.com/orders/2026/12/21?action=view">View order</a>'
                . '<img src="https://example.com/2026/12/21/logo.png" alt="2026-12-21">';

    $this->assertSame( $expected, $this->addon->convertEmailContentDates( $html ) );
  }

  public function test_skips_conversion_when_dual_date_is_enabled(): void {
    $enableDualDate = static function ( $value, $key ) {
      if ( 'dual_date' === $key || 'persian_date' === $key ) {
        return true;
      }

      return $value;
    };

    add_filter( 'wp_parsidate_get_setting', $enableDualDate, 1000000, 2 );

    try {
      $content = '<p>1405-09-30 - 2026-12-21</p>';

      $this->assertSame( $content, $this->addon->convertEmailContentDates( $content ) );
    } finally {
      remove_filter( 'wp_parsidate_get_setting', $enableDualDate, 1000000 );
    }
  }

  public function test_dual_date_does_not_block_conversion_without_shamsi_dates(): void {
    $enableDualDate = static function ( $value, $key ) {
      if ( 'dual_date' === $key ) {
        return true;
      }

      if ( 'persian_date' === $key ) {
        return false;
      }

      return $value;
    };

    add_filter( 'wp_parsidate_get_setting', $enableDualDate, 1000000, 2 );

    try {
      $this->assertSame(
        '<p>1405-09-30</p>',
        $this->addon->convertEmailContentDates( '<p>2026-12-21</p>' )
      );
    } finally {
      remove_filter( 'wp_parsidate_get_setting', $enableDualDate, 1000000 );
    }
  }

  public function test_settings_include_the_email_date_toggle(): void {
    $settings = $this->addon->addTabSettings();

    $this->assertArrayHasKey( 'fix_email_content_dates', $settings['settings'] );
    $this->assertFalse( $settings['settings']['fix_email_content_dates']['default'] );
  }
}
