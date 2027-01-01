<?php

declare(strict_types=1);

namespace Drupal\Tests\reference_blocked_users\Kernel;

use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Form\FormState;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests a user reference field that a site builder made in the Field UI.
 *
 * The module is installed inside each test, because the time of the install
 * decides which selection handler core stores in the field.
 *
 * @see \Drupal\field\Hook\FieldHooks::fieldConfigCreate()
 */
#[Group('reference_blocked_users')]
#[RunTestsInSeparateProcesses]
class UserReferenceFieldTest extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['field_ui'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // User 1 passes every access check, so no test may use that account.
    $this->createUser();
  }

  /**
   * Creates a user reference field with core's default settings.
   */
  protected function createUserField(): void {
    FieldStorageConfig::create([
      'field_name' => 'field_person',
      'entity_type' => 'entity_test',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'user'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_person',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
      'label' => 'Person',
    ])->save();
  }

  /**
   * Loads the field as it is stored.
   */
  protected function loadField(): FieldConfigInterface {
    $this->container->get('entity_type.manager')->getStorage('field_config')->resetCache();
    $field = FieldConfig::loadByName('entity_test', 'entity_test', 'field_person');
    $this->assertInstanceOf(FieldConfigInterface::class, $field);
    return $field;
  }

  /**
   * Installs the module, and signs in an editor who holds its permission.
   */
  protected function installAndSignIn(): void {
    $this->container->get('module_installer')->install(['reference_blocked_users']);
    $this->container = \Drupal::getContainer();
    $editor = $this->createUser(['reference blocked users']);
    $this->assertFalse($editor->hasPermission('administer users'));
    $this->setCurrentUser($editor);
  }

  /**
   * Returns the names that the field offers to the current user.
   *
   * @return string[]
   *   The account names, in alphabetical order.
   */
  protected function offeredNames(): array {
    $names = [];
    foreach (['active_alice', 'blocked_bob'] as $name) {
      $offered = $this->container->get('plugin.manager.entity_reference_selection')
        ->getSelectionHandler($this->loadField())
        ->getReferenceableEntities($name);
      $names = array_merge($names, array_values($offered['user'] ?? []));
    }
    return $names;
  }

  /**
   * Creates one active and one blocked account.
   */
  protected function createAccounts(): void {
    $this->createUser([], 'active_alice');
    $this->createUser([], 'blocked_bob')->block()->save();
  }

  /**
   * A field that existed before the module offers blocked accounts.
   */
  public function testFieldCreatedBeforeInstall(): void {
    $this->createAccounts();
    $this->createUserField();
    $this->assertSame('default:user', $this->loadField()->getSetting('handler'));

    $this->installAndSignIn();
    $this->assertSame(['active_alice', 'blocked_bob'], $this->offeredNames(), 'Stored handler: ' . $this->loadField()->getSetting('handler'));
  }

  /**
   * A field that is created after the module offers blocked accounts.
   */
  public function testFieldCreatedAfterInstall(): void {
    $this->createAccounts();
    $this->installAndSignIn();
    $this->createUserField();
    $this->assertSame(['active_alice', 'blocked_bob'], $this->offeredNames(), 'Stored handler: ' . $this->loadField()->getSetting('handler'));
  }

  /**
   * An older field works after its settings form is saved again.
   *
   * The form sends "default:user". Core replaces it while saving.
   */
  public function testOlderFieldSavedAgainInFieldUi(): void {
    $this->createAccounts();
    $this->createUserField();
    $this->installAndSignIn();

    $form_object = $this->container->get('entity_type.manager')->getFormObject('field_config', 'edit');
    $form_object->setEntity($this->loadField());
    $form_state = (new FormState())->setValues([
      'label' => 'Person',
      'settings' => ['handler' => 'default:user'],
      'op' => 'Save settings',
    ]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame(['active_alice', 'blocked_bob'], $this->offeredNames(), 'Stored handler: ' . $this->loadField()->getSetting('handler'));
  }

  /**
   * An older field keeps core's result for an editor without the permission.
   */
  public function testOlderFieldWithoutPermission(): void {
    $this->createAccounts();
    $this->createUserField();
    $this->installAndSignIn();
    $this->setCurrentUser($this->createUser(['access content']));
    $this->assertSame(['active_alice'], $this->offeredNames());
  }

  /**
   * A field that was saved with the module works after it is uninstalled.
   */
  public function testFieldAfterUninstall(): void {
    $this->installSchema('user', ['users_data']);
    $this->createAccounts();
    $this->installAndSignIn();
    $this->createUserField();
    $this->assertSame('default:reference_blocked_users', $this->loadField()->getSetting('handler'));

    $this->container->get('module_installer')->uninstall(['reference_blocked_users']);
    $this->container = \Drupal::getContainer();
    $this->assertSame('default:user', $this->loadField()->getSetting('handler'));
    $this->setCurrentUser($this->createUser(['access user profiles']));
    $this->assertSame(['active_alice'], $this->offeredNames());
  }

  /**
   * A broken field elsewhere does not stop the uninstall.
   */
  public function testUninstallWithBrokenFields(): void {
    $this->installSchema('user', ['users_data']);
    $this->installAndSignIn();
    $this->createUserField();
    $field = $this->loadField();
    $field->setSetting('handler_settings', ['sort' => ['field' => 'name', 'direction' => 'DESC']])->save();

    // Neither field has a storage. The second one uses this module's plugin.
    $broken = $this->config('field.field.entity_test.entity_test.field_person')->getRawData();
    foreach (['a_broken_text' => [], 'a_broken_person' => $broken['settings']] as $name => $settings) {
      $data = [
        'uuid' => $this->container->get('uuid')->generate(),
        'id' => "entity_test.entity_test.$name",
        'field_name' => $name,
        'settings' => $settings,
      ] + $broken;
      $data['dependencies'] = [];
      $this->container->get('config.storage')->write("field.field.entity_test.entity_test.$name", $data);
    }
    $GLOBALS['config']['field.field.entity_test.entity_test.field_person']['label'] = 'Overridden';

    $this->container->get('module_installer')->uninstall(['reference_blocked_users']);
    unset($GLOBALS['config']['field.field.entity_test.entity_test.field_person']);
    $this->container = \Drupal::getContainer();

    $this->assertFalse($this->container->get('module_handler')->moduleExists('reference_blocked_users'));
    $stored = $this->container->get('config.storage')->read('field.field.entity_test.entity_test.field_person');
    $this->assertSame('default:user', $stored['settings']['handler']);
    $this->assertSame(['field' => 'name', 'direction' => 'DESC'], $stored['settings']['handler_settings']['sort']);
    $this->assertSame('Person', $stored['label'], 'An overridden value is not stored.');
  }

}
