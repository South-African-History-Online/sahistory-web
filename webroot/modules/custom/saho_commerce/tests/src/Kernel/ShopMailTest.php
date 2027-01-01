<?php

namespace Drupal\Tests\saho_commerce\Kernel;

use Drupal\Core\Render\Markup;
use Drupal\saho_commerce\Plugin\Mail\ShopMail;
use Drupal\Tests\commerce_order\Kernel\OrderKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the style of the emails.
 */
#[Group('saho_commerce')]
#[RunTestsInSeparateProcesses]
class ShopMailTest extends OrderKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_checkout',
    'commerce_cart',
    'commerce_shipping',
    'physical',
    'filter',
    'saho_donate',
    'saho_commerce',
  ];

  /**
   * Tests both versions of an email.
   */
  public function testFormat(): void {
    $message = (new ShopMail())->format([
      'subject' => 'Fish & chips',
      'langcode' => 'en',
      'headers' => ['Content-Type' => 'text/plain', 'Content-Transfer-Encoding' => '8Bit'],
      'body' => [
        "Typed by a visitor: <script>alert(1)</script>\nhttps://example.com/a",
        Markup::create('<p>Mads Nørgaard</p>'),
      ],
    ]);

    $this->assertStringStartsWith('multipart/alternative; boundary=', $message['headers']['Content-Type']);
    $boundary = explode('=', $message['headers']['Content-Type'], 2)[1];
    $parts = explode("--$boundary", $message['body']);
    $this->assertCount(4, $parts);
    [$plain, $html] = array_map('quoted_printable_decode', [$parts[1], $parts[2]]);
    $this->assertStringContainsString('text/plain', $plain);
    $this->assertStringContainsString('Mads Nørgaard', $plain);
    $this->assertStringNotContainsString('<p>', $plain);
    $this->assertStringContainsString('Fish &amp; chips</h1>', $html);
    $this->assertStringContainsString('<p>Mads Nørgaard</p>', $html);
    $this->assertStringContainsString('&lt;script&gt;', $html);
    $this->assertStringNotContainsString('<script', $html);
    $this->assertStringContainsString('href="https://example.com/a"', $html);
  }

}
