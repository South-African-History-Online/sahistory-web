<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_tools\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\views\Entity\View;
use Drupal\views\Plugin\views\display\Feed;

/**
 * SAHO staff are never named as authors.
 *
 * @group saho_tools
 */
final class StaffNamesTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'views',
    'saho_refs',
    'saho_tools',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'filter', 'node', 'user']);
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    foreach (['field_article_author', 'field_article_editors'] as $name) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'node', 'type' => 'string_long'])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'article'])->save();
    }
  }

  /**
   * Citations, search data and the feed name SAHO only.
   */
  public function testStaffNamesAreNotPublished(): void {
    $account = $this->createUser(['access content'], 'staffaccount');
    $this->setCurrentUser($account);
    $node = Node::create([
      'type' => 'article',
      'title' => 'Test article',
      'uid' => $account->id(),
      'status' => 1,
      'promote' => 1,
      'field_article_author' => 'Staff Writer',
      'field_article_editors' => 'Staff Editor',
    ]);
    $node->save();

    $citations = $this->container->get('saho_tools.citation_service')->generateCitations($node);
    $schema = $this->container->get('saho_tools.schema_builder.article')->build($node);
    $this->assertSame('South African History Online', $schema['author']['name']);

    $config = Yaml::decode(file_get_contents($this->root . '/../config/sync/views.view.frontpage.yml'));
    View::create($config)->save();
    $feed = (string) Feed::buildResponse('frontpage', 'feed_1')->getContent();
    $this->assertStringContainsString('<dc:creator>South African History Online</dc:creator>', $feed);

    // The description is rendered by the theme, which this test does not load.
    $output = json_encode([$citations, $schema]) . preg_replace('#<description>.*?</description>#s', '', $feed);
    $this->assertStringContainsString('Test article', $output);
    foreach (['Staff Writer', 'Staff Editor', 'staffaccount'] as $name) {
      $this->assertStringNotContainsString($name, $output);
    }
  }

}
