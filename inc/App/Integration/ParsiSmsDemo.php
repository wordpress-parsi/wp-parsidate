<?php
/**
 * Add demo addon of ParsiSMS to WP-Parsidate plugin
 *
 * @package                 WP-Parsidate
 * @subpackage              Plugins/ParsiSMS
 */

namespace WPParsidate\App\Integration;

use WPParsidate\Addons\Addon;

defined( 'ABSPATH' ) || exit;

class ParsiSmsDemo extends Addon {
  public string $addonID = 'parsisms_demo';

  public function info(): array {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="512" height="512"><rect width="512" height="512" fill="#ffffff"/><g transform="translate(256 256) scale(.9) translate(-266 -273)"><path d="M95 71 H275 A134.5 134.5 0 0 1 275 340 H193 V392 L95 456 Z" fill="#d6d6d6" transform="translate(26 20)"/><path d="M95 71 H275 A134.5 134.5 0 0 1 275 340 H193 V392 L95 456 Z" fill="#111111"/><path d="M202 138 H290 A50 50 0 0 1 340 188 V224 A50 50 0 0 1 290 274 H232 L152 312 V188 A50 50 0 0 1 202 138 Z" fill="#111111" stroke="#ffffff" stroke-width="26" stroke-linejoin="miter" stroke-miterlimit="4"/><circle cx="207" cy="212" r="14" fill="#ffffff"/><circle cx="246" cy="212" r="14" fill="#ffffff"/><circle cx="285" cy="212" r="14" fill="#ffffff"/></g></svg>';

    return array(
      'id'               => $this->addonID,
      'title'            => esc_html__( 'Parsi SMS', 'wp-parsidate' ),
      'desc'             => esc_html__( 'WooCommerce SMS', 'wp-parsidate' ),
      'force_enable'     => true,
      'is_demo'          => true,
      'is_suggested'     => true,
      'icon'             => $svg,
      'image_link'       => 'https://fa.wordpress.org/plugins/parsisms/',
      'tags'             => [
        esc_html__( 'SMS', 'wp-parsidate' ),
        esc_html__( 'WooCommerce', 'wp-parsidate' )
      ],
      'cat'              => 'recommended',
      'requires_plugins' => [
        'parsisms/parsisms.php' => array(
          'is_wp_plugin' => true,
          'is_free'      => true,
          'plugin_link'  => 'https://fa.wordpress.org/plugins/parsisms/',
          'define_check' => 'PARSISMS_FILE'
        )
      ]
    );
  }
}
