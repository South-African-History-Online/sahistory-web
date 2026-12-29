<?php

declare(strict_types=1);

namespace Drupal\Tests\tdih\Unit\Plugin\Block;

use Drupal\tdih\Plugin\Block\TdihInteractiveBlock;
use Drupal\Tests\UnitTestCase;

/**
 * Tests which events of a busy day are shown in full.
 *
 * @group tdih
 */
final class TdihInteractiveBlockHighlightsTest extends UnitTestCase {

  /**
   * Makes a day of events, one per year from 1901.
   */
  private function day(int $count, array $images = [], array $bodies = []): array {
    $events = [];
    for ($i = 1; $i <= $count; $i++) {
      $events[] = [
        'id' => $i,
        'event_date' => $i,
        'image' => in_array($i, $images) ? 'x.jpg' : '',
        'body' => in_array($i, $bodies) ? 'Text' : '',
      ];
    }
    return $events;
  }

  /**
   * Quiet days are complete, busy days show every event with a picture.
   */
  public function testHighlights(): void {
    $ids = fn(array $events) => array_column(TdihInteractiveBlock::highlights($events), 'id');
    $this->assertSame([], $ids([]));
    $this->assertSame(range(1, 10), $ids($this->day(10)));
    $this->assertSame([1, 2, 3, 4, 5], $ids($this->day(11)));
    $this->assertSame([1, 2, 7, 15, 20], $ids($this->day(20, [15], [7, 20])));
    $this->assertSame([2, 4, 6, 8, 10, 12, 14, 16, 18], $ids($this->day(20, [2, 4, 6, 8, 10, 12, 14, 16, 18])));
  }

}
