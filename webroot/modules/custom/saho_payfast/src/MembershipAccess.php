<?php

namespace Drupal\saho_payfast;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Lets members see and cancel their own membership.
 */
class MembershipAccess extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    /** @var \Drupal\saho_payfast\Entity\ChampionMembership $entity */
    $own = $account->isAuthenticated() && $entity->getOwnerId() == $account->id();
    return AccessResult::allowedIf($own && in_array($operation, ['view', 'update'], TRUE))
      ->cachePerUser()
      ->addCacheableDependency($entity)
      ->orIf(parent::checkAccess($entity, $operation, $account));
  }

}
