<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_api_guard\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;

/**
 * Keeps accounts without a staff role limited to reading and commenting.
 *
 * Every role inherits these permissions, so anything added here also reaches
 * accounts of people outside SAHO. Grant it to a staff role instead.
 *
 * @group saho_api_guard
 */
final class OrdinaryAccountTest extends UnitTestCase {

  /**
   * An ordinary account has only the permissions listed here.
   */
  public function testOrdinaryAccountPermissions(): void {
    $role = Yaml::decode(file_get_contents(dirname(DRUPAL_ROOT) . '/config/sync/user.role.authenticated.yml'));

    $this->assertSame([
      'access comments',
      'access content',
      'access timeline',
      'access toolbar',
      'opt-in or out of google analytics tracking',
      'post comments',
      'use timeline api',
      'view media',
    ], $role['permissions']);
  }

}
