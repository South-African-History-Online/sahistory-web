<?php

namespace Drupal\saho_payfast\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\saho_payfast\Entity\ChampionMembership;
use Drupal\saho_payfast\Service\Memberships;

/**
 * Pages about a membership and its payment.
 */
class MembershipController extends ControllerBase {

  /**
   * Shows members their own membership.
   */
  public function overview() {
    if ($this->currentUser()->isAnonymous()) {
      return $this->redirect('user.login', [], ['query' => ['destination' => Url::fromRoute('saho_payfast.membership')->toString()]]);
    }
    $build = ['#cache' => ['max-age' => 0]];
    $formatter = \Drupal::service('date.formatter');
    $date = static fn(int $time): string => $formatter->format($time, 'custom', 'j F Y', 'Africa/Johannesburg');
    foreach (\Drupal::service('saho_payfast.memberships')->current($this->currentUser()->id()) as $id => $membership) {
      $until = (int) $membership->get('paid_until')->value;
      $dates = ['@date' => $date($until), '@end' => $date($until + Memberships::GRACE * 86400)];
      $build[$id] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['saho-membership']],
        'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $membership->label()],
        'text' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => match ($membership->status()) {
            ChampionMembership::CANCELLED => $this->t('Cancelled. It stays active until @date. No more payments will be taken.', $dates),
            ChampionMembership::MISSED => $this->t('The payment of @date did not arrive. Your membership stays active until @end. To pay with another card, choose your membership again.', $dates),
            default => $this->t('Active. The next payment is on @date.', $dates),
          },
        ],
      ];
      if ($membership->status() !== ChampionMembership::CANCELLED) {
        $build[$id]['cancel'] = [
          '#type' => 'link',
          '#title' => $this->t('Cancel this membership'),
          '#url' => Url::fromRoute('saho_payfast.membership_cancel', ['saho_membership' => $id]),
          '#attributes' => ['class' => ['button']],
        ];
      }
    }
    $build['choose'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => count($build) > 1
        ? $this->t('<a href=":url">Choose another membership</a>. It replaces the one you have.', [':url' => Url::fromUserInput('/champion')->toString()])
        : $this->t('You have no recurring membership. <a href=":url">Become a Champion</a>.', [':url' => Url::fromUserInput('/champion')->toString()]),
    ];
    if (in_array('champion', $this->currentUser()->getRoles(), TRUE)) {
      $build['wall'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('<a href=":url">Choose whether your name is on the Wall of Champions</a>.', [
          ':url' => Url::fromRoute('entity.user.edit_form', ['user' => $this->currentUser()->id()], ['fragment' => 'wall'])->toString(),
        ]),
      ];
    }
    return $build;
  }

  /**
   * Waits for the notification from PayFast after the buyer has come back.
   *
   * A script looks for it. Without the script there is the link.
   */
  public function confirming(OrderInterface $commerce_order) {
    // Paid, or not at the payment yet.
    if ($commerce_order->getState()->getId() !== 'draft' || !$commerce_order->getEmail()) {
      return $this->redirect('commerce_checkout.form', ['commerce_order' => $commerce_order->id()]);
    }
    return [
      '#cache' => ['max-age' => 0],
      '#attached' => ['library' => ['saho_payfast/confirming']],
      'text' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('PayFast is telling us about your payment. This usually takes less than a minute. Please do not pay again.'),
      ],
      'mail' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('You can also close this page. We email your receipt to @mail as soon as PayFast confirms the payment.', ['@mail' => $commerce_order->getEmail()]),
      ],
      'again' => [
        '#type' => 'link',
        '#title' => $this->t('Check again'),
        '#url' => Url::fromRoute('<current>'),
        '#attributes' => ['class' => ['button'], 'data-saho-confirming' => TRUE],
      ],
    ];
  }

}
