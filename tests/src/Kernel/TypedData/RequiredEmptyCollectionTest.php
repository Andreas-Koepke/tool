<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\Core\Plugin\Context\Context;
use Drupal\KernelTests\KernelTestBase;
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

/**
 * Tests that "required" means present, not non-empty, for lists and maps.
 *
 * The published JSON Schema lists a required list as a plain array, which
 * allows [], so validation must allow it too.
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class RequiredEmptyCollectionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * An empty required list or map output is valid.
   */
  #[DataProvider('emptyOutputs')]
  public function testEmptyRequiredOutputIsValid(OutputDefinitionInterface $definition, array $value): void {
    $this->assertCount(0, (new Context($definition, $value))->validate());
  }

  /**
   * Required list and map outputs holding an empty value.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\OutputDefinitionInterface, array<mixed>}>
   *   The definition and its empty value.
   */
  public static function emptyOutputs(): iterable {
    yield 'multiple output' => [new OutputDefinition('string', 'Tags', 'The tags.', TRUE, TRUE), []];
    yield 'list output' => [
      new ListOutputDefinition('Tags', 'The tags.', TRUE, FALSE, NULL, [], new OutputDefinition('string', 'Tag', 'A tag.')),
      [],
    ];
    yield 'map output without properties' => [new MapOutputDefinition('Settings', 'The settings.', TRUE), []];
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
    $violations = (new Context(new OutputDefinition('string', 'Title', 'The title.'), NULL))->validate();
    $this->assertCount(1, $violations);
    $this->assertSame('This value should not be null.', (string) $violations[0]->getMessage());
  }

  /**
   * An empty required list or map input is valid; NULL is not.
   */
  #[DataProvider('requiredCollectionInputs')]
  public function testRequiredCollectionInput(InputDefinitionInterface $definition): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('comprehensive_types_tool');
    $this->assertInstanceOf(TypedInputsInterface::class, $tool);

    $this->assertCount(0, $tool->validateInputValue($definition, []), 'An empty value is present.');

    $violations = $tool->validateInputValue($definition, NULL);
    $this->assertCount(1, $violations, 'NULL is missing.');
    $this->assertSame('This value should not be null.', (string) $violations[0]->getMessage());
  }

  /**
   * Required list and map inputs.
   *
   * @return iterable<string, array{\Drupal\tool\TypedData\InputDefinitionInterface}>
   *   The definition.
   */
  public static function requiredCollectionInputs(): iterable {
    yield 'multiple input' => [new InputDefinition('string', 'Tags', 'The tags.', TRUE, TRUE)];
    yield 'list input' => [new ListInputDefinition('Tags', 'The tags.', TRUE, FALSE, NULL, [], new InputDefinition('string', 'Tag', 'A tag.'))];
    yield 'map input without properties' => [new MapInputDefinition('Settings', 'The settings.', TRUE)];
  }

  /**
   * The published schema does not change: no minItems appears.
   */
  public function testSchemaIsUnchanged(): void {
    $schema = $this->container->get('serializer')->normalize(new OutputDefinition('string', 'Tags', 'The tags.', TRUE, TRUE), 'json_schema');
    $this->assertSame('array', $schema['type']);
    $this->assertArrayNotHasKey('minItems', $schema);
  }

}
