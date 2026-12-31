<?php

namespace Drupal\saho_commerce;

use Drupal\Core\StringTranslation\Translator\StaticTranslation;

/**
 * Says "basket" wherever Commerce says "cart" to a buyer.
 */
class BasketWording extends StaticTranslation {

  protected const STRINGS = [
    'Cart' => 'Basket',
    'Shopping cart' => 'Basket',
    'Add to cart' => 'Add to basket',
    'Add the entire list to cart' => 'Add the entire list to basket',
    'Copy to cart' => 'Copy to basket',
    'Move to cart' => 'Move to basket',
    'Cart @id' => 'Basket @id',
    'Update cart' => 'Update basket',
    'Empty cart' => 'Empty basket',
    '@entity added to <a href=":url">your cart</a>.' => '@entity added to <a href=":url">your basket</a>.',
    'Your shopping cart is empty.' => 'Your basket is empty.',
    'Your shopping cart has been updated.' => 'Your basket has been updated.',
    'Your shopping cart has been emptied.' => 'Your basket has been emptied.',
    'Add some items to your cart and then try checking out.' => 'Add something to your basket first, then check out.',
  ];

  /**
   * {@inheritdoc}
   */
  protected function getLanguage($langcode) {
    return ['' => self::STRINGS];
  }

}
