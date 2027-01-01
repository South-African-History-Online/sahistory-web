<?php

namespace Drupal\saho_payfast\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\saho_payfast\Entity\ChampionMembership;

/**
 * Asks before a membership is cancelled.
 */
class CancelMembershipForm extends ConfirmFormBase {

  /**
   * The membership.
   */
  protected ChampionMembership $membership;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'saho_payfast_cancel_membership';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?ChampionMembership $saho_membership = NULL) {
    $this->membership = $saho_membership;
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('Cancel your membership');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('No more payments will be taken for @membership. It stays active until @date.', [
      '@membership' => $this->membership->label(),
      '@date' => \Drupal::service('date.formatter')->format($this->membership->get('paid_until')->value, 'custom', 'j F Y', 'Africa/Johannesburg'),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('Cancel membership');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelText() {
    return $this->t('Keep membership');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return $this->membership->getOwnerId() == $this->currentUser()->id()
      ? Url::fromRoute('saho_payfast.membership')
      : Url::fromRoute('entity.saho_membership.collection');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $form_state->setRedirectUrl($this->getCancelUrl());
    if (in_array($this->membership->status(), [ChampionMembership::CANCELLED, ChampionMembership::ENDED], TRUE)) {
      return;
    }
    if (\Drupal::service('saho_payfast.memberships')->cancel($this->membership)) {
      $this->messenger()->addStatus($this->t('Your membership is cancelled. No more payments will be taken.'));
    }
    else {
      $this->messenger()->addError($this->t('PayFast did not answer, so your membership is not cancelled yet. Please try again in a few minutes.'));
    }
  }

}
