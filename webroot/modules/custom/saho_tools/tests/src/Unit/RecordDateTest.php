<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_tools\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers the date display helper of the saho theme.
 *
 * @group saho_tools
 */
final class RecordDateTest extends UnitTestCase {

  /**
   * Stored dates are shown in readable form, unknown parts left out.
   */
  #[DataProvider('dates')]
  public function testRecordDate(string $stored, string $shown): void {
    require_once DRUPAL_ROOT . '/themes/custom/saho/saho.theme';
    $this->assertSame($shown, _saho_record_date($stored));
  }

  /**
   * Stored value and expected display.
   */
  public static function dates(): array {
    return [
      'full' => ['2011-04-06T00:00:00', '6 April 2011'],
      'no day' => ['1993-12-00', 'December 1993'],
      'no month' => ['1993-00-00', '1993'],
      'no year' => ['0000-08-09', '9 August'],
      'no year, leap day' => ['0000-02-29', '29 February'],
      'only month' => ['0000-08-00', 'August'],
      'nothing known' => ['0000-00-00', ''],
      'not a date' => ['0000-02-31', '0000-02-31'],
      'free text' => ['circa 1918', 'circa 1918'],
    ];
  }

}
