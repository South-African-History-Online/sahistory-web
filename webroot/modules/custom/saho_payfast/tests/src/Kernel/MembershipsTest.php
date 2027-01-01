<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_payfast\Kernel;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Test\AssertMailTrait;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderType;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItem;
use Drupal\commerce_order\Entity\OrderItemType;
use Drupal\commerce_payment\Entity\Payment;
use Drupal\commerce_payment\Entity\PaymentGateway;
use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductVariation;
use Drupal\saho_commerce\Form\SupportForm;
use Drupal\saho_payfast\Entity\ChampionMembership;
use Drupal\saho_payfast\PayfastRedirectForm;
use Drupal\Tests\commerce_order\Kernel\OrderKernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests memberships from the first payment to the end.
 */
#[Group('saho_payfast')]
#[RunTestsInSeparateProcesses]
class MembershipsTest extends OrderKernelTestBase {

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'commerce_payment',
    'commerce_checkout',
    'commerce_cart',
    'commerce_shipping',
    'physical',
    'commerce_payfast',
    'champion_access',
    'saho_donate',
    'saho_commerce',
    'saho_payfast',
  ];

  /**
   * The time that the shop sees.
   */
  protected int $now;

  /**
   * What PayFast answers: VALID, INVALID, or nothing when it is down.
   */
  protected string $answer = 'VALID';

  /**
   * Whether PayFast refuses to cancel.
   */
  protected bool $refuse = FALSE;

  /**
   * Whether PayFast does not know the subscription.
   */
  protected bool $unknown = FALSE;

  /**
   * What PayFast says about the subscription.
   */
  protected string $status = 'ACTIVE';

  /**
   * How many payments PayFast says it collected.
   */
  protected int $collected = 1;

  /**
   * The calls to the subscription API.
   */
  protected array $calls = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('commerce_payment');
    $this->installSchema('user', ['users_data']);
    $this->installEntitySchema('saho_membership');
    $this->installConfig(['commerce_payment', 'commerce_checkout']);
    $this->container->get('commerce_price.currency_importer')->import('ZAR');
    OrderType::load('default')->setSendReceipt(TRUE)->setReceiptBcc('staff@example.com')->save();
    // The first account skips all access rules.
    $this->createUser();
    Role::create(['id' => 'champion', 'label' => 'Champion'])->save();
    PaymentGateway::create([
      'id' => 'payfast',
      'label' => 'PayFast',
      'plugin' => 'payfast',
      'configuration' => [
        'mode' => 'test',
        'merchant_id' => '100',
        'merchant_key' => 'key',
        'passphrase' => 'test phrase',
        'debug' => FALSE,
        'payment_method_types' => ['credit_card'],
      ],
    ])->save();

    $this->now = strtotime('2027-01-31 10:00 Africa/Johannesburg');
    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturnCallback(fn(): int => $this->now);
    $time->method('getRequestTime')->willReturnCallback(fn(): int => $this->now);
    $this->container->set('datetime.time', $time);
    $this->container->set('http_client', new Client(['handler' => $this->payfast(...)]));
  }

  /**
   * Plays the part of PayFast.
   */
  protected function payfast(RequestInterface $request): PromiseInterface {
    if ($this->answer === '') {
      return Create::rejectionFor(new ConnectException('No answer', $request));
    }
    $path = $request->getUri()->getPath();
    if ($path === '/eng/query/validate') {
      $this->assertSame('sandbox.payfast.co.za', $request->getUri()->getHost());
      return Create::promiseFor(new Response(200, [], $this->answer));
    }
    $this->assertSame('testing=true', $request->getUri()->getQuery());
    $this->assertFalse($request->hasHeader('passphrase'));
    $this->calls[] = basename($path) . ' ' . basename(dirname($path));
    if ($this->unknown) {
      return Create::promiseFor(new Response(200, [], '{"error": "Subscription not found"}'));
    }
    if ($this->refuse && basename($path) === 'cancel') {
      return Create::promiseFor(new Response(200, [], '{"code": 400, "status": "failed", "data": {"response": false}}'));
    }
    return Create::promiseFor(new Response(200, [], json_encode([
      'code' => 200,
      'status' => 'success',
      'data' => ['response' => ['cycles_complete' => $this->collected, 'status_text' => $this->status]],
    ])));
  }

  /**
   * Tests that the dates follow PayFast, not the arrival of the notification.
   */
  public function testLateNotification(): void {
    $order = $this->order('monthly', 'guest@example.com');
    $this->now = strtotime('2027-02-01 00:10 Africa/Johannesburg');
    $this->notify($order, ['token' => 'tok-1', 'billing_date' => '2027-01-31']);
    $this->assertSame('28 Feb 2027', $this->until($this->membership('tok-1')));
    $this->now = strtotime('2027-02-28 06:00 Africa/Johannesburg');
    $this->notify($order, ['token' => 'tok-1', 'billing_date' => '2027-02-28', 'pf_payment_id' => '2']);
    $this->assertSame('31 Mar 2027', $this->until($this->membership('tok-1')));
  }

  /**
   * Tests that a date that cannot be right does no harm.
   */
  public function testWrongBillingDate(): void {
    foreach (['0000-00-00', '2020-01-01', '2027-06-01', 'soon', ''] as $i => $date) {
      $order = $this->order('monthly', "guest$i@example.com");
      $values = ['token' => "tok-$i", 'billing_date' => $date, 'pf_payment_id' => "p$i"];
      $this->assertSame(200, $this->notify($order, $values));
      $this->assertSame('28 Feb 2027', $this->until($this->membership("tok-$i")));
    }
  }

  /**
   * Tests that PayFast stops collecting for an order that is gone.
   */
  public function testMissingOrder(): void {
    $order = $this->order('monthly', 'guest@example.com');
    $order->delete();
    $this->assertSame(200, $this->notify($order, ['token' => 'tok-1']));
    $this->assertCount(0, ChampionMembership::loadMultiple());
    $this->assertContains('cancel tok-1', $this->calls);
  }

  /**
   * Tests a guest from the first payment to a renewal and a cancellation.
   */
  public function testMembershipOfGuest(): void {
    $order = $this->order('monthly', 'guest@example.com', NULL, 'Thandi M');
    $this->assertSame(200, $this->notify($order, ['token' => 'tok-1']));

    $order = $this->reload($order);
    $this->assertSame('completed', $order->getState()->getId());
    $account = $this->guest();
    $this->assertInstanceOf(UserInterface::class, $account);
    $this->assertEquals($account->id(), $order->getCustomerId());
    $this->assertTrue($account->hasRole('champion'));
    $this->assertCount(1, $this->getMails(['key' => 'welcome']));
    $this->assertArrayNotHasKey('Bcc', $this->getMails(['key' => 'welcome'])[0]['headers']);
    $receipt = $this->getMails(['key' => 'order_receipt'])[0];
    $this->assertSame('staff@example.com', $receipt['headers']['Bcc']);
    $this->assertStringContainsString('renews every month until you cancel', preg_replace('/\s+/', ' ', $receipt['body']));
    $membership = $this->membership('tok-1');
    $this->assertSame('28 Feb 2027', $this->until($membership));

    // The same notification again changes nothing.
    $this->assertSame(200, $this->notify($order, ['token' => 'tok-1']));
    $this->assertCount(1, $this->payments());
    $this->assertSame('28 Feb 2027', $this->until($this->membership('tok-1')));

    // The next month has its own order and receipt.
    $this->now = strtotime('2027-02-28 06:00 Africa/Johannesburg');
    $this->assertSame(200, $this->notify($order, ['token' => 'tok-1', 'pf_payment_id' => '2']));
    $this->assertCount(2, $this->payments());
    $renewal = Order::load(max(array_keys(Order::loadMultiple())));
    $this->assertNotEquals($order->id(), $renewal->id());
    $this->assertSame('completed', $renewal->getState()->getId());
    $this->assertEquals($account->id(), $renewal->getCustomerId());
    $this->assertTrue($renewal->getTotalPaid()->equals(new Price('100', 'ZAR')));
    $this->assertSame('31 Mar 2027', $this->until($this->membership('tok-1')));

    // Cancelled at PayFast: the paid period stays.
    $this->notify($order, ['token' => 'tok-1', 'payment_status' => 'CANCELLED', 'pf_payment_id' => '']);
    $this->notify($order, ['token' => 'tok-1', 'payment_status' => 'CANCELLED', 'pf_payment_id' => '']);
    $this->assertSame('cancelled', $this->membership('tok-1')->status());
    $this->assertCount(1, $this->getMails(['key' => 'cancelled']));
    $this->assertSame('staff@example.com', $this->getMails(['key' => 'cancelled'])[0]['headers']['Bcc']);
    $this->daily('2027-03-30');
    $this->assertSame('cancelled', $this->membership('tok-1')->status());
    $this->assertTrue($this->isChampion($account));
    $this->daily('2027-04-02');
    $this->assertSame('ended', $this->membership('tok-1')->status());
    $this->assertFalse($this->isChampion($account));

    // The paid orders do not give the role back at the next login.
    $this->container->get('champion_access.role_service')->ensureChampionRole(User::load($account->id()));
    $this->assertFalse($this->isChampion($account));
  }

  /**
   * Tests the days of grace and the emails after a missed payment.
   */
  public function testMissedPayment(): void {
    $account = $this->createUser();
    $this->notify($this->order('monthly', $account->getEmail(), $account), ['token' => 'tok-1']);
    $this->daily('2027-02-28');
    $this->assertSame('active', $this->membership('tok-1')->status());

    // PayFast does not answer: nobody is blamed.
    $this->answer = '';
    $this->daily('2027-03-02');
    $this->assertSame('active', $this->membership('tok-1')->status());
    $this->answer = 'VALID';

    $this->daily('2027-03-02');
    $this->daily('2027-03-03');
    $this->assertSame('missed', $this->membership('tok-1')->status());
    $mails = $this->getMails(['key' => 'missed']);
    $this->assertCount(1, $mails);
    $this->assertStringContainsString('14 March 2027', $mails[0]['body']);
    $this->assertTrue($this->isChampion($account));

    $this->daily('2027-03-11');
    $this->daily('2027-03-12');
    $this->assertCount(1, $this->getMails(['key' => 'reminder']));

    // A late payment repairs everything and keeps the date.
    $late = clone $this->membership('tok-1');
    $this->notify(Order::load($late->get('order_id')->target_id), ['token' => 'tok-1', 'pf_payment_id' => '2']);
    $this->assertSame('active', $this->membership('tok-1')->status());
    $this->assertSame('31 Mar 2027', $this->until($this->membership('tok-1')));

    // Nothing arrives the next time.
    $this->collected = 2;
    foreach (['2027-04-02', '2027-04-11'] as $day) {
      $this->daily($day);
    }
    // PayFast has to stop the payments before the membership ends.
    $this->refuse = TRUE;
    $this->daily('2027-04-15');
    $this->assertSame('missed', $this->membership('tok-1')->status());
    $this->refuse = FALSE;
    $this->daily('2027-04-16');
    $this->assertSame('ended', $this->membership('tok-1')->status());
    $this->assertCount(1, $this->getMails(['key' => 'ended']));
    $this->assertFalse($this->isChampion($account));
    $this->assertContains('cancel tok-1', $this->calls);
  }

  /**
   * Tests a payment that PayFast collected without telling the shop.
   */
  public function testLostNotification(): void {
    $account = $this->createUser();
    $this->notify($this->order('yearly', $account->getEmail(), $account), [
      'token' => 'tok-1',
      'amount_gross' => '1000.00',
    ]);
    $this->assertSame('31 Jan 2028', $this->until($this->membership('tok-1')));
    $this->collected = 2;
    $this->daily('2028-02-02');
    $this->assertSame('active', $this->membership('tok-1')->status());
    $this->assertSame('31 Jan 2029', $this->until($this->membership('tok-1')));

    // The notification comes late: an order, but not another year.
    $this->notify(Order::load($this->membership('tok-1')->get('order_id')->target_id), [
      'token' => 'tok-1',
      'pf_payment_id' => '2',
      'amount_gross' => '1000.00',
    ]);
    $this->assertCount(2, $this->payments());
    $this->assertSame('31 Jan 2029', $this->until($this->membership('tok-1')));
    $this->assertCount(0, $this->getMails(['key' => 'missed']));
  }

  /**
   * Tests that people who were Champions before stay Champions.
   */
  public function testEarlierChampionKeepsRole(): void {
    // Paid once, before memberships were repeated.
    $once = $this->createUser();
    $this->notify($this->order('monthly', $once->getEmail(), $once));
    $this->assertTrue($this->isChampion($once));
    $this->assertCount(0, ChampionMembership::loadMultiple());

    $this->notify($this->order('monthly', $once->getEmail(), $once), ['token' => 'tok-1', 'pf_payment_id' => '2']);
    $this->assertTrue((bool) $this->membership('tok-1')->get('keep_role')->value);
    $this->container->get('saho_payfast.memberships')->cancel($this->membership('tok-1'));
    $this->daily('2027-03-05');
    $this->assertSame('ended', $this->membership('tok-1')->status());
    $this->assertTrue($this->isChampion($once));
  }

  /**
   * Tests that a new choice replaces a membership, but not for a guest.
   */
  public function testReplacement(): void {
    $account = $this->createUser();
    $this->notify($this->order('monthly', $account->getEmail(), $account), ['token' => 'tok-1']);

    // Anybody can type this email address.
    $this->notify($this->order('monthly', $account->getEmail()), ['token' => 'tok-2', 'pf_payment_id' => '2']);
    $this->assertSame('active', $this->membership('tok-1')->status());
    $this->assertSame('active', $this->membership('tok-2')->status());

    $this->notify($this->order('yearly', $account->getEmail(), $account), [
      'token' => 'tok-3',
      'pf_payment_id' => '3',
      'amount_gross' => '1000.00',
    ]);
    $this->assertSame('cancelled', $this->membership('tok-1')->status());
    $this->assertSame('cancelled', $this->membership('tok-2')->status());
    $this->assertSame('active', $this->membership('tok-3')->status());
    $this->daily('2027-03-05');
    $this->assertTrue($this->isChampion($account));
  }

  /**
   * Tests notifications that the shop must not accept.
   */
  public function testRefusedNotifications(): void {
    $order = $this->order('monthly', 'guest@example.com');
    $this->assertSame(400, $this->notify($order, ['token' => 'tok-1'], 'wrong'));
    $this->assertSame(400, $this->notify($order, ['token' => 'tok-1', 'merchant_id' => '101']));
    $this->answer = 'INVALID';
    $this->assertSame(400, $this->notify($order, ['token' => 'tok-1']));
    $this->answer = '';
    $this->assertSame(503, $this->notify($order, ['token' => 'tok-1']));
    $this->assertCount(0, $this->payments());

    // Too little money: the payment is recorded, the order stays open.
    $this->answer = 'VALID';
    $this->assertSame(200, $this->notify($order, ['token' => 'tok-1', 'amount_gross' => '1.00']));
    $this->assertSame('draft', $this->reload($order)->getState()->getId());
    $this->assertCount(0, ChampionMembership::loadMultiple());
    // Nothing is done for the buyer, and PayFast takes no more money.
    $this->assertEquals(0, $this->reload($order)->getCustomerId());
    $this->assertNull($this->guest());
    $this->assertContains('cancel tok-1', $this->calls);
  }

  /**
   * Tests that a failure halfway leaves nothing, so that a repeat works.
   */
  public function testFailureHalfway(): void {
    $order = $this->order('monthly', 'guest@example.com');
    $schema = $this->container->get('database')->schema();
    $schema->renameTable('saho_membership', 'saho_membership_away');
    try {
      $this->notify($order, ['token' => 'tok-1']);
      $this->fail('The failure must reach PayFast.');
    }
    catch (\Exception) {
      $schema->renameTable('saho_membership_away', 'saho_membership');
    }
    foreach (['commerce_payment', 'commerce_order', 'user'] as $type) {
      $this->container->get('entity_type.manager')->getStorage($type)->resetCache();
    }
    $this->assertCount(0, $this->payments());
    $this->assertCount(0, $this->getMails(['key' => 'welcome']));

    $this->assertSame(200, $this->notify($order, ['token' => 'tok-1']));
    $this->assertCount(1, $this->payments());
    $this->assertSame('active', $this->membership('tok-1')->status());
  }

  /**
   * Tests that a closed account is not charged, also when PayFast was down.
   */
  public function testBlockedAccount(): void {
    $account = $this->createUser();
    $this->notify($this->order('monthly', $account->getEmail(), $account), ['token' => 'tok-1']);
    $this->answer = '';
    $account = User::load($account->id());
    $account->block()->save();
    $this->assertSame('active', $this->membership('tok-1')->status());
    $this->answer = 'VALID';
    $this->daily('2027-02-02');
    $this->assertSame('cancelled', $this->membership('tok-1')->status());
  }

  /**
   * Tests that a second payment of one order starts no second membership.
   */
  public function testOrderPaidTwice(): void {
    $order = $this->order('monthly', 'guest@example.com');
    $this->notify($order, ['token' => 'tok-1']);
    $this->notify($order, ['token' => 'tok-2', 'pf_payment_id' => '2']);
    $this->assertCount(2, $this->payments());
    $this->assertCount(1, ChampionMembership::loadMultiple());
    $this->assertContains('cancel tok-2', $this->calls);
  }

  /**
   * Tests cancelling what PayFast has already cancelled.
   */
  public function testCancelledAtPayfastAlready(): void {
    $account = $this->createUser();
    $this->notify($this->order('monthly', $account->getEmail(), $account), ['token' => 'tok-1']);
    $memberships = $this->container->get('saho_payfast.memberships');
    $this->refuse = TRUE;
    $this->assertFalse($memberships->cancel($this->membership('tok-1')));
    $this->assertSame('active', $this->membership('tok-1')->status());

    $this->status = 'CANCELLED';
    $stale = clone $this->membership('tok-1');
    $this->membership('tok-1')->set('payments', 2)->save();
    $this->assertTrue($memberships->cancel($stale));
    $this->assertSame('cancelled', $this->membership('tok-1')->status());
    // What came in meanwhile is kept.
    $this->assertEquals(2, $this->membership('tok-1')->get('payments')->value);
    $this->assertCount(1, $this->getMails(['key' => 'cancelled']));
  }

  /**
   * Tests that a subscription PayFast does not know changes nothing.
   */
  public function testUnknownSubscription(): void {
    $account = $this->createUser();
    $this->notify($this->order('monthly', $account->getEmail(), $account), ['token' => 'tok-1']);
    $this->unknown = TRUE;
    $this->daily('2027-03-20');
    $this->assertSame('active', $this->membership('tok-1')->status());
    $this->assertCount(0, $this->getMails(['key' => 'missed']));
  }

  /**
   * Tests a once-off gift, which has no product.
   */
  public function testGift(): void {
    OrderItemType::create(['id' => 'donation', 'label' => 'Gift', 'orderType' => 'default'])->save();
    $item = OrderItem::create(['type' => 'donation', 'title' => 'A gift to SAHO', 'quantity' => 1]);
    $item->setUnitPrice(new Price('100', 'ZAR'), TRUE);
    $item->save();
    $order = Order::create([
      'type' => 'default',
      'store_id' => $this->store->id(),
      'mail' => 'guest@example.com',
      'order_items' => [$item],
      'payment_gateway' => 'payfast',
    ]);
    $order->save();
    $data = $this->redirectData($order);
    $this->assertSame('100.00', $data['amount']);
    $this->assertArrayNotHasKey('subscription_type', $data);

    $this->assertSame(200, $this->notify($order));
    $this->assertSame('completed', $this->reload($order)->getState()->getId());
    $this->assertNull($this->guest());

    // With a membership in the same order, only the membership repeats.
    $order = $this->order('monthly', 'guest@example.com');
    $gift = $item->createDuplicate();
    $gift->set('order_id', NULL)->save();
    $order->addItem($gift);
    $order->save();
    $data = $this->redirectData($order);
    $this->assertSame('200.00', $data['amount']);
    $this->assertSame('100.00', $data['recurring_amount']);
    $this->assertSame(3, $data['frequency']);
  }

  /**
   * Builds the request to PayFast, and checks its signature.
   */
  protected function redirectData(OrderInterface $order): array {
    $payment = Payment::create([
      'payment_gateway' => 'payfast',
      'order_id' => $order->id(),
      'amount' => $order->getBalance(),
    ]);
    $plugin = $this->container->get('plugin_form.factory')
      ->createInstance(PaymentGateway::load('payfast')->getPlugin(), 'offsite-payment');
    $this->assertInstanceOf(PayfastRedirectForm::class, $plugin);
    $plugin->setEntity($payment);
    $form = $plugin->buildConfigurationForm([
      '#return_url' => 'https://example.com/return',
      '#cancel_url' => 'https://example.com/cancel',
      '#parents' => [],
    ], new FormState());
    $this->assertSame('https://sandbox.payfast.co.za/eng/process', $form['#redirect_url']);
    $data = array_map(static fn(array $field) => $field['#value'], array_filter($form, static fn($field): bool => is_array($field) && isset($field['#value'])));
    $query = implode('&', array_map(
      static fn($key, $value) => $key . '=' . urlencode((string) $value),
      array_keys(array_diff_key($data, ['signature' => TRUE])),
      array_diff_key($data, ['signature' => TRUE]),
    ));
    $this->assertSame(md5($query . '&passphrase=test+phrase'), $data['signature']);
    return $data;
  }

  /**
   * Tests who may cancel a membership.
   */
  public function testAccess(): void {
    $account = $this->createUser();
    $this->notify($this->order('monthly', $account->getEmail(), $account), ['token' => 'tok-1']);
    $membership = $this->membership('tok-1');
    $this->assertTrue($membership->access('update', $account));
    $this->assertFalse($membership->access('update', $this->createUser()));
    $this->assertFalse($membership->access('update', User::getAnonymousUser()));
    $account->delete();
    $this->assertContains('cancel tok-1', $this->calls);
  }

  /**
   * The account of the guest, if there is one.
   */
  protected function guest(): ?UserInterface {
    $found = $this->container->get('entity_type.manager')->getStorage('user')->loadByProperties(['mail' => 'guest@example.com']);
    return reset($found) ?: NULL;
  }

  /**
   * Creates an order for a membership.
   */
  protected function order(string $kind, string $mail, ?UserInterface $account = NULL, string $wall = ''): OrderInterface {
    $sku = SupportForm::MEMBERSHIPS[$kind === 'monthly' ? 'monthly' : 'champion'];
    $price = new Price($kind === 'monthly' ? '100' : '1000', 'ZAR');
    /** @var \Drupal\commerce_product\ProductVariationStorageInterface $variations */
    $variations = $this->container->get('entity_type.manager')->getStorage('commerce_product_variation');
    $found = $variations->loadBySku($sku);
    if (!$found) {
      $found = ProductVariation::create(['type' => 'default', 'sku' => $sku, 'title' => $sku, 'price' => $price]);
      $found->save();
      Product::create(['type' => 'default', 'title' => $sku, 'variations' => [$found], 'stores' => [$this->store]])->save();
      $found = $this->reloadEntity($found);
    }
    $item = OrderItem::create(['type' => 'default', 'purchased_entity' => $found, 'title' => $sku, 'quantity' => 1]);
    $item->setUnitPrice($price, TRUE);
    $item->save();
    $order = Order::create([
      'type' => 'default',
      'store_id' => $this->store->id(),
      'uid' => $account?->id() ?? 0,
      'mail' => $mail,
      'order_items' => [$item],
      'payment_gateway' => 'payfast',
    ]);
    $order->setData('saho_wall_name', $wall);
    $order->save();
    return $order;
  }

  /**
   * Sends the notification of a payment and returns the status of the answer.
   */
  protected function notify(OrderInterface $order, array $values = [], ?string $signature = NULL): int {
    $data = $values + [
      'm_payment_id' => $order->id(),
      'pf_payment_id' => '1',
      'payment_status' => 'COMPLETE',
      'amount_gross' => '100.00',
      'custom_int1' => $order->id(),
      'name_first' => '',
      'merchant_id' => '100',
    ];
    $query = implode('&', array_map(static fn($key, $value) => $key . '=' . urlencode((string) $value), array_keys($data), $data));
    $data['signature'] = $signature ?? md5($query . '&passphrase=test+phrase');
    $gateway = PaymentGateway::load('payfast');
    /** @var \Drupal\saho_payfast\PayfastGateway $plugin */
    $plugin = $gateway->getPlugin();
    return $plugin->onNotify(Request::create('/payment/notify/payfast', 'POST', $data))->getStatusCode();
  }

  /**
   * Runs the daily check on a day.
   */
  protected function daily(string $day): void {
    $this->now = strtotime($day . ' 12:00 Africa/Johannesburg');
    $this->container->get('saho_payfast.memberships')->daily();
  }

  /**
   * Loads a membership as it is stored.
   */
  protected function membership(string $token): ChampionMembership {
    $storage = $this->container->get('entity_type.manager')->getStorage('saho_membership');
    $storage->resetCache();
    $found = $storage->loadByProperties(['token' => $token]);
    return reset($found);
  }

  /**
   * The last paid day.
   */
  protected function until(ChampionMembership $membership): string {
    return (new \DateTimeImmutable('@' . $membership->get('paid_until')->value))
      ->setTimezone(new \DateTimeZone('Africa/Johannesburg'))->format('j M Y');
  }

  /**
   * Tells whether an account has the role now.
   */
  protected function isChampion(UserInterface $account): bool {
    return $this->container->get('entity_type.manager')->getStorage('user')->loadUnchanged($account->id())->hasRole('champion');
  }

  /**
   * All recorded payments.
   */
  protected function payments(): array {
    return $this->container->get('entity_type.manager')->getStorage('commerce_payment')->loadMultiple();
  }

  /**
   * Loads an order as it is stored.
   */
  protected function reload(OrderInterface $order): OrderInterface {
    return $this->container->get('entity_type.manager')->getStorage('commerce_order')->loadUnchanged($order->id());
  }

}
