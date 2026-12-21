<?php

namespace WPParsidate\Helper;

use WPParsidate\Settings\Settings;

/**
 * Multilingual plugin helper
 *
 * Detects Polylang and WPML and reads the current language so integrations do
 * not repeat the same plugin checks.
 */
class Multilingual {
  /**
   * Checks whether Polylang or WPML is active
   *
   * @return bool True when a supported multilingual plugin is active
   */
  public static function isActive(): bool {
    return self::isPolylangActive() || self::isWpmlActive();
  }

  /**
   * Checks whether Polylang is active
   *
   * @return bool
   */
  public static function isPolylangActive(): bool {
    return WordPress::isPluginActivated( 'polylang/polylang.php' ) || function_exists( 'pll_current_language' );
  }

  /**
   * Checks whether WPML is active
   *
   * @return bool
   */
  public static function isWpmlActive(): bool {
    return WordPress::isPluginActivated( 'sitepress-multilingual-cms/sitepress.php' ) || defined( 'ICL_LANGUAGE_CODE' );
  }

  /**
   * Gets the current language code
   *
   * @return string|false Language code (e.g. "fa", "fa_IR", "en"), or false when unknown
   */
  public static function getCurrentLanguage() {
    if ( function_exists( 'pll_current_language' ) ) {
      $language = pll_current_language();

      if ( is_string( $language ) && $language !== '' ) {
        return $language;
      }
    }

    if ( self::isWpmlActive() ) {
      // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public hook name.
      $language = apply_filters( 'wpml_current_language', null );

      if ( is_string( $language ) && $language !== '' ) {
        return $language;
      }

      if ( defined( 'ICL_LANGUAGE_CODE' ) && is_string( ICL_LANGUAGE_CODE ) && ICL_LANGUAGE_CODE !== '' ) {
        return ICL_LANGUAGE_CODE;
      }
    }

    return false;
  }

  /**
   * Checks whether a language code is Persian
   *
   * Accepts the Polylang/WPML language slug ("fa") and Persian WordPress
   * locale codes ("fa_IR", "fa_AF", with "_" or "-").
   *
   * @param string|false|null $language Language code, or null to use the current language
   *
   * @return bool
   */
  public static function isPersianLanguage( $language = null ): bool {
    if ( null === $language ) {
      $language = self::getCurrentLanguage();
    }

    if ( ! is_string( $language ) || $language === '' ) {
      return false;
    }

    $normalized = strtolower( str_replace( '-', '_', $language ) );

    return in_array( $normalized, array( 'fa', 'fa_ir', 'fa_af' ), true );
  }

  /**
   * Checks whether the current language is known and is not Persian
   *
   * @return bool False when no multilingual language is set
   */
  public static function isNonPersian(): bool {
    $language = self::getCurrentLanguage();

    return is_string( $language ) && $language !== '' && ! self::isPersianLanguage( $language );
  }

  /**
   * Checks whether plugin bootstrap must stop for the current multilingual language
   *
   * With multilingual_support enabled, ParsiDate only loads on Persian pages.
   * A known language only comes from an active multilingual plugin, so no
   * separate isActive() check is needed.
   *
   * @return bool True when multilingual_support is enabled and the current
   *              multilingual language is set and not Persian
   */
  public static function shouldSkipBootstrap(): bool {
    return Settings::get( 'multilingual_support', false ) && self::isNonPersian();
  }
}
