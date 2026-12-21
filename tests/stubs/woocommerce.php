<?php
/**
 * Minimal WooCommerce stub for integration gate tests.
 *
 * Only satisfies the class/function checks that run before hook registration.
 */

if ( ! class_exists( 'WooCommerce', false ) ) {
  class WooCommerce {
  }
}

if ( ! function_exists( 'is_woocommerce' ) ) {
  function is_woocommerce() {
    return false;
  }
}
