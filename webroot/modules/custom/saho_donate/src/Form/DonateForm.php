<?php

namespace Drupal\saho_donate\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Asks for the amount of a gift in the old theme, and goes to the checkout.
 */
class DonateForm extends FormBase {

  /**
   * Smallest and largest gift, in rand.
   */
  public const MINIMUM = 10;
  public const MAXIMUM = 1000000;

  /**
   * SAHO's own pages at the other two ways to pay.
   */
  public const PAYPAL_URL = 'https://www.paypal.com/donate?hosted_button_id=CZPNF5PNPW8SL';
  public const SNAPSCAN_URL = 'https://pos.snapscan.io/qr/WCSC5020';

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'saho_donate_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attributes']['class'][] = 'saho-donate-form';

    // ── Amount picker ──────────────────────────────────────────────────────
    $form['amount_group'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Choose an amount (ZAR)'),
      '#attributes' => ['class' => ['saho-donate-amounts']],
    ];

    $form['amount_group']['preset'] = [
      '#type' => 'radios',
      '#title' => $this->t('Preset amount'),
      '#title_display' => 'invisible',
      '#options' => [
        50 => $this->t('R&nbsp;50'),
        100 => $this->t('R&nbsp;100'),
        200 => $this->t('R&nbsp;200'),
        500 => $this->t('R&nbsp;500'),
        0 => $this->t('Other amount'),
      ],
      '#default_value' => 100,
      '#attributes' => ['class' => ['saho-donate-presets']],
    ];

    $form['amount_group']['custom_amount'] = [
      '#type' => 'number',
      '#title' => $this->t('Custom amount (R)'),
      '#min' => self::MINIMUM,
      '#max' => self::MAXIMUM,
      '#step' => 1,
      '#placeholder' => $this->t('Enter amount'),
      '#attributes' => [
        'class' => ['saho-donate-custom-amount'],
        'aria-label' => $this->t('Custom donation amount in Rands'),
      ],
      '#states' => [
        'visible' => [
          ':input[name="preset"]' => ['value' => '0'],
        ],
        'required' => [
          ':input[name="preset"]' => ['value' => '0'],
        ],
      ],
    ];

    // ── Submit ─────────────────────────────────────────────────────────────
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Donate Now'),
      '#attributes' => ['class' => ['btn', 'btn-primary', 'saho-donate-submit']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $preset = (int) $form_state->getValue('preset');
    $custom = $form_state->getValue('custom_amount');

    if ($preset === 0 && (empty($custom) || (float) $custom < self::MINIMUM)) {
      $form_state->setErrorByName(
        'custom_amount',
        $this->t('Please enter a minimum donation of R @min.', ['@min' => self::MINIMUM])
      );
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $amount = (int) ($form_state->getValue('preset') ?: $form_state->getValue('custom_amount'));
    // Only the shop shows this form, and only the shop has this service.
    $cart = \Drupal::service('saho_commerce.gift')->add($amount);
    $form_state->setRedirect('commerce_checkout.form', ['commerce_order' => $cart->id()]);
  }

}
