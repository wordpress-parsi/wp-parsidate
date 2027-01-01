<?php
/**
 * Makes WooCommerce compatible with WP-Parsidate plugin
 *
 * @package                 WP-Parsidate
 * @subpackage              Plugins/WooCommerce
 */

namespace WPParsidate\App\Integration;

defined( 'ABSPATH' ) || exit;

use WPParsidate\Addons\Addon;
use WPParsidate\App\Integration\WooCommerce\{OrderDateRepair, WcGateways, WooCommerceCitySelect};
use WPParsidate\Helper\{Assets, Date, Debug, Multilingual, Number, NumberConverter, Param, Templates, TextProtector};
use WPParsidate\Admin\AdminPages;
use WPParsidate\Core\{Names, WPP_ParsiDate};
use WPParsidate\Settings\Settings;

class WooCommerce extends Addon {
  /**
   * The order date changeOrderDateOnSave() settled on, kept for keepOrderDate()
   *
   * @var array{id: int, date: \DateTimeImmutable}|null
   */
  private ?array $settledOrderDate = null;

  public string $addonID = 'woocommerce';

  public string $currentTab = 'woocommerce';

  public function __construct() {
    parent::__construct();

    add_action( 'before_woocommerce_init', [ $this, 'declareCompatibility' ] );
  }

  public function initM1Action(): void {
    add_filter( 'wp_parsidate_' . $this->addonID . '_settings', [ $this, 'addTabSettings' ] );
    add_filter( 'wp_parsidate_' . $this->addonID . '_tab_display_notice', '__return_false' );
    add_filter( 'wp_parsidate_' . $this->addonID . '_tab_content_display_notice', '__return_true' );

    if ( ! class_exists( 'WooCommerce', false ) || ! function_exists( 'is_woocommerce' ) ) {
      return;
    }

    add_action( 'before_woocommerce_init', [ $this, 'beforeWooCommerceInit' ] );

    WcGateways::getInstance();
  }

  public function initAction(): void {
    if ( ! class_exists( 'WooCommerce', false ) || ! function_exists( 'is_woocommerce' ) ) {
      return;
    }

    add_filter( 'woocommerce_reports_get_order_report_query', [ $this, 'fixOrderReportQueryDate' ] );

    // Orders already moved 621 years ahead by the Persian WooCommerce conflict
    // (see keepOrderDate()) can be repaired from a notice. Independent of the locale
    // and the date setting: the broken dates stay in the database either way.
    if ( is_admin() ) {
      new OrderDateRepair();
    }

    // Run in any WordPress locale when no Polylang/WPML language is set.
    // Skip the gated hooks only when Polylang or WPML reports a non-Persian language.
    // Callbacks re-check the language because Polylang can resolve it after init
    // (for example on the wp action when the language is set from content).
    if ( ! Multilingual::isNonPersian() ) {
      if ( $this->getSetting( 'fix_prices', false ) ) {
        add_filter( 'wc_price', [ $this, 'fixNumbersToPersian' ], 100 );
        add_filter( 'woocommerce_get_price_html', [ $this, 'fixNumbersToPersian' ], 100 );
        add_filter( 'woocommerce_cart_item_price', [ $this, 'fixNumbersToPersian' ], 100 );
        add_filter( 'woocommerce_cart_item_subtotal', [ $this, 'fixNumbersToPersian' ], 100 );
        add_filter( 'woocommerce_cart_subtotal', [ $this, 'fixNumbersToPersian' ], 100 );
        add_filter( 'woocommerce_cart_totals_coupon_html', [ $this, 'fixNumbersToPersian' ], 100 );
        add_filter( 'woocommerce_cart_shipping_method_full_label', [ $this, 'fixNumbersToPersian' ], 100 );
        add_filter( 'woocommerce_cart_total', [ $this, 'fixNumbersToPersian' ], 100 );
      }

      if ( Settings::get( 'persian_date', false ) ) {
        add_action( 'wp_head', [ $this, 'fixDateTimeDirection' ] );
        add_filter( 'woocommerce_email_styles', [ $this, 'fixEmailTime' ], 9999, 2 );

        // Jalali datepicker
        add_action( 'admin_enqueue_scripts', [ $this, 'adminEnqueueJalaliScripts' ] );
        add_filter( 'woocommerce_date_input_html_pattern', [ $this, 'filterDateInputHtmlPattern' ] );

        // The order date/time fields are form values, so their digits are kept latin
        // in the HTML the server sends instead of being corrected afterwards by JS.
        add_filter( 'date_i18n', [ $this, 'fixOrderDateDigits' ], 999, 2 );

        // Convert order_date using js
        add_action( 'woocommerce_process_shop_order_meta', [ $this, 'changeOrderDateOnSave' ], 0 );
        // Runs after every other handler: Persian WooCommerce converts order_date again
        // at priority 100, reading the Gregorian value as Jalali (2026-11-26 -> 2648-02-15).
        add_action( 'woocommerce_process_shop_order_meta', [ $this, 'keepOrderDate' ], PHP_INT_MAX );
        add_filter( 'woocommerce_process_product_meta', [ $this, 'validateNonVariableProductDates' ], 1000 );
        add_action( 'woocommerce_ajax_save_product_variations', [ $this, 'validateVariableProductDates' ], 1000 );
        add_action( 'woocommerce_process_shop_coupon_meta', [ $this, 'validateCouponsDate' ], 1000 );
        add_filter( 'get_post_metadata', [ $this, 'changeOrderDateAndCouponExpiresMeta' ], 10, 4 );

        add_filter( 'manage_edit-shop_coupon_columns', [ $this, 'removeCouponExpiryDateColumn' ] );
        add_action( 'manage_shop_coupon_posts_custom_column', [ $this, 'printCouponExpiryDateColumn' ], 10, 2 );

        add_action( 'admin_footer', [ $this, 'fixShowCreatedOrderDate' ] );
        add_action( 'admin_init', [ $this, 'changeReportDates' ], 1000 );
      }

      add_filter( 'woocommerce_checkout_process', [ $this, 'acceptPersianNumbersInCheckout' ], 20 );
      add_filter( 'woocommerce_checkout_posted_data', [ $this, 'convertNonPersianValuesInCheckout' ] );

      add_filter( 'woocommerce_format_postcode', [ $this, 'acceptPersianNumbersInPostCode' ], 9999, 2 );
      // add_filter( 'woocommerce_order_get_shipping_postcode', [ $this, 'fixPersianNumbersInPostCode' ], 9999, 2 );

      // WC_Order class, get_address_prop method, Filter: 'woocommerce_order_get_[billing|shipping]_[prop]'
      add_filter( 'woocommerce_order_get_shipping_phone', [ $this, 'fixPersianNumbersInPhone' ], 9999, 2 );

      add_action( 'wp_enqueue_scripts', [ $this, 'checkoutBlockCitySelect' ], 100 );

      if ( $this->getSetting( 'validate_postcode', false ) ) {
        add_filter( 'woocommerce_validate_postcode', [ $this, 'validatePostcode' ], 10, 3 );
      }

      if ( $this->getSetting( 'validate_phone', false ) ) {
        add_action( 'woocommerce_after_checkout_validation', [ $this, 'validatePhoneNumber' ], 10, 2 );
        add_filter( 'woocommerce_validate_phone', [ $this, 'validatePhone' ], 10, 3 );
      }

      if ( $this->getSetting( 'fix_email_content_dates', false ) ) {
        // Runs before convertEmailContentNumbers() so number conversion also applies to converted dates.
        add_filter( 'woocommerce_mail_content', [ $this, 'convertEmailContentDates' ], 9 );
      }

      if ( $this->getSetting( 'fix_email_content_numbers', false ) ) {
        add_filter( 'woocommerce_mail_content', [ $this, 'convertEmailContentNumbers' ] );
      }

      add_filter( 'wp_parsidate_wp_admin_notice', [ $this, 'adminNotice' ] );
      add_action( 'admin_enqueue_scripts', [ $this, 'adminEnqueueScripts' ] );
    }
  }

