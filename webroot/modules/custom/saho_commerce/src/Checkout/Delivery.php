<?php

namespace Drupal\saho_commerce\Checkout;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element;
use Drupal\commerce_shipping\Plugin\Commerce\CheckoutPane\ShippingInformation;
use Drupal\profile\Entity\ProfileInterface;

/**
 * Lets the buyer choose how to get the books before asking where to.
 */
class Delivery extends ShippingInformation {

  /**
   * How the names of the delivery methods start.
   *
   * Shortcut: a renamed method counts as a courier, which asks for the full
   * address. Give the methods a field for this when their names must change.
   */
  protected const KINDS = [
    'collect' => 'Local pickup',
    'paxi' => 'Paxi',
    'pargo' => 'Pargo',
    'courier' => 'The Courier Guy',
    'abroad' => 'International',
  ];

  /**
   * The kinds that need no street address.
   */
  protected const PICKUPS = ['collect', 'paxi', 'pargo'];

  /**
   * {@inheritdoc}
   */
  protected function doBuildPaneForm(array $pane_form, FormStateInterface $form_state, array &$complete_form) {
    $trigger = $form_state->getTriggeringElement()['#parents'] ?? [];
    if (end($trigger) === 'country_code' || $form_state->get('country_changed')) {
      // The chosen method may not exist for the new country.
      static::forgetMethod($pane_form['#parents'], $form_state);
      $form_state->set('country_changed', FALSE);
    }
    $pane_form = parent::doBuildPaneForm($pane_form, $form_state, $complete_form);
    $pane_form['recalculate_shipping']['#value'] = $this->t('Show delivery methods');
    $pane_form['recalculate_shipping']['#attributes']['class'][] = 'js-hide';
    $pane_form['#country'] = (string) $form_state->get('shipping_profile')->get('address')->country_code;
    $pane_form['#process'] = array_merge(
      \Drupal::service('element_info')->getInfoProperty($pane_form['#type'], '#process', []),
      [[static::class, 'processFields']],
    );
    $pane_form['#after_build'][] = [static::class, 'countryFirst'];
    return $pane_form;
  }

  /**
   * Asks for what the chosen method needs.
   *
   * This runs on every request, also when the form itself comes from the cache.
   * So the required fields always belong to the method that the buyer sends.
   */
  public static function processFields(array $pane_form, FormStateInterface $form_state): array {
    $pane_form['#kind'] = '';
    foreach (Element::children($pane_form['shipments']) as $index) {
      $pane_form['#kind'] = static::describe($pane_form['shipments'][$index], $form_state);
    }
    $country = NestedArray::getValue($form_state->getUserInput(), [
      ...$pane_form['#parents'], 'shipping_profile', 'address', 0, 'address', 'country_code',
    ]);
    AddressFields::limit(
      $pane_form['shipping_profile'],
      !in_array($pane_form['#kind'], self::PICKUPS, TRUE),
      is_string($country) ? $country : $pane_form['#country'],
    );
    return $pane_form;
  }

