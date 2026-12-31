<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_commerce\Unit;

use CommerceGuys\Intl\Formatter\CurrencyFormatterInterface;
use Drupal\saho_commerce\RandFormatter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how amounts in rand are written.
 */
#[Group('saho_commerce')]
class RandFormatterTest extends UnitTestCase {

  /**
   * Tests the written amount.
   */
  #[DataProvider('amounts')]
  public function testFormat(string $number, string $expected): void {
    $formatter = new RandFormatter($this->createStub(CurrencyFormatterInterface::class));
    $this->assertSame($expected, $formatter->format($number, 'ZAR'));
  }

  /**
   * Amounts and how they read.
   */
  public static function amounts(): array {
    return [
      ['500.000000', 'R500'],
      ['59.95', 'R59.95'],
      ['59.5', 'R59.50'],
      ['1000', 'R1,000'],
      ['1000000.00', 'R1,000,000'],
      ['0', 'R0'],
      ['-100', '-R100'],
    ];
  }

  /**
   * Tests that other currencies and bare numbers stay with Commerce.
   */
  public function testOthers(): void {
    $inner = $this->createMock(CurrencyFormatterInterface::class);
    $inner->expects($this->exactly(2))->method('format')->willReturn('inner');
    $formatter = new RandFormatter($inner);
    $this->assertSame('inner', $formatter->format('5', 'USD'));
    $this->assertSame('inner', $formatter->format('5', 'ZAR', ['currency_display' => 'none']));
  }

}
