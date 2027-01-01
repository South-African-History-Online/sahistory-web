<?php

namespace Drupal\saho_payfast;

use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_payment\PluginForm\PaymentOffsiteForm;
use Drupal\saho_commerce\Checkout\Membership;

/**
 * Sends the buyer to PayFast, and asks it to repeat a membership.
 *
 * Replaces the form of the PayFast module, which needs a product on every line.
 */
class PayfastRedirectForm extends PaymentOffsiteForm {

  /**
   * How PayFast numbers the frequencies.
   */
  protected const FREQUENCIES = ['monthly' => 3, 'yearly' => 6];

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->entity;
    $order = $payment->getOrder();
    /** @var \Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\OffsitePaymentGatewayInterface $plugin */
    $plugin = $payment->getPaymentGateway()->getPlugin();
    $settings = $plugin->getConfiguration();
    $host = $settings['mode'] === 'test' ? 'sandbox' : 'www';

    $data = [
      'merchant_id' => $settings['merchant_id'],
      'merchant_key' => $settings['merchant_key'],
      'return_url' => $form['#return_url'],
      'cancel_url' => $form['#cancel_url'],
      'notify_url' => $plugin->getNotifyUrl()->toString(),
      'm_payment_id' => $order->id(),
      'amount' => $this->number($payment->getAmount()->getNumber()),
      'item_name' => 'Order ID: ' . $order->id(),
      'custom_int1' => $order->id(),
    ];
    $membership = Membership::item($order);
    if ($membership) {
      $data += [
        'subscription_type' => 1,
        // The rest of the order is paid once.
        'recurring_amount' => $this->number($membership->getUnitPrice()->getNumber()),
        'frequency' => self::FREQUENCIES[Membership::kind($order)],
        'cycles' => 0,
      ];
    }
    $data['signature'] = \Drupal::service('saho_payfast.api')->sign($data);
    return $this->buildRedirectForm($form, $form_state, "https://$host.payfast.co.za/eng/process", $data, self::REDIRECT_POST);
  }

  /**
   * Writes an amount the way PayFast wants it.
   */
  protected function number(string $amount): string {
    return number_format((float) $amount, 2, '.', '');
  }

}
