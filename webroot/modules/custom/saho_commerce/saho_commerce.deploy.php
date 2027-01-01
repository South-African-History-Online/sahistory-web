<?php

/**
 * @file
 * Deploy hooks of the shop (run by drush deploy after the config import).
 */

use Drupal\Component\Serialization\Json;
use Drupal\saho_commerce\BookDetails;

/**
 * Fills in the covers, texts and details of the books.
 */
function saho_commerce_deploy_book_details(): string {
  $content = __DIR__ . '/content';
  return implode("\n", \Drupal::classResolver(BookDetails::class)
    ->apply(Json::decode(file_get_contents($content . '/books.json')), $content . '/covers'));
}
