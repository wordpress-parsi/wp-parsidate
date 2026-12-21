<?php

namespace WPParsidate\Helper;

use DateTime;
use DateTimeZone;
use WPParsidate\Core\{Names, WPP_ParsiDate};
use WPParsidate\Settings\Settings;

class Date {
  /**
   * Get time zone offset base on timezone input
   *
   * @param DateTimeZone|string $timezone
   *
   * @return float|int
   * @throws \DateInvalidTimeZoneException
   */
  public static function getTimeZoneOffset( $timezone ) {
    $dtz      = $timezone instanceof DateTimeZone ? $timezone : new DateTimeZone( $timezone );
    $datetime = new DateTime( 'now', $dtz );

    return $dtz->getOffset( $datetime ) / HOUR_IN_SECONDS;
  }

  /**
   * Will return an offset using the WordPress timezone set by the user
   * Example return values: -04:00, +00:00, or +5:45
   *
   * @source https://gist.github.com/andrewjmead/9aef80a495dc36221ff84ddfb3ac3181
   */
  public static function getLocalOffset(): string {
    // Start with the offset such as -4, 0, or 5.75
    $offset_number = (float) get_option( 'gmt_offset' );

    // Build a string to represent the offset such as -04:00, +00:00, or +5:45
    $result = '';

    // Start with either - or +
    $result .= $offset_number < 0 ? '-' : '+';

    $whole_part  = abs( $offset_number );
    $hour_part   = floor( $whole_part );
    $minute_part = $whole_part - $hour_part;

    $hours   = strval( $hour_part );
    $minutes = strval( $minute_part * 60 );

    // Add hour part to result
    $result .= str_pad( $hours, 2, '0', STR_PAD_LEFT );

    // Add separator
    $result .= ':';

    // Add minute part to result
    $result .= str_pad( $minutes, 2, '0', STR_PAD_LEFT );

    return $result;
  }

  /**
   * Change date format
   *
   * @param string $date Date string
   * @param string $dateFormat Input date format
   * @param string $returnFormat Output date format
   *
   * @return string Date with output format
   */
  public static function changeDateFormat( string $date, string $dateFormat, string $returnFormat ): string {
    return DateTime::createFromFormat( $dateFormat, $date )->format( $returnFormat );
  }

  /**
   * Determines whether a date format is machine-readable (ISO 8601, RFC, Unix timestamp).
   *
   * These formats must stay Gregorian, timezone-aware and untouched: feeds,
   * structured data, REST clients and plugins parse them.
   *
   * @param string $format PHP date format string to evaluate.
   *
   * @return bool True if the format is machine-readable.
   */
  public static function isMachineDateFormat( string $format ): bool {
    // Built once per request: this runs on every rendered date.
    static $machineFormats = null;

    if ( null === $machineFormats ) {
      $machineFormats = array_filter( [
        'c',
        'r',
        'U',
        'u',
        'timestamp',
        DATE_ATOM,
        DATE_COOKIE,
        DATE_ISO8601,
        DATE_RFC822,
        DATE_RFC850,
        DATE_RFC1036,
        DATE_RFC1123,
        DATE_RFC2822,
        DATE_RFC3339,
        defined( 'DATE_RFC3339_EXTENDED' ) ? DATE_RFC3339_EXTENDED : null,
        defined( 'DATE_RFC7231' ) ? DATE_RFC7231 : null,
        DATE_RSS,
        DATE_W3C,
      ] );
    }

    return in_array( $format, $machineFormats, true );
  }

