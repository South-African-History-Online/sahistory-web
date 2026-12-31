<?php

namespace Drupal\saho_commerce\Checkout;

use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutFlow\CheckoutFlowInterface;
use Drupal\commerce_order\Plugin\Commerce\InlineForm\CustomerProfile;

/**
 * Always shows the fields of an address in the checkout.
 *
 * As text, a saved address without a street would pass for a courier.
 */
class CheckoutProfile extends CustomerProfile {

  /**
   * {@inheritdoc}
   */
  protected function shouldRender(array $inline_form, FormStateInterface $form_state) {
    return !$form_state->getFormObject() instanceof CheckoutFlowInterface && parent::shouldRender($inline_form, $form_state);
  }

}
