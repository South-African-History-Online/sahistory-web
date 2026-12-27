<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_tools\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;

/**
 * Guards what search engines are told about the site.
 *
 * @group saho_tools
 */
final class CrawlerSettingsTest extends UnitTestCase {

  /**
   * Reads one configuration file from the project.
   */
  private function config(string $name): array {
    return Yaml::decode(file_get_contents(dirname(DRUPAL_ROOT) . "/config/sync/$name.yml"));
  }

  /**
   * The sitemap is built by cron, which does not know the site's address.
   */
  public function testSitemapUsesTheRealAddress(): void {
    $this->assertSame('https://sahistory.org.za', $this->config('simple_sitemap.settings')['base_url']);
  }

  /**
   * A crawler with its own group ignores every rule in the general group.
   */
  public function testOneRobotsGroupForEveryone(): void {
    $robots = str_replace("\r", '', $this->config('robotstxt.settings')['content']);
    preg_match_all('/^User-agent:.*$/mi', $robots, $groups);

    $this->assertSame(['User-agent: *'], $groups[0]);
    $this->assertStringContainsString("\nDisallow: /classroom?\nDisallow: /*/classroom?\n", $robots);
  }

}
