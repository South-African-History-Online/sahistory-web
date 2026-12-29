<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_timeline_dates\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\saho_timeline_dates\Service\EventRestorer;
use Drupal\user\Entity\User;

/**
 * Tests restoring cut-off event titles and lost event fields.
 *
 * @group saho_timeline_dates
 */
final class EventRestorerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'text',
    'text_with_summary',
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
  protected EventRestorer $restorer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    if (!FieldStorageConfig::loadByName('node', 'body')) {
      FieldStorageConfig::create([
        'field_name' => 'body',
        'entity_type' => 'node',
        'type' => 'text_with_summary',
      ])->save();
    }
    foreach (['field_event_image' => 'image', 'field_node_image_caption' => 'text'] as $name => $type) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'node', 'type' => $type])->save();
    }
    foreach (['event', 'article'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
      if (!FieldConfig::loadByName('node', $type, 'body')) {
        FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => $type])->save();
      }
    }
    foreach (['field_event_image', 'field_node_image_caption'] as $name) {
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'event'])->save();
    }
    User::create(['uid' => 1, 'name' => 'site'])->save();
    User::create(['uid' => 7, 'name' => 'editor'])->save();
    $this->restorer = $this->container->get('saho_timeline_dates.event_restorer');
  }

  /**
   * Creates a node that was last updated long ago.
   */
  private function createNode(string $title = 'The King is bo', string $body = '', string $type = 'event'): int {
    $node = Node::create([
      'type' => $type,
      'title' => $title,
      'body' => $body === '' ? NULL : ['value' => $body],
      'changed' => 1000,
      'uid' => 7,
      'revision_uid' => 7,
    ]);
    $node->save();
    return (int) $node->id();
  }

  /**
   * Only untouched events without text are changed.
   */
  public function testRestore(): void {
    $row = [
      'was' => 'The King is bo',
      'title' => 'The King is born.',
      'fields' => ['body' => [['value' => '<p>The King is born. More.</p>', 'format' => 'full_html']]],
    ];
    $cut = $this->createNode();
    $written = $this->createNode('The King is bo', 'New text');
    $renamed = $this->createNode('A better title');
    $full = $this->createNode('The King is born.');
    $article = $this->createNode('The King is bo', '', 'article');
    $rows = [
      $cut => $row,
      $written => $row,
      $renamed => $row,
      $full => ['fields' => []] + $row,
      $article => $row,
    ];
    $expected = [
      'restored' => 1,
      'nothing_to_do' => 2,
      'title_changed_since' => 1,
      'other_type' => 1,
      'title' => 1,
      'body' => 1,
    ];

    $this->assertEquals($expected, $this->restorer->restore($rows, 'a'));
    $this->assertSame('The King is bo', Node::load($cut)->label());

    $this->assertEquals($expected, $this->restorer->restore($rows, 'a', FALSE));
    $node = Node::load($cut);
    $this->assertSame('The King is born.', $node->label());
    $this->assertSame($row['fields']['body'][0]['value'], $node->get('body')->value);
    $this->assertSame('full_html', $node->get('body')->getValue()[0]['format']);
    $this->assertSame(1000, (int) $node->getChangedTime());
    $this->assertSame(1, (int) $node->getRevisionUserId());
    $this->assertSame(7, (int) $node->getOwnerId());
    $this->assertSame('New text', Node::load($written)->get('body')->value);
    $this->assertSame('A better title', Node::load($renamed)->label());
    $this->assertSame('The King is bo', Node::load($article)->label());
    $this->assertSame(0, $this->restorer->restore($rows, 'b', FALSE)['restored']);
  }

  /**
   * A caption only returns to the picture it was written for.
   */
  public function testCaption(): void {
    $files = [];
    foreach (['old', 'new'] as $name) {
      $file = File::create(['uri' => "public://$name.jpg", 'uid' => 1]);
      $file->save();
      $files[$name] = (int) $file->id();
    }
    $rows = $nids = [];
    foreach ($files as $name => $fid) {
      $nids[$name] = $this->createNode();
      Node::load($nids[$name])->set('field_event_image', $fid)->save();
      $rows[$nids[$name]] = [
        'was' => 'The King is bo',
        'title' => 'The King is bo',
        'fields' => ['field_node_image_caption' => [['value' => 'The King', 'format' => 'plain_text']]],
        'caption_image' => $files['old'],
      ];
    }
    $this->restorer->restore($rows, 'a', FALSE);
    $this->assertSame('The King', Node::load($nids['old'])->get('field_node_image_caption')->value);
    $this->assertTrue(Node::load($nids['new'])->get('field_node_image_caption')->isEmpty());
  }

  /**
   * Other content types are restored when the list names the type.
   */
  public function testOtherType(): void {
    $empty = $this->createNode('Apartheid', '', 'article');
    $written = $this->createNode('Apartheid', 'New text', 'article');
    $event = $this->createNode('Apartheid');
    $row = [
      'type' => 'article',
      'was' => 'Apartheid',
      'title' => 'Apartheid',
      'fields' => ['body' => [['value' => '<p>Old text.</p>', 'format' => 'full_html']]],
    ];
    $stats = $this->restorer->restore([$empty => $row, $written => $row, $event => $row], 'pages-1', FALSE);
    $this->assertSame([1, 1, 1], [$stats['restored'], $stats['nothing_to_do'], $stats['other_type']]);
    $this->assertSame('<p>Old text.</p>', Node::load($empty)->get('body')->value);
    $this->assertSame('New text', Node::load($written)->get('body')->value);
    $this->assertSame(1000, (int) Node::load($empty)->getChangedTime());
    $this->assertSame('Restored lost parts of the page from the previous site (pages-1).', Node::load($empty)->getRevisionLogMessage());
    $this->restorer->undo('pages-1', FALSE);
    $this->assertTrue(Node::load($empty)->get('body')->isEmpty());
  }

  /**
   * Files are found by their place on disk, with or without a record.
   */
  public function testFiles(): void {
    foreach (['known', 'unknown'] as $name) {
      file_put_contents("public://$name.jpg", $name);
    }
    $known = File::create(['uri' => 'public://known.jpg', 'uid' => 7, 'status' => 1]);
    $known->save();
    $rows = [];
    foreach (['public://known.jpg', 'public://unknown.jpg', 'public://gone.jpg', 'https://example.com/a.jpg'] as $uri) {
      $rows[$this->createNode('The King')] = [
        'was' => 'The King',
        'title' => 'The King',
        'fields' => ['field_event_image' => [['uri' => $uri, 'alt' => 'King']]],
      ];
    }
    $expected = ['restored' => 2, 'nothing_to_do' => 2, 'file_missing' => 2, 'field_event_image' => 2];
    $this->assertEquals($expected, array_intersect_key($this->restorer->restore($rows, 'a'), $expected));
    $this->assertCount(1, File::loadMultiple());
    $this->assertEquals($expected, array_intersect_key($this->restorer->restore($rows, 'a', FALSE), $expected));
    $nodes = array_values(Node::loadMultiple(array_keys($rows)));
    $this->assertEquals($known->id(), $nodes[0]->get('field_event_image')->target_id);
    $made = File::load($nodes[1]->get('field_event_image')->target_id);
    $image = $nodes[1]->get('field_event_image')->getValue()[0];
    $this->assertSame(['public://unknown.jpg', TRUE], [$made->getFileUri(), $made->isPermanent()]);
    $this->assertSame('King', $image['alt']);
    $this->assertTrue($nodes[2]->get('field_event_image')->isEmpty());
    $this->assertTrue($nodes[3]->get('field_event_image')->isEmpty());
  }

  /**
   * A list with corrected wording says so in the revision, and can be undone.
   */
  public function testWording(): void {
    $nid = $this->createNode();
    $row = ['was' => 'The King is bo', 'title' => 'The Queen is born.', 'fields' => []];
    $this->restorer->restore([$nid => $row], 'wording-1', FALSE);
    $this->assertSame('The Queen is born.', Node::load($nid)->label());
    $this->assertSame('Corrected old wording in the title (wording-1).', Node::load($nid)->getRevisionLogMessage());
    $this->assertSame(['undone' => 1, 'changed_since' => 0], $this->restorer->undo('wording-1', FALSE));
    $this->assertSame('The King is bo', Node::load($nid)->label());
  }

  /**
   * Undo takes back one run, but keeps what an editor changed.
   */
  public function testUndo(): void {
    $row = [
      'was' => 'The King is bo',
      'title' => 'The King is born.',
      'fields' => ['body' => [['value' => '<p>More.</p>', 'format' => 'full_html']]],
    ];
    $first = $this->createNode();
    $edited = $this->createNode();
    $resaved = $this->createNode();
    $other = $this->createNode();
    $this->restorer->restore([$first => $row, $edited => $row, $resaved => $row], 'a', FALSE);
    $this->restorer->restore([$other => $row], 'b', FALSE);
    Node::load($edited)->set('body', 'Edited')->save();
    $node = Node::load($resaved);
    $node->setNewRevision();
    $node->setRevisionLogMessage('Something else');
    $node->save();

    $expected = ['undone' => 2, 'changed_since' => 1];
    $this->assertSame($expected, $this->restorer->undo('a'));
    $this->assertSame('The King is born.', Node::load($first)->label());

    $this->assertSame($expected, $this->restorer->undo('a', FALSE));
    foreach ([$first, $resaved] as $nid) {
      $this->assertSame('The King is bo', Node::load($nid)->label());
      $this->assertTrue(Node::load($nid)->get('body')->isEmpty());
    }
    $this->assertSame('Edited', Node::load($edited)->get('body')->value);
    $this->assertSame('The King is born.', Node::load($other)->label());
    $this->assertSame(1, $this->restorer->restore([$first => $row], 'c', FALSE)['restored']);
  }

}
