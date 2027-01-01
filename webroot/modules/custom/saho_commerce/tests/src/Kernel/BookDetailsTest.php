<?php

namespace Drupal\Tests\saho_commerce\Kernel;

use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Component\Serialization\Json;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\saho_commerce\BookDetails;
use Drupal\Tests\commerce\Kernel\CommerceKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the researched details do not replace later edits.
 */
#[Group('saho_commerce')]
#[RunTestsInSeparateProcesses]
class BookDetailsTest extends CommerceKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['commerce_product', 'file', 'image', 'path'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('commerce_product_variation');
    $this->installEntitySchema('commerce_product');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['commerce_product']);
    $fields = [
      'field_isbn' => 'string',
      'field_author' => 'string',
      'field_editor' => 'string',
      'field_images' => 'image',
    ];
    foreach ($fields as $name => $type) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'commerce_product', 'type' => $type])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'commerce_product', 'bundle' => 'default'])->save();
    }
  }

  /**
   * Tests empty, unchanged and edited values.
   */
  public function testApply(): void {
    $missing = File::create(['uri' => 'public://gone.jpg']);
    $missing->save();
    $product = Product::create([
      'type' => 'default',
      'title' => 'Kala Pani ',
      'field_images' => $missing,
      'field_author' => 'Wrong name',
      'field_editor' => 'Edited in the shop',
    ]);
    $product->save();
    $covers = dirname(__DIR__, 3) . '/content/covers';
    $book = [
      'id' => $product->id(),
      'title' => 'Kala Pani',
      'set' => [
        'field_isbn' => ['value' => '978-0-7957-0135-1'],
        'field_author' => ['value' => 'Right name', 'was' => 'Wrong name'],
        'field_editor' => ['value' => 'New editor', 'was' => 'Old editor'],
      ],
      'cover' => ['file' => 'in-transit.jpg', 'alt' => 'The cover'],
    ];
    $details = BookDetails::create($this->container);

    $report = $details->apply([$book, ['title' => 'Another title'] + $book], $covers);
    $this->assertStringContainsString('3 written, kept field_editor', $report[0]);
    $this->assertStringContainsString('skipped', $report[1]);
    $product = $this->reloadEntity($product);
    $this->assertInstanceOf(ProductInterface::class, $product);
    $this->assertSame('978-0-7957-0135-1', $product->get('field_isbn')->value);
    $this->assertSame('Right name', $product->get('field_author')->value);
    $this->assertSame('Edited in the shop', $product->get('field_editor')->value);
    $this->assertSame('The cover', $product->get('field_images')->first()->getValue()['alt']);
    $file = $product->get('field_images')->entity;
    $this->assertInstanceOf(FileInterface::class, $file);
    $this->assertFileExists($file->getFileUri());

    $this->assertStringContainsString(': 0 written', $details->apply([$book], $covers)[0]);
  }

  /**
   * Tests that every cover in the data exists.
   */
  public function testData(): void {
    $content = dirname(__DIR__, 3) . '/content';
    $books = Json::decode(file_get_contents($content . '/books.json'));
    $this->assertCount(31, $books);
    foreach (array_column($books, 'cover') as $cover) {
      $this->assertFileExists($content . '/covers/' . $cover['file']);
      $this->assertNotEmpty($cover['alt']);
    }
  }

}
