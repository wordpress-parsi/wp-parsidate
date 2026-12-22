<?php

namespace WPParsidate\App\Integration;

class Integration {
  public function __construct() {
    // Recommended
    new ParsigateDemo();
    new ParsiSmsDemo();
    new TapChatDemo();
    new PLoadDemo();

    // E-commerce
    new WooCommerce();
    new EDD();
    new Dokan();
    new TeraWallet();
    new BulkyBulkEditProductsWooCommerce();

    // Marketing

    // Customizations
    new ACF();
    new JetEngine();
    new Directories();
    new Pods();
    new UltimateMember();

    // SEO
    new RankMath();
    new SchemaPro();
    new MonsterInsights();

    // Utility

    // Page Builder
    new Elementor();
    new Brizy();

    // Form
    new Formello();

    // Security
    new LimitLoginAttempts();

    // Tools
    new Bookly();
    new Booked();
  }
}
