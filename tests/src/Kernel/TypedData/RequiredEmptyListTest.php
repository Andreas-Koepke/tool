<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\Core\TypedData\TypedDataManagerInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use Drupal\tool\TypedInputsInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Tests that "required" means present, not non-empty, for lists.
 *
 * The published JSON Schema lists a required list as a plain array, which
 * allows [], so validation must allow it too. Required still rejects NULL,
 * and a minimum size comes only from a declared Count constraint. A map is
 * an object, not a sequence, and a required one still rejects [].
 *
 * Definitions are added to the plugin definition or the instance inside
 * each test rather than declared on a fixture, so the discovery-wide schema
 * acceptance matrix never feeds them samples.
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class RequiredEmptyListTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * An empty required list output is valid.
   *
   * Checked on the tool, where ToolBase::execute() validates outputs, and on
   * the effective definition alone, which is what typed data built from it
   * elsewhere validates against.
   */
  #[DataProvider('emptyOutputs')]
  public function testEmptyRequiredOutputIsValid(OutputDefinitionInterface $definition, array $value): void {
    $tool = $this->createPlainStructureTool('subject', $definition);
    $tool->setOutputValue('subject', $value);
    $violations = $tool->validateOutputs();
    $this->assertCount(0, $violations, (string) $violations);

    $violations = $this->typedDataManager()->create(EffectiveDataDefinition::createFrom($definition), $value)->validate();
    $this->assertCount(0, $violations, (string) $violations);
  }

  /**
   * Required list outputs holding an empty value.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\OutputDefinitionInterface, array<mixed>}>
   *   The definition and its empty value.
   */
  public static function emptyOutputs(): iterable {
    yield 'multiple output, converted' => [
      ListOutputDefinition::fromMultiple(new OutputDefinition('string', 'Tags', 'The tags.', TRUE, TRUE)),
      [],
    ];
    yield 'list output' => [
      new ListOutputDefinition(label: 'Tags', description: 'The tags.', required: TRUE, item_definition: new OutputDefinition('string', 'Tag', 'A tag.')),
      [],
    ];
    yield 'list declared on the plain output class' => [new OutputDefinition('list', 'Rows', 'The rows.'), []];
    yield 'required list property of a map' => [
      new MapOutputDefinition('Document', 'A document.', TRUE, FALSE, NULL, [], [
        'problems' => new OutputDefinition('string', 'Problems', 'What the check found.', TRUE, TRUE),
      ]),
      ['problems' => []],
    ];
  }

  /**
   * A required scalar output still rejects NULL.
   */
  public function testNullRequiredScalarOutputIsInvalid(): void {
    $definition = EffectiveDataDefinition::createFrom(new OutputDefinition('string', 'Title', 'The title.'));
    $violations = $this->typedDataManager()->create($definition, NULL)->validate();
    $this->assertCount(1, $violations);
    $this->assertSame('This value should not be null.', (string) $violations[0]->getMessage());
  }

  /**
   * A required list or map output set to NULL is not provided.
   */
  #[DataProvider('requiredCollectionOutputs')]
  public function testNullRequiredOutputIsNotProvided(OutputDefinitionInterface $definition): void {
    $tool = $this->createPlainStructureTool('subject', $definition);
    $tool->setOutputValue('subject', NULL);
    $this->assertMessages(['The subject output is required but was not provided.'], $tool->validateOutputs());
  }

  /**
   * Required list and map outputs.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\OutputDefinitionInterface}>
   *   The definition.
   */
  public static function requiredCollectionOutputs(): iterable {
    yield 'multiple output, converted' => [
      ListOutputDefinition::fromMultiple(new OutputDefinition('string', 'Tags', 'The tags.', TRUE, TRUE)),
    ];
    yield 'list output' => [new ListOutputDefinition(label: 'Tags', description: 'The tags.', required: TRUE, item_definition: new OutputDefinition('string', 'Tag', 'A tag.'))];
    yield 'map output without properties' => [new MapOutputDefinition('Settings', 'The settings.', TRUE)];
    yield 'map declared on the plain output class' => [new OutputDefinition('map', 'Settings', 'The settings.')];
  }

  /**
   * A NULL nested in a required list or map output is rejected.
   *
   * The message is the one NotNull reported before, with the position named.
   *
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The output definition.
   * @param array<mixed> $value
   *   The value holding a NULL where a list or map is required.
   * @param string $message
   *   The expected violation message.
   */
  #[DataProvider('nestedNullOutputs')]
  public function testNestedNullRequiredOutputIsInvalid(OutputDefinitionInterface $definition, array $value, string $message): void {
    $tool = $this->createPlainStructureTool('subject', $definition);
    $tool->setOutputValue('subject', $value);
    $this->assertMessages([$message], $tool->validateOutputs());
  }

  /**
   * Outputs holding a NULL where a required list or map belongs.
   *
   * A NULL item of a multiple map output is not listed: typed-data storage
   * reads it back as an empty map before validation runs.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\OutputDefinitionInterface, array<mixed>, string}>
   *   The definition, the value and the expected message.
   */
  public static function nestedNullOutputs(): iterable {
    yield 'map property' => [
      new MapOutputDefinition('Document', 'A document.', TRUE, FALSE, NULL, [], [
        'settings' => new OutputDefinition('map', 'Settings', 'The settings.'),
      ]),
      ['settings' => NULL],
      'Output subject: (property settings) This value should not be null.',
    ];
    yield 'multiple property' => [
      new MapOutputDefinition('Document', 'A document.', TRUE, FALSE, NULL, [], [
        'problems' => new OutputDefinition('string', 'Problems', 'What the check found.', TRUE, TRUE),
      ]),
      ['problems' => NULL],
      'Output subject: (property problems) This value should not be null.',
    ];
    yield 'list property' => [
      new MapOutputDefinition('Document', 'A document.', TRUE, FALSE, NULL, [], [
        'rows' => new ListOutputDefinition(label: 'Rows', description: 'The rows.', required: TRUE, item_definition: new OutputDefinition('string', 'Row', 'A row.')),
      ]),
      ['rows' => NULL],
      'Output subject: (property rows) This value should not be null.',
    ];
    yield 'list item' => [
      new ListOutputDefinition(label: 'Rows', description: 'The rows.', required: TRUE, item_definition: new MapOutputDefinition('Row', 'A row.', TRUE)),
      [NULL],
      'Output subject: (item 0) This value should not be null.',
    ];
  }

  /**
   * An empty required list input is valid; NULL is not.
   */
  #[DataProvider('requiredListInputs')]
  public function testRequiredListInput(InputDefinitionInterface $definition): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('comprehensive_types_tool');
    $this->assertInstanceOf(TypedInputsInterface::class, $tool);

    $violations = $tool->validateInputValue($definition, []);
    $this->assertCount(0, $violations, 'An empty value is present. ' . $violations);

    $this->assertMessages(['This value should not be null.'], $tool->validateInputValue($definition, NULL));

    $violations = $this->typedDataManager()->create(EffectiveDataDefinition::createFrom($definition), [])->validate();
    $this->assertCount(0, $violations, (string) $violations);
  }

  /**
   * Required list inputs.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\InputDefinitionInterface}>
   *   The definition.
   */
  public static function requiredListInputs(): iterable {
    yield 'multiple input' => [new InputDefinition('string', 'Tags', 'The tags.', TRUE, TRUE)];
    yield 'list input' => [new ListInputDefinition(label: 'Tags', description: 'The tags.', required: TRUE, item_definition: new InputDefinition('string', 'Tag', 'A tag.'))];
    yield 'list declared on the plain input class' => [new InputDefinition('list', 'Rows', 'The rows.')];
  }

  /**
   * A NULL nested in a required list or map input is rejected.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition.
   * @param array<mixed> $value
   *   The value holding a NULL where a list or map is required.
   * @param string $message
   *   The expected violation message.
   */
  #[DataProvider('nestedNullInputs')]
  public function testNestedNullRequiredInputIsInvalid(InputDefinitionInterface $definition, array $value, string $message): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('comprehensive_types_tool');
    $this->assertInstanceOf(TypedInputsInterface::class, $tool);
    $this->assertMessages([$message], $tool->validateInputValue($definition, $value));
  }

  /**
   * Inputs holding a NULL where a required list or map belongs.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\InputDefinitionInterface, array<mixed>, string}>
   *   The definition, the value and the expected message.
   */
  public static function nestedNullInputs(): iterable {
    yield 'map property' => [
      new MapInputDefinition('Document', 'A document.', TRUE, FALSE, NULL, [], [
        'settings' => new InputDefinition('map', 'Settings', 'The settings.'),
      ]),
      ['settings' => NULL],
      '(property settings) This value should not be null.',
    ];
    yield 'list property' => [
      new MapInputDefinition('Document', 'A document.', TRUE, FALSE, NULL, [], [
        'rows' => new ListInputDefinition(label: 'Rows', description: 'The rows.', required: TRUE, item_definition: new InputDefinition('string', 'Row', 'A row.')),
      ]),
      ['rows' => NULL],
      '(property rows) This value should not be null.',
    ];
    yield 'list item' => [
      new ListInputDefinition(label: 'Rows', description: 'The rows.', required: TRUE, item_definition: new MapInputDefinition('Row', 'A row.', TRUE)),
      [NULL],
      '(item 0) This value should not be null.',
    ];
    yield 'multiple item' => [
      new InputDefinition('map', 'Rows', 'The rows.', TRUE, TRUE),
      [NULL],
      '(item 0) This value should not be null.',
    ];
  }

  /**
   * A required list input set to NULL fails validateInputs().
   *
   * Inputs have no value-less marker check of their own: the NULL reaches
   * the value walker, which rejects it.
   */
  public function testNullRequiredInputFailsValidateInputs(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('plain_structure_tool');
    $this->assertInstanceOf(TypedInputsInterface::class, $tool);
    $tool->setInputDefinitions($tool->getInputDefinitions(TRUE) + [
      'tags' => new InputDefinition('list', 'Tags', 'The tags.'),
    ]);

    $this->assertMessages(['Input tags: This value should not be null.'], $tool->validateInputs(), 'A required input never set.');

    $tool->setInputValue('tags', NULL);
    $this->assertMessages(['Input tags: This value should not be null.'], $tool->validateInputs(), 'A required input set to NULL.');

    $tool->setInputValue('tags', []);
    $violations = $tool->validateInputs();
    $this->assertCount(0, $violations, (string) $violations);
  }

  /**
   * A declared Count constraint still sets a minimum size.
   */
  public function testCountSetsTheMinimum(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('comprehensive_types_tool');
    $this->assertInstanceOf(TypedInputsInterface::class, $tool);
    $definition = new ListInputDefinition(label: 'Tags', description: 'The tags.', required: TRUE, constraints: ['Count' => ['min' => 1]], item_definition: new InputDefinition('string', 'Tag', 'A tag.'));

    $this->assertCount(1, $tool->validateInputValue($definition, []));
    $this->assertCount(0, $tool->validateInputValue($definition, ['a']));
  }

  /**
   * An empty required list output lets execute() succeed.
   *
   * The plain structure tool returns its options input as the summary output
   * and its rows input as the items output.
   */
  #[DataProvider('executedOutputs')]
  public function testExecuteWithEmptyRequiredOutput(string $output, string $input, OutputDefinitionInterface $definition): void {
    $tool = $this->createPlainStructureTool($output, $definition);
    $tool->setInputValue($input, []);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $result->getMessage());
    $this->assertSame([], $tool->getOutputValue($output));
  }

  /**
   * A NULL required list output fails execute().
   */
  #[DataProvider('executedOutputs')]
  public function testExecuteWithNullRequiredOutput(string $output, string $input, OutputDefinitionInterface $definition): void {
    $tool = $this->createPlainStructureTool($output, $definition);
    $tool->setInputValue($input, NULL);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString("The $output output is required but was not provided.", (string) $result->getMessage());
    $this->assertSame(FailureCategory::Runtime, $result->getFailureCategory());
  }

  /**
   * Required list outputs of the plain structure tool.
   *
   * @return iterable<string, array{string, string, \Drupal\tool\TypedData\OutputDefinitionInterface}>
   *   The output name, the input it echoes and the output definition.
   */
  public static function executedOutputs(): iterable {
    yield 'list output' => [
      'items',
      'rows',
      new ListOutputDefinition(label: 'Items', description: 'The items.', required: TRUE, item_definition: new OutputDefinition('any', 'Item', 'An item.')),
    ];
    yield 'list declared on the plain output class' => [
      'items',
      'rows',
      new OutputDefinition('list', 'Items', 'The items.'),
    ];
  }

  /**
   * An empty required map is invalid.
   *
   * A map is an object, not a sequence, so it keeps the NotNull its required
   * flag adds. That NotNull is also what rejects [] for a map with a
   * required property: core does not validate the properties of an empty
   * map (https://www.drupal.org/project/drupal/issues/3256536).
   */
  #[DataProvider('requiredMaps')]
  public function testEmptyRequiredMapIsInvalid(InputDefinitionInterface|OutputDefinitionInterface $definition): void {
    $violations = $this->typedDataManager()->create(EffectiveDataDefinition::createFrom($definition), [])->validate();
    $this->assertMessages(['This value should not be null.'], $violations);
  }

  /**
   * Required maps, with and without declared properties.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface}>
   *   The definition.
   */
  public static function requiredMaps(): iterable {
    yield 'map input with a required property' => [
      new MapInputDefinition('Settings', 'The settings.', TRUE, FALSE, NULL, [], [
        'name' => new InputDefinition('string', 'Name', 'The name.'),
      ]),
    ];
    yield 'map output with a required property' => [
      new MapOutputDefinition('Settings', 'The settings.', TRUE, FALSE, NULL, [], [
        'name' => new OutputDefinition('string', 'Name', 'The name.'),
      ]),
    ];
    yield 'map input without properties' => [new MapInputDefinition('Settings', 'The settings.', TRUE)];
    yield 'map declared on the plain output class' => [new OutputDefinition('map', 'Settings', 'The settings.')];
  }

  /**
   * The published schema does not change: no minItems appears.
   */
  public function testSchemaIsUnchanged(): void {
    $serializer = $this->container->get('serializer');
    $schema = $serializer->normalize(new OutputDefinition('string', 'Tags', 'The tags.', TRUE, TRUE), 'json_schema');
    $this->assertSame('array', $schema['type']);
    $this->assertArrayNotHasKey('minItems', $schema);

    $schema = $serializer->normalize(new MapOutputDefinition('Settings', 'The settings.', TRUE), 'json_schema');
    $this->assertSame('object', $schema['type']);
    $this->assertArrayNotHasKey('minProperties', $schema);
  }

  /**
   * Creates the plain structure tool with an output added or replaced.
   *
   * The tool's own outputs are all optional, so every violation reported
   * belongs to the given output.
   *
   * @param string $output
   *   The output name.
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The output definition.
   */
  private function createPlainStructureTool(string $output, OutputDefinitionInterface $definition): ToolInterface {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('plain_structure_tool');
    $this->assertInstanceOf(ToolInterface::class, $tool);
    $plugin_definition = $tool->getPluginDefinition();
    $this->assertInstanceOf(ToolDefinition::class, $plugin_definition);
    $plugin_definition->addOutputDefinition($output, $definition);
    return $tool;
  }

  /**
   * Asserts a violation list holds exactly the given messages.
   *
   * @param string[] $expected
   *   The expected messages, in order.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $violations
   *   The violations.
   * @param string $message
   *   The assertion message.
   */
  private function assertMessages(array $expected, ConstraintViolationListInterface $violations, string $message = ''): void {
    $actual = [];
    foreach ($violations as $violation) {
      $actual[] = (string) $violation->getMessage();
    }
    $this->assertSame($expected, $actual, $message);
  }

  /**
   * Gets the typed data manager.
   */
  private function typedDataManager(): TypedDataManagerInterface {
    return $this->container->get('typed_data_manager');
  }

}
