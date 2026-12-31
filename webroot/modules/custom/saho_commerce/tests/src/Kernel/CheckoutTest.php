<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_commerce\Kernel;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductVariation;
use Drupal\commerce_product\Entity\ProductVariationType;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\saho_commerce\Checkout\AddressFields;
use Drupal\saho_commerce\Checkout\Membership;
use Drupal\saho_commerce\Form\SupportForm;
use Drupal\Tests\commerce_cart\Kernel\CartKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests which questions the checkout asks for each kind of order.
 */
#[Group('saho_commerce')]
#[RunTestsInSeparateProcesses]
class CheckoutTest extends CartKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['commerce_checkout', 'physical', 'saho_donate', 'saho_commerce'];

  /**
   * Tests the steps for books, memberships and both together.
   */
  public function testSteps(): void {
    ProductVariationType::create([
      'id' => 'publication',
      'label' => 'Publication',
      'orderItemType' => 'default',
    ])->save();
    $field = ['field_name' => 'weight', 'entity_type' => 'commerce_product_variation'];
    FieldStorageConfig::create($field + [
      'type' => 'physical_measurement',
      'settings' => ['measurement_type' => 'weight'],
    ])->save();
    FieldConfig::create($field + ['bundle' => 'publication'])->save();
    // Delivery, frequency, asks for the address of a yearly member.
    $this->assertSteps(['publication' => 'BOOK'], TRUE, NULL, FALSE);
    $this->assertSteps(['default' => SupportForm::MEMBERSHIPS['monthly']], FALSE, 'monthly', FALSE);
    $this->assertSteps(['default' => SupportForm::MEMBERSHIPS['champion']], FALSE, 'yearly', TRUE);
    $this->assertSteps(['publication' => 'BOOK', 'default' => SupportForm::MEMBERSHIPS['patron']], TRUE, 'yearly', FALSE);
  }

  /**
   * Tests that a pickup does not ask for a street.
   */
  public function testAddressFields(): void {
    $hidden = static function (bool $street, string $country): array {
      $form = ['address' => ['widget' => [['address' => []]]]];
      AddressFields::limit($form, $street, $country);
      return array_keys($form['address']['widget'][0]['address']['#field_overrides']);
    };
    $this->assertContains('postalCode', $hidden(FALSE, 'ZA'));
    $this->assertNotContains('familyName', $hidden(FALSE, 'ZA'));
    $this->assertNotContains('postalCode', $hidden(TRUE, 'ZA'));
    $this->assertContains('addressLine2', $hidden(TRUE, 'ZA'));
    $this->assertNotContains('addressLine2', $hidden(TRUE, 'NL'));
  }

  /**
   * Checks the answers for one order.
   */
  protected function assertSteps(array $products, bool $delivery, ?string $kind, bool $address): void {
    $order = $this->order($products);
    $this->assertSame($delivery, Membership::hasDelivery($order));
    $this->assertSame($kind, Membership::kind($order));
    $flow = $this->container->get('plugin.manager.commerce_checkout_flow')->createInstance('multistep_default');
    $flow->setOrder($order);
    $panes = $this->container->get('plugin.manager.commerce_checkout_pane');
    foreach (['review' => $delivery, 'membership_address' => $address] as $id => $visible) {
      $pane = $panes->createInstance($id, [], $flow);
      $pane->setOrder($order);
      $this->assertSame($visible, $pane->isVisible(), $id);
    }
  }

  /**
   * Creates an order with one of each product.
   */
  protected function order(array $products): OrderInterface {
    $cart = $this->container->get('commerce_cart.cart_provider')->getCart('default', $this->store)
      ?? $this->container->get('commerce_cart.cart_provider')->createCart('default', $this->store);
    $this->cartManager->emptyCart($cart);
    foreach ($products as $type => $sku) {
      $variation = ProductVariation::create(['type' => $type, 'sku' => $sku, 'price' => new Price('10', 'USD')]);
      $variation->save();
      Product::create([
        'type' => 'default',
        'title' => $sku,
        'variations' => [$variation],
        'stores' => [$this->store],
      ])->save();
      $variation->setTitle($sku)->save();
      $this->cartManager->addEntity($cart, $variation);
    }
    return $cart;
  }

}
