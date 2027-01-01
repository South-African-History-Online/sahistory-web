<?php

namespace Drupal\Tests\wall_of_champions\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the name for the Wall of Champions on the account form.
 */
#[Group('wall_of_champions')]
#[RunTestsInSeparateProcesses]
class WallNameTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'wall_of_champions'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'user']);
    foreach (['field_first_name', 'field_last_name'] as $name) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'user', 'type' => 'string'])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'user', 'bundle' => 'user'])->save();
    }
  }

  /**
   * Tests setting, keeping and clearing the name.
   */
  public function testName(): void {
    $account = User::create([
      'name' => 'member',
      'mail' => 'member@example.com',
      'status' => 1,
      'field_first_name' => 'Thandi',
      'field_last_name' => 'M',
    ]);
    $account->save();

    $this->assertSame(['Thandi', 'M'], $this->submit($account->id(), 'Thandi M'));
    $this->assertSame(['Thandi Mokoena', NULL], $this->submit($account->id(), ' Thandi Mokoena '));
    $this->assertSame([NULL, NULL], $this->submit($account->id(), ''));
  }

  /**
   * Saves the account form and returns the stored names.
   */
  protected function submit(int|string $id, string $name): array {
    $account = User::load($id);
    $form_object = $this->container->get('entity_type.manager')->getFormObject('user', 'default')->setEntity($account);
    $form_state = (new FormState())->setValues([
      'name' => 'member',
      'mail' => 'member@example.com',
      'wall_name' => $name,
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);
    $this->assertSame([], $form_state->getErrors());
    $account = $this->container->get('entity_type.manager')->getStorage('user')->loadUnchanged($id);
    return [$account->get('field_first_name')->value, $account->get('field_last_name')->value];
  }

}