  /**
   * Determines is gregorian/shamsi date string
   *
   * @param string $dateString Date string
   * @param string $format Date format
   *
   * @return array
   */
  public static function isDateString( string $dateString, string $format = 'Y-m-d\TH:i:sP' ): array {
    $default = [
      'status' => false,
      'type'   => null,
      'value'  => ''
    ];

    $dateString = Number::toEnglish( $dateString );
    $dateParts  = date_parse_from_format( $format, $dateString );
    if ( $dateParts['error_count'] > 0 ) {
      return $default;
    }

    $year  = $dateParts['year'];
    $month = $dateParts['month'];
    $day   = $dateParts['day'];

    if ( $year > 1900 ) {
      if ( $dateParts['warning_count'] === 0 && checkdate( $month, $day, $year ) ) {
        return [
          'status' => true,
          'type'   => 'gregorian',
          'value'  => $dateString
        ];
      }
    } elseif ( $year < 1500 ) {
      // PHP checks Gregorian month lengths even for Jalali years. Only
      // reinterpret calendar warnings for the date formats used by the plugin.
      // Other custom formats keep their original validation behavior.
      if ( $dateParts['warning_count'] > 0 ) {
        if ( ! in_array( $format, [ 'Y-m-d', 'Y-m-d\TH:i', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:sO' ], true ) ) {
          return $default;
        }

        // PHP accepts malformed numeric offsets. Do not turn those previously
        // rejected date strings into valid Jalali datetimes.
        if ( $format === 'Y-m-d\TH:i:sP' && ! preg_match( '/[+-](?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $dateString ) ) {
          return $default;
        }
        if ( $format === 'Y-m-d\TH:i:sO' && ! preg_match( '/[+-](?:[01][0-9]|2[0-3])[0-5][0-9]$/D', $dateString ) ) {
          return $default;
        }

        $safeDate = preg_replace( '/^[0-9]{1,4}-[0-9]{1,2}-[0-9]{1,2}/', '2000-01-01', $dateString, 1, $replacements );
        if ( $replacements !== 1 ) {
          return $default;
        }
        $safeParts = date_parse_from_format( $format, $safeDate );
        if ( $safeParts['error_count'] > 0 || $safeParts['warning_count'] > 0 ) {
          return $default;
        }
      }

      if ( $month < 1 || $month > 12 || $day < 1 ) {
        return $default;
      }
      if ( $month <= 6 ) {
        $lastDay = 31;
      } elseif ( $month <= 11 ) {
        $lastDay = 30;
      } else {
        $lastDay = WPP_ParsiDate::getInstance()->IsPerLeapYear( $year ) ? 30 : 29;
      }
      if ( $day <= $lastDay ) {
        return [
          'status' => true,
          'type'   => 'jalali',
          'value'  => $dateString
        ];
      }
    }

    return $default;
  }

  /**
   * Converts Gregorian date strings in plain text to Jalali (Shamsi)
   *
   * Supported shapes: Y-m-d / Y/m/d (with optional H:i / H:i:s time part),
   * "15 September 2026", "September 15, 2026", "15 Sep 2026", "Sep 15, 2026"
   * and the same named shapes using the given Gregorian month name sets. Named
   * dates may wrap onto one new line between their parts, as WooCommerce does
   * when it word-wraps plain-text emails.
   * Each candidate is validated with checkdate() and a 1900-2100 year range
   * before conversion, so non-date numbers pass through unchanged.
   *
   * @param string   $text       Visible text (HTML tags already protected)
   * @param string[] $monthTypes Gregorian month name sets to recognize
   *
   * @return string Text with supported date strings converted to Jalali
   * @since 6.6.3
   */
  public static function convertGregorianDateStrings( string $text, array $monthTypes = [ 'english' ] ): string {
    // Digit style of converted dates follows the "Dates" toggle, like FixDates does.
    $lang = Settings::get( 'conv_dates', false ) ? 'per' : 'eng';

    // Y-m-d or Y/m/d, with optional time part
    $text = preg_replace_callback(
      '~(?<![\p{L}\p{N}])(\d{4})([-/])(\d{1,2})\2(\d{1,2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?(?![\p{L}\p{N}])~u',
      static function ( array $m ) use ( $lang ): string {
        [ $year, $month, $day ] = [ (int) $m[1], (int) $m[3], (int) $m[4] ];

        if ( $year < WPP_ParsiDate::GREGORIAN_YEAR_START || $year > 2100 || ! checkdate( $month, $day, $year ) ) {
          return $m[0];
        }

        $format   = 'Y' . $m[2] . 'm' . $m[2] . 'd';
        $dateTime = sprintf( '%04d-%02d-%02d', $year, $month, $day );

        // Optional time part, validated; invalid times are kept untouched.
        if ( isset( $m[5] ) && $m[5] !== '' ) {
          $hour   = (int) $m[5];
          $minute = (int) $m[6];

          if ( $hour > 23 || $minute > 59 ) {
            return $m[0];
          }

          if ( isset( $m[7] ) && $m[7] !== '' ) {
            $second = (int) $m[7];

            if ( $second > 59 ) {
              return $m[0];
            }

            $format   .= ' H:i:s';
            $dateTime .= sprintf( ' %02d:%02d:%02d', $hour, $minute, $second );
          } else {
            $format   .= ' H:i';
            $dateTime .= sprintf( ' %02d:%02d', $hour, $minute );
          }
        }

        return parsidate( $format, $dateTime, $lang );
      },
      $text
    ) ?? $text;

    $patterns = self::getGregorianDateMonthPatterns( $monthTypes );

    if ( $patterns['pattern'] === '' ) {
      return $text;
    }

    // Horizontal space, or one line wrap (never a blank line, which separates paragraphs).
    $gap = '(?:[ \t\x{00A0}]+|[ \t\x{00A0}]*\R[ \t\x{00A0}]*)';

    // "15 September 2026"
    $text = self::convertNamedDates(
      $text,
      $lang,
      '~(?<![\p{L}\p{N}])(\d{1,2})(?:st|nd|rd|th)?' . $gap . '(' . $patterns['pattern'] . ')\.?' . $gap . '(\d{4})(?![\p{L}\p{N}])~iu',
      'j F Y',
      [ 2, 1, 3 ],
      $patterns['months']
    );

    // "September 15, 2026" / "September 15th 2026"
    $text = self::convertNamedDates(
      $text,
      $lang,
      '~(?<![\p{L}\p{N}])(' . $patterns['pattern'] . ')\.?' . $gap . '(\d{1,2})(?:st|nd|rd|th)?(?:[ \t\x{00A0}]*,[ \t\x{00A0}]*|' . $gap . ')(\d{4})(?![\p{L}\p{N}])~iu',
      'F j, Y',
      [ 1, 2, 3 ],
      $patterns['months']
    );

    return $text;
  }

  /**
   * Converts month-name based date strings to Jalali
   *
   * @param string            $text    Visible text
   * @param string            $lang    parsidate() language flag: "per" for Persian digits, "eng" for ASCII digits
   * @param string            $pattern Regex with three capture groups
   * @param string            $format  Output date format passed to parsidate()
   * @param array<int,int>    $groups  Capture group indexes ordered [month, day, year]
   * @param array<string,int> $months  Jalali month number keyed by lowercase Gregorian month name
   *
   * @return string Text with the matched date strings converted; the input is
   *                returned unchanged on regex failure
   */
  private static function convertNamedDates( string $text, string $lang, string $pattern, string $format, array $groups, array $months ): string {
    $result = preg_replace_callback(
      $pattern,
      static function ( array $m ) use ( $lang, $format, $groups, $months ): string {
        $month = $months[ mb_strtolower( $m[ $groups[0] ] ) ] ?? 0;
        $day   = (int) $m[ $groups[1] ];
        $year  = (int) $m[ $groups[2] ];

        if ( $month === 0 || $year < WPP_ParsiDate::GREGORIAN_YEAR_START || $year > 2100 || ! checkdate( $month, $day, $year ) ) {
          return $m[0];
        }

        return parsidate( $format, sprintf( '%04d-%02d-%02d', $year, $month, $day ), $lang );
      },
      $text
    );

    return $result ?? $text;
  }

  /**
   * Builds the Gregorian month name patterns used by the named-date conversion
   *
   * @param string[] $monthTypes Gregorian month name sets to recognize
   *
   * @return array{pattern:string, months:array<string,int>}
   */
  private static function getGregorianDateMonthPatterns( array $monthTypes ): array {
    static $patterns = [];

    $types    = array_values( array_unique( array_filter( array_map( static fn( $type ): string => strtolower( (string) $type ), $monthTypes ) ) ) );
    $cacheKey = implode( '|', $types );

    if ( isset( $patterns[ $cacheKey ] ) ) {
      return $patterns[ $cacheKey ];
    }

    $months = [];

    foreach ( $types as $type ) {
      $nameSets = $type === 'english' ? [ false, true ] : [ false ];

      foreach ( $nameSets as $short ) {
        $names = Names::getGregorianMonths( $type, $short );

        if ( ! is_array( $names ) ) {
          continue;
        }

        foreach ( $names as $number => $name ) {
          if ( ! is_string( $name ) || $name === '' ) {
            continue;
          }

          // Names can be replaced by a filter, so never trust them as literal regex.
          $lower            = mb_strtolower( $name );
          $months[ $lower ] = (int) $number;

          // "Sep" is also commonly written "Sept"
          if ( $lower === 'sep' ) {
            $months['sept'] = (int) $number;
          }
        }
      }
    }

    $keys = array_keys( $months );
    usort( $keys, static fn( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );

    return $patterns[ $cacheKey ] = [
      'pattern' => implode( '|', array_map( static fn( string $name ): string => preg_quote( $name, '~' ), $keys ) ),
      'months'  => $months,
    ];
  }

  /**
   * Determines is time string
   *
   * @param mixed $time Time string
   * @param string $seconds Seconds string value
   *
   * @return false|string Return time string if is time, Otherwise false
   */
  public static function isTimeString( $time, string $seconds = '00' ) {
    if ( ! is_string( $time ) ) {
      return false;
    }

    if ( preg_match( '/^(?:2[0-3]|[01][0-9]):[0-5][0-9](?::[0-5][0-9])?$/', $time ) ) {
      if ( substr_count( $time, ':' ) === 1 ) {
        $time .= ':' . $seconds;
      }

      return $time;
    }

    return false;
  }
}
