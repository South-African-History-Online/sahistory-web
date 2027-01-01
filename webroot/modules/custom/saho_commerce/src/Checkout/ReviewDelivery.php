<?php

namespace Drupal\saho_commerce\Checkout;

use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutPane\Review;

/**
 * Leaves out the review of an order without delivery.
 */
class ReviewDelivery extends Review {

  /**
   * {@inheritdoc}
   */
  public function isVisible() {
    return Membership::hasDelivery($this->order);
  }

  /**
   * {@inheritdoc}
   */
  public function buildPaneForm(array $pane_form, FormStateInterface $form_state, array &$complete_form) {
    $pane_form = parent::buildPaneForm($pane_form, $form_state, $complete_form);
    // PayFast is the only way to pay, so there is nothing to review or edit.
    unset($pane_form['payment_information']);
    return $pane_form;
  }

}
