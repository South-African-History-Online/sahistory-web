<?php

declare(strict_types=1);

namespace Drupal\Tests\tdih\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\tdih\Service\NodeFetcher;

/**
 * Tests which events are found close to a date.
 *
 * @group tdih
 */
final class EventsAroundTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'node', 'field', 'datetime'];

  /**
   * The nearest published events on both sides, oldest first.
   */
  public function testLoadEventsAround(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    NodeType::create(['type' => 'event', 'name' => 'Event'])->save();
    // The query only looks for a value, so a string stands in for the image.
    foreach (['field_event_date' => 'datetime', 'field_event_image' => 'string'] as $name => $type) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
        'settings' => $type === 'datetime' ? ['datetime_type' => 'date'] : [],
      ])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'event'])->save();
    }
    $dates = [
      '1976-05-16',
      '1976-05-17',
      '1976-06-14',
      '1976-06-15',
      '1976-06-16',
      '1976-06-17',
      '1976-07-16',
      '1976-07-17',
    ];
    foreach ($dates as $date) {
      Node::create([
        'type' => 'event',
        'title' => $date,
        'status' => 1,
        'field_event_date' => $date,
        'field_event_image' => $date === '1976-05-17' ? 'x' : NULL,
      ])->save();
    }
    Node::create(['type' => 'event', 'title' => 'Unpublished', 'status' => 0, 'field_event_date' => '1976-06-18'])->save();

    $fetcher = new NodeFetcher(
      $this->container->get('entity_type.manager'),
      $this->container->get('database'),
      $this->container->get('cache.default'),
      $this->container->get('datetime.time'),
    );
    $titles = fn(...$arguments): array => array_values(array_map(fn($node) => $node->label(), $fetcher->loadEventsAround(...$arguments)));
    $this->assertSame(['1976-05-17', '1976-06-14', '1976-06-15', '1976-06-17', '1976-07-16'], $titles('1976-06-16', 30, 3));
    $this->assertSame(['1976-06-15', '1976-06-17'], $titles('1976-06-16', 30, 1));
    $this->assertSame(['1976-05-17'], $titles('1976-06-16', 30, 3, TRUE));
    $this->assertSame([], $titles('1900-01-01', 30, 3));
    $this->assertSame([], $titles('', 30, 3));
    $this->assertSame([], $titles('1976-02-31', 30, 3));
  }

}
