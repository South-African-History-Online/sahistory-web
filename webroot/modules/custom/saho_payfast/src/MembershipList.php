<?php

namespace Drupal\saho_payfast;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Url;

/**
 * Lists the memberships for the staff of the shop.
 */
class MembershipList extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader() {
    return [
      'member' => $this->t('Member'),
      'membership' => $this->t('Membership'),
      'status' => $this->t('Status'),
      'paid_until' => $this->t('Paid until'),
      'payments' => $this->t('Payments'),
      'order' => $this->t('First order'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity) {
    /** @var \Drupal\saho_payfast\Entity\ChampionMembership $entity */
    $owner = $entity->getOwner();
    /** @var \Drupal\commerce_order\Entity\OrderInterface|null $order */
    $order = $entity->get('order_id')->entity;
    return [
      'member' => ['data' => ['#theme' => 'username', '#account' => $owner]],
      'membership' => $entity->label(),
      'status' => $entity->status(),
      'paid_until' => \Drupal::service('date.formatter')->format($entity->get('paid_until')->value, 'custom', 'j F Y'),
      'payments' => $entity->get('payments')->value,
      'order' => $order ? $order->toLink($order->getOrderNumber() ?: $order->id()) : '',
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  protected function getDefaultOperations(EntityInterface $entity) {
    /** @var \Drupal\saho_payfast\Entity\ChampionMembership $entity */
    if (!in_array($entity->status(), [$entity::ACTIVE, $entity::MISSED], TRUE)) {
      return [];
    }
    return [
      'cancel' => [
        'title' => $this->t('Cancel membership'),
        'url' => Url::fromRoute('saho_payfast.membership_cancel', ['saho_membership' => $entity->id()]),
      ],
    ];
  }

}