  /**
   * {@inheritdoc}
   */
  protected function doValidatePaneForm(array &$pane_form, FormStateInterface $form_state, array &$complete_form) {
    parent::doValidatePaneForm($pane_form, $form_state, $complete_form);
    $primary = ($form_state->getTriggeringElement()['#button_type'] ?? '') === 'primary';
    if ($primary && $form_state->get('shipping_profile')->get('address')->country_code !== $pane_form['#country']) {
      // The methods and prices on the page are those of the former country.
      $this->messenger()->addWarning($this->t('The delivery methods depend on the country. Choose one of these to continue.'));
      $form_state->set('country_changed', TRUE);
      $form_state->set('recalculate_shipping', TRUE);
      $form_state->setRebuild();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitPaneForm(array &$pane_form, FormStateInterface $form_state, array &$complete_form) {
    if (in_array($pane_form['#kind'], self::PICKUPS, TRUE)) {
      // Drop a street from an earlier choice, and keep the address book as is.
      $profile = $pane_form['shipping_profile']['#inline_form']->getEntity();
      $address = $profile->get('address')->first()->getValue();
      $profile->set('address', array_intersect_key($address, array_flip(['country_code', 'given_name', 'family_name'])));
      $profile->unsetData('copy_to_address_book');
      $profile->save();
    }
    return parent::submitPaneForm($pane_form, $form_state, $complete_form);
  }

  /**
   * Forgets the chosen method, and keeps what the buyer typed.
   */
  protected static function forgetMethod(array $parents, FormStateInterface $form_state): void {
    $input = &$form_state->getUserInput();
    $shipments = NestedArray::getValue($input, [...$parents, 'shipments']);
    foreach (is_array($shipments) ? array_keys($shipments) : [] as $index) {
      NestedArray::setValue($input, [...$parents, 'shipments', $index, 'shipping_method'], [], TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function clearValues(array $element, FormStateInterface $form_state) {
    $trigger = $form_state->getTriggeringElement()['#parents'] ?? [];
    if (in_array(end($trigger), ['recalculate_shipping', 'select_address'], TRUE)) {
      static::forgetMethod(array_slice($element['#parents'], 0, -1), $form_state);
    }
    return $element;
  }

  /**
   * Puts the country above the methods, and the address below them.
   *
   * The mobile number and the pickup point follow the address.
   */
  public static function countryFirst(array $pane_form): array {
    $address = &$pane_form['shipping_profile']['address']['widget'][0]['address'];
    if (isset($address['country_code'])) {
      $pane_form['country_code'] = $address['country_code'];
      unset($address['country_code']);
    }
    foreach (Element::children($pane_form['shipments']) as $index) {
      foreach (['field_mobile', 'field_pickup_point'] as $field) {
        if (isset($pane_form['shipments'][$index][$field])) {
          $pane_form["$field-$index"] = ['#weight' => 10] + $pane_form['shipments'][$index][$field];
          unset($pane_form['shipments'][$index][$field]);
        }
      }
    }
    foreach (['country_code', 'recalculate_shipping', 'shipments', 'shipping_profile'] as $weight => $key) {
      if (isset($pane_form[$key])) {
        $pane_form[$key]['#weight'] = $weight;
      }
    }
    $pane_form['#sorted'] = FALSE;
    return $pane_form;
  }

  /**
   * Describes the methods and asks for what the chosen one needs.
   *
   * @return string
   *   The kind of the chosen method, empty when it is not known.
   */
  protected static function describe(array &$shipment, FormStateInterface $form_state): string {
    $kind = '';
    if (!empty($shipment['shipping_method']['widget'][0]['#options'])) {
      $rates = &$shipment['shipping_method']['widget'][0];
      $rates['#title'] = t('Delivery method');
      $chosen = NestedArray::getValue($form_state->getUserInput(), [...$shipment['#parents'], 'shipping_method', 0]);
      $chosen = isset($rates['#options'][$chosen]) ? $chosen : $rates['#default_value'];
      $texts = static::texts();
      foreach (array_keys($rates['#options']) as $id) {
        $rate = $rates[$id]['#rate'];
        $rate_kind = static::kind($rate->getShippingMethodId());
        $kind = $id === $chosen ? $rate_kind : $kind;
        // The focus returns to the chosen method only when its id stays the same.
        $rates[$id]['#id'] = Html::getId(implode('-', $shipment['#parents']) . '-' . $id);
        // Choosing a method must not complain about empty fields.
        $rates[$id]['#limit_validation_errors'] = [];
        if (isset($texts[$rate_kind])) {
          [$title, $rates[$id]['#description']] = $texts[$rate_kind];
          $amount = $rate->getAmount();
          $rates['#options'][$id] = new FormattableMarkup('<span>@title</span> <span>&nbsp;@price</span>', [
            '@title' => $title,
            '@price' => $amount->isZero() ? t('Free') : \Drupal::service('commerce_price.currency_formatter')->format($amount->getNumber(), $amount->getCurrencyCode()),
          ]);
        }
      }
    }
    if (isset($shipment['field_mobile'], $shipment['field_pickup_point'])) {
      $mobile = &$shipment['field_mobile']['widget'][0]['value'];
      $mobile['#type'] = 'tel';
      $mobile['#required'] = TRUE;
      $mobile['#attributes']['autocomplete'] = 'tel';
      $point = in_array($kind, ['paxi', 'pargo'], TRUE);
      $shipment['field_pickup_point']['#access'] = $point;
      $shipment['field_pickup_point']['widget'][0]['value']['#required'] = $point;
      if (!$point) {
        $shipment['field_pickup_point']['widget'][0]['value']['#default_value'] = NULL;
      }
    }
    return $kind;
  }

  /**
   * Tells what kind of delivery a method is.
   */
  protected static function kind(string $method_id): string {
    /** @var \Drupal\commerce_shipping\Entity\ShippingMethodInterface|null $method */
    $method = \Drupal::entityTypeManager()->getStorage('commerce_shipping_method')->load($method_id);
    $name = (string) $method?->getName();
    foreach (self::KINDS as $kind => $start) {
      if (str_starts_with($name, $start)) {
        return $kind;
      }
    }
    return '';
  }

  /**
   * The title and the explanation of each kind.
   */
  protected static function texts(): array {
    return [
      'collect' => [
        t('Collect at SAHO, Cape Town'),
        t('349 Albert Road, Woodstock. Weekdays 9:00 to 17:00.'),
      ],
      'paxi' => [t('Paxi, to a PEP store'), t('The lowest price. You collect at a PEP store near you.')],
      'pargo' => [t('Pargo pickup point'), t('You collect at a Pargo point near you.')],
      'courier' => [t('Courier to your door'), t('The Courier Guy, anywhere in South Africa.')],
      'abroad' => [
        t('Outside South Africa'),
        t('A small parcel up to 2 kg. For a larger order we email a quote before you pay.'),
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildPaneSummary() {
    $summary = parent::buildPaneSummary();
    foreach ($this->order->get('shipments')->referencedEntities() as $index => $shipment) {
      // Name the method as the buyer chose it.
      $text = static::texts()[static::kind((string) $shipment->getShippingMethodId())] ?? NULL;
      if ($text && isset($summary[$index]['shipment'])) {
        $summary[$index]['shipment']['shipping_method']['#access'] = FALSE;
        $summary[$index]['method'] = [
          '#type' => 'item',
          '#title' => $this->t('Delivery method'),
          '#plain_text' => $text[0],
          '#weight' => -1,
        ];
      }
    }
    return $summary;
  }

  /**
   * {@inheritdoc}
   */
  protected function getShippingProfile() {
    $profile = parent::getShippingProfile();
    if ($profile->get('address')->isEmpty()) {
      $profile->set('address', ['country_code' => 'ZA']);
    }
    return $profile;
  }

  /**
   * {@inheritdoc}
   */
  protected function canCalculateRates(ProfileInterface $profile) {
    // Prices depend on the country only.
    return !empty($profile->get('address')->getValue()[0]['country_code']);
  }

}
