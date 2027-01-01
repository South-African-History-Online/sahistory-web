<?php

namespace Drupal\saho_payfast;

use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_payfast\PluginForm\OffsiteRedirect\PaymentOffsiteForm;
use Drupal\saho_commerce\Checkout\Membership;

/**
 * Asks PayFast to repeat the payment of a membership.
 */
class PayfastRedirectForm extends PaymentOffsiteForm {

  /**
   * How PayFast numbers the frequencies.
   */
  protected const FREQUENCIES = ['monthly' => 3, 'yearly' => 6];

  /**
   * {@inheritdoc}
   */
  protected function buildRedirectForm(array $form, FormStateInterface $form_state, $redirect_url, array $data, $redirect_method = self::REDIRECT_GET) {
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->entity;
    $order = $payment->getOrder();
    $membership = Membership::item($order);
    if ($membership) {
      $agent = $data['user_agent'];
      unset($data['signature'], $data['user_agent']);
      $data['subscription_type'] = 1;
      // A book in the same order is paid once.
      $data['recurring_amount'] = number_format((float) $membership->getUnitPrice()->getNumber(), 2, '.', '');
      $data['frequency'] = self::FREQUENCIES[Membership::kind($order)];
      $data['cycles'] = 0;
      $data['signature'] = \Drupal::service('saho_payfast.api')->sign($data);
      $data['user_agent'] = $agent;
    }
    return parent::buildRedirectForm($form, $form_state, $redirect_url, $data, $redirect_method);
  }

}
