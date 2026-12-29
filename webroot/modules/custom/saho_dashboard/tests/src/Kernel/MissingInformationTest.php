<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_dashboard\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\saho_dashboard\Service\MissingInformation;

/**
 * Tests which events the list of missing information contains.
 *
 * @group saho_dashboard
 */
final class MissingInformationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'node', 'field', 'text', 'filter'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    foreach (['event', 'article'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
    }
    // The checks only look for a value, so text fields stand in for all.
    foreach (['body', 'field_event_date', 'field_event_image', 'field_tdih_image', 'field_ref_str'] as $name) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'node', 'type' => 'text_long'])->save();
      foreach (['event', 'article'] as $type) {
        FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => $type])->save();
      }
    }
    $this->container->get('database')->schema()->createTable('saho_node_counter', [
      'fields' => [
        'nid' => ['type' => 'int', 'not null' => TRUE],
        'totalcount' => ['type' => 'int', 'not null' => TRUE],
      ],
    ]);
  }

  /**
   * Creates a node with the given fields.
   */
  private function node(string $title, array $fields, string $type = 'event', int $status = 1): void {
    Node::create(['type' => $type, 'title' => $title, 'status' => $status] + $fields)->save();
  }

  /**
   * Each check finds the published events that miss that thing.
   */
  public function testQuery(): void {
    $full = ['body' => '<p>Text</p>', 'field_event_date' => 'x', 'field_event_image' => 'x', 'field_ref_str' => 'x'];
    $this->node('Full', $full);
    $this->node('Other image', ['field_event_image' => NULL, 'field_tdih_image' => 'x'] + $full);
    $this->node('No date', ['field_event_date' => NULL] + $full);
    $this->node('Blank text', ['body' => '<p>&nbsp;</p>'] + $full);
    $this->node('100% title', ['field_event_date' => 'x']);
    $this->node('Article', [], 'article');
    $this->node('Unpublished', [], 'event', 0);

    $missing = new MissingInformation($this->container->get('database'));
    $titles = fn(array $names, string $title = ''): array => array_column($missing->query($names, $title)->orderBy('n.nid')->execute()->fetchAll(), 'title');
    $this->assertSame(['No date'], $titles(['date']));
    $this->assertSame(['Blank text', '100% title'], $titles(['text']));
    $this->assertSame(['100% title'], $titles(['image']));
    $this->assertSame(['100% title'], $titles(['references']));
    $this->assertSame(['100% title'], $titles(['text', 'image', 'references']));
    $this->assertSame(['100% title'], $titles(['text'], '0% t'));
    $this->assertSame([], $titles(['text'], '1%0'));
    $this->assertSame(2, $missing->count('text'));
  }

}
