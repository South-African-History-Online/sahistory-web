<?php

namespace Drupal\Tests\saho_donate\Unit;

use Drupal\Core\Site\Settings;
use Drupal\saho_donate\Controller\DonateController;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests which addresses may send payment notifications.
 */
#[Group('saho_donate')]
class PayfastAddressTest extends UnitTestCase {

  /**
   * PayFast's own addresses pass, neighbouring ones do not.
   */
  #[DataProvider('addresses')]
  public function testAddress(string $ip, bool $expected): void {
    new Settings([]);
    $controller = (new \ReflectionClass(DonateController::class))->newInstanceWithoutConstructor();
    $method = new \ReflectionMethod($controller, 'isValidPayfastIp');
    $this->assertSame($expected, $method->invoke($controller, $ip));
  }

  /**
   * Addresses and whether they belong to PayFast.
   */
  public static function addresses(): array {
    return [
      ['102.216.36.1', TRUE],
      ['102.216.36.15', TRUE],
      ['102.216.36.16', FALSE],
      ['102.216.36.140', TRUE],
      ['102.216.36.144', FALSE],
      ['197.97.145.158', TRUE],
      ['41.74.179.218', TRUE],
      ['41.74.179.224', FALSE],
      ['144.126.193.139', TRUE],
      ['13.245.74.88', TRUE],
      ['13.245.74.89', FALSE],
      ['', FALSE],
    ];
  }

}
