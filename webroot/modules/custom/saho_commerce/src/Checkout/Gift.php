<?php

namespace Drupal\saho_commerce\Checkout;

use Drupal\commerce_cart\CartManagerInterface;
use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_store\CurrentStoreInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;

/**
 * A once-off gift: an order line with a free amount and without a product.
 */
class Gift {

  /**
   * The amounts to choose from, in rand.
   */
  public const AMOUNTS = [50, 100, 200, 500];

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected CartManagerInterface $cartManager,
    protected CartProviderInterface $cartProvider,
    protected CurrentStoreInterface $currentStore,
  ) {}

  /**
   * Tells whether an order line is a gift.
   */
  public static function isGift(OrderItemInterface $item): bool {
    return $item->bundle() === 'donation';
  }

  /**
   * Puts a gift in a basket. It replaces an earlier one.
   */
  public function add(int $amount, ?OrderInterface $cart = NULL): OrderInterface {
    $store = $this->currentStore->getStore();
    $cart ??= $this->cartProvider->getCart('default', $store) ?? $this->cartProvider->createCart('default', $store);
    foreach ($cart->getItems() as $item) {
      if (self::isGift($item)) {
        $this->cartManager->removeOrderItem($cart, $item, FALSE);
      }
    }
    /** @var \Drupal\commerce_order\Entity\OrderItemInterface $gift */
    $gift = $this->entityTypeManager->getStorage('commerce_order_item')->create([
      'type' => 'donation',
      'title' => (string) t('A gift to SAHO'),
      'quantity' => 1,
    ]);
    $gift->setUnitPrice(new Price((string) $amount, 'ZAR'), TRUE);
    $this->cartManager->addOrderItem($cart, $gift, FALSE);
    return $cart;
  }

  /**
   * Submit handler of the amounts in the basket.
   */
  public static function submit(array &$form, FormStateInterface $form_state): void {
    $button = $form_state->getTriggeringElement();
    $cart = \Drupal::entityTypeManager()->getStorage('commerce_order')->load($button['#cart_id']);
    \Drupal::service('saho_commerce.gift')->add($button['#gift'], $cart);
  }

}
