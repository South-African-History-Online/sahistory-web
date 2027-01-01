<?php

namespace Drupal\saho_commerce\Plugin\Commerce\CheckoutPane;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\commerce_checkout\Attribute\CommerceCheckoutPane;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutPane\BillingInformation;
use Drupal\saho_commerce\Checkout\AddressFields;
use Drupal\saho_commerce\Checkout\Membership;

/**
 * Asks where to send the book that comes with a yearly membership.
 *
 * The order keeps it as the billing address, which the receipt shows.
 */
#[CommerceCheckoutPane(
  id: "membership_address",
  label: new TranslatableMarkup('Where to send your book'),
  default_step: "order_information",
  wrapper_element: "fieldset",
)]
class MembershipAddress extends BillingInformation {

  /**
   * {@inheritdoc}
   */
  public function isVisible() {
    return Membership::kind($this->order) === 'yearly' && !Membership::hasDelivery($this->order);
  }

  /**
   * {@inheritdoc}
   */
  public function buildPaneForm(array $pane_form, FormStateInterface $form_state, array &$complete_form) {
    $pane_form = parent::buildPaneForm($pane_form, $form_state, $complete_form);
    $country = (string) $pane_form['profile']['#inline_form']->getEntity()->get('address')->country_code;
    AddressFields::limit($pane_form['profile'], TRUE, $country ?: 'ZA');
    return $pane_form;
  }

}
