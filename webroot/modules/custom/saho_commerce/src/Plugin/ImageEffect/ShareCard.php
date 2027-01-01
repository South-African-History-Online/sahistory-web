<?php

namespace Drupal\saho_commerce\Plugin\ImageEffect;

use Drupal\Core\Image\ImageInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\image\Attribute\ImageEffect;
use Drupal\image\ImageEffectBase;
use Drupal\system\Plugin\ImageToolkit\GDToolkit;

/**
 * Places the whole picture on a wide ground, for previews of shared links.
 */
#[ImageEffect(
  id: 'saho_share_card',
  label: new TranslatableMarkup('Share card'),
  description: new TranslatableMarkup('Places the whole picture on a ground of 1200 by 630 pixels, so that previews of shared links do not cut it off.'),
)]
class ShareCard extends ImageEffectBase {

  const WIDTH = 1200;
  const HEIGHT = 630;
  const MARGIN = 40;

  /**
   * {@inheritdoc}
   */
  public function applyEffect(ImageInterface $image): bool {
    $toolkit = $image->getToolkit();
    if (!$toolkit instanceof GDToolkit || !($source = $toolkit->getImage())) {
      $this->logger->error('The share card of %path could not be made.', ['%path' => $image->getSource()]);
      return FALSE;
    }
    $width = imagesx($source);
    $height = imagesy($source);
    // A small scan is enlarged to twice its size at most.
    $scale = min((self::WIDTH - 2 * self::MARGIN) / $width, (self::HEIGHT - 2 * self::MARGIN) / $height, 2);
    $new_width = (int) round($width * $scale);
    $new_height = (int) round($height * $scale);

    $card = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
    // The paper colour of the shop, --surface-page.
    imagefill($card, 0, 0, imagecolorallocate($card, 0xe7, 0xe4, 0xd8));
    imagecopyresampled($card, $source, intdiv(self::WIDTH - $new_width, 2), intdiv(self::HEIGHT - $new_height, 2), 0, 0, $new_width, $new_height, $width, $height);
    $toolkit->setImage($card);
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function transformDimensions(array &$dimensions, $uri): void {
    $dimensions = ['width' => self::WIDTH, 'height' => self::HEIGHT];
  }

}
