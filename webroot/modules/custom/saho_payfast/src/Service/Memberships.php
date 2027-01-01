<?php

namespace Drupal\saho_payfast\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\champion_access\Service\ChampionRoleService;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\OrderAssignmentInterface;
use Drupal\commerce_payment\Entity\PaymentGatewayInterface;
use Drupal\commerce_payment\PaymentOrderUpdaterInterface;
use Drupal\commerce_price\Price;
use Drupal\saho_commerce\Checkout\Membership;
use Drupal\saho_payfast\Entity\ChampionMembership;
use Drupal\user\UserInterface;
use Psr\Log\LoggerInterface;

/**
 * Follows memberships from the first payment to the end.
 */
class Memberships {

  /**
   * How long a membership runs on after a missed payment, in days.
   */
  public const GRACE = 14;

  /**
   * When the member is reminded, in days after the missed payment.
   */
  protected const REMINDER = 10;

  protected const DAY = 86400;

  /**
   * Emails and calls to PayFast that wait until the payment is stored.
   *
   * @var callable[]|null
   */
  protected ?array $waiting = NULL;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected PayfastApiService $api,
    protected ChampionRoleService $roles,
    protected OrderAssignmentInterface $orderAssignment,
    protected PaymentOrderUpdaterInterface $orderUpdater,
    protected MailManagerInterface $mail,
    protected Connection $database,
    protected TimeInterface $time,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Handles a notification that PayFast has confirmed.
   *
   * All of it is stored, or nothing. PayFast repeats a notification that
   * failed, and a payment that is stored already would then be skipped.
   */
  public function process(array $data, PaymentGatewayInterface $gateway): void {
    $this->waiting = [];
    $transaction = $this->database->startTransaction();
    try {
      $this->store($data, $gateway);
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $this->waiting = NULL;
      // A cache outside the database would still know the payment.
      foreach (['commerce_order', 'commerce_payment', 'saho_membership', 'user'] as $type) {
        $this->entityTypeManager->getStorage($type)->resetCache();
      }
      throw $e;
    }
    unset($transaction);
    $waiting = $this->waiting;
    $this->waiting = NULL;
    foreach ($waiting as $task) {
      try {
        $task();
      }
      catch (\Throwable $e) {
        // The payment is stored, so PayFast will not make this run again.
        $this->logger->critical('Something failed after PayFast payment @id was stored: @error', [
          '@id' => $data['pf_payment_id'] ?? '',
          '@error' => $e->getMessage(),
        ]);
      }
    }
  }

  /**
   * Runs a task now, or after the payment is stored.
   */
  protected function afterwards(callable $task): void {
    if ($this->waiting === NULL) {
      $task();
    }
    else {
      $this->waiting[] = $task;
    }
  }

  /**
   * Stores what a notification says.
   */
  protected function store(array $data, PaymentGatewayInterface $gateway): void {
    $token = (string) ($data['token'] ?? '');
    $membership = $token === '' ? NULL : $this->byToken($token);
    $status = $data['payment_status'] ?? '';
    if ($status === 'CANCELLED' && $membership) {
      $this->markCancelled($membership);
    }
    if ($status !== 'COMPLETE' || $this->isKnown((string) $data['pf_payment_id'])) {
      return;
    }
    if ($membership) {
      $this->renew($membership, $data, $gateway);
    }
    else {
      $this->firstPayment($data, $gateway);
    }
  }

  /**
   * The memberships of an account that have not ended, newest first.
   *
   * @return \Drupal\saho_payfast\Entity\ChampionMembership[]
   *   The memberships.
   */
  public function current(int|string $uid): array {
    $storage = $this->storage();
    return $storage->loadMultiple($storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', $uid)
      ->condition('status', ChampionMembership::ENDED, '<>')
      ->sort('id', 'DESC')
      ->execute());
  }

  /**
   * Stops the payments. The membership runs until the paid period ends.
   *
   * @return bool
   *   FALSE when PayFast did not accept it. Then nothing has changed.
   */
  public function cancel(ChampionMembership $membership): bool {
    if (!$this->stopCollecting((string) $membership->get('token')->value)) {
      return FALSE;
    }
    // A payment or a cancellation may have come in while PayFast answered.
    $this->markCancelled($this->storage()->loadUnchanged($membership->id()));
    return TRUE;
  }

