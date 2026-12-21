<?php

namespace WPParsidate\Tests\Unit;

use WP_UnitTestCase;
use WPParsidate\Core\WPP_ParsiDate;
use WPParsidate\Helper\Date;

/**
 * Tests for Gregorian <-> Jalali (Shamsi) date conversion.
 */
class DateConversionTest extends WP_UnitTestCase {

  /**
   * @return array<string, array{string, string}>
   */
  public function gregorian_to_jalali_provider(): array {
    return array(
      'nowruz 1403'            => array( '2024-03-20', '1403-01-01' ),
      'nowruz 1404'            => array( '2025-03-21', '1404-01-01' ),
      'last day of leap 1403'  => array( '2025-03-20', '1403-12-30' ),
      'last day of common 1402' => array( '2024-03-19', '1402-12-29' ),
      'first of mehr'          => array( '2024-09-22', '1403-07-01' ),
      'unix epoch'             => array( '1970-01-01', '1348-10-11' ),
    );
  }

  /**
   * @dataProvider gregorian_to_jalali_provider
   */
  public function test_parsidate_converts_gregorian_to_jalali( string $gregorian, string $jalali ): void {
    $this->assertSame( $jalali, parsidate( 'Y-m-d', $gregorian, 'eng' ) );
  }

  /**
   * @dataProvider gregorian_to_jalali_provider
   */
  public function test_gregdate_converts_jalali_to_gregorian( string $gregorian, string $jalali ): void {
    $this->assertSame( $gregorian, gregdate( 'Y-m-d', $jalali ) );
  }

  public function test_parsidate_outputs_persian_digits_by_default(): void {
    $this->assertSame( '۱۴۰۳/۰۱/۰۱', parsidate( 'Y/m/d', '2024-03-20' ) );
  }

  public function test_parsidate_accepts_timestamps(): void {
    $this->assertSame( '1403-01-01', parsidate( 'Y-m-d', (string) strtotime( '2024-03-20' ), 'eng' ) );
  }

  public function test_gregdate_returns_input_when_not_a_date(): void {
    $this->assertSame( 'not a date', gregdate( 'Y-m-d', 'not a date' ) );
  }

  /**
   * A Gregorian date that reaches the converter a second time must be kept as it is.
   * Converting it again turned 2026-10-06 into 2647-12-27 on the order screen.
   */
  public function test_gregdate_keeps_gregorian_input(): void {
    $this->assertSame( '2026-10-06 07:19:24', gregdate( 'Y-m-d H:i:s', '2026-10-06 07:19:24' ) );
  }

  /**
   * The Jalali datepicker writes Persian digits into the date fields.
   */
  public function test_gregdate_accepts_persian_digits(): void {
    $this->assertSame( '2026-10-06', gregdate( 'Y-m-d', '۱۴۰۵-۰۷-۱۴' ) );
  }

  public function test_gregdate_returns_input_when_jalali_month_is_invalid(): void {
    $this->assertSame( '1405-13-01', gregdate( 'Y-m-d', '1405-13-01' ) );
  }

  /**
   * @return array<string, array{int, bool}>
   */
  public function leap_year_provider(): array {
    return array(
      '1399 leap'     => array( 1399, true ),
      '1403 leap'     => array( 1403, true ),
      '1400 common'   => array( 1400, false ),
      '1402 common'   => array( 1402, false ),
      '1404 common'   => array( 1404, false ),
    );
  }

  /**
   * @dataProvider leap_year_provider
   */
  public function test_is_per_leap_year( int $year, bool $expected ): void {
    $this->assertSame( $expected, WPP_ParsiDate::getInstance()->IsPerLeapYear( $year ) );
  }

  /**
   * @return array<string, array{string, string}>
   */
  public function jalali_day_of_year_provider(): array {
    return array(
      'first day of leap year'   => array( '2024-03-20', '0' ),
      'second day of leap year'  => array( '2024-03-21', '1' ),
      'last day of Shahrivar'    => array( '2024-09-21', '185' ),
      'first day of Mehr'        => array( '2024-09-22', '186' ),
      'first day of Esfand 1403' => array( '2025-02-19', '336' ),
      'last day of leap year'    => array( '2025-03-20', '365' ),
      'first day of common year' => array( '2025-03-21', '0' ),
      'last day of common year'  => array( '2024-03-19', '364' ),
    );
  }

  /**
   * @dataProvider jalali_day_of_year_provider
   */
  public function test_jalali_day_of_year_format_z( string $gregorian, string $expected ): void {
    $this->assertSame( $expected, (string) parsidate( 'z', $gregorian, 'eng' ) );
  }