  /**
   * Notice for the WooCommerce Analytics Jalali date.
   *
   * @param array $notices Notice array list
   *
   * @return array Notice array list
   */
  public function adminNotice( array $notices ): array {
    if ( Multilingual::isNonPersian() ) {
      return $notices;
    }

    $notices[] = array(
      'id'          => 'wc_analytics_shamsi_date',
      'message'     => sprintf(
      /* translators: %s: URL of the plugin settings page. */
        __( 'If you want the date for this section to be Shamsi, enable it in the settings. <a href="%s">Go to configuration page</a>', 'wp-parsidate' ),
        esc_url_raw( AdminPages::link( [ 'tab' => $this->addonID ] ) )
      ),
      'type'        => 'info',
      'dismissible' => true,
      'page'        => 'wc-admin'
    );

    return $notices;
  }

  public function convertEmailContentNumbers( $message ): string {
    if ( Multilingual::isNonPersian() ) {
      return $message;
    }

    return NumberConverter::convertContent( $message );
  }

  /**
   * Converts Gregorian dates in WooCommerce email content to Shamsi dates
   *
   * Only visible text is converted: tags, attributes and script/style blocks are
   * protected by TextProtector first, and URLs in plain text (http/https and www.)
   * are skipped so their path segments are never rewritten. When Shamsi dates and
   * dual dates are both enabled, dates are already shown in both calendars and are
   * left untouched.
   *
   * @param mixed $message Email content
   *
   * @return string
   * @since 6.6.3
   */
  public function convertEmailContentDates( $message ): string {
    if ( ! is_string( $message ) || $message === '' ) {
      return '';
    }

    if ( Multilingual::isNonPersian() ) {
      return $message;
    }

    // Dual dates already show both calendars; converting the Gregorian half would duplicate it.
    if ( Settings::get( 'persian_date', false ) && Settings::get( 'dual_date', false ) ) {
      return $message;
    }

    $protected = [];
    $working   = TextProtector::protect( $message, $protected );

    if ( $working === null ) {
      return $message;
    }

    // Keep URLs in plain text untouched: their path may look like a date.
    $working = preg_replace_callback(
                 '~(?<![\p{L}\p{N}])(?:https?://|www\.)[^\s<>"\']+~iu',
                 static function ( array $matches ) use ( &$protected ): string {
                   return TextProtector::protectFragment( $matches[0], $protected );
                 },
                 $working
               ) ?? $working;

    $working = Date::convertGregorianDateStrings(
      $working,
      [ (string) Settings::get( 'months_name_type', 'persian' ), 'english' ]
    );

    return TextProtector::restore( $working, $protected );
  }

