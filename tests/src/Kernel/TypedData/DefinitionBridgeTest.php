<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\Core\TypedData\ListDataDefinitionInterface;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the context bridge on the re-parented definitions (#3583017).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class DefinitionBridgeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool'];

  /**
   * The rebuilt data definition carries typed data's default constraints.
   *
   * Validation reads the constraints of the data definition a Context is
   * created from, so the defaults ContextDefinition::getDataDefinition() used
   * to merge must still be there, while getConstraints() stays author-only.
   */
  public function testDataDefinitionCarriesDefaults(): void {
    $definition = new InputDefinition('integer', 'Count', 'How many.', constraints: ['Range' => ['min' => 1]]);
    $this->assertSame(['Range' => ['min' => 1]], $definition->getConstraints());

    $data_definition = $definition->getDataDefinition();
    $this->assertNotSame($definition, $data_definition);
    $constraints = $data_definition->getConstraints();
    $this->assertArrayHasKey('PrimitiveType', $constraints);
    $this->assertArrayHasKey('NotNull', $constraints);
    $this->assertSame(['min' => 1], $constraints['Range']);
    $this->assertSame('Count', (string) $data_definition->getLabel());
    $this->assertTrue($data_definition->isRequired());
  }

  /**
   * A multiple definition rebuilds as a list of its type.
   */
  public function testMultipleWrapsInList(): void {
    $definition = new OutputDefinition('string', 'Tags', 'Tags.', multiple: TRUE);
    $data_definition = $definition->getDataDefinition();
    $this->assertInstanceOf(ListDataDefinitionInterface::class, $data_definition);
    $this->assertSame('string', $data_definition->getItemDefinition()->getDataType());
  }

  /**
   * Map properties reach the rebuilt map, each rebuilt in turn.
   */
  public function testMapPropertiesAreCopied(): void {
    $definition = new MapInputDefinition('Map', 'Map.', property_definitions: [
      'count' => new InputDefinition('integer', 'Count', 'Count.'),
    ]);
    $data_definition = $definition->getDataDefinition();
    $this->assertInstanceOf(MapDataDefinition::class, $data_definition);
    $count = $data_definition->getPropertyDefinition('count');
    $this->assertSame('integer', $count->getDataType());
    $this->assertArrayHasKey('NotNull', $count->getConstraints());

    $multiple = new MapInputDefinition('Maps', 'Maps.', multiple: TRUE, property_definitions: [
      'count' => new InputDefinition('integer', 'Count', 'Count.'),
    ]);
    $data_definition = $multiple->getDataDefinition();
    $this->assertInstanceOf(ListDataDefinitionInterface::class, $data_definition);
    $item = $data_definition->getItemDefinition();
    $this->assertInstanceOf(MapDataDefinition::class, $item);
    $this->assertSame('integer', $item->getPropertyDefinition('count')->getDataType());
  }

}
