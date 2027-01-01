<?php

namespace Drupal\saho_commerce\Checkout;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\saho_commerce\Form\SupportForm;

/**
 * Finds the Champion membership in an order.
 */
class Membership {

  /**
   * Tells whether an order line is a membership.
   */
  public static function isMembership(OrderItemInterface $item): bool {
    $entity = $item->getPurchasedEntity();
    return $entity instanceof ProductVariationInterface && in_array($entity->getSku(), SupportForm::MEMBERSHIPS, TRUE);
  }

  /**
   * Finds the membership in an order. The rest of the order is paid once.
   */
  public static function item(OrderInterface $order): ?OrderItemInterface {
    foreach ($order->getItems() as $item) {
      if (self::isMembership($item)) {
        return $item;
      }
    }
    return NULL;
  }

  /**
   * Tells how often the membership of an order is paid.
   *
   * @return string|null
   *   Either "monthly", "yearly", or NULL without a membership.
   */
  public static function kind(OrderInterface $order): ?string {
    $item = self::item($order);
    if (!$item) {
      return NULL;
    }
    /** @var \Drupal\commerce_product\Entity\ProductVariationInterface $membership */
    $membership = $item->getPurchasedEntity();
    return $membership->getSku() === SupportForm::MEMBERSHIPS['monthly'] ? 'monthly' : 'yearly';
  }

  /**
   * Tells whether something in the order has to be sent or collected.
   */
  public static function hasDelivery(OrderInterface $order): bool {
    foreach ($order->getItems() as $item) {
      if ($item->getPurchasedEntity()?->hasField('weight')) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
