<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_utils\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Editors can save dates from before 1900.
 *
 * @group saho_utils
 */
final class HistoricalDateTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'datetime',
    'saho_utils',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'node']);
    $this->setUpCurrentUser();

    NodeType::create(['type' => 'biography', 'name' => 'Biography'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_death',
      'entity_type' => 'node',
      'type' => 'datetime',
      'settings' => ['datetime_type' => 'date'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_death',
      'entity_type' => 'node',
      'bundle' => 'biography',
      'label' => 'Death date',
    ])->save();
    \Drupal::service('entity_display.repository')
      ->getFormDisplay('node', 'biography')
      ->setComponent('field_death', ['type' => 'datetime_default'])
      ->save();
  }

  /**
   * Submits the biography form with a date and returns the error on it.
   */
  private function submitDate(string $date): ?string {
    $form_object = \Drupal::entityTypeManager()->getFormObject('node', 'default');
    $form_object->setEntity(Node::create(['type' => 'biography']));
    $form_state = (new FormState())->setValues([
      'title' => [['value' => 'Sara Baartman']],
      'field_death' => [['value' => ['date' => $date]]],
      'op' => 'Save',
    ]);
    \Drupal::formBuilder()->submitForm($form_object, $form_state);
    $errors = $form_state->getErrors();
    return isset($errors['field_death][0][value']) ? (string) $errors['field_death][0][value'] : NULL;
  }

  /**
   * An old date is accepted, a year outside the range is not.
   */
  public function testYearRange(): void {
    $this->assertNull($this->submitDate('1815-12-29'));
    $this->assertStringContainsString('1000-2100', strip_tags((string) $this->submitDate('2815-12-29')));
  }

}
