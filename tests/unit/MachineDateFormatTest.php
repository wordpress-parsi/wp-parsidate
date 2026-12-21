<?php

namespace WPParsidate\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use ReflectionClass;
use WP_UnitTestCase;
use WPParsidate\App\Core\FixDates;
use WPParsidate\App\Integration\RankMath;
use WPParsidate\Helper\Number;

/**
 * Regression coverage for issue #365.
 *
 * Machine-readable formats (ISO 8601, RFC, Unix timestamps) must stay
 * Gregorian and keep the site timezone, while human display formats keep being
 * converted to Jalali.
 */
class MachineDateFormatTest extends WP_UnitTestCase {

  /**
   * @var FixDates
   */
  private $fixDates;

  /**
   * @var array<string, mixed>
   */
  private $savedHooks = array();

  public function set_up(): void {
    parent::set_up();

    update_option( 'timezone_string', 'Asia/Tehran' );

    // The methods under test do not need the add-on bootstrap.
    $this->fixDates = ( new ReflectionClass( FixDates::class ) )->newInstanceWithoutConstructor();

    $this->addPluginFilter( 'wp_date', 'fixWpDate', 10, 4 );
    $this->addPluginFilter( 'date_i18n', 'fixDateI18n', 10, 4 );
    $this->addPluginFilter( 'get_the_date', 'fixPostDate', 100, 3 );
    $this->addPluginFilter( 'get_the_modified_date', 'fixModifiedDate', 10, 3 );
    $this->addPluginFilter( 'get_comment_date', 'fixCommentDate', 10, 3 );
  }

  public function tear_down(): void {
    foreach ( $this->savedHooks as $hook => $callbacks ) {
      if ( null === $callbacks ) {
        unset( $GLOBALS['wp_filter'][ $hook ] );
      } else {
        $GLOBALS['wp_filter'][ $hook ] = $callbacks;
      }
    }

    parent::tear_down();
  }

  /**
   * Register only the callback under test so the suite does not depend on the
   * locale/settings that normally bootstrap FixDates.
   */
  private function addPluginFilter( string $hook, string $method, int $priority, int $acceptedArgs ): void {
    $this->savedHooks[ $hook ] = $GLOBALS['wp_filter'][ $hook ] ?? null;
    unset( $GLOBALS['wp_filter'][ $hook ] );
    add_filter( $hook, array( $this->fixDates, $method ), $priority, $acceptedArgs );
  }

  /**
   * @return array<string, array{string}>
   */
  public function machine_formats(): array {
    return array(
      'DATE_ATOM'   => array( DATE_ATOM ),
      'DATE_RFC2822' => array( DATE_RFC2822 ),
      'DATE_W3C'    => array( DATE_W3C ),
      'c'           => array( 'c' ),
      'r'           => array( 'r' ),
    );
  }

  /**
   * @dataProvider machine_formats
   */
  public function test_wp_date_keeps_machine_readable_formats( string $format ): void {
    $timezone  = new DateTimeZone( 'Asia/Tehran' );
    $timestamp = ( new DateTimeImmutable( '2026-12-01 23:20:57', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
    $expected  = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $timezone )->format( $format );

    $this->assertSame( $expected, wp_date( $format, $timestamp, $timezone ) );
  }

  public function test_date_i18n_keeps_machine_readable_format(): void {
    $timestamp   = ( new DateTimeImmutable( '2026-12-01 23:20:57', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
    $timezone    = new DateTimeZone( 'Asia/Tehran' );
    // date_i18n() expects the legacy timestamp-with-offset value.
    $withOffset  = $timestamp + $timezone->getOffset( new DateTimeImmutable( '@' . $timestamp ) );

    $this->assertSame( '2026-12-02T02:50:57+03:30', date_i18n( DATE_ATOM, $withOffset ) );
  }

  /**
   * Rank Math builds article:published_time with mysql2date(DATE_ATOM).
   */
  public function test_mysql2date_keeps_machine_readable_format(): void {
    $post = $this->createPost();

    $this->assertSame(
      '2026-12-02T02:50:57+03:30',
      mysql2date( DATE_ATOM, $post->post_date, true )
    );
  }

  public function test_post_date_iso_uses_site_timezone(): void {
    $post = $this->createPost();

    $this->assertSame( '2026-12-02T02:50:57+03:30', get_the_date( 'c', $post ) );
  }

  public function test_post_time_iso_uses_site_timezone(): void {
    $post = $this->createPost();

    $this->assertSame( '2026-12-02T02:50:57+03:30', get_the_time( 'c', $post ) );
  }

  public function test_modified_date_iso_uses_site_timezone(): void {
    $post = $this->createPost();

    $this->assertSame( '2026-12-02T02:50:57+03:30', get_the_modified_date( 'c', $post ) );
  }

  public function test_comment_date_iso_uses_site_timezone(): void {
    $post       = $this->createPost();
    $comment_id = self::factory()->comment->create(
      array(
        'comment_post_ID'  => $post->ID,
        'comment_date'     => '2026-12-02 02:50:57',
        'comment_date_gmt' => '2026-12-01 23:20:57',
        'comment_approved' => 1,
      )
    );

    $this->assertSame( '2026-12-02T02:50:57+03:30', get_comment_date( 'c', get_comment( $comment_id ) ) );
  }

  public function test_comment_time_iso_uses_site_timezone(): void {
    global $comment;

    $post       = $this->createPost();
    $comment_id = self::factory()->comment->create(
      array(
        'comment_post_ID'  => $post->ID,
        'comment_date'     => '2026-12-02 02:50:57',
        'comment_date_gmt' => '2026-12-01 23:20:57',
        'comment_approved' => 1,
      )
    );
    $comment    = get_comment( $comment_id );

    try {
      $this->assertSame( '2026-12-02T02:50:57+03:30', get_comment_time( 'c', false, true, $comment ) );
    } finally {
      $comment = null;
    }
  }

  public function test_human_date_format_still_converts_to_jalali(): void {
    $post = $this->createPost();

    $this->assertSame( '1405-09-11', Number::toEnglish( get_the_date( 'Y-m-d', $post ) ) );
  }

  /**
   * The Rank Math add-on must not reinterpret an already-Gregorian ISO date,
   * otherwise it drops the site timezone and shifts the value by its offset.
   */
  public function test_rank_math_keeps_gregorian_iso_date(): void {
    $addon = ( new ReflectionClass( RankMath::class ) )->newInstanceWithoutConstructor();

    $this->assertSame( '2026-12-02T02:50:57+03:30', $addon->convert_date_time( '2026-12-02T02:50:57+03:30' ) );
  }

  /**
   * Legacy Jalali values still need to be handed to Rank Math as Gregorian.
   */
  public function test_rank_math_converts_jalali_date(): void {
    $addon = ( new ReflectionClass( RankMath::class ) )->newInstanceWithoutConstructor();

    $this->assertStringStartsWith( '2026-12-02T02:50:57', $addon->convert_date_time( '1405-09-11T02:50:57' ) );
  }

  private function createPost(): \WP_Post {
    $post_id = self::factory()->post->create(
      array(
        'post_status'       => 'publish',
        'post_date'         => '2026-12-02 02:50:57',
        'post_date_gmt'     => '2026-12-01 23:20:57',
        'post_modified'     => '2026-12-02 02:50:57',
        'post_modified_gmt' => '2026-12-01 23:20:57',
      )
    );

    return get_post( $post_id );
  }
}
