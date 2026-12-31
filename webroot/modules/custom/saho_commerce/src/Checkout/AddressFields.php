<?php

namespace Drupal\saho_commerce\Checkout;

use CommerceGuys\Addressing\AddressFormat\AddressField;
use CommerceGuys\Addressing\AddressFormat\FieldOverride;
use Drupal\Core\Form\FormStateInterface;

/**
 * Asks only for the parts of an address that a delivery needs.
 */
class AddressFields {

  /**
   * The fields that a pickup does not need.
   */
  protected const STREET = [
    AddressField::ADDRESS_LINE1,
    AddressField::ADDRESS_LINE2,
    AddressField::DEPENDENT_LOCALITY,
    AddressField::LOCALITY,
    AddressField::ADMINISTRATIVE_AREA,
    AddressField::POSTAL_CODE,
    AddressField::SORTING_CODE,
  ];

  /**
   * Sets the fields of an address form.
   *
   * @param array $profile_form
   *   The form of a customer profile.
   * @param bool $street
   *   Whether a street address is needed.
   * @param string $country
   *   The country of the address.
   */
  public static function limit(array &$profile_form, bool $street, string $country): void {
    $hidden = [AddressField::ORGANIZATION, AddressField::ADDITIONAL_NAME, AddressField::ADDRESS_LINE3];
    if (!$street) {
      $hidden = array_merge($hidden, self::STREET);
    }
    elseif ($country === 'ZA') {
      $hidden[] = AddressField::ADDRESS_LINE2;
    }
    if (isset($profile_form['copy_to_address_book'])) {
      $profile_form['copy_to_address_book']['#title'] = t('Save this address for next time');
    }
    $address = &$profile_form['address']['widget'][0]['address'];
    $address['#field_overrides'] = array_fill_keys($hidden, FieldOverride::HIDDEN);
    $address['#process'] = array_merge(
      \Drupal::service('element_info')->getInfoProperty('address', '#process', []),
      [[static::class, 'processCountry']],
    );
  }

  /**
   * Refreshes the whole form after a change of country.
   *
   * The delivery methods depend on it, not only the fields of the address.
   */
  public static function processCountry(array $element, FormStateInterface $form_state, array &$complete_form): array {
    $element['country_code']['#title'] = t('Deliver to');
    $element['country_code']['#ajax'] = ['callback' => [Delivery::class, 'ajaxRefreshForm']];
    $element['country_code']['#process'] = array_merge(
      \Drupal::service('element_info')->getInfoProperty('address_country', '#process', []),
      [[static::class, 'processCountrySelect']],
    );
    return $element;
  }

  /**
   * Marks the list of countries as a reason to look for delivery methods again.
   */
  public static function processCountrySelect(array $element): array {
    $element['country_code']['#recalculate'] = TRUE;
    // The focus returns to the list only when its id stays the same.
    $element['country_code']['#id'] = 'checkout-country';
    return $element;
  }

}
