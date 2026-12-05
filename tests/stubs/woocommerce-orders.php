<?php
/**
 * Minimal WooCommerce order stand-ins for tests that run without WooCommerce.
 */

if ( ! class_exists( 'WPP_Test_WC_DateTime' ) ) {
  class WPP_Test_WC_DateTime extends DateTime {
    public function date( $format ) {
      return $this->format( $format );
    }

    public function getOffsetTimestamp() {
      return $this->getTimestamp() + $this->getOffset();
    }
  }
}

if ( ! class_exists( 'WPP_Test_WC_Order' ) ) {
  class WPP_Test_WC_Order {
    public int $saves = 0;
    public array $notes = [];
    private int $id;
    private int $timestamp;

    public function __construct( int $id, string $localDate ) {
      $this->id = $id;
      $this->set_date_created( $localDate );
    }

    public function get_id() {
      return $this->id;
    }

    public function get_date_created() {
      return ( new WPP_Test_WC_DateTime( '@' . $this->timestamp ) )->setTimezone( wp_timezone() );
    }

    /** Like WooCommerce: a string is a date in the site time zone. */
    public function set_date_created( $date ) {
      $this->timestamp = ( new DateTime( (string) $date, wp_timezone() ) )->getTimestamp();
    }

    public function save() {
      $this->saves ++;
    }

    public function add_order_note( $note ) {
      $this->notes[] = $note;
    }

    public function localDate(): string {
      return $this->get_date_created()->format( 'Y-m-d H:i:s' );
    }
  }
}

if ( ! function_exists( 'wc_get_order' ) ) {
  function wc_get_order( $id ) {
    $order = $GLOBALS['wpp_test_order'] ?? null;

    return $order && $order->get_id() === (int) $id ? $order : false;
  }
}

if ( ! function_exists( 'wc_get_post_data_by_key' ) ) {
  function wc_get_post_data_by_key( $key, $default = '' ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
  }
}