  /**
   * Declare WooCommerce feature compatibility
   *
   * @return void
   */
  public function declareCompatibility() {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
      \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WP_PARSI_ROOT, true );
      \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'product_instance_caching', WP_PARSI_ROOT, true );
    }
  }

  /**
   * Init Before WooCommerce Loaded
   */
  public function beforeWooCommerceInit(): void {
    // WooCommerce checkout city select in classic form
    if ( $this->getSetting( 'dropdown_cities', false ) && ! \WPParsidate\Helper\WooCommerce::hasBlockInPage( wc_get_page_id( 'checkout' ), 'woocommerce/checkout' ) ) {
      new WooCommerceCitySelect();
    }
  }

  public function checkoutBlockCitySelect() {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    global $cities;

    if ( is_admin() || ! function_exists( 'is_checkout' ) || ! $this->getSetting( 'dropdown_cities', false ) ) {
      return;
    }

    if ( ! is_checkout() && ! is_cart() ) {
      return;
    }

    // Only when the page actually uses the block version.
    if ( ! \WPParsidate\Helper\WooCommerce::hasBlockInPage( wc_get_page_id( 'checkout' ), 'woocommerce/checkout' ) ) {
      return;
    }

    if ( empty( $cities['IR'] ) ) {
      $base  = plugin_dir_path( WP_PARSI_DIR );
      $files = array(
        'wp-parsidate/inc/App/Integration/WooCommerce/wc-cities/cities/IR.php', // wp-parsidate 6.x
        'wc-city-select/cities/IR.php',           // older layouts, just in case
      );

      foreach ( $files as $rel ) {
        $path = Templates::pathCorrection( $base . $rel );
        if ( file_exists( $path ) ) {
          require_once( $path );
          break;
        }
      }
    }

    if ( empty( $cities['IR'] ) || ! is_array( $cities['IR'] ) ) {
      return; // Iran cities not available
    }

    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook name, kept for backward compatibility.
    $all = apply_filters( 'wp_parsidate_wc_checkout_city_select_cities', $cities );
    $ir  = ( isset( $all['IR'] ) && is_array( $all['IR'] ) ) ? $all['IR'] : array();

    if ( empty( $ir ) ) {
      return;
    }

    $pluginVersion = Assets::getVersion();
    $debugName     = WP_PARSI_DEBUG_MODE ? '' : '.min';

    $payload = array(
      'cities' => $ir,
      'i18n'   => array(
        'select' => esc_html__( 'Select your city', 'wp-parsidate' ),
        'first'  => esc_html__( 'Select a province first', 'wp-parsidate' ),
      ),
    );

    $css = '.wppd-wc-city-select{box-sizing: border-box;flex: 1 0 calc(50% - 12px);}
.wppd-wc-city-select select,.wppd-wc-city-select .wc-block-components-select__select { width: 100%; }
.wppd-wc-city-select.has-error select,.wppd-wc-city-select.has-error .wc-block-components-select__select { border-color: #cc1818; }
.wppd-wc-city-select select:disabled { opacity: .6; }';

    wp_register_script( WP_PARSI_KEY . '_wc_checkout_city_select', Assets::url( "js/woocommerce-checkout-block-city$debugName.js" ), [ 'wp-data' ], $pluginVersion, true );
    wp_enqueue_script( WP_PARSI_KEY . '_wc_checkout_city_select' );
    wp_localize_script( WP_PARSI_KEY . '_wc_checkout_city_select', 'WpPdWcBlockCityData', $payload );

    wp_register_style( WP_PARSI_KEY . '_wc_checkout_city_select', false, [], $pluginVersion );
    wp_enqueue_style( WP_PARSI_KEY . '_wc_checkout_city_select' );
    wp_add_inline_style( WP_PARSI_KEY . '_wc_checkout_city_select', $css );
  }

  /**
   * @param $data
   * @param \WP_Error $errors WP Error
   *
   * @return void
   */
  public function validatePhoneNumber( $data, $errors ): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    // This pattern ensures the phone number follows the specified structure for both mobile and landline numbers
    if ( ! preg_match( '/^(0|0098|\+98)?(9\d{9}|[1-8]\d{9,10})$/', Number::toEnglish( wc_get_post_data_by_key( 'billing_phone' ) ) ) ) {
      $errors->add( 'invalid_phone', __( '<strong>Phone number</strong> is invalid.', 'wp-parsidate' ) );
    }
  }

  /**
   * Validate phone number
   *
   * @param bool $valid Whether the phone number passed the default validation.
   * @param string $phone The phone number being validated.
   * @param string|null $country The country code the phone is being validated for, or null if unknown.
   */
  public function validatePhone( $valid, $phone, $country ): bool {
    if ( Multilingual::isNonPersian() ) {
      return (bool) $valid;
    }

    if ( $valid ) {
      return $valid;
    }

    $phone = Number::toEnglish( $phone );

    return (bool) preg_match( '/^(0|0098|\+98)?(9\d{9}|[1-8]\d{9,10})$/', $phone );
  }

  /**
   * Validate Iranian customer postal code
   *
   * @param $valid
   * @param $postcode
   * @param $country
   *
   * @return bool
   */
  public function validatePostcode( $valid, $postcode, $country ): bool {
    if ( Multilingual::isNonPersian() ) {
      return (bool) $valid;
    }

    if ( 'IR' !== $country ) {
      return $valid;
    }

    return \WPParsidate\Helper\WooCommerce::isPostalCode( $postcode,
      // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook name, kept for backward compatibility.
      apply_filters( 'wp_parsidate_validate_postal_code_checksum', false ) );
  }

  /**
   * Convert Non-Persian Values in checkout to Persian
   *
   * @method  convertNonPersianValuesInCheckout
   * @param array $data
   *
   * @return  array modified $data
   * @version 1.0.0
   * @since   4.0.1
   */
  public function convertNonPersianValuesInCheckout( $data ): array {
    if ( Multilingual::isNonPersian() ) {
      return $data;
    }

    $persian_fields = array(
      'billing_postcode',
      'billing_city',
      'billing_address_1',
      'billing_address',
      'billing_address_2',
      'billing_state',
      'shipping_postcode',
      'shipping_city',
      'shipping_address_1',
      'shipping_address',
      'shipping_address_2',
      'shipping_state',
      'billing_first_name',
      'billing_last_name',
      'billing_company',
      'billing_email',
      'shipping_first_name',
      'shipping_last_name',
      'shipping_company',
    );

    /**
     * here we pass those fields we want to convert from Persian to English
     * other developers can hook into this filter and add their fields too
     *
     * @var array $persian_fields
     */
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook name, kept for backward compatibility.
    $supported_persian_fields = apply_filters( "wpp_woocommerce_checkout_persian_fields", $persian_fields );

    if ( ! is_array( $supported_persian_fields ) ) {
      $supported_persian_fields = $persian_fields;
    }

    foreach ( $supported_persian_fields as $field ) {
      if ( isset( $data[ $field ] ) ) {
        $data[ $field ] = self::fixPersianCharacters( $data[ $field ] );
      }
    }

    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook name, kept for backward compatibility.
    $modified_data = apply_filters( "wpp_woocommerce_checkout_modified_persian_fields", $data );

    return is_array( $modified_data ) ? $modified_data : $data;
  }

  /**
   * replace Arabic characters with equivalent character in Persian
   *
   * @method  fixPersianCharacters
   * @param string $string
   *
   * @return  string filtered $string
   * @version 1.0.0
   * @since   4.0.1
   */
  public static function fixPersianCharacters( $string ): string {
    $characters = array(
      'ك'  => 'ک',
      'دِ' => 'د',
      'بِ' => 'ب',
      'زِ' => 'ز',
      'ذِ' => 'ذ',
      'شِ' => 'ش',
      'سِ' => 'س',
      'ى'  => 'ی',
      'ي'  => 'ی',
      '١'  => '۱',
      '٢'  => '۲',
      '٣'  => '۳',
      '٤'  => '۴',
      '٥'  => '۵',
      '٦'  => '۶',
      '٧'  => '۷',
      '٨'  => '۸',
      '٩'  => '۹',
      '٠'  => '۰',
    );

    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook name, kept for backward compatibility.
    $characters = apply_filters( "wpp_arabic_persian_characters_list", $characters );

    return str_replace( array_keys( $characters ), array_values( $characters ), $string );
  }

  /**
   * Fix persian postal code & phone numbers in WooCommerce checkout
   *
   * @since 4.1.0
   */
  public function acceptPersianNumbersInCheckout(): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    // WooCommerce has already verified this nonce (same fields as WC_Checkout::process_checkout()) before firing woocommerce_checkout_process.
    $nonce = '';
    if ( isset( $_REQUEST['woocommerce-process-checkout-nonce'] ) ) {
      $nonce = sanitize_text_field( wp_unslash( $_REQUEST['woocommerce-process-checkout-nonce'] ) );
    } elseif ( isset( $_REQUEST['_wpnonce'] ) ) {
      $nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
    }

    if ( ! wp_verify_nonce( $nonce, 'woocommerce-process_checkout' ) ) {
      return;
    }

    if ( $this->getSetting( 'fix_persian_postcode', false ) ) {
      if ( isset( $_POST['billing_postcode'] ) ) {
        $_POST['billing_postcode'] = Number::toEnglish( wc_get_post_data_by_key( 'billing_postcode' ) );
      }

      if ( isset( $_POST['shipping_postcode'] ) ) {
        $_POST['shipping_postcode'] = Number::toEnglish( wc_get_post_data_by_key( 'shipping_postcode' ) );
      }
    }

    if ( $this->getSetting( 'fix_persian_phone', false ) ) {
      if ( isset( $_POST['billing_phone'] ) ) {
        $_POST['billing_phone'] = Number::toEnglish( wc_get_post_data_by_key( 'billing_phone' ) );
      }

      if ( isset( $_POST['shipping_phone'] ) ) {
        $_POST['shipping_phone'] = Number::toEnglish( wc_get_post_data_by_key( 'shipping_phone' ) );
      }
    }
  }

  /**
   * Fix persian postal code in WooCommerce checkout
   *
   * @since 6.0
   */
  public function acceptPersianNumbersInPostCode( $postcode, $country ) {
    if ( Multilingual::isNonPersian() ) {
      return $postcode;
    }

    if ( 'IR' === $country && $this->getSetting( 'fix_persian_postcode', false ) ) {
      $postcode = Number::toEnglish( $postcode );
    }

    return $postcode;
  }

  /**
   * Fix non-persian numbers in checkout phone field
   *
   * @param string $phone The address property value.
   * @param \WC_Order $order The order object being read.
   *
   * @since 6.0
   */
  public function fixPersianNumbersInPhone( $phone, $order ): string {
    if ( Multilingual::isNonPersian() ) {
      return $phone;
    }

    if ( $order->get_shipping_country() === 'IR' && $this->getSetting( 'fix_persian_phone', false ) ) {
      $phone = Number::toEnglish( $phone );
    }

    return $phone;
  }


  /**
   * Changes gregorian dates to Jalali date on wc report screen
   *
   * @since           4.0.0
   */
  public function changeReportDates(): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report filter values of the WooCommerce reports screen, which has no nonce.
    $page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) );

    if ( 'wc-reports' !== $page ) {
      return;
    }

    foreach ( array( 'start_date', 'end_date' ) as $key ) {
      $date = $this->getReportDate( $key );

      if ( null === $date ) {
        // An invalid range value is dropped instead of being left in $_GET for
        // WooCommerce (or any other report code) to read.
        unset( $_GET[ $key ] );

        continue;
      }

      $_GET[ $key ] = $date;
    }
  }

  /**
   * Reads a report range date from the query string as a Gregorian Y-m-d date
   *
   * The report dates are attacker controlled: they are written back into $_GET
   * and into the report SQL. Only a value that is a real Jalali or Gregorian
   * Y-m-d may be used, so an SQL fragment can never reach either of them.
   *
   * @param string $key Query string key, either start_date or end_date
   *
   * @return string|null Gregorian Y-m-d date, null when the value is missing or invalid
   * @since 6.6
   */
  private function getReportDate( string $key ): ?string {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report filter values of the WooCommerce reports screen, which has no nonce.
    $value = wp_unslash( $_GET[ $key ] ?? '' );

    if ( ! is_string( $value ) || '' === trim( $value ) ) {
      return null;
    }

    $value = Number::toEnglish( trim( $value ) );

    // Only digits and date separators may go any further. This also keeps
    // null bytes away from date_parse_from_format(), which throws a ValueError
    // for them on PHP 8 and would end the request with a fatal error.
    if ( ! preg_match( '/\A\d{4}[-\/.]\d{1,2}[-\/.]\d{1,2}\z/', $value ) ) {
      return null;
    }

    // The datepicker submits Y-m-d; the other separators a user may type are
    // normalized so the strict check below still recognizes the date.
    $value = str_replace( array( '/', '.' ), '-', $value );

    $parsed = Date::isDateString( $value, 'Y-m-d' );

    if ( ! $parsed['status'] ) {
      return null;
    }

    // Validated Jalali and Gregorian dates are normalized to the same format the
    // report SQL expects; gregdate() only sees a date that is known to parse.
    $date = gregdate( 'Y-m-d', $parsed['value'] );

    return is_string( $date ) && preg_match( '/\A\d{4}-\d{2}-\d{2}\z/', $date ) ? $date : null;
  }

  /**
   * Keeps the digits of the WooCommerce order date/time fields latin
   *
   * WooCommerce builds order_date, order_date_hour, order_date_minute and
   * order_date_second with date_i18n(), so the date filter turns their digits into
   * Persian ones. The browser discards such a value from the number inputs and
   * WooCommerce then reads an empty field back on save, which zeroes the order time,
   * and an empty order_date makes it store the current time instead. The fields are
   * printed with latin digits, so the served HTML needs no JavaScript correction.
   *
   * @param string $date Formatted date string.
   * @param string $format Format the date was built with.
   *
   * @return string
   * @since 6.4.2
   */
  public function fixOrderDateDigits( string $date, string $format ): string {
    if ( Multilingual::isNonPersian() ) {
      return $date;
    }

    // Only the four formats WooCommerce renders those fields with, and only on their
    // screen, so no other date on the site loses its Persian digits.
    if ( ! in_array( $format, [ 'Y-m-d', 'H', 'i', 's' ], true ) || ! $this->isOrderEditScreen() ) {
      return $date;
    }

    return Number::toEnglish( $date );
  }

  /**
   * Whether the WooCommerce order edit screen is being rendered
   *
   * The HPOS list and edit screens share an id, so the edit action is required.
   *
   * @return bool
   * @since 6.4.2
   */
  private function isOrderEditScreen(): bool {
    if ( ! function_exists( 'get_current_screen' ) ) {
        return false;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
    if ( ! is_admin() || sanitize_key( wp_unslash( $_GET['action'] ?? '' ) ) !== 'edit' ) {
      return false;
    }

    $screen = get_current_screen();

    return $screen instanceof \WP_Screen && in_array( $screen->id, [
        'shop_order',
        'woocommerce_page_wc-orders'
      ], true );
  }

  /**
   * Fills the report range and product sale date fields with their Jalali values
   *
   * The order screen is not handled here: its date/time fields are already printed
   * with latin digits by fixOrderDateDigits().
   *
   * @since 4.0.0
   */
  public function fixShowCreatedOrderDate(): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    $current_screen = $this->getCurrentScreen();

    if ( 'legacy_report' === $current_screen ) {
      $startDate = $this->getReportDate( 'start_date' );
      $endDate   = $this->getReportDate( 'end_date' );

      $jalali_start_date = null !== $startDate ? parsidate( 'Y-m-d', $startDate, 'eng' ) : '';
      $jalali_end_date   = null !== $endDate ? parsidate( 'Y-m-d', $endDate, 'eng' ) : '';

      wp_add_inline_script( WP_PARSI_KEY . '_datepicker', 'jQuery("input[name=start_date]").val("' . $jalali_start_date . '");jQuery("input[name=end_date]").val("' . $jalali_end_date . '");' );

    } elseif ( 'product' === $current_screen ) {
      global $post;

      if ( ! $post ) {
        return;
      }

      $product = wc_get_product( $post->ID );

      if ( ! $product ) {
        return;
      }

      if ( ! $product->is_type( 'variable' ) ) {
        $sale_price_dates_from_timestamp = $product->get_date_on_sale_from( 'edit' ) ? $product->get_date_on_sale_from( 'edit' )->getOffsetTimestamp() : false;
        $sale_price_dates_to_timestamp   = $product->get_date_on_sale_to( 'edit' ) ? $product->get_date_on_sale_to( 'edit' )->getOffsetTimestamp() : false;

        $sale_price_dates_from = $sale_price_dates_from_timestamp ? Number::toEnglish( date_i18n( 'Y-m-d', $sale_price_dates_from_timestamp ) ) : '';
        $sale_price_dates_to   = $sale_price_dates_to_timestamp ? Number::toEnglish( date_i18n( 'Y-m-d', $sale_price_dates_to_timestamp ) ) : '';

        wp_add_inline_script( WP_PARSI_KEY . '_datepicker', 'jQuery("#_sale_price_dates_from").val("' . $sale_price_dates_from . '");jQuery("#_sale_price_dates_to").val("' . $sale_price_dates_to . '");' );

      } else {
        $dates                = array();
        $loop                 = 0;
        $available_variations = $product->get_available_variations();

        foreach ( $available_variations as $variation ) {
          $variation_id  = $variation['variation_id'];
          $variation_obj = new \WC_Product_Variation( $variation_id );

          $sale_price_dates_from_timestamp = $variation_obj->get_date_on_sale_from( 'edit' ) ? $variation_obj->get_date_on_sale_from( 'edit' )->getOffsetTimestamp() : false;
          $sale_price_dates_to_timestamp   = $variation_obj->get_date_on_sale_to( 'edit' ) ? $variation_obj->get_date_on_sale_to( 'edit' )->getOffsetTimestamp() : false;

          $sale_price_dates_from = $sale_price_dates_from_timestamp ? Number::toEnglish( date_i18n( 'Y-m-d', $sale_price_dates_from_timestamp ) ) : '';
          $sale_price_dates_to   = $sale_price_dates_to_timestamp ? Number::toEnglish( date_i18n( 'Y-m-d', $sale_price_dates_to_timestamp ) ) : '';
          $dates[ $loop ]        = array(
            'start' => esc_attr( $sale_price_dates_from ),
            'end'   => esc_attr( $sale_price_dates_to ),
          );

          $loop ++;
        }

        if ( ! empty( $dates ) ) {
          wp_add_inline_script( WP_PARSI_KEY . '_datepicker',
            'const wppVariationsDates = ' . wp_json_encode( $dates ) . '
						    jQuery("#woocommerce-product-data").on("woocommerce_variations_loaded", function(e) {
							  wppVariationsDates.forEach((date, index) => {
                                jQuery(`input[name="variable_sale_price_dates_from[${index}]"]`).val(date.start)
						        jQuery(`input[name="variable_sale_price_dates_to[${index}]"]`).val(date.end)
						      })
						    })'
          );
        }
      }
    }
  }

  /**
   * Remove default wc expire date column in coupons screen and add our custom column
   *
   * @param $columns
   *
   * @return mixed
   * @since 4.0.0
   */
  public function removeCouponExpiryDateColumn( $columns ) {
    if ( Multilingual::isNonPersian() ) {
      return $columns;
    }

    unset( $columns['expiry_date'] );

    $columns['wpp_expiry_date'] = esc_html__( 'Expiry date', 'wp-parsidate' );

    return $columns;
  }

  /**
   * Fill our custom date expires column value
   *
   * @param $column
   * @param $postID
   *
   * @since 4.0.0
   */
  public function printCouponExpiryDateColumn( $column, $postID ): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    if ( $column === 'wpp_expiry_date' ) {
      $date = get_post_meta( $postID, 'date_expires', true );

      echo ! empty( $date ) ? esc_html( parsidate( 'Y-m-d', $date ) ) : '-';
    }
  }

  /**
   * Changes coupon expire date on load coupon data
   * We use $wpdb to avoid creating an infinite loop
   *
   * @param $metadata
   * @param $object_id
   * @param $meta_key
   * @param $single
   *
   * @return int|mixed|string
   *
   * @since           4.0.0
   */
  public function changeOrderDateAndCouponExpiresMeta( $metadata, $object_id, $meta_key, $single ) {
    if ( Multilingual::isNonPersian() ) {
      return $metadata;
    }

    if ( 'date_expires' !== $meta_key ) {
      return $metadata;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
    $editAction = sanitize_key( wp_unslash( $_GET['action'] ?? '' ) ) === 'edit';

    if ( $editAction && 'shop_coupon' === get_post_type( $object_id ) ) {
      // Read the raw value through the meta API without running this filter again.
      remove_filter( 'get_post_metadata', [ $this, 'changeOrderDateAndCouponExpiresMeta' ], 10 );
      $value = get_post_meta( $object_id, $meta_key, true );
      add_filter( 'get_post_metadata', [ $this, 'changeOrderDateAndCouponExpiresMeta' ], 10, 4 );

      if ( ! empty( $value ) ) {
        return parsidate( 'Y-m-d', $value, 'eng' );
      }
    }

    return $metadata;
  }

  public function validateCouponsDate( $coupon_id ): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    $expiry_date = Number::toEnglish( wc_get_post_data_by_key( 'expiry_date' ) );

    if ( empty( $expiry_date ) ) {
      return;
    }

    $coupon            = new \WC_Coupon( $coupon_id );
    $fixed_expiry_date = strtotime( gregdate( 'Y-m-d 23:59:59', $expiry_date ) );

    $coupon->set_props( array( 'date_expires' => $fixed_expiry_date ) );
    $coupon->save();
  }

  /**
   * Converts variations selected Jalali dates to gregorian
   *
   * @param $product_id
   *
   * @since           4.0.0
   */
  public function validateVariableProductDates( $product_id ): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    // WooCommerce has already verified this nonce in its save variations ajax request.
    if ( ! check_ajax_referer( 'save-variations', 'security', false ) ) {
      return;
    }

    if ( ! isset( $_POST['variable_post_id'] ) ) {
      return;
    }

    $max_loop   = max( array_map( 'absint', array_keys( (array) wp_unslash( $_POST['variable_post_id'] ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the array keys are used, cast to integers.
    $parent     = wc_get_product( $product_id );
    $data_store = $parent->get_data_store();

    $data_store->sort_all_product_variations( $parent->get_id() );

    for ( $i = 0; $i <= $max_loop; $i ++ ) {
      if ( ! isset( $_POST['variable_post_id'][ $i ] ) ) {
        continue;
      }

      $variation_id = absint( $_POST['variable_post_id'][ $i ] );
      $variation    = wc_get_product_object( 'variation', $variation_id );
      $props        = array();

      if ( isset( $_POST['variable_sale_price_dates_from'][ $i ] ) ) {
        $date_on_sale_from = Number::toEnglish( sanitize_text_field( wp_unslash( $_POST['variable_sale_price_dates_from'][ $i ] ) ) );

        if ( ! empty( $date_on_sale_from ) ) {
          $props['date_on_sale_from'] = gregdate( 'Y-m-d 00:00:00', $date_on_sale_from );
        }
      }

      if ( isset( $_POST['variable_sale_price_dates_to'][ $i ] ) ) {
        $date_on_sale_to = Number::toEnglish( sanitize_text_field( wp_unslash( $_POST['variable_sale_price_dates_to'][ $i ] ) ) );

        if ( ! empty( $date_on_sale_to ) ) {
          $props['date_on_sale_to'] = gregdate( 'Y-m-d 23:59:59', $date_on_sale_to );
        }
      }

      if ( empty( $props ) ) {
        continue;
      }

      $variation->set_props( $props );
      $variation->save();
    }
  }

  /**
   * Convert selected Jalali dates to gregorian on woocommerce save non-variable products
   *
   * @param  $product_id $
   *
   * @return          void
   * @author HamidReza Yazdani
   *
   * @since           4.0.0
   */
  public function validateNonVariableProductDates( $product_id ) {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    // WooCommerce has already verified this nonce before firing woocommerce_process_product_meta.
    if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
      return;
    }

    $props = array();

    if ( isset( $_POST['_sale_price_dates_from'] ) ) {
      $date_on_sale_from  = Number::toEnglish( wc_get_post_data_by_key( '_sale_price_dates_from' ) );
      $salePriceTimesFrom = sanitize_text_field( wp_unslash( $_POST['_sale_price_times_from'] ?? '' ) );
      $time_on_sale_from  = ! empty( $salePriceTimesFrom ) && Date::isTimeString( $salePriceTimesFrom ) ? Date::isTimeString( $salePriceTimesFrom ) : '00:00:00';

      if ( ! empty( $date_on_sale_from ) ) {
        $props['date_on_sale_from'] = gmdate( 'Y-m-d ' . $time_on_sale_from,
          strtotime( gregdate( 'Y-m-d', $date_on_sale_from ) ) );
      }
    }

    if ( isset( $_POST['_sale_price_dates_to'] ) ) {
      $date_on_sale_to  = Number::toEnglish( wc_get_post_data_by_key( '_sale_price_dates_to' ) );
      $salePriceTimesTo = sanitize_text_field( wp_unslash( $_POST['_sale_price_times_to'] ?? '' ) );
      $time_on_sale_to  = ! empty( $salePriceTimesTo ) && Date::isTimeString( $salePriceTimesTo ) ? Date::isTimeString( $salePriceTimesTo ) : '23:59:59';

      if ( ! empty( $date_on_sale_to ) ) {
        $props['date_on_sale_to'] = gmdate( 'Y-m-d ' . $time_on_sale_to, strtotime( gregdate( 'Y-m-d', $date_on_sale_to ) ) );
      }
    }

    if ( empty( $props ) ) {
      return;
    }

    $product = wc_get_product( $product_id );

    $product->set_props( $props );
    $product->save();
  }

  /**
   * Convert order date to gregorian before saved at database
   *
   * @param $order_id
   *
   * @throws \WC_Data_Exception
   * @since 5.0.2
   */
  public function changeOrderDateOnSave( $order_id ): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    // Download expiry dates are posted with the same form but saved by another handler,
    // so they have to be converted even when the order date itself is left alone.
    $this->fixPostedDownloadExpires();

    $postedDate = wc_get_post_data_by_key( 'order_date' );
    $orderDate  = is_string( $postedDate ) ? Number::toEnglish( trim( $postedDate ) ) : '';

    $order = wc_get_order( $order_id );

    $this->settledOrderDate = null;

    if ( ! $order ) {
      return;
    }

    if ( '' === $orderDate ) {
      // WooCommerce replaces an empty date with time(), so an empty field (a cleared
      // field, or a screen that does not post it) moved the order date to "now" on
      // every status change. The stored date is kept instead.
      $this->settleOrderDate( $order, $this->restorePostedOrderDate( $order ) );

      return;
    }

    $orderDateHour   = (int) Number::toEnglish( wc_get_post_data_by_key( 'order_date_hour' ) );
    $orderDateMinute = (int) Number::toEnglish( wc_get_post_data_by_key( 'order_date_minute' ) );
    $orderDateSecond = (int) Number::toEnglish( wc_get_post_data_by_key( 'order_date_second' ) );

    $orderDateObject = $this->parseOrderDate( $orderDate, $orderDateHour, $orderDateMinute,
      $orderDateSecond );

    if ( null === $orderDateObject ) {
      // Not a date. Give WooCommerce back the date it already has instead of letting it
      // store a Jalali string as if it were Gregorian.
      $this->settleOrderDate( $order, $this->restorePostedOrderDate( $order ) );

      return;
    }

    // WooCommerce saves the date itself at priority 40 from these fields, so they have to
    // carry the converted date and not the Jalali one the screen posted.
    $localDate = $this->fixPostedOrderDate( $orderDateObject );
    $this->settleOrderDate( $order, $localDate );

    // The screen also posts the date that is already stored: when the order is saved
    // again without touching the date, or when the converted value comes back a second
    // time. Saving it here would feed the converted date into the converter again and
    // turn 1405-07-14 (2026-10-06) into 2647-12-27.
    $createdDate = $order->get_date_created();

    if ( $createdDate && $createdDate->format( 'Y-m-d H:i:s' ) === $localDate->format( 'Y-m-d H:i:s' ) ) {
      return;
    }

    // Strings are read as a date in the site time zone, so hand it the local date.
    $order->set_date_created( $localDate->format( 'Y-m-d H:i:s' ) );
    $order->save();
  }

  /**
   * Convert Jalali download expiry dates posted by the order edit screen
   *
   * @return void
   * @since 6.4.1
   */
  private function fixPostedDownloadExpires(): void {
    $accessExpires = Param::post( 'access_expires', null );

    if ( empty( $accessExpires ) || ! is_array( $accessExpires ) ) {
      return;
    }

    foreach ( $accessExpires as $i => $expire ) {
      $expire = empty( $expire ) ? '' : Number::toEnglish( trim( $expire ) );

      // A Gregorian value must not be converted again.
      $accessExpires[ $i ] = '' !== $expire && (int) substr( $expire, 0, 4 ) < WPP_ParsiDate::GREGORIAN_YEAR_START ? gregdate( 'Y-m-d',
        $expire ) : $expire;
    }

    $_POST['access_expires'] = $accessExpires;
  }

  /**
   * Read a date posted by the order edit screen as a date in the site time zone
   *
   * Sites that show Jalali dates post a Jalali date, while WooCommerce itself only
   * understands Gregorian ones. Both are accepted: the field may also carry a Gregorian
   * value (Javascript disabled, or a site that only uses ParsiDate for formatting).
   *
   * The returned date keeps the wall clock that was entered, in the time zone of the site:
   * that is how WooCommerce reads the order date fields.
   *
   * @param string $orderDate Posted date, such as 1405-07-14 or 2026-10-06
   * @param int $hour
   * @param int $minute
   * @param int $second
   *
   * @return \DateTimeImmutable|null Null when the value is not a date in either calendar
   * @since 6.4.1
   */
  private function parseOrderDate( string $orderDate, int $hour, int $minute, int $second ): ?\DateTimeImmutable {
    $orderDate = trim( Number::toEnglish( $orderDate ) );

    if ( ! preg_match( '/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $orderDate, $matches ) ) {
      return null;
    }

    $year  = (int) $matches[1];
    $month = (int) $matches[2];
    $day   = (int) $matches[3];

    if ( $year < 1 || $month < 1 || $month > 12 || $day < 1 ) {
      return null;
    }

    if ( $hour < 0 || $hour > 23 || $minute < 0 || $minute > 59 || $second < 0 || $second > 59 ) {
      return null;
    }

    if ( $year < WPP_ParsiDate::GREGORIAN_YEAR_START ) {
      $persianDate = WPP_ParsiDate::getInstance();

      if ( $day > $persianDate->j_days_in_month[ $month - 1 ] ) {
        // Esfand has 30 days in a leap year.
        if ( 12 !== $month || 30 !== $day || ! $persianDate->IsPerLeapYear( $year ) ) {
          return null;
        }
      }

      [ $year, $month, $day ] = $persianDate->persian_to_gregorian( $year, $month, $day );
    }

    // Already Gregorian (e.g. 2026-09-18), or converted just above.
    if ( ! checkdate( (int) $month, (int) $day, (int) $year ) ) {
      return null;
    }

    $date = sprintf( '%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second );

    return \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date, wp_timezone() ) ?: null;
  }

  /**
   * Write a converted timestamp back into the order save request
   *
   * WooCommerce reads these fields as a time in the site time zone and turns them into
   * UTC itself, so they must hold the local date. Neither wp_date() nor date_i18n() can be
   * used here: they are filtered to Jalali dates, and the converted date would be
   * converted again by the next handler that reads it.
   *
   * @param \DateTimeImmutable $localDate Date in the site time zone
   *
   * @return \DateTimeImmutable The date that was written to the request
   * @since 6.4.1
   */
  private function fixPostedOrderDate( \DateTimeImmutable $localDate ): \DateTimeImmutable {
    $_POST['order_date']        = $localDate->format( 'Y-m-d' );
    $_POST['order_date_hour']   = (int) $localDate->format( 'H' );
    $_POST['order_date_minute'] = (int) $localDate->format( 'i' );
    $_POST['order_date_second'] = (int) $localDate->format( 's' );

    return $localDate;
  }

  /**
   * Keep the stored date of the order when the posted date cannot be read
   *
   * @param \WC_Order $order
   *
   * @return void
   * @since 6.4.1
   */
  private function restorePostedOrderDate( $order ): ?\DateTimeImmutable {
    $createdDate = $order->get_date_created();

    if ( ! $createdDate ) {
      unset( $_POST['order_date'], $_REQUEST['order_date'] );

      return null;
    }

    return $this->fixPostedOrderDate( ( new \DateTimeImmutable( '@' . $createdDate->getTimestamp() ) )->setTimezone( wp_timezone() ) );
  }

  /**
   * Remembers the order date this request settled on, for keepOrderDate()
   *
   * @param \WC_Order $order Order being saved
   * @param \DateTimeImmutable|null $date Local order date, null to remember nothing
   *
   * @return void
   */
  private function settleOrderDate( $order, ?\DateTimeImmutable $date ): void {
    $this->settledOrderDate = $date ? [ 'id' => (int) $order->get_id(), 'date' => $date ] : null;
  }

  /**
   * Puts the settled order date back if a later handler changed it
   *
   * changeOrderDateOnSave() leaves a Gregorian date in $_POST so that WooCommerce
   * stores it right. Persian WooCommerce (enable_jalali_datepicker, on by default)
   * reads the same field at priority 100 and always takes it as Jalali, so the
   * order moved 621 years ahead (2026-11-26 -> 2648-02-15, shown as
   * "26 Bahman 2026") whenever it was saved from the edit screen.
   *
   * @param int $order_id Order ID
   *
   * @return void
   */
  public function keepOrderDate( $order_id ): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    $settled                = $this->settledOrderDate;
    $this->settledOrderDate = null;

    if ( ! $settled || $settled['id'] !== (int) $order_id ) {
      return;
    }

    $order = wc_get_order( $order_id );

    if ( ! $order ) {
      return;
    }

    $createdDate = $order->get_date_created();

    if ( $createdDate && $createdDate->getTimestamp() === $settled['date']->getTimestamp() ) {
      return;
    }

    $order->set_date_created( $settled['date']->format( 'Y-m-d H:i:s' ) );
    $order->save();
  }

  /**
   * Allow Persian numerals in WooCommerce date input HTML pattern
   *
   * @param string $pattern
   *
   * @return string
   * @since 6.3.1
   */
  public function filterDateInputHtmlPattern( string $pattern ): string {
    if ( Multilingual::isNonPersian() ) {
      return $pattern;
    }

    return '[0-9۰-۹]{4}-(0[1-9]|1[012]|۰[۱-۹]|۱[۰۱۲])-(0[1-9]|1[0-9]|2[0-9]|3[01]|۰[۱-۹]|۱[۰-۹]|۲[۰-۹]|۳[۰۱])';
  }

  /**
   * enqueue jalali date picker assets
   *
   * @since           4.0.0
   */
  public function adminEnqueueJalaliScripts(): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    $screen        = get_current_screen();
    $currentScreen = is_null( $screen ) ? false : $screen->id;
    $pluginVersion = Assets::getVersion();
    $debugName     = WP_PARSI_DEBUG_MODE ? '' : '.min';

    $allowedScreens = array(
      'product',
      'shop_order',
      'woocommerce_page_wc-orders',
      'woocommerce_page_wc-reports',
      'shop_coupon',
    );

    if ( in_array( $currentScreen, $allowedScreens, true ) && Settings::get( 'persian_date' ) ) {
      // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook name, kept for backward compatibility.
      do_action( 'wp_parsidate_jalali_datepicker_enqueue', 'wc' );
    }

    if ( $currentScreen === 'woocommerce_page_wc-admin' && $this->getSetting( 'analytics_shamsi_date', false ) ) {
      wp_enqueue_script( WP_PARSI_KEY . '_jalali_date', Assets::url( "js-admin/jalali-date$debugName.js" ), [], $pluginVersion, true );

      wp_enqueue_script( WP_PARSI_KEY . '_woocommerce_analytics', Assets::url( "js-admin/woocommerce-analytics$debugName.js" ), [ WP_PARSI_KEY . '_jalali_date' ], $pluginVersion, true );

      $monthNames = Names::getMonths();
      array_shift( $monthNames ); // Remove first item (null string) from name of
      $settings = array(
        // Logs progress to the browser console (lines start with [WCASD]).
        // Set false in production.
        'debug'            => Debug::plugin(),
        'usePersianDigits' => true,
        // Master switch for the Jalali calendar overlay.
        'enableOverlay'    => true,
        // Format WooCommerce uses in its two range inputs. Your site shows
        // 07/01/2026 -> month/day/year -> 'MDY'. Options: 'MDY','DMY','YMD'.
        'inputDateOrder'   => 'MDY',
        // If the start/end range comes out reversed, flip this to true.
        'swapInputs'       => false,
        'monthNames'       => $monthNames,
        // Weekday headers, Saturday-first (Solar week starts on Saturday).
        'weekdayShort'     => array( 'ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج' ),
      );
      wp_localize_script( WP_PARSI_KEY . '_woocommerce_analytics', 'WpPdWcAn_SETTINGS', $settings );
    }
  }

  public function adminEnqueueScripts(): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    $pluginVersion = Assets::getVersion();
    $debugName     = WP_PARSI_DEBUG_MODE ? '' : '.min';

    wp_enqueue_script( WP_PARSI_KEY_SLUG . '-woocommerce-admin', Assets::url( "js-admin/woocommerce$debugName.js" ), [], $pluginVersion, [ 'in_footer' => true ] );
    wp_enqueue_style( WP_PARSI_KEY_SLUG . '-woocommerce-admin', Assets::url( "css-admin/woocommerce$debugName.css" ), null, $pluginVersion );
  }

  /**
   * Fixes jalali order date direction in WooCommerce emails (Issue: https://github.com/wordpress-parsi/wp-parsidate/issues/154)
   *
   * @param $style
   * @param $email
   *
   * @return string
   * @since 5.0.0
   */
  public function fixEmailTime( $style, $email ): string {
    if ( Multilingual::isNonPersian() ) {
      return $style;
    }

    return $style . 'time{unicode-bidi:embed!important}';
  }

  /**
   * Fixes jalali order date direction in WooCommerce my-account endpoints (Issue: https://github.com/wordpress-parsi/wp-parsidate/issues/154)
   *
   * @return void
   * @since 5.0.0
   */
  public function fixDateTimeDirection(): void {
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    if ( is_woocommerce() || is_wc_endpoint_url() || is_cart() || is_checkout() ) {
      echo '<style>mark.order-date,time{unicode-bidi:embed!important}</style>';
    }
  }

  public function fixNumbersToPersian( $content ): string {
    if ( Multilingual::isNonPersian() ) {
      return $content;
    }

    return Number::fixNumber( $content );
  }

  /**
   * @param $report_data
   *
   * @return mixed
   */
  public function fixOrderReportQueryDate( $report_data ) {
    if ( ! is_array( $report_data ) || ! isset( $report_data['where'] ) || ! is_string( $report_data['where'] ) ) {
      return $report_data;
    }

    $report_data['where'] = preg_replace_callback( "/posts.post_date\s.=?\s'([^']+)'/i",
      [ __CLASS__, 'fixOrderReportQueryDateCallback' ], $report_data['where'] );

    return $report_data;
  }

  /**
   * @param $date
   *
   * @return array|mixed|string|string[]
   */
  public function fixOrderReportQueryDateCallback( $date ) {
    $startDate = $this->getReportDate( 'start_date' );
    $endDate   = $this->getReportDate( 'end_date' );

    // Without two real dates the report query is left exactly as WooCommerce built it.
    if ( null === $startDate || null === $endDate ) {
      return $date[0];
    }

    if ( strpos( $date[0], '=' ) === false ) {
      $dt = gmdate( 'Y-m-d', strtotime( $endDate . ' +1 day' ) );
    } else {
      $dt = $startDate;
    }

    // Even though the dates are validated, only a Y-m-d string may be written to SQL.
    if ( ! preg_match( '/\A\d{4}-\d{2}-\d{2}\z/', $dt ) ) {
      return $date[0];
    }

    return substr_replace( $date[0], $dt, - 20, 10 );
  }

  /**
   * Check the current screen is the WooCommerce order edit page
   *
   * @return string
   */
  private function getCurrentScreen(): ?string {
    if ( 'woocommerce_before_order_object_save' === current_action() ) {
      global $pagenow;

      // phpcs:disable WordPress.Security.NonceVerification.Missing -- Read-only screen detection while WooCommerce saves the order (WooCommerce verifies its own nonce).

      if ( \WPParsidate\Helper\WooCommerce::hposEnabled() ) {
        $postID = (int) sanitize_text_field( wp_unslash( $_POST['post_ID'] ?? 0 ) );

        return $postID && 'shop_order' === get_post_type( $postID ) ? 'edit_order' : '';
      }

      $isEditOrder = is_admin() && 'post.php' === $pagenow && isset( $_POST['post_type'] ) && 'shop_order' === sanitize_key( wp_unslash( $_POST['post_type'] ) ) && ! empty( $_POST['order_date'] );

      // phpcs:enable WordPress.Security.NonceVerification.Missing

      return $isEditOrder ? 'edit_order' : '';
    }

    if ( 'admin_footer' === current_action() ) {
      $screen         = get_current_screen();
      $current_screen = is_null( $screen ) ? '' : $screen->id;

      if ( in_array( $current_screen, array( 'shop_order', 'woocommerce_page_wc-orders' ) ) ) {
        return 'edit_order';
      }

      if ( 'woocommerce_page_wc-reports' === $current_screen ) {
        return 'legacy_report';
      }

      return $current_screen;
    }

    return null;
  }

  public function addTabSettings(): array {
    $settings = array(
      'title'        => esc_html__( 'WooCommerce', 'wp-parsidate' ),
      'desc'         => esc_html__( 'ParsiDate integration for WooCommerce', 'wp-parsidate' ),
      'settings_key' => $this->addonID,
      'settings'     => [
        'woo_product_start_grid' => array(
          'id'    => 'woo_product_start_grid',
          'title' => esc_html__( 'Products', 'wp-parsidate' ),
          'type'  => 'startGrid',
        ),
        'fix_prices'             => array(
          'id'       => 'fix_prices',
          'title'    => esc_html__( 'Fix prices', 'wp-parsidate' ),
          'desc'     => esc_html__( 'Convert English numbers to Farsi', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => false,
          'sanitize' => 'bool'
        ),
        'woo_product_end_grid'   => array(
          'type' => 'endGrid',
        ),

        'woo_checkout_start_grid' => array(
          'id'    => 'woo_checkout_start_grid',
          'title' => esc_html__( 'Checkout page', 'wp-parsidate' ),
          'type'  => 'startGrid',
        ),
        'fix_persian_postcode'    => array(
          'id'       => 'fix_persian_postcode',
          'title'    => esc_html__( 'Fix Persian postcode', 'wp-parsidate' ),
          'desc'     => esc_html__( 'Convert Farsi numbers to English', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => false,
          'sanitize' => 'bool'
        ),
        'fix_persian_phone'       => array(
          'id'       => 'fix_persian_phone',
          'title'    => esc_html__( 'Fix Persian phone', 'wp-parsidate' ),
          'desc'     => esc_html__( 'Convert Farsi numbers to English', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => false,
          'sanitize' => 'bool'
        ),
        'dropdown_cities'         => array(
          'id'       => 'dropdown_cities',
          'title'    => esc_html__( 'Display cities as a drop-down list', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => false,
          'sanitize' => 'bool'
        ),
        'validate_postcode'       => array(
          'id'       => 'validate_postcode',
          'title'    => esc_html__( 'Postcode validation', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => false,
          'sanitize' => 'bool'
        ),
        'validate_phone'          => array(
          'id'       => 'validate_phone',
          'title'    => esc_html__( 'Phone number validation', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => false,
          'sanitize' => 'bool'
        ),
        'woo_checkout_end_grid'   => array(
          'type' => 'endGrid',
        ),

        'woo_analytics_start_grid' => array(
          'id'    => 'woo_analytics_start_grid',
          'title' => esc_html__( 'Analytics', 'wp-parsidate' ),
          'type'  => 'startGrid',
        ),
        'analytics_shamsi_date'    => array(
          'id'       => 'analytics_shamsi_date',
          'title'    => esc_html__( 'Display Shamsi date in analytics', 'wp-parsidate' ),
          'desc'     => esc_html__( 'Convert date to Shamsi date in WooCommerce analytics reports', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => false,
          'sanitize' => 'bool'
        ),
        'woo_analytics_end_grid'   => array(
          'type' => 'endGrid',
        ),

        'woo_email_start_grid'      => array(
          'id'    => 'woo_email_start_grid',
          'title' => esc_html__( 'Email', 'wp-parsidate' ),
          'type'  => 'startGrid',
        ),
        'fix_email_content_dates'   => array(
          'id'       => 'fix_email_content_dates',
          'title'    => esc_html__( 'Convert dates in email content', 'wp-parsidate' ),
          'desc'     => esc_html__( 'Convert Gregorian dates to Shamsi', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => false,
          'sanitize' => 'bool'
        ),
        'fix_email_content_numbers' => array(
          'id'       => 'fix_email_content_numbers',
          'title'    => esc_html__( 'Convert numbers in email content', 'wp-parsidate' ),
          'desc'     => esc_html__( 'Convert English numbers to Farsi', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => false,
          'sanitize' => 'bool'
        ),
        'woo_email_end_grid'        => array(
          'type' => 'endGrid',
        ),
      ]
    );

    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook name, kept for backward compatibility.
    return apply_filters( 'wp_parsidate_' . $this->addonID . '_settings_options', $settings );
  }

  public function info(): array {
    $icon     = '<svg xmlns="http://www.w3.org/2000/svg" xml:space="preserve" x="0" y="0" viewBox="0 0 183.6 47.5"><style>.st0{fill-rule:evenodd;clip-rule:evenodd;fill:#873eff}</style><path d="M77.4 0c-4.3 0-7.1 1.4-9.6 6.1L56.4 27.6V8.5c0-5.7-2.7-8.5-7.7-8.5s-7.1 1.7-9.6 6.5L28.3 27.6V8.7c0-6.1-2.5-8.7-8.6-8.7H7.3C2.6 0 0 2.2 0 6.2s2.5 6.4 7.1 6.4h5.1v24.1c0 6.8 4.6 10.8 11.2 10.8s9.6-2.6 12.9-8.7l7.2-13.5v11.4c0 6.7 4.4 10.8 11.1 10.8s9.2-2.3 13-8.7l16.6-28C87.8 4.7 85.3 0 77.3 0zM108.6 0C95 0 84.7 10.1 84.7 23.8s10.4 23.7 23.9 23.7 23.8-10.1 23.9-23.7c0-13.7-10.4-23.8-23.9-23.8m0 32.9c-5.1 0-8.6-3.8-8.6-9.1s3.5-9.2 8.6-9.2 8.6 3.9 8.6 9.2-3.4 9.1-8.6 9.1M159.7 0c-13.5 0-23.9 10.1-23.9 23.8s10.4 23.7 23.9 23.7 23.9-10.1 23.9-23.7S173.2 0 159.7 0m0 32.9c-5.2 0-8.5-3.8-8.5-9.1s3.4-9.2 8.5-9.2 8.6 3.9 8.6 9.2-3.4 9.1-8.6 9.1" class="st0"/></svg>';
    $menuIcon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 183.6 47.5"><path d="M70.141 3.572c-3.638 0-6.011 1.187-8.125 5.167L52.36 26.945V10.77c0-4.827-2.287-7.198-6.521-7.198-4.237 0-6.014 1.439-8.132 5.504l-9.145 17.869V10.94c0-5.167-2.119-7.368-7.284-7.368H10.776c-3.981 0-6.182 1.864-6.182 5.25 0 3.389 2.116 5.422 6.013 5.422h4.319v20.41c0 5.757 3.895 9.146 9.486 9.146 5.59 0 8.13-2.203 10.924-7.37l6.097-11.431v9.655c0 5.671 3.726 9.146 9.402 9.146 5.674 0 7.79-1.949 11.011-7.37l14.055-23.711c3.051-5.167.933-9.147-5.842-9.147h.082Zm36.908 0c-11.517 0-20.24 8.554-20.24 20.157 0 11.601 8.806 20.071 20.24 20.071s20.157-8.553 20.242-20.071c0-11.603-8.808-20.157-20.242-20.157m0 27.863c-4.319 0-7.283-3.217-7.283-7.706 0-4.49 2.964-7.792 7.283-7.792 4.32 0 7.285 3.302 7.285 7.792 0 4.489-2.879 7.706-7.285 7.706m51.794-27.863c-11.431 0-20.242 8.554-20.242 20.157 0 11.601 8.811 20.071 20.242 20.071 11.435 0 20.241-8.553 20.241-20.071s-8.806-20.157-20.241-20.157m0 27.863c-4.404 0-7.197-3.217-7.197-7.706 0-4.49 2.879-7.792 7.197-7.792 4.319 0 7.284 3.302 7.284 7.792 0 4.489-2.88 7.706-7.284 7.706" style="stroke:#3c3c3c;fill:none;paint-order:fill;stroke-width:7px;fill-rule:evenodd;clip-rule:evenodd"/></svg>';

    return array(
      'id'               => $this->addonID,
      'title'            => esc_html__( 'WooCommerce', 'wp-parsidate' ),
      'desc'             => esc_html__( 'ParsiDate integration for WooCommerce', 'wp-parsidate' ),
      'force_enable'     => true,
      'has_page'         => true,
      'icon'             => $icon,
      'menu_icon'        => $menuIcon,
      'image_link'       => 'https://wordpress.org/plugins/woocommerce/',
      'tags'             => [ esc_html__( 'WooCommerce', 'wp-parsidate' ) ],
      'cat'              => 'integration',
      'settings_key'     => $this->addonID,
      'requires_plugins' => [
        'woocommerce/woocommerce.php' => array(
          'is_wp_plugin'   => true,
          'is_free'        => true,
          'plugin_link'    => 'https://wordpress.org/plugins/woocommerce/',
          'function_check' => '',
          'class_check'    => 'WooCommerce',
        )
      ]
    );
  }
}
