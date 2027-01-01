<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_commerce\Kernel;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductVariation;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\Form\FormState;
use Drupal\saho_commerce\Form\SupportForm;
use Drupal\commerce_order\Entity\OrderItemType;
use Drupal\saho_commerce\Checkout\Membership;
use Drupal\saho_donate\Form\DonateForm;
use Drupal\Tests\commerce_cart\Kernel\CartKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests what the support chooser offers and where it leads.
 */
#[Group('saho_commerce')]
#[RunTestsInSeparateProcesses]
class SupportFormTest extends CartKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['commerce_checkout', 'saho_donate', 'saho_commerce'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('commerce_price.currency_importer')->import('ZAR');
    $this->setCurrentUser($this->createUser());
  }

  /**
   * Tests that prices and options come from the products only.
   */
  public function testOffer(): void {
    $this->assertSame(['once'], array_keys($this->form()['#rows']['give']));

    $monthly = $this->product('CHAMPION-MONTHLY', '100');
    $this->product('CHAMPION-ANNUAL', '1000');
    $this->product('CHAMPION-PATRON', '5000');
    $rows = $this->form()['#rows'];
    $this->assertSame(['monthly', 'yearly', 'once'], array_keys($rows['give']));
    $this->assertSame('R100', $rows['give']['monthly']['price']);
    $this->assertSame('From R1,000', $rows['give']['yearly']['price']);
    $this->assertSame('R5,000 a year', $rows['tier']['patron']['price']);

    $monthly->getProduct()->setUnpublished()->save();
    $form = $this->form();
    $this->assertSame(['yearly', 'once'], array_keys($form['#rows']['give']));
    $this->assertSame('yearly', $form['give']['#default_value']);
  }

  /**
   * Tests that a new membership replaces the earlier one and leaves books.
   */
  public function testMembership(): void {
    $this->product('CHAMPION-MONTHLY', '100');
    $this->product('CHAMPION-PATRON', '5000');
    $book = $this->product('BOOK', '250');
    $cart = $this->container->get('commerce_cart.cart_provider')->createCart('default', $this->store);
    $this->cartManager->addEntity($cart, $book);

    // An amount for a single gift does not matter here.
    $state = $this->submit(['give' => 'monthly', 'other' => '5']);
    $this->assertSame([], $state->getErrors());
    $this->assertSame('commerce_checkout.form', $state->getRedirect()->getRouteName());
    $this->assertSame(['BOOK' => 1, 'CHAMPION-MONTHLY' => 1], $this->lines($cart));

    $this->submit(['give' => 'yearly', 'tier' => 'patron']);
    $this->submit(['give' => 'yearly', 'tier' => 'patron']);
    $this->assertSame(['BOOK' => 1, 'CHAMPION-PATRON' => 1], $this->lines($cart));
    /** @var \Drupal\commerce_order\Entity\OrderInterface $saved */
    $saved = $this->reloadEntity($cart);
    $this->assertEquals(new Price('5250', 'ZAR'), $saved->getTotalPrice());
  }

  /**
   * Tests the amount of a single gift.
   */
  public function testOnce(): void {
    OrderItemType::create(['id' => 'donation', 'label' => 'Gift', 'orderType' => 'default'])->save();
    $give = function (array $values): OrderInterface {
      $route = $this->submit($values + ['give' => 'once', 'pay' => 'payfast'])->getRedirect();
      $this->assertSame('commerce_checkout.form', $route->getRouteName());
      return $this->container->get('entity_type.manager')->getStorage('commerce_order')
        ->loadUnchanged($route->getRouteParameters()['commerce_order']);
    };
    $cart = $give(['amount' => '200', 'other' => '']);
    $this->assertEquals(new Price('200', 'ZAR'), $cart->getTotalPrice());
    $this->assertFalse(Membership::hasDelivery($cart));

    // A second gift replaces the first, and stays as given after a refresh.
    $cart = $give(['amount' => '200', 'other' => '35']);
    $this->assertCount(1, $cart->getItems());
    $this->container->get('commerce_order.order_refresh')->refresh($cart);
    $this->assertEquals(new Price('35', 'ZAR'), $cart->getTotalPrice());

    $this->assertNotEmpty($this->submit(['give' => 'once', 'other' => '9'])->getErrors());
    $this->assertNotEmpty($this->submit(['give' => 'once', 'other' => '-50'])->getErrors());
    $this->assertNotEmpty($this->submit(['give' => 'once', 'other' => '12.5'])->getErrors());

    // Snapscan gets the amount in cents. PayPal takes no rand, so none is sent
    // and a wrong one does not matter.
    $away = fn(string $pay, string $other): string => $this
      ->submit(['give' => 'once', 'amount' => '200', 'pay' => $pay, 'other' => $other])
      ->getResponse()->headers->get('Location');
    $this->assertSame(DonateForm::SNAPSCAN_URL . '?amount=20000', $away('snapscan', ''));
    $this->assertSame(DonateForm::SNAPSCAN_URL . '?amount=3500', $away('snapscan', '35'));
    $this->assertSame(DonateForm::PAYPAL_URL, $away('paypal', '9'));
  }

  /**
   * Builds the form.
   */
  protected function form(): array {
    return $this->container->get('form_builder')->getForm(SupportForm::class);
  }

  /**
   * Submits the form.
   */
  protected function submit(array $values): FormState {
    $state = (new FormState())->setValues($values);
    $this->container->get('form_builder')->submitForm(SupportForm::class, $state);
    // Drupal hides the redirect of a form that code submits.
    return $state->setProgrammed(FALSE);
  }

  /**
   * Creates a published product with one variation.
   */
  protected function product(string $sku, string $price): ProductVariationInterface {
    $variation = ProductVariation::create([
      'type' => 'default',
      'sku' => $sku,
      'title' => $sku,
      'price' => new Price($price, 'ZAR'),
    ]);
    $variation->save();
    Product::create([
      'type' => 'default',
      'title' => $sku,
      'stores' => [$this->store],
      'variations' => [$variation],
    ])->save();
    return $this->reloadEntity($variation);
  }

  /**
   * SKU and quantity of each line.
   */
  protected function lines(OrderInterface $cart): array {
    $lines = [];
    /** @var \Drupal\commerce_order\Entity\OrderInterface $saved */
    $saved = $this->reloadEntity($cart);
    foreach ($saved->getItems() as $item) {
      $lines[$item->getPurchasedEntity()->get('sku')->value] = (int) $item->getQuantity();
    }
    ksort($lines);
    return $lines;
  }

}