  /**
   * Makes sure that PayFast takes no more payments.
   *
   * PayFast refuses to cancel what is cancelled already.
   */
  protected function stopCollecting(string $token): bool {
    return $this->api->cancelSubscription($token)
      || ($this->api->fetchSubscription($token)['status_text'] ?? '') === 'CANCELLED';
  }

  /**
   * Looks for payments that did not arrive, and ends what is over.
   */
  public function daily(): void {
    $storage = $this->storage();
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', ChampionMembership::ENDED, '<>')
      // PayFast collects in the course of the day.
      ->condition('paid_until', $this->time->getCurrentTime() - self::DAY, '<')
      ->execute();
    // Three that PayFast does not know must not hold up the same others daily.
    shuffle($ids);
    $silent = 0;
    foreach ($ids as $id) {
      $silent += $this->check((int) $id) ? 0 : 1;
      if ($silent === 3) {
        // PayFast is down. Tomorrow is soon enough.
        break;
      }
    }
    $this->stopWithoutAccount();
  }

  /**
   * Stops the payments of people whose account is closed.
   */
  protected function stopWithoutAccount(): void {
    $storage = $this->storage();
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', [ChampionMembership::ACTIVE, ChampionMembership::MISSED], 'IN')
      ->execute();
    foreach ($storage->loadMultiple($ids) as $membership) {
      if (!$membership->getOwner()?->isActive() && !$this->cancel($membership)) {
        $this->logger->critical('Membership @id has no active account, but PayFast did not cancel the payments. The shop tries again tomorrow.', ['@id' => $membership->id()]);
      }
    }
  }

  /**
   * Handles a membership whose paid period is over.
   *
   * @return bool
   *   FALSE when PayFast did not answer.
   */
  protected function check(int $id): bool {
    $membership = $this->storage()->loadUnchanged($id);
    if ($membership->status() === ChampionMembership::CANCELLED) {
      $this->end($membership);
      return TRUE;
    }
    $token = (string) $membership->get('token')->value;
    $subscription = $this->api->fetchSubscription($token);
    if (!$subscription) {
      // Do not blame the member when PayFast does not answer.
      if ($membership->get('paid_until')->value < $this->time->getCurrentTime() - self::GRACE * self::DAY) {
        $this->logger->critical('Membership @id is over, but PayFast does not answer about it. Look it up at PayFast.', ['@id' => $id]);
      }
      return FALSE;
    }
    // The member may have cancelled, or paid, in the meantime.
    $membership = $this->storage()->loadUnchanged($id);
    $days = ($this->time->getCurrentTime() - $membership->get('paid_until')->value) / self::DAY;
    if ($days < 1 || $membership->status() === ChampionMembership::CANCELLED) {
      return TRUE;
    }
    if (($subscription['cycles_complete'] ?? 0) > $membership->get('payments')->value) {
      $this->logger->critical('Membership @id: PayFast collected a payment that the shop was not told of. Add it to the orders by hand.', [
        '@id' => $id,
      ]);
      $membership->set('payments', $subscription['cycles_complete']);
      $this->extend($membership);
    }
    elseif ($days >= self::GRACE) {
      // No payment may follow after the end, so PayFast has to stop first.
      if (!$this->stopCollecting($token)) {
        $this->logger->critical('Membership @id is over, but PayFast did not cancel the payments. The shop tries again tomorrow.', ['@id' => $id]);
        return TRUE;
      }
      $this->end($membership);
      $this->send('ended', $membership);
    }
    elseif ($membership->status() === ChampionMembership::ACTIVE) {
      $membership->set('status', ChampionMembership::MISSED)->save();
      $this->send('missed', $membership);
    }
    elseif ($days >= self::REMINDER && !$membership->get('reminded')->value) {
      $membership->set('reminded', TRUE)->save();
      $this->send('reminder', $membership);
    }
    return TRUE;
  }

