<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_api_guard\Kernel;

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\RoleInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests that JSON:API gives strangers no way to accounts.
 *
 * @group saho_api_guard
 */
final class JsonApiPrivateDataGuardTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'file',
    'node',
    'serialization',
    'jsonapi',
    'saho_api_guard',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('user', ['users_data']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user', 'filter', 'node', 'saho_api_guard']);
    Role::load(RoleInterface::ANONYMOUS_ID)->grantPermission('access content')->save();
    Role::load(RoleInterface::AUTHENTICATED_ID)->grantPermission('access content')->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $author = User::create(['name' => 'editor', 'mail' => 'editor@example.com', 'status' => 1]);
    $author->save();
    Node::create(['type' => 'article', 'title' => 'Published page', 'uid' => $author->id(), 'status' => 1])->save();
    // The first account may do everything, so sign in with another one.
    $importer = User::create(['name' => 'importer', 'status' => 1]);
    $importer->save();
    $this->container->get('current_user')->setAccount($importer);
  }

  /**
   * Visitors who are not signed in get nothing.
   */
  public function testVisitorsAreRefused(): void {
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    foreach (['/jsonapi', '/jsonapi/node/article', '/jsonapi/user/user', '/jsonapi/node/article?filter[title]=x'] as $path) {
      [$status, $body] = $this->get($path);
      $this->assertSame(403, $status, $path);
      $this->assertStringNotContainsString('Published page', $body, $path);
    }
  }

  /**
   * Requests an address and returns the status code and body.
   */
  private function get(string $path): array {
    $response = $this->container->get('http_kernel')->handle(Request::create($path));
    return [$response->getStatusCode(), (string) $response->getContent()];
  }

  /**
   * Content is still served, and never with the name of its author.
   */
  public function testContentIsServed(): void {
    [$status, $body] = $this->get('/jsonapi/node/article');
    $this->assertSame(200, $status);
    $this->assertStringContainsString('Published page', $body);
    $this->assertStringNotContainsString('editor', $body);
    $query = 'filter[t][condition][path]=title&filter[t][condition][operator]=CONTAINS&filter[t][condition][value]=page&sort=-created&page[limit]=1';
    $this->assertSame(200, $this->get('/jsonapi/node/article?' . $query)[0]);
  }

  /**
   * Accounts and roles have no address.
   */
  public function testAccountsAreNotServed(): void {
    $this->assertSame(404, $this->get('/jsonapi/user/user')[0]);
    $this->assertSame(404, $this->get('/jsonapi/user_role/user_role')[0]);
    $this->assertSame(404, $this->get('/jsonapi/user/user?filter[name]=editor')[0]);
    $uuid = Node::load(1)->uuid();
    $this->assertSame(404, $this->get("/jsonapi/node/article/$uuid/uid")[0]);
    $this->assertSame(404, $this->get("/jsonapi/node/article/$uuid/relationships/uid")[0]);
  }

  /**
   * Content can't be filtered, sorted or extended by fields of its author.
   */
  public function testContentCannotReachAccounts(): void {
    $queries = [
      'filter[uid.name]=editor',
      'filter[uid.mail][operator]=STARTS_WITH&filter[uid.mail][value]=ed',
      'filter[uid.meta.drupal_internal__target_id.entity.pass][operator]=STARTS_WITH&filter[uid.meta.drupal_internal__target_id.entity.pass][value]=a',
      'filter[revision_uid.name]=editor',
      'filter[a][condition][path]=uid.name&filter[a][condition][value]=editor',
      'filter[a][condition][path]=UID.entity:user.mail&filter[a][condition][value]=x',
      'filter[uid.target_id.entity.mail]=x',
      'sort=title,-uid.name',
      'sort[a][path]=uid.name',
      'include=type,uid',
    ];
    foreach ($queries as $query) {
      // Other checks refuse some of these too, so look for our own message.
      [$status, $body] = $this->get('/jsonapi/node/article?' . $query);
      $this->assertSame(400, $status, $query);
      $this->assertStringContainsString('Fields of accounts are not available.', $body, $query);
    }
  }

}
