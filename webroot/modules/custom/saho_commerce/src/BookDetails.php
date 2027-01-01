<?php

namespace Drupal\saho_commerce;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileInterface;
use Drupal\file\FileRepositoryInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Fills in the researched details of the books.
 *
 * A value is written only if the field is empty, or still holds the value that
 * was there when the details were researched. Later edits are kept.
 */
class BookDetails implements ContainerInjectionInterface {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FileRepositoryInterface $fileRepository,
    protected FileSystemInterface $fileSystem,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('file.repository'),
      $container->get('file_system'),
    );
  }

  /**
   * Updates the books.
   *
   * @param array $books
   *   The books: 'id', 'title', 'set' (field name => 'value' and the earlier
   *   value 'was') and 'cover' ('file', 'alt', 'was').
   * @param string $covers
   *   The folder with the covers.
   *
   * @return string[]
   *   What was done and what was kept, one line for each book.
   */
  public function apply(array $books, string $covers): array {
    $report = [];
    foreach ($books as $book) {
      $product = $this->entityTypeManager->getStorage('commerce_product')->load($book['id']);
      if (!$product instanceof ProductInterface || trim($product->getTitle()) !== $book['title']) {
        $report[] = "{$book['id']} {$book['title']}: skipped, no product with this number and title";
        continue;
      }
      $written = $kept = [];
      foreach ($book['set'] as $field => $item) {
        if ($this->isUntouched($product, $field, $item['was'] ?? NULL)) {
          $this->write($product, $field, $item['value']);
          $written[] = $field;
        }
        else {
          $kept[] = $field;
        }
      }
      if (isset($book['cover'])) {
        $image = $product->get('field_images')->entity;
        // Some old records point to a file that is gone.
        $current = $image instanceof FileInterface && file_exists($image->getFileUri()) ? $image->getFilename() : NULL;
        if ($current === NULL || (isset($book['cover']['was']) && pathinfo($current, PATHINFO_FILENAME) === pathinfo($book['cover']['was'], PATHINFO_FILENAME))) {
          $this->writeCover($product, $covers . '/' . $book['cover']['file'], $book['cover']['alt']);
          $written[] = 'field_images';
        }
        else {
          $kept[] = 'field_images';
        }
      }
      if ($written) {
        $product->save();
      }
      $report[] = "{$book['id']} {$book['title']}: " . count($written) . ' written' . ($kept ? ', kept ' . implode(', ', $kept) : '');
    }
    return $report;
  }

  /**
   * Checks that a field is empty or still holds the earlier value.
   */
  protected function isUntouched(ProductInterface $product, string $field, ?string $was): bool {
    if ($product->get($field)->isEmpty()) {
      return TRUE;
    }
    if ($was === NULL) {
      return FALSE;
    }
    $current = $product->get($field)->value;
    if ($field === 'body') {
      return md5(preg_replace('/\s+/u', '', Html::decodeEntities(strip_tags($current)))) === $was;
    }
    return trim($current) === $was;
  }

  /**
   * Sets the value of a field.
   */
  protected function write(ProductInterface $product, string $field, string|int $value): void {
    $vocabularies = ['field_publisher' => 'publishers', 'field_category' => 'product_categories'];
    if (isset($vocabularies[$field])) {
      $storage = $this->entityTypeManager->getStorage('taxonomy_term');
      $properties = ['vid' => $vocabularies[$field], 'name' => $value];
      $term = current($storage->loadByProperties($properties)) ?: $storage->create($properties);
      if ($term->isNew()) {
        $term->save();
      }
      $value = ['target_id' => $term->id()];
    }
    elseif ($field === 'body') {
      $value = ['value' => $value, 'format' => $product->get('body')->format ?? 'basic_html'];
    }
    $product->set($field, $value);
  }

  /**
   * Stores a cover and makes it the only image of the book.
   */
  protected function writeCover(ProductInterface $product, string $source, string $alt): void {
    $folder = 'public://product-covers';
    $this->fileSystem->prepareDirectory($folder, FileSystemInterface::CREATE_DIRECTORY);
    $file = $this->fileRepository->writeData(file_get_contents($source), $folder . '/' . basename($source), FileExists::Rename);
    $product->set('field_images', ['target_id' => $file->id(), 'alt' => $alt]);
  }

}