  /**
   * Records the payment of an order, and starts the membership in it.
   */
  protected function firstPayment(array $data, PaymentGatewayInterface $gateway): void {
    /** @var \Drupal\commerce_order\OrderStorageInterface $order_storage */
    $order_storage = $this->entityTypeManager->getStorage('commerce_order');
    $order = $order_storage->load((int) ($data['custom_int1'] ?? 0));
    if (!$order instanceof OrderInterface) {
      $this->logger->critical('PayFast payment @id belongs to no order.', ['@id' => $data['pf_payment_id']]);
      $this->stop((string) ($data['token'] ?? ''));
      return;
    }
    $token = (string) ($data['token'] ?? '');
    if ($order->isPaid() && $order->getState()->getId() !== 'draft') {
      $this->logger->critical('Order @order was paid twice. Refund PayFast payment @id.', [
        '@order' => $order->id(),
        '@id' => $data['pf_payment_id'],
      ]);
      $this->pay($order, $data, $gateway);
      $this->stop($token);
      return;
    }

    // Look before anything is done for the buyer. The order may have changed
    // after PayFast was opened.
    if (!$order->getBalance()?->equals(new Price((string) $data['amount_gross'], 'ZAR'))) {
      $this->logger->critical('PayFast payment @id does not match the total of order @order.', [
        '@id' => $data['pf_payment_id'],
        '@order' => $order->id(),
      ]);
      $this->pay($order, $data, $gateway);
      $this->stop($token);
      return;
    }

    $kind = Membership::kind($order);
    if (!$kind) {
      $this->pay($order, $data, $gateway);
      $this->stop($token);
      return;
    }
    $known = $order->getCustomerId() > 0;
    $new = FALSE;
    if (!$known) {
      $account = $this->accountFor($order, $new);
      $order = $order_storage->loadForUpdate($order->id());
      $this->orderAssignment->assign($order, $account);
    }
    $account = $order->getCustomer();
    // Finds people who paid before memberships were repeated.
    $this->roles->ensureChampionRole($account);
    $keep = $account->hasRole('champion') && !$this->hasRecord($account->id());

    if ($token === '') {
      // Sent to PayFast before memberships were repeated.
      $this->pay($order, $data, $gateway);
      return;
    }

    $earlier = $this->current($account->id());
    $billed = $this->billed($data);
    $membership = $this->storage()->create([
      'uid' => $account->id(),
      'order_id' => $order->id(),
      'kind' => $kind,
      'token' => $token,
      'paid_until' => $this->next($billed, $kind, $this->day($billed)),
      'created' => $billed,
      // An earlier membership knows whether the role came before all of them.
      'keep_role' => $keep || $this->keepsRole($account->id()),
    ]);
    $membership->save();
    $account = $this->entityTypeManager->getStorage('user')->loadUnchanged($account->id());
    $this->roles->grantChampionRole($account);
    if ($known || $new) {
      $this->wall($account, $order);
    }
    // A new choice replaces the earlier one. Only for a buyer who was logged
    // in: anybody can type the email address of somebody else.
    foreach ($known ? $earlier : [] as $old) {
      $this->afterwards(function () use ($old): void {
        if ($old->status() !== ChampionMembership::CANCELLED && !$this->cancel($old)) {
          $this->logger->critical('Membership @id was replaced, but PayFast did not cancel it. Cancel it by hand.', ['@id' => $old->id()]);
        }
      });
    }
    // Last, because it sends the receipt.
    $this->pay($order, $data, $gateway);
  }

  /**
   * Stops a subscription that has no membership.
   */
  protected function stop(string $token): void {
    if ($token !== '') {
      $this->afterwards(function () use ($token): void {
        if (!$this->stopCollecting($token)) {
          $this->logger->critical('PayFast did not cancel a subscription without a membership. Cancel it by hand: @token', ['@token' => $token]);
        }
      });
    }
  }

