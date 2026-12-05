<?php
/**
 * Repairs order dates moved 621 years ahead
 *
 * With Persian WooCommerce (enable_jalali_datepicker, on by default) active, saving an
 * order from the edit screen made it read the Gregorian date Parsi Date had already
 * converted as Jalali, and store it again: 2026-11-26 became 2648-02-15, shown as
 * "26 Bahman 2026". keepOrderDate() stops this for new saves; this class repairs the
 * orders saved before.
 *
 * The stored date is the original Gregorian date read as Jalali, so reading it back
 * as Jalali gives the original date. Dates that do not exist in the Jalali month of
 * the same number (the 31st of July, August and October, 30 and 31 December) were
 * rolled into the next day by Persian WooCommerce, so those come back a day or two late.
 *
 * @package                 WP-Parsidate
 * @subpackage              Plugins/WooCommerce
 */

namespace WPParsidate\App\Integration\WooCommerce;

defined( 'ABSPATH' ) || exit;

use WPParsidate\Core\WPP_ParsiDate;

final class OrderDateRepair {
  public const ACTION = 'wpp_repair_order_dates';

  private const COUNT_CACHE = 'wpp_broken_order_dates';

  /**
   * No real order is dated after this; a broken one is 621 years ahead
   */
  private const BROKEN_AFTER = '2500-01-01 00:00:00';

  private const BATCH = 200;

  /**
   * Orders repaired in one request at most, so a large shop does not time out
   */
  private const MAX_PER_REQUEST = 2000;

  public function __construct() {
    add_filter( 'wp_parsidate_wp_admin_notice', [ $this, 'adminNotice' ] );
    add_action( 'admin_post_' . self::ACTION, [ $this, 'handleRepair' ] );
  }

  /**
   * Number of orders with a date moved 621 years ahead
   *
   * @return int
   */
  public static function brokenOrderCount(): int {
    $count = get_transient( self::COUNT_CACHE );

    if ( false !== $count ) {
      return (int) $count;
    }

    $result = wc_get_orders( [
      'type'         => 'shop_order',
      'limit'        => 1,
      'paginate'     => true,
      'return'       => 'ids',
      'date_created' => '>' . self::threshold(),
    ] );

    $count = is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
    set_transient( self::COUNT_CACHE, $count, DAY_IN_SECONDS );

    return $count;
  }

  /**
   * The original date of a broken order date
   *
   * @param string $localDate Stored local date, Y-m-d H:i:s (e.g. 2648-02-15 10:00:00)
   *
   * @return string|null Original local date (e.g. 2026-11-26 10:00:00), null if not broken
   */
  public static function originalDate( string $localDate ): ?string {
    if ( ! preg_match( '/\A(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2}:\d{2})\z/', $localDate, $parts ) ) {
      return null;
    }

    if ( $localDate <= self::BROKEN_AFTER ) {
      return null;
    }

    [
      $year,
      $month,
      $day
    ] = WPP_ParsiDate::getInstance()->gregorian_to_persian( (int) $parts[1], (int) $parts[2], (int) $parts[3] );

    if ( ! checkdate( (int) $month, (int) $day, (int) $year ) ) {
      return null;
    }

    return sprintf( '%04d-%02d-%02d %s', $year, $month, $day, $parts[4] );
  }

  /**
   * @param array $notices Notice list
   *
   * @return array Notice list
   */
  public function adminNotice( array $notices ): array {
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
      return $notices;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a count after the redirect.
    if ( isset( $_GET['wpp_repaired_orders'] ) ) {
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended
      $repaired = absint( wp_unslash( $_GET['wpp_repaired_orders'] ) );

      $notices[] = array(
        'id'          => self::ACTION . '_done',
        'message'     => sprintf( 'تاریخ %s سفارش اصلاح شد. تاریخ قبلی هر سفارش در یادداشت‌های همان سفارش ثبت شده است.', number_format_i18n( $repaired ) ),
        'type'        => 'success',
        'dismissible' => false,
        'inside_tag'  => 'p',
      );
    }

    $count = self::brokenOrderCount();

    if ( $count < 1 ) {
      return $notices;
    }

    $url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );

    $message = '<strong>تاریخ ' . number_format_i18n( $count ) . ' سفارش اشتباه ذخیره شده است</strong><br/>';
    $message .= 'تاریخ این سفارش‌ها هنگام ذخیره از صفحه‌ی ویرایش سفارش، به‌خاطر تداخل با افزونه‌ی ووکامرس فارسی، دوباره تبدیل شده و به سال‌هایی مثل ۲۶۴۷ رفته است (و مثلاً به‌صورت «۲۶ بهمن ۲۰۲۶» نمایش داده می‌شود). ';
    $message .= 'پارسی‌دیت می‌تواند تاریخ اصلی را برگرداند و تاریخ قبلی را در یادداشت هر سفارش ثبت می‌کند.<br/><br/>';
    $message .= '<a href="' . esc_url( $url ) . '" class="button button-primary">اصلاح تاریخ سفارش‌ها</a>';

    $notices[] = array(
      'id'           => self::ACTION,
      'message'      => $message,
      'type'         => 'warning',
      'dismissible'  => true,
      'dismiss_time' => WEEK_IN_SECONDS,
      'inside_tag'   => 'div',
    );

    return $notices;
  }

  public function handleRepair(): void {
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
      wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wp-parsidate' ), '', [ 'response' => 403 ] );
    }

    check_admin_referer( self::ACTION );

    $repaired = 0;
    $skipped  = [];

    while ( $repaired + count( $skipped ) < self::MAX_PER_REQUEST ) {
      $ids = wc_get_orders( [
        'type'         => 'shop_order',
        'limit'        => self::BATCH,
        'return'       => 'ids',
        'date_created' => '>' . self::threshold(),
        'exclude'      => $skipped,
      ] );

      if ( empty( $ids ) ) {
        break;
      }

      foreach ( $ids as $id ) {
        if ( $this->repairOrder( (int) $id ) ) {
          $repaired ++;
        } else {
          $skipped[] = (int) $id;
        }
      }
    }

    delete_transient( self::COUNT_CACHE );

    $back = wp_get_referer();

    if ( ! $back ) {
      $back = \WPParsidate\Helper\WooCommerce::hposEnabled()
        ? admin_url( 'admin.php?page=wc-orders' )
        : admin_url( 'edit.php?post_type=shop_order' );
    }

    wp_safe_redirect( add_query_arg( 'wpp_repaired_orders', $repaired, remove_query_arg( 'wpp_repaired_orders', $back ) ) );
    exit;
  }

  /**
   * @param int $orderId Order ID
   *
   * @return bool True, if the date was repaired
   */
  private function repairOrder( int $orderId ): bool {
    $order = wc_get_order( $orderId );

    if ( ! $order ) {
      return false;
    }

    $created = $order->get_date_created();

    if ( ! $created ) {
      return false;
    }

    $stored   = $created->date( 'Y-m-d H:i:s' );
    $original = self::originalDate( $stored );

    if ( null === $original ) {
      return false;
    }

    // Strings are read as a date in the site time zone.
    $order->set_date_created( $original );
    $order->add_order_note( sprintf( 'پارسی‌دیت تاریخ این سفارش را از %1$s به %2$s اصلاح کرد (تاریخ اشتباه ناشی از تداخل با ووکامرس فارسی).', $stored, $original ) );
    $order->save();

    return true;
  }

  private static function threshold(): int {
    return ( new \DateTimeImmutable( self::BROKEN_AFTER, new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
  }
}
