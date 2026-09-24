<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\Core\Plugin\Context\Context;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\ComplexDataInterface;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\EntityInputDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool_ai_connector\Context\ToolContextDefinition;
use Drupal\tool_ai_connector\Context\ToolContextDefinitionInterface;
use Drupal\tool_ai_connector\Context\ToolEntityContextDefinition;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the context definition adapters at the ai module boundary.
 *
 * The Tool API's input definitions are typed data (#3583016); the ai
 * module's function-call contract is typed on core context definitions.
 * The adapters carry the tool definition across that boundary (#3583018).
 *
 * @group tool_ai_connector
 */
#[Group('tool_ai_connector')]
#[RunTestsInSeparateProcesses]
final class ContextDefinitionAdapterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'serialization',
    'ai',
    'tool',
    'tool_test',
    'tool_ai_connector',
  ];

  /**
   * Tests the adapter copies the scalar facts of a tool definition.
   */
  public function testAdapterCopiesScalarFacts(): void {
    $definition = new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Count'),
      description: new TranslatableMarkup('How many.'),
      required: FALSE,
      multiple: TRUE,
      default_value: 3,
      constraints: ['Range' => ['min' => 0]],
    );
    $adapted = ToolContextDefinition::fromToolDefinition($definition);

    $this->assertInstanceOf(ToolContextDefinition::class, $adapted);
    $this->assertSame('integer', $adapted->getDataType());
    $this->assertSame('Count', (string) $adapted->getLabel());
    $this->assertSame('How many.', (string) $adapted->getDescription());
    $this->assertFalse($adapted->isRequired());
    $this->assertTrue($adapted->isMultiple());
    $this->assertSame(3, $adapted->getDefaultValue());
    $this->assertArrayHasKey('Range', $adapted->getConstraints());
    $this->assertSame($definition, $adapted->getToolDefinition());
  }

  /**
   * Tests entity data type routing.
   *
   * A concrete entity type needs the entity-aware class - core's plain
   * ContextDefinition rejects it - while a bare 'entity' input must stay
   * on the plain class: EntityContextDefinition would prefix it into the
   * non-existent 'entity:entity' data type.
   */
  public function testEntityDataTypeRouting(): void {
    $typed = ToolContextDefinition::fromToolDefinition(new EntityInputDefinition(
      'entity:user',
      new TranslatableMarkup('Account'),
      new TranslatableMarkup('The account.'),
    ));
    $this->assertInstanceOf(ToolEntityContextDefinition::class, $typed);
    $this->assertSame('entity:user', $typed->getDataType());

    $bare = ToolContextDefinition::fromToolDefinition(new InputDefinition(
      'entity',
      new TranslatableMarkup('Any entity'),
      new TranslatableMarkup('Any entity input.'),
    ));
    $this->assertInstanceOf(ToolContextDefinition::class, $bare);
    $this->assertSame('entity', $bare->getDataType());
  }

  /**
   * Tests adapter mutations flow into its one authoritative conversion.
   *
   * The ai module clones adapters and mutates them to override inputs;
   * toToolDefinition() must reflect the complete mutable state, and the
   * runtime data definition derives from the same result.
   */
  public function testAdapterMutationsFlowToToolDefinition(): void {
    $original = new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Name'),
      description: new TranslatableMarkup('The name.'),
      constraints: ['Length' => ['max' => 3]],
    );
    $adapted = ToolContextDefinition::fromToolDefinition($original);
    $adapted->setRequired(FALSE);
    $adapted->setLabel('Overridden');
    $adapted->setConstraints([]);

    $converted = $adapted->toToolDefinition();
    $this->assertFalse($converted->isRequired());
    $this->assertSame('Overridden', (string) $converted->getLabel());
    $this->assertSame([], $converted->getConstraints(), 'A removed constraint stays removed.');
    $this->assertTrue($original->isRequired(), 'The wrapped definition is untouched.');

    $data_definition = $adapted->getDataDefinition();
    $this->assertFalse($data_definition->isRequired(), 'The runtime definition reads the same interpretation.');
    $this->assertNull($data_definition->getConstraint('Length'), 'The removed constraint is absent from the runtime definition.');
  }

  /**
   * Tests a data type change on the adapter fails explicitly.
   */
  public function testAdapterDataTypeChangeFails(): void {
    $adapted = ToolContextDefinition::fromToolDefinition(new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Name'),
      description: new TranslatableMarkup('The name.'),
    ));
    $adapted->setDataType('integer');
    $this->expectException(\LogicException::class);
    $adapted->toToolDefinition();
  }

  /**
   * Tests a context minted on the adapter keeps map structure.
   */
  public function testAdapterDataDefinitionKeepsStructure(): void {
    $definition = new MapInputDefinition(
      label: new TranslatableMarkup('Profile'),
      description: new TranslatableMarkup('A profile map.'),
      required: FALSE,
      property_definitions: [
        'name' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Name'),
          description: new TranslatableMarkup('The name.'),
          required: FALSE,
        ),
      ],
    );
    $adapted = ToolContextDefinition::fromToolDefinition($definition);

    $data_definition = $adapted->getDataDefinition();
    $this->assertInstanceOf(MapDataDefinition::class, $data_definition);
    $this->assertArrayHasKey('name', $data_definition->getPropertyDefinitions());

    $context = new Context($adapted, ['name' => 'Ada']);
    $data = $context->getContextData();
    $this->assertInstanceOf(ComplexDataInterface::class, $data);
    $this->assertSame('Ada', $data->get('name')->getValue());
  }

  /**
   * Tests the function call exposes adapters, not raw tool definitions.
   */
  public function testFunctionCallContextDefinitionsAreAdapters(): void {
    $function_call = $this->container->get('plugin.manager.ai.function_calls')
      ->createInstance('tool:numeric_input_tool');

    $definitions = $function_call->getContextDefinitions();
    $this->assertArrayHasKey('number', $definitions);
    $this->assertInstanceOf(ToolContextDefinitionInterface::class, $definitions['number']);
    $this->assertInstanceOf(InputDefinition::class, $definitions['number']->getToolDefinition());
    $this->assertInstanceOf(ToolContextDefinitionInterface::class, $function_call->getContextDefinition('number'));
  }

}