  /**
   * Records a repeated payment as an order of its own.
   */
  protected function renew(ChampionMembership $membership, array $data, PaymentGatewayInterface $gateway): void {
    $account = $membership->getOwner();
    // The daily check may have found this payment before the notification came.
    if ($membership->get('paid_until')->value < $this->time->getCurrentTime() + self::GRACE * self::DAY) {
      $membership->set('payments', $membership->get('payments')->value + 1);
      $this->extend($membership);
    }
    if ($account) {
      $this->roles->grantChampionRole($account);
    }

    /** @var \Drupal\commerce_order\Entity\OrderInterface|null $first */
    $first = $membership->get('order_id')->entity;
    $line = $membership->line();
    if ($first && $line && $account) {
      /** @var \Drupal\commerce_order\Entity\OrderItemInterface $new_line */
      $new_line = $this->entityTypeManager->getStorage('commerce_order_item')->create([
        'type' => $line->bundle(),
        'purchased_entity' => $line->getPurchasedEntity(),
        'title' => $line->label(),
        'quantity' => 1,
      ]);
      $new_line->setUnitPrice(new Price((string) $data['amount_gross'], 'ZAR'), TRUE);
      $new_line->save();
      $order = $this->entityTypeManager->getStorage('commerce_order')->create([
        'type' => $first->bundle(),
        'store_id' => $first->getStoreId(),
        'uid' => $account->id(),
        'mail' => $account->getEmail(),
        'billing_profile' => $first->getBillingProfile()?->createDuplicate(),
        'order_items' => [$new_line],
        'payment_gateway' => $gateway->id(),
        'cart' => FALSE,
      ]);
      $order->save();
      $this->pay($order, $data, $gateway);
    }
    else {
      $this->logger->critical('PayFast payment @id for membership @membership has no order to follow. Add it by hand.', [
        '@id' => $data['pf_payment_id'],
        '@membership' => $membership->id(),
      ]);
    }
  }

  /**
   * Adds a payment to an order, which places the order when it is paid.
   */
  protected function pay(OrderInterface $order, array $data, PaymentGatewayInterface $gateway): OrderInterface {
    $this->entityTypeManager->getStorage('commerce_payment')->create([
      'state' => 'completed',
      'amount' => new Price((string) $data['amount_gross'], 'ZAR'),
      'payment_gateway' => $gateway->id(),
      'order_id' => $order->id(),
      'remote_id' => $data['pf_payment_id'],
      'remote_state' => $data['payment_status'],
    ])->save();
    $this->orderUpdater->updateOrders();
    return $this->entityTypeManager->getStorage('commerce_order')->loadUnchanged($order->id());
  }

  /**
   * Moves the end of the paid period on.
   */
  protected function extend(ChampionMembership $membership): void {
    $now = $this->time->getCurrentTime();
    $until = (int) $membership->get('paid_until')->value;
    // A late payment keeps the date of the membership.
    $late = $until <= $now - 21 * self::DAY;
    $day = $this->day($late ? $now : (int) $membership->get('created')->value);
    $membership->set('paid_until', $this->next($late ? $now : $until, $membership->get('kind')->value, $day));
    $membership->set('reminded', FALSE);
    if ($membership->status() !== ChampionMembership::CANCELLED) {
      $membership->set('status', ChampionMembership::ACTIVE);
    }
    $membership->save();
  }

  /**
   * When PayFast took the payment. The notification can come a day later.
   */
  protected function billed(array $data): int {
    $now = $this->time->getCurrentTime();
    $date = \DateTimeImmutable::createFromFormat('Y-m-d H:i', ($data['billing_date'] ?? '') . ' 12:00', new \DateTimeZone('Africa/Johannesburg'));
    $time = $date ? $date->getTimestamp() : $now;
    return $time > $now - 7 * self::DAY ? min($time, $now) : $now;
  }

  /**
   * One month or year later, on the day of the month of the first payment.
   *
   * That is the last day in a month that is too short.
   */
  protected function next(int $from, string $kind, int $day): int {
    $date = (new \DateTimeImmutable('@' . $from))->setTimezone(new \DateTimeZone('Africa/Johannesburg'));
    $next = $date->modify('first day of ' . ($kind === 'monthly' ? '+1 month' : '+1 year'));
    return $next->modify('+' . (min($day, (int) $next->format('t')) - 1) . ' days')->getTimestamp();
  }

