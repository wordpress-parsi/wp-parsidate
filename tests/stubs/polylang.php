<?php
/**
 * Minimal Polylang stub for unit tests.
 *
 * Returns false by default, which means "no language context" and matches the
 * behavior of sites where Polylang is not active.
 */

if ( ! function_exists( 'pll_current_language' ) ) {
  function pll_current_language( $field = '' ) {
    return $GLOBALS['wppd_test_pll_language'] ?? false;
  }
}