  /**
   * @return array<string, array{string, string, string}>
   */
  public function format_token_provider(): array {
    return array(
      'twenty-four hour time' => array( 'H:i:s', '2024-03-20 15:04:05', '15:04:05' ),
      'twelve hour padded'    => array( 'h:i A', '2024-03-20 15:04:05', '03:04 بعد از ظهر' ),
      'twelve hour plain'     => array( 'g:i a', '2024-03-20 09:05:00', '9:05 ق.ظ' ),
      'month and day numbers' => array( 'j/n/Y', '2024-03-20', '1/1/1403' ),
      'month name'            => array( 'F', '2024-03-20', 'فروردین' ),
      'month name in date'    => array( 'd F Y', '2024-03-20', '01 فروردین 1403' ),
      'weekday name'          => array( 'l', '2024-03-20', 'چهارشنبه' ),
      'weekday short letter'  => array( 'D', '2024-03-20', 'چ' ),
      'week starts on Saturday' => array( 'w N', '2024-03-20', '4 5' ),
      'days in Mehr'          => array( 't', '2024-09-22', '30' ),
      'days in leap Esfand'   => array( 't', '2025-02-19', '30' ),
      'days in common Esfand' => array( 't', '2024-03-19', '29' ),
    );
  }

  /**
   * Themes and plugins call parsidate() with their own formats, so the tokens
   * most of them use need their own regression coverage.
   *
   * @dataProvider format_token_provider
   */
  public function test_parsidate_supports_date_and_time_tokens( string $format, string $gregorian, string $expected ): void {
    $this->assertSame( $expected, parsidate( $format, $gregorian, 'eng' ) );
  }

  /**
   * @return array<string, array{string, string}>
   */
  public function leap_flag_provider(): array {
    return array(
      'leap 1399'   => array( '2020-03-20', '1' ),
      'leap 1403'   => array( '2024-03-20', '1' ),
      'common 1400' => array( '2021-03-21', '0' ),
      'common 1404' => array( '2025-03-21', '0' ),
    );
  }

  /**
   * The L token must follow the Jalali 33-year cycle; a "year % 4" check
   * reported 1400 as leap and 1399/1403 as common.
   *
   * @dataProvider leap_flag_provider
   */
  public function test_format_l_reports_jalali_leap_years( string $gregorian, string $expected ): void {
    $this->assertSame( $expected, parsidate( 'L', $gregorian, 'eng' ) );
  }

  public function test_gregdate_keeps_time_components(): void {
    $this->assertSame( '2024-03-20 15:04:05', gregdate( 'Y-m-d H:i:s', '1403-01-01 15:04:05' ) );
  }

  public function test_convert_gregorian_date_strings_converts_a_wrapped_named_date(): void {
    $this->assertSame(
      'Order: ' . parsidate( 'F j, Y', '2026-12-21', 'eng' ),
      Date::convertGregorianDateStrings( "Order: December\n21, 2026" )
    );

    $this->assertSame(
      parsidate( 'j F Y', '2026-12-21', 'eng' ),
      Date::convertGregorianDateStrings( "21\r\nDecember 2026" )
    );
  }

  public function test_convert_gregorian_date_strings_does_not_join_across_a_blank_line(): void {
    $this->assertSame( "21\n\nDecember 2026", Date::convertGregorianDateStrings( "21\n\nDecember 2026" ) );
    $this->assertSame( "December\n\n21, 2026", Date::convertGregorianDateStrings( "December\n\n21, 2026" ) );
  }

  public function test_parsidate_prints_escaped_characters_as_they_are(): void {
    // Multibyte: "\س\ا\ع\ت" is the word, without backslashes.
    $this->assertSame( '1403-01-01 ساعت 15:04', parsidate( 'Y-m-d \\س\\ا\\ع\\ت H:i', '2024-03-20 15:04:05', 'eng' ) );
    // Latin: "\a\t" is "at", not the am/pm marker and the days in the month.
    $this->assertSame( 'فروردین 1, 1403 at 3:04', parsidate( 'F j, Y \\a\\t g:i', '2024-03-20 15:04:05', 'eng' ) );
    // An escaped backslash and a trailing backslash.
    $this->assertSame( '1403\\01', parsidate( 'Y\\\\m', '2024-03-20', 'eng' ) );
    $this->assertSame( '1403', parsidate( 'Y\\', '2024-03-20', 'eng' ) );
  }
}
