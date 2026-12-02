<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the entity adapter builds its element from an entity ID.
 *
 * A stored value or a declared default can be an entity ID. The element
 * shows the loaded entity, or stays empty when the ID does not load
 * (#3583053).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
#[Group('tool')]
final class EntityAdapterEntityIdTest extends KernelTestBase implements FormInterface {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'node', 'serialization', 'tool'];

  /**
   * The input definition the form is built for.
   */
  private InputDefinitionInterface $definition;

  /**
   * The value the form is built for.
   */
  private mixed $value = NULL;

  /**
   * The user the IDs point to.
   */
  private UserInterface $user;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->user = User::create(['name' => 'owner']);
    $this->user->save();
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'tool_entity_adapter_entity_id_test';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $definition = EffectiveDataDefinition::createFrom($this->definition);
    $data = $this->container->get('typed_data_manager')->create($definition, $this->value, 'input');
    $adapter_manager = $this->container->get('plugin.manager.tool.typed_data_adapter');
    $adapter = $adapter_manager->createInstance($adapter_manager->getDefinitionFromDataDefinition($definition)['id']);
    $form['input'] = ['#tree' => TRUE];
    $subform_state = SubformState::createForSubform($form['input'], $form, $form_state);
    $form['input'] = $adapter->formElement($data, $form['input'], $subform_state);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {}

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

  /**
   * Builds the form for a map with an owner property and returns its element.
   *
   * @param mixed $value
   *   The map value the form is built for.
   * @param mixed $default_value
   *   The owner property's declared default.
   *
   * @return array
   *   The owner property's processed element.
   */
  private function buildOwnerPropertyElement(mixed $value, mixed $default_value = NULL): array {
    $this->definition = new MapInputDefinition('Settings', 'Settings.', required: FALSE, property_definitions: [
      'owner' => new InputDefinition('entity:user', 'Owner', 'Owner.', required: FALSE, default_value: $default_value),
    ]);
    $this->value = $value;
    return $this->container->get('form_builder')->getForm($this)['input']['value']['owner'];
  }

  /**
   * A map's entity property declaring a default ID shows that entity.
   */
  public function testDefaultIdShowsTheEntity(): void {
    $element = $this->buildOwnerPropertyElement(NULL, (int) $this->user->id());

    $this->assertSame('user', $element['entity_type_id']['#default_value']);
    $this->assertSame([(int) $this->user->id()], array_map(fn ($entity) => (int) $entity->id(), $element['entity_id']['#default_value']));
  }

  /**
   * A map's entity property stored as an ID shows that entity.
   */
  public function testStoredIdShowsTheEntity(): void {
    $element = $this->buildOwnerPropertyElement(['owner' => (int) $this->user->id()]);

    $this->assertSame('user', $element['entity_type_id']['#default_value']);
    $this->assertSame([(int) $this->user->id()], array_map(fn ($entity) => (int) $entity->id(), $element['entity_id']['#default_value']));
  }

  /**
   * A map's entity property stored as an entity shows that entity.
   */
  public function testStoredEntityShowsTheEntity(): void {
    $element = $this->buildOwnerPropertyElement(['owner' => $this->user]);

    $this->assertSame('user', $element['entity_type_id']['#default_value']);
    $this->assertSame([(int) $this->user->id()], array_map(fn ($entity) => (int) $entity->id(), $element['entity_id']['#default_value']));
  }

  /**
   * A stored ID that does not load leaves the element empty.
   */
  public function testUnknownIdRendersEmpty(): void {
    $element = $this->buildOwnerPropertyElement(['owner' => 999]);

    $this->assertNull($element['entity_id']['#default_value']);
  }

  /**
   * A stored value that is neither an entity nor an ID leaves it empty.
   */
  public function testNonIdValueRendersEmpty(): void {
    $element = $this->buildOwnerPropertyElement(['owner' => ['id' => 1]]);

    $this->assertNull($element['entity_id']['#default_value']);
  }

  /**
   * A config entity ID leaves the element empty instead of breaking it.
   */
  public function testConfigEntityIdRendersEmpty(): void {
    Role::create(['id' => 'editor', 'label' => 'Editor'])->save();
    $this->definition = new MapInputDefinition('Settings', 'Settings.', required: FALSE, property_definitions: [
      'role' => new InputDefinition('entity:user_role', 'Role', 'Role.', required: FALSE, default_value: 'editor'),
    ]);
    $element = $this->container->get('form_builder')->getForm($this)['input']['value']['role'];

    $this->assertNull($element['entity_id']['#default_value']);
  }

  /**
   * An ID for an entity input of no fixed entity type leaves it empty.
   */
  public function testIdWithoutEntityTypeRendersEmpty(): void {
    $this->definition = new InputDefinition('entity', 'Owner', 'Owner.', required: FALSE);
    $this->value = (int) $this->user->id();
    $element = $this->container->get('form_builder')->getForm($this)['input'];

    $this->assertNull($element['entity_id']['#default_value']);
  }

  /**
   * A top-level entity input stored as an ID shows that entity.
   */
  public function testTopLevelStoredIdShowsTheEntity(): void {
    $this->definition = new InputDefinition('entity:user', 'Owner', 'Owner.', required: FALSE);
    $this->value = (int) $this->user->id();
    $element = $this->container->get('form_builder')->getForm($this)['input'];

    $this->assertSame('user', $element['entity_type_id']['#default_value']);
    $this->assertSame([(int) $this->user->id()], array_map(fn ($entity) => (int) $entity->id(), $element['entity_id']['#default_value']));
  }

}
