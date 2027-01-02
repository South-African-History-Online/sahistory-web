<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_utils\Unit\Analytics;

use Drupal\saho_utils\Analytics\TagGate;
use Drupal\Tests\UnitTestCase;

/**
 * Tests where the Analytics tag may load.
 *
 * @group saho_utils
 * @coversDefaultClass \Drupal\saho_utils\Analytics\TagGate
 */
final class TagGateTest extends UnitTestCase {

  /**
   * @covers ::allows
   * @dataProvider requests
   */
  public function testAllows(string $host, ?int $status, bool $expected): void {
    $this->assertSame($expected, TagGate::allows($host, $status));
  }

  /**
   * Hosts and statuses with the expected decision.
   */
  public static function requests(): array {
    return [
      'production page' => ['sahistory.org.za', NULL, TRUE],
      'www before its redirect' => ['WWW.sahistory.org.za', NULL, TRUE],
      'not found' => ['sahistory.org.za', 404, FALSE],
      'access denied' => ['sahistory.org.za', 403, FALSE],
      'dev' => ['dev.sahistory.org.za', NULL, FALSE],
      'staging' => ['staging.sahistory.org.za', NULL, FALSE],
      'ftp' => ['ftp.sahistory.org.za', NULL, FALSE],
      'shop' => ['shop.sahistory.org.za', NULL, FALSE],
      'local' => ['sahistory-web.ddev.site', NULL, FALSE],
    ];
  }

  /**
   * @covers ::strip
   */
  public function testStripRemovesOnlyAnalytics(): void {
    $page = [
      '#attached' => [
        'html_head' => [
          [['#tag' => 'style'], 'critical-css'],
          [['#tag' => 'script'], 'google_analytics_tracking_file'],
          [['#tag' => 'script'], 'google_analytics_tracking_script'],
        ],
        'library' => ['saho/global', 'google_analytics/google_analytics'],
        'drupalSettings' => ['google_analytics' => ['account' => 'G-X'], 'saho' => []],
      ],
    ];
    TagGate::strip($page);
    $this->assertSame([[['#tag' => 'style'], 'critical-css']], $page['#attached']['html_head']);
    $this->assertSame(['saho/global'], $page['#attached']['library']);
    $this->assertSame(['saho' => []], $page['#attached']['drupalSettings']);
  }

}
