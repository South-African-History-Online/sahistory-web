<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_commerce\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\saho_commerce\Plugin\ImageEffect\ShareCard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\NullLogger;

/**
 * Tests the picture of a shared link.
 */
#[Group('saho_commerce')]
#[RunTestsInSeparateProcesses]
class ShareCardTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'image'];

  /**
   * The whole cover is on the card, centred, and a small one is not blown up.
   */
  #[DataProvider('covers')]
  public function testCard(int $width, int $height, int $left, int $top): void {
    $cover = imagecreatetruecolor($width, $height);
    imagefill($cover, 0, 0, imagecolorallocate($cover, 200, 0, 0));
    imagepng($cover, 'public://cover.png');

    $image = $this->container->get('image.factory')->get('public://cover.png');
    $this->assertTrue((new ShareCard([], 'saho_share_card', [], new NullLogger()))->applyEffect($image));
    $image->save('public://card.png');

    $card = imagecreatefrompng('public://card.png');
    $this->assertSame([1200, 630], [imagesx($card), imagesy($card)]);
    $this->assertSame(0xe7e4d8, imagecolorat($card, $left - 2, 315));
    $this->assertSame(0xc80000, imagecolorat($card, $left + 2, 315));
    $this->assertSame(0xe7e4d8, imagecolorat($card, 600, $top - 2));
    $this->assertSame(0xc80000, imagecolorat($card, 600, $top + 2));
  }

  /**
   * Size of a cover, and where it begins on the card.
   */
  public static function covers(): array {
    return [
      'tall' => [1100, 2200, 463, 40],
      'wide' => [2240, 560, 40, 175],
      'small' => [100, 200, 500, 115],
    ];
  }

}
