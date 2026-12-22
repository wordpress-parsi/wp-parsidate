<?php
/**
 * Makes TeraWallet (woo-wallet) compatible with WP-Parsidate plugin
 *
 * TeraWallet renders its statement, referral report and export date filters as
 * native `<input type="date">` fields, which always display Gregorian dates in
 * the browser. This addon replaces those fields with the bundled Jalali
 * datepicker while keeping a hidden Gregorian input with the original name, so
 * submitted values and stored data remain Gregorian.
 *
 * The surrounding date displays (statement period/rows, dashboard transactions,
 * admin transaction list, referral report, emails and REST responses) already
 * go through date_i18n(), which WP-Parsidate converts globally when
 * `persian_date` is enabled.
 *
 * @package                 WP-Parsidate
 * @subpackage              Plugins/TeraWallet
 */

namespace WPParsidate\App\Integration;

defined( 'ABSPATH' ) || exit;

use WPParsidate\Addons\Addon;
use WPParsidate\Core\Names;
use WPParsidate\Helper\{Assets, Multilingual};

class TeraWallet extends Addon {
  /**
   * Addon unique identifier
   *
   * @var string
   */
  public string $addonID = 'terawallet';

  /**
   * Settings tab where the addon section is displayed
   *
   * @var string
   */
  public string $currentTab = 'integration';

  /**
   * Assets handle prefix
   *
   * @var string
   */
  private const assetPrefix = WP_PARSI_KEY . '_terawallet';

  /**
   * Addon assets handle
   *
   * @var string
   */
  private const assetHandle = self::assetPrefix . '-jalali-date';

  /**
   * Initialization hook
   */
  public function initAction(): void {
    if ( ! $this->getSetting( 'datepicker', true ) ) {
      return;
    }

    // Run in any WordPress locale when no Polylang/WPML language is set.
    // Skip when Polylang or WPML reports a non-Persian language. Callbacks
    // re-check the language because Polylang can resolve it after init
    // (for example on the wp action when the language is set from content).
    if ( Multilingual::isNonPersian() ) {
      return;
    }

    add_action( 'wp_enqueue_scripts', [ $this, 'enqueueFrontAssets' ] );
    add_action( 'admin_enqueue_scripts', [ $this, 'enqueueAdminAssets' ] );
  }

  /**
   * Enqueue assets on the customer wallet statement page
   *
   * @return void
   */
  public function enqueueFrontAssets(): void {
    if ( Multilingual::isNonPersian() || ! $this->getSetting( 'datepicker', true ) ) {
      return;
    }

    if ( ! $this->isStatementRequest() ) {
      return;
    }

    $this->enqueueAssets( false );
  }

  /**
   * Enqueue assets on wallet admin screens with date filters
   *
   * @param string $hookSuffix Current admin page hook suffix
   *
   * @return void
   */
  public function enqueueAdminAssets( string $hookSuffix = '' ): void {
    if ( Multilingual::isNonPersian() || ! $this->getSetting( 'datepicker', true ) ) {
      return;
    }

    if ( ! $this->isWalletAdminPage( $hookSuffix ) ) {
      return;
    }

    $this->enqueueAssets( true );
  }

