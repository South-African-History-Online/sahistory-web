<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_timeline_dates\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\saho_timeline_dates\Service\DateRestorer;
use Drupal\user\Entity\User;

/**
 * Tests restoring lost event dates.
 *
 * @group saho_timeline_dates
 */
final class DateRestorerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'node',
    'datetime',
    'options',
    'saho_timeline',
    'saho_timeline_dates',
  ];

  /**
   * The service under test.
   */
  protected DateRestorer $restorer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('saho_timeline_dates', ['saho_timeline_dates_log']);
    FieldStorageConfig::create([
      'field_name' => 'field_event_date',
      'entity_type' => 'node',
      'type' => 'datetime',
      'settings' => ['datetime_type' => 'date'],
    ])->save();
    foreach (['event', 'article'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
      FieldConfig::create([
        'field_name' => 'field_event_date',
        'entity_type' => 'node',
        'bundle' => $type,
      ])->save();
    }
    User::create(['uid' => 1, 'name' => 'site'])->save();
    User::create(['uid' => 7, 'name' => 'editor'])->save();
    $this->restorer = $this->container->get('saho_timeline_dates.restorer');
  }

  /**
   * Creates a node that was last updated long ago.
   */
  private function createNode(string $type = 'event', ?string $date = NULL): int {
    $node = Node::create([
      'type' => $type,
      'title' => 'Test',
      'changed' => 1000,
      'uid' => 7,
      'revision_uid' => 7,
      'field_event_date' => $date,
    ]);
    $node->save();
    return (int) $node->id();
  }

  /**
   * Only the empty dates of events are filled, and only with real dates.
   */
  public function testRestore(): void {
    $empty = $this->createNode();
    $dated = $this->createNode('event', '1960-03-21');
    $article = $this->createNode('article');
    $invalid = $this->createNode();
    $dates = [
      $empty => '1948-09-04',
      $dated => '1961-01-01',
      $article => '1961-01-01',
      $invalid => '1961-02-30',
      999 => '1961-01-01',
    ];
    $expected = ['restored' => 1, 'has_date' => 1, 'not_an_event' => 2, 'invalid_date' => 1];
    $revision = Node::load($empty)->getRevisionId();

    $this->assertSame($expected, $this->restorer->restore($dates, 'a'));
    $this->assertTrue(Node::load($empty)->get('field_event_date')->isEmpty());

    $this->assertSame($expected, $this->restorer->restore($dates, 'a', FALSE));
    $node = Node::load($empty);
    $this->assertSame('1948-09-04', $node->get('field_event_date')->value);
    $this->assertSame(1000, (int) $node->getChangedTime());
    $this->assertGreaterThan($revision, $node->getRevisionId());
    $this->assertSame(1, (int) $node->getRevisionUserId());
    $this->assertSame(7, (int) $node->getOwnerId());
    $this->assertSame('1960-03-21', Node::load($dated)->get('field_event_date')->value);
    $this->assertTrue(Node::load($article)->get('field_event_date')->isEmpty());
    $this->assertTrue(Node::load($invalid)->get('field_event_date')->isEmpty());
  }

  /**
   * Lists that visitors rebuild during a run are refreshed again.
   */
  public function testListsAreRefreshedForEveryEvent(): void {
    $dates = [
      $this->createNode() => '1948-09-04',
      $this->createNode() => '1948-09-05',
      $this->createNode() => '1948-09-06',
    ];
    $count = fn(): int => (int) $this->container->get('database')
      ->query("SELECT invalidations FROM {cachetags} WHERE tag = 'node_list:event'")
      ->fetchField();
    $before = $count();
    $this->restorer->restore($dates, 'a', FALSE);
    $this->assertSame($before + 3, $count());
  }

  /**
   * A run with a limit is continued by the next run.
   */
  public function testLimit(): void {
    $dates = [
      $this->createNode() => '1948-09-04',
      $this->createNode() => '1948-09-05',
      $this->createNode() => '1948-09-06',
    ];
    $this->assertSame(2, $this->restorer->restore($dates, 'a', FALSE, 2)['restored']);
    $stats = $this->restorer->restore($dates, 'b', FALSE, 2);
    $this->assertSame([1, 2], [$stats['restored'], $stats['has_date']]);
  }

  /**
   * Undo empties the dates of one run, but keeps what an editor changed.
   */
  public function testUndo(): void {
    $first = $this->createNode();
    $edited = $this->createNode();
    $other = $this->createNode();
    $this->restorer->restore([$first => '1948-09-04', $edited => '1948-09-05'], 'a', FALSE);
    $this->restorer->restore([$other => '1948-09-06'], 'b', FALSE);
    Node::load($edited)->set('field_event_date', '1949-09-05')->save();

    $expected = ['undone' => 1, 'changed_since' => 1, 'missing' => 0];
    $this->assertSame($expected, $this->restorer->undo('a'));
    $this->assertSame('1948-09-04', Node::load($first)->get('field_event_date')->value);

    $this->assertSame($expected, $this->restorer->undo('a', FALSE));
    $this->assertTrue(Node::load($first)->get('field_event_date')->isEmpty());
    $this->assertSame(1000, (int) Node::load($first)->getChangedTime());
    $this->assertSame('1949-09-05', Node::load($edited)->get('field_event_date')->value);
    $this->assertSame('1948-09-06', Node::load($other)->get('field_event_date')->value);
    $this->assertSame(1, $this->restorer->restore([$first => '1948-09-04'], 'c', FALSE)['restored']);
  }

}
