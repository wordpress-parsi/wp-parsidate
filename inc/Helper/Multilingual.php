<?php

namespace WPParsidate\Helper;

use WPParsidate\Settings\Settings;

/**
 * Multilingual plugin helper
 *
 * Detects Polylang and WPML and reads the current language so integrations do
 * not repeat the same plugin checks. A site without Polylang or WPML has no
 * multilingual language, so `isNonPersian()` returns false and callers run in
 * any WordPress locale. Callers are skipped only when Polylang or WPML reports
 * a non-Persian language.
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
   * Gets the current language code from Polylang or WPML
   *
   * This does not read the WordPress locale. Returns false when no multilingual
   * plugin is active or the active plugin does not report a language.
   *
   * @return string|false Language code (e.g. "fa", "fa_IR", "en"), or false when no multilingual language is set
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
   * Checks whether Polylang or WPML reports a current language that is not Persian
   *
   * Accepts `fa`, `fa_IR` and `fa_AF` as Persian. Returns false when no
   * multilingual plugin is active or no language is set. Callers that skip on
   * this value therefore run in any WordPress locale unless Polylang or WPML
   * reports a non-Persian language.
   *
   * @return bool False when no multilingual language is set or it is Persian
   */
  public static function isNonPersian(): bool {
    $language = self::getCurrentLanguage();

    return is_string( $language ) && $language !== '' && ! self::isPersianLanguage( $language );
  }

  /**
   * Checks whether plugin bootstrap must stop for the current multilingual language
   *
   * With multilingual_support enabled, ParsiDate stops only when Polylang or
   * WPML reports a non-Persian language. It loads in any WordPress locale when
   * no Polylang/WPML language is set (including sites without those plugins)
   * and on Persian pages. A known language only comes from an active
   * multilingual plugin, so no separate isActive() check is needed.
   *
   * @return bool True when multilingual_support is enabled and Polylang or WPML
   *              reports a non-Persian language
   */
  public static function shouldSkipBootstrap(): bool {
    return Settings::get( 'multilingual_support', false ) && self::isNonPersian();
  }
}
