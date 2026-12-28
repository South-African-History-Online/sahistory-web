<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_tools\Unit;

use Drupal\saho_tools\SearchDescription;
use Drupal\Tests\UnitTestCase;

/**
 * @coversDefaultClass \Drupal\saho_tools\SearchDescription
 * @group saho_tools
 */
final class SearchDescriptionTest extends UnitTestCase {

  private const TEXT = 'The Songhai empire was one of the largest in West Africa.';

  /**
   * @covers ::skipOpening
   * @dataProvider bodies
   */
  public function testSkipOpening(string $html, ?string $expected): void {
    $this->assertSame($expected, SearchDescription::skipOpening($html));
  }

  /**
   * Bodies as editors write them.
   */
  public static function bodies(): array {
    $text = '<p>' . self::TEXT . '</p>';
    return [
      'starts well' => [$text, NULL],
      'heading' => ['<p><strong>Introduction</strong></p>' . $text, self::TEXT],
      'caption' => ['<p>A map of the empire in 1500 <a href="#">Image Source</a></p>' . $text, self::TEXT],
      'caption, source and heading apart' => [
        '<p>A map of the empire in the year 1500</p><p>Image source</p><h2>Origins</h2>' . $text,
        self::TEXT,
      ],
      'caption later in the text' => [
        $text . '<p>' . str_repeat('More text. ', 40) . '</p><p>A map. Image source</p>',
        NULL,
      ],
      'date in a timeline' => ['<h3>2000</h3>' . $text, NULL],
      'only a heading' => ['<p>Introduction</p>', NULL],
      'empty' => ['', NULL],
    ];
  }

}
