<?php

namespace Drupal\saho_commerce\Plugin\Commerce\CheckoutPane;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\commerce_checkout\Attribute\CommerceCheckoutPane;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutPane\CheckoutPaneBase;
use Drupal\saho_commerce\Checkout\Membership;

/**
 * Asks new members for a name on the Wall of Champions.
 *
 * The order keeps the name until the membership is paid.
 */
#[CommerceCheckoutPane(
  id: "champion_wall",
  label: new TranslatableMarkup('Wall of Champions'),
  default_step: "order_information",
  wrapper_element: "fieldset",
)]
class ChampionWall extends CheckoutPaneBase {

  /**
   * {@inheritdoc}
   */
  public function isVisible() {
    $customer = $this->order->getCustomer();
    return Membership::kind($this->order) !== NULL
      && !($customer->hasField('field_champion_wall_opt_in') && $customer->get('field_champion_wall_opt_in')->value);
  }

  /**
   * {@inheritdoc}
   */
  public function buildPaneForm(array $pane_form, FormStateInterface $form_state, array &$complete_form) {
    $name = (string) $this->order->getData('saho_wall_name', '');
    $pane_form['show'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show my name on the Wall of Champions'),
      '#default_value' => $name !== '',
    ];
    $pane_form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name to show'),
      '#description' => $this->t('Leave this empty to stay off the Wall.'),
      '#default_value' => $name,
      '#maxlength' => 120,
      '#attributes' => ['autocomplete' => 'name'],
    ];
    return $pane_form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitPaneForm(array &$pane_form, FormStateInterface $form_state, array &$complete_form) {
    $values = $form_state->getValue($pane_form['#parents']);
    $this->order->setData('saho_wall_name', $values['show'] ? trim($values['name']) : '');
  }

}
