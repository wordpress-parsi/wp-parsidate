<?php

namespace WPParsidate\Tests\Unit;

use ReflectionClass;
use WP_UnitTestCase;
use WPParsidate\App\Integration\WooCommerce;
use WPParsidate\App\Integration\WooCommerce\OrderDateRepair;
use WPParsidate\Core\WPP_ParsiDate;

require_once dirname( __DIR__ ) . '/stubs/woocommerce-orders.php';

/**
 * Saving an order from the edit screen with Persian WooCommerce active.
 */
class WooCommerceOrderDateTest extends WP_UnitTestCase {
  private WooCommerce $addon;

  public function set_up(): void {
    parent::set_up();

    update_option( 'timezone_string', 'Asia/Tehran' );
    $this->addon = ( new ReflectionClass( WooCommerce::class ) )->newInstanceWithoutConstructor();
  }

  public function tear_down(): void {
    unset( $GLOBALS['wpp_test_order'] );
    $_POST = [];

    parent::tear_down();
  }

  /**
   * The edit screen save: Parsi Date (0), WooCommerce (40), Persian WooCommerce (100),
   * Parsi Date again (PHP_INT_MAX).
   */
  private function saveFromEditScreen( string $stored, string $postedDate, int $hour = 10, int $minute = 0 ): \WPP_Test_WC_Order {
    $order                      = new \WPP_Test_WC_Order( 7, $stored );
    $GLOBALS['wpp_test_order']  = $order;
    $_POST                      = [
      'order_date'        => $postedDate,
      'order_date_hour'   => $hour,
      'order_date_minute' => $minute,
      'order_date_second' => 0,
    ];

    $this->addon->changeOrderDateOnSave( 7 );

    // WooCommerce: the posted fields, as a local date.
    $order->set_date_created( sprintf( '%s %02d:%02d:%02d', $_POST['order_date'], $_POST['order_date_hour'], $_POST['order_date_minute'], $_POST['order_date_second'] ) );

    // Persian WooCommerce 10.0.7: always reads order_date as Jalali.
    [ $y, $m, $d ] = array_map( 'intval', explode( '-', $_POST['order_date'] ) );
    [ $gy, $gm, $gd ] = WPP_ParsiDate::getInstance()->persian_to_gregorian( $y, $m, $d );
    $order->set_date_created( sprintf( '%04d-%02d-%02d %02d:%02d:00', $gy, $gm, $gd, $_POST['order_date_hour'], $_POST['order_date_minute'] ) );

    $this->addon->keepOrderDate( 7 );

    return $order;
  }

  public function test_status_change_keeps_the_order_date(): void {
    // 6.6.1 stored 2648-02-15, shown as "26 Bahman 2026".
    $order = $this->saveFromEditScreen( '2026-11-26 10:00:00', '1405-09-05' );

    $this->assertSame( '2026-11-26 10:00:00', $order->localDate() );
  }

  public function test_edited_order_date_is_kept(): void {
    $order = $this->saveFromEditScreen( '2026-11-26 10:00:00', '1405-09-10', 14, 30 );

    $this->assertSame( '2026-12-01 14:30:00', $order->localDate() );
  }

  public function test_order_date_in_persian_digits_is_kept(): void {
    $order = $this->saveFromEditScreen( '2026-11-26 10:00:00', '۱۴۰۵-۰۹-۰۵' );

    $this->assertSame( '2026-11-26 10:00:00', $order->localDate() );
  }

  public function test_keep_order_date_does_nothing_without_a_settled_date(): void {
    $order                     = new \WPP_Test_WC_Order( 7, '2026-11-26 10:00:00' );
    $GLOBALS['wpp_test_order'] = $order;

    $this->addon->keepOrderDate( 7 );

    $this->assertSame( 0, $order->saves );
  }

  public function test_original_date_of_a_broken_order(): void {
    // The two dates users reported: "26 Bahman 2026" and "4 Esfand 2025".
    $this->assertSame( '2026-11-26 10:00:00', OrderDateRepair::originalDate( '2648-02-15 10:00:00' ) );
    $this->assertSame( '2025-12-04 09:15:00', OrderDateRepair::originalDate( '2647-02-23 09:15:00' ) );
  }

  public function test_normal_order_dates_are_not_repaired(): void {
    $this->assertNull( OrderDateRepair::originalDate( '2026-11-26 10:00:00' ) );
    $this->assertNull( OrderDateRepair::originalDate( '1405-09-05 10:00:00' ) );
    $this->assertNull( OrderDateRepair::originalDate( 'not a date' ) );
  }
}