  /**
   * Whether the current frontend request renders the wallet statement
   *
   * The statement is a sub-view of the wallet endpoint
   * (`/my-account/my-wallet/statement/`), or `wallet_action=statement` when the
   * `[woo-wallet]` shortcode renders the wallet outside My Account.
   *
   * @return bool
   */
  private function isStatementRequest(): bool {
    if ( function_exists( 'is_account_page' ) && is_account_page() ) {
      $endpoint = sanitize_key( (string) get_query_var( 'woo-wallet' ) );

      if ( 'statement' === $endpoint ) {
        return true;
      }
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection.
    $walletAction = isset( $_GET['wallet_action'] ) ? sanitize_key( wp_unslash( $_GET['wallet_action'] ) ) : '';

    return 'statement' === $walletAction;
  }

  /**
   * Whether the current admin request is a wallet screen with date filters
   *
   * @param string $hookSuffix Current admin page hook suffix
   *
   * @return bool
   */
  private function isWalletAdminPage( string $hookSuffix = '' ): bool {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

    if ( in_array( $page, [ 'terawallet-exporter', 'woo-wallet-referral-report' ], true ) ) {
      return true;
    }

    // The wallet admin pages can be hidden submenus whose hook suffix is
    // generated from a translated parent title, so also match the page slug.
    return '' !== $hookSuffix
           && ( false !== strpos( $hookSuffix, 'terawallet-exporter' )
                || false !== strpos( $hookSuffix, 'woo-wallet-referral-report' ) );
  }

  /**
   * Enqueue the Jalali datepicker and the TeraWallet integration script
   *
   * @param bool $isAdmin Whether we're in admin context
   *
   * @return void
   */
  private function enqueueAssets( bool $isAdmin = false ): void {
    if ( wp_script_is( self::assetHandle, 'enqueued' ) ) {
      return;
    }

    $pluginVersion = Assets::getVersion();
    $debugName     = WP_PARSI_DEBUG_MODE ? '' : '.min';
    $engineHandle  = WP_PARSI_KEY . '_jalali_date';
    $libraryHandle = WP_PARSI_KEY . '_jalali_datepicker';

    // These assets live in the admin asset directories and are also used on the
    // frontend statement page.
    if ( ! wp_script_is( $engineHandle, 'enqueued' ) ) {
      wp_enqueue_script( $engineHandle, Assets::url( "js-admin/jalali-date$debugName.js" ), [], $pluginVersion, [ 'in_footer' => true ] );
    }

    if ( ! wp_script_is( $libraryHandle, 'registered' ) && ! wp_script_is( $libraryHandle, 'enqueued' ) ) {
      wp_enqueue_script( $libraryHandle, Assets::url( 'js-admin/jalalidatepicker.min.js' ), [ $engineHandle ], $pluginVersion, [ 'in_footer' => true ] );
      wp_enqueue_style( $libraryHandle, Assets::url( "css-admin/jalalidatepicker$debugName.css" ), null, $pluginVersion );

      // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook name, kept for backward compatibility.
      do_action( 'wp_parsidate_jalali_datepicker_enqueued', 'terawallet' );
    }

    wp_enqueue_script(
      self::assetHandle,
      Assets::url( ( $isAdmin ? 'js-admin' : 'js' ) . "/terawallet-jalali-date$debugName.js" ),
      [ $libraryHandle, $engineHandle ],
      $pluginVersion,
      [ 'in_footer' => true ]
    );

    wp_enqueue_style(
      self::assetHandle,
      Assets::url( 'css-admin/terawallet.css' ),
      [ $libraryHandle ],
      $pluginVersion
    );

    $months = Names::getMonths();
    array_shift( $months ); // Remove empty leading item

    wp_localize_script( self::assetHandle, 'WpPdTeraWalletJalali', [
      'context'       => $isAdmin ? 'admin' : 'front',
      'months'        => $months,
      'persianDigits' => true,
      'dateSeparator' => $isAdmin ? '-' : '/',
    ] );
  }

  /**
   * Register the TeraWallet settings section in the integration tab
   *
   * @param array $sections Settings sections
   *
   * @return array
   */
  public function addSectionSettings( $sections ): array {
    $sections[ $this->addonID ] = array(
      'title'        => esc_html__( 'TeraWallet', 'wp-parsidate' ),
      'desc'         => esc_html__( 'ParsiDate integration for TeraWallet (WooCommerce wallet)', 'wp-parsidate' ),
      'settings_key' => $this->addonID,
      'settings'     => [
        'terawallet_start_grid' => array(
          'id'    => 'terawallet_start_grid',
          'title' => esc_html__( 'Date Filters', 'wp-parsidate' ),
          'type'  => 'startGrid',
        ),
        'datepicker'            => array(
          'id'       => 'datepicker',
          'title'    => esc_html__( 'Jalali datepicker', 'wp-parsidate' ),
          'desc'     => esc_html__( 'Replaces the TeraWallet statement, referral report and export date filters with a Jalali (Shamsi) datepicker. Dates are still submitted and stored in Gregorian.', 'wp-parsidate' ),
          'type'     => 'toggle',
          'default'  => true,
          'sanitize' => 'bool'
        ),
        'terawallet_end_grid'   => array(
          'type' => 'endGrid',
        ),
      ]
    );

    return $sections;
  }

  /**
   * Addon information used by the addon registry and activation check
   *
   * @return array
   */
  public function info(): array {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 6V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v1"/><rect x="2" y="6" width="20" height="14" rx="2" ry="2"/><path d="M2 10h20"/><circle cx="18" cy="14" r="1.1" fill="currentColor" stroke="none"/></svg>';

    return array(
      'id'               => $this->addonID,
      'title'            => esc_html__( 'TeraWallet', 'wp-parsidate' ),
      'desc'             => esc_html__( 'ParsiDate integration for TeraWallet date filters and statement pickers', 'wp-parsidate' ),
      'force_enable'     => false,
      'icon'             => $svg,
      'image_link'       => 'https://wordpress.org/plugins/woo-wallet/',
      'tags'             => [ esc_html__( 'E-Commerce', 'wp-parsidate' ), esc_html__( 'Wallet', 'wp-parsidate' ) ],
      'cat'              => 'integration',
      'settings_key'     => $this->addonID,
      'requires_plugins' => [
        'woo-wallet/woo-wallet.php' => [
          'is_wp_plugin'   => true,
          'is_free'        => true,
          'plugin_link'    => 'https://wordpress.org/plugins/woo-wallet/',
          'function_check' => 'woo_wallet',
          'define_check'   => 'WOO_WALLET_PLUGIN_VERSION',
        ],
      ],
    );
  }
}
