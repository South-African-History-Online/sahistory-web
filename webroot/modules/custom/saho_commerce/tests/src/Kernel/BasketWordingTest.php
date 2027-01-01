<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_commerce\Kernel;

use Drupal\Tests\commerce_cart\Kernel\CartKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that buyers read "basket", also after a Commerce update.
 */
#[Group('saho_commerce')]
#[RunTestsInSeparateProcesses]
class BasketWordingTest extends CartKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['saho_commerce'];

  /**
   * Tests the page title and that Commerce still uses the strings we replace.
   */
  public function testWording(): void {
    $title = $this->container->get('router.route_provider')->getRouteByName('commerce_cart.page')->getDefault('_title');
    // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
    $this->assertSame('Basket', (string) t($title));

    $source = '';
    $path = $this->container->get('extension.list.module')->getPath('commerce') . '/modules';
    foreach ([
      'cart/src/Form/AddToCartForm.php',
      'cart/src/EventSubscriber/CartEventSubscriber.php',
      'cart/src/Plugin/views/field/EditQuantity.php',
      'checkout/src/Controller/CheckoutController.php',
    ] as $file) {
      $source .= file_get_contents($this->root . '/' . $path . '/' . $file);
    }
    foreach ([
      'Add to cart',
      'Update cart',
      '@entity added to <a href=":url">your cart</a>.',
      'Your shopping cart has been updated.',
      'Add some items to your cart and then try checking out.',
    ] as $string) {
      $this->assertStringContainsString("'$string'", $source);
      // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
      $this->assertStringNotContainsString('cart', (string) t($string));
    }
  }

}
