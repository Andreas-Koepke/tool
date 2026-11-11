<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\Core\Form\FormState;
use Drupal\Core\Form\SubformState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the map adapter fills its property elements.
 *
 * Each property element shows the stored value, else the property's
 * declared default, at every level of a nested map (#3583053).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
#[Group('tool')]
final class MapAdapterDefaultValueTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool'];

  /**
   * Builds an optional map whose properties declare defaults.
   */
  private function createMapDefinition(): MapInputDefinition {
    return new MapInputDefinition('Settings', 'Settings.', required: FALSE, property_definitions: [
      'color' => new InputDefinition('string', 'Color', 'Color.', required: FALSE, default_value: 'red'),
      'enabled' => new InputDefinition('boolean', 'Enabled', 'Enabled.', required: FALSE, default_value: TRUE),
      'note' => new InputDefinition('string', 'Note', 'Note.', required: FALSE),
      'inner' => new MapInputDefinition('Inner', 'Inner.', required: FALSE, property_definitions: [
        'size' => new InputDefinition('integer', 'Size', 'Size.', required: FALSE, default_value: 7),
      ]),
      'extra' => new MapInputDefinition('Extra', 'Extra.', required: FALSE, default_value: ['a' => 1]),
    ]);
  }

  /**
   * Builds the form element for a map value the way the tool forms do.
   *
   * @param mixed $value
   *   The map value the element is built for.
   *
   * @return array
   *   The map's form element.
   */
  private function buildElement(mixed $value): array {
    $definition = EffectiveDataDefinition::createFrom($this->createMapDefinition());
    $data = $this->container->get('typed_data_manager')->create($definition, $value, 'settings');
    $adapter_manager = $this->container->get('plugin.manager.tool.typed_data_adapter');
    $adapter = $adapter_manager->createInstance($adapter_manager->getDefinitionFromDataDefinition($definition)['id']);
    $form = ['settings' => []];
    $subform_state = SubformState::createForSubform($form['settings'], $form, new FormState());
    return $adapter->formElement($data, $form['settings'], $subform_state);
  }

  /**
   * Property elements of an empty map show the declared defaults.
   */
  public function testEmptyMapShowsDeclaredDefaults(): void {
    $element = $this->buildElement(NULL);

    $this->assertSame('red', $element['value']['color']['value']['#default_value']);
    $this->assertTrue($element['value']['enabled']['value']['#default_value']);
    $this->assertNull($element['value']['note']['value']['#default_value']);
    $this->assertSame(7, $element['value']['inner']['value']['size']['value']['#default_value']);
    $this->assertSame(json_encode(['a' => 1], JSON_PRETTY_PRINT), $element['value']['extra']['value']['#default_value']);
  }

  /**
   * Stored values win over the defaults, a stored FALSE included.
   */
  public function testStoredValuesWin(): void {
    $element = $this->buildElement([
      'color' => 'blue',
      'enabled' => FALSE,
      'note' => 'Hello',
      'inner' => ['size' => 3],
      'extra' => ['b' => 2],
    ]);

    $this->assertSame('blue', $element['value']['color']['value']['#default_value']);
    $this->assertFalse($element['value']['enabled']['value']['#default_value']);
    $this->assertSame('Hello', $element['value']['note']['value']['#default_value']);
    $this->assertSame(3, $element['value']['inner']['value']['size']['value']['#default_value']);
    $this->assertSame(json_encode(['b' => 2], JSON_PRETTY_PRINT), $element['value']['extra']['value']['#default_value']);
  }

  /**
   * A property missing from the stored value falls back to its default.
   */
  public function testMissingPropertiesFallBackToDefaults(): void {
    $element = $this->buildElement(['color' => 'blue', 'inner' => []]);

    $this->assertSame('blue', $element['value']['color']['value']['#default_value']);
    $this->assertTrue($element['value']['enabled']['value']['#default_value']);
    $this->assertSame(7, $element['value']['inner']['value']['size']['value']['#default_value']);
  }

  /**
   * A property stored as NULL was cleared and does not show its default.
   */
  public function testStoredNullStaysEmpty(): void {
    $element = $this->buildElement(['color' => NULL, 'enabled' => NULL, 'extra' => NULL]);

    $this->assertNull($element['value']['color']['value']['#default_value']);
    $this->assertNull($element['value']['enabled']['value']['#default_value']);
    $this->assertSame('', $element['value']['extra']['value']['#default_value']);
  }

  /**
   * A nested map stored as NULL shows its own properties' defaults.
   */
  public function testStoredNullNestedMapShowsPropertyDefaults(): void {
    $element = $this->buildElement(['inner' => NULL]);

    $this->assertSame(7, $element['value']['inner']['value']['size']['value']['#default_value']);
  }

  /**
   * A non-array value stored for a nested map is dropped, as if NULL.
   */
  public function testNonArrayNestedMapValueIsDropped(): void {
    $element = $this->buildElement(['extra' => 'foo', 'inner' => 'bar']);

    $this->assertSame('', $element['value']['extra']['value']['#default_value']);
    $this->assertSame(7, $element['value']['inner']['value']['size']['value']['#default_value']);
  }

}