  /**
   * The day of the month in South Africa.
   */
  protected function day(int $time): int {
    return (int) (new \DateTimeImmutable('@' . $time))->setTimezone(new \DateTimeZone('Africa/Johannesburg'))->format('j');
  }

  /**
   * Notes that no more payments follow.
   */
  protected function markCancelled(ChampionMembership $membership): void {
    if (!in_array($membership->status(), [ChampionMembership::ACTIVE, ChampionMembership::MISSED], TRUE)) {
      return;
    }
    $membership->set('status', ChampionMembership::CANCELLED)->save();
    $this->send('cancelled', $membership);
  }

  /**
   * Ends a membership, and the role that came with it.
   */
  protected function end(ChampionMembership $membership): void {
    $membership->set('status', ChampionMembership::ENDED)->save();
    $account = $membership->getOwner();
    if ($account && !$membership->get('keep_role')->value && !$this->current($account->id())) {
      $account->removeRole('champion');
      $account->save();
    }
  }

  /**
   * Finds or creates the account of a guest who buys a membership.
   */
  protected function accountFor(OrderInterface $order, bool &$new): UserInterface {
    $storage = $this->entityTypeManager->getStorage('user');
    $accounts = $storage->loadByProperties(['mail' => $order->getEmail()]);
    if ($accounts) {
      return reset($accounts);
    }
    $name = mb_substr($order->getEmail(), 0, UserInterface::USERNAME_MAX_LENGTH);
    if ($storage->loadByProperties(['name' => $name])) {
      $name = 'member-' . $order->id();
    }
    $account = $storage->create([
      'name' => $name,
      'mail' => $order->getEmail(),
      'status' => 1,
    ]);
    $account->save();
    $new = TRUE;
    $this->afterwards(fn() => $this->mail->mail('saho_payfast', 'welcome', $account->getEmail(), $account->getPreferredLangcode(), ['account' => $account]));
    return $account;
  }

  /**
   * Shows a member on the Wall of Champions who asked for it.
   */
  protected function wall(UserInterface $account, OrderInterface $order): void {
    $name = trim((string) $order->getData('saho_wall_name', ''));
    if ($name !== '' && $account->hasField('field_champion_wall_opt_in')) {
      $account->set('field_champion_wall_opt_in', TRUE);
      $account->set('field_first_name', $name);
      $account->set('field_last_name', NULL);
      $account->save();
    }
  }

  /**
   * Sends an email about a membership.
   */
  protected function send(string $key, ChampionMembership $membership): void {
    $account = $membership->getOwner();
    if ($account?->getEmail()) {
      $this->afterwards(fn() => $this->mail->mail('saho_payfast', $key, $account->getEmail(), $account->getPreferredLangcode(), ['membership' => $membership]));
    }
  }

  /**
   * Finds the membership of a PayFast subscription.
   */
  protected function byToken(string $token): ?ChampionMembership {
    $found = $this->storage()->loadByProperties(['token' => $token]);
    return reset($found) ?: NULL;
  }

  /**
   * Tells whether a payment has been recorded already.
   */
  protected function isKnown(string $payment_id): bool {
    return (bool) $this->entityTypeManager->getStorage('commerce_payment')->getQuery()
      ->accessCheck(FALSE)
      ->condition('remote_id', $payment_id)
      ->range(0, 1)
      ->execute();
  }

  /**
   * Tells whether an account ever had a recurring membership.
   */
  protected function hasRecord(int|string $uid): bool {
    return (bool) $this->storage()->loadByProperties(['uid' => $uid]);
  }

  /**
   * Tells whether an account was a Champion before its first membership.
   */
  protected function keepsRole(int|string $uid): bool {
    return (bool) $this->storage()->loadByProperties(['uid' => $uid, 'keep_role' => TRUE]);
  }

  /**
   * The storage of memberships.
   */
  protected function storage() {
    return $this->entityTypeManager->getStorage('saho_membership');
  }

}
