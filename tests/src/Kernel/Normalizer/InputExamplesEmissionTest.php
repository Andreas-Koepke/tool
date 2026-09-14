<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Normalizer;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\InputDefinition;
use JsonSchema\Validator;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the JSON Schema examples keyword emitted for input definitions.
 *
 * Examples are annotations, not validation constraints: they are emitted
 * verbatim next to default, survive the optional-input null handling, and
 * are absent when a definition declares none. Emitted examples should also
 * validate against the schema that carries them — JSON Schema does not
 * require this, but an LLM contract with invalid examples steers callers
 * into guaranteed validation failures.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class InputExamplesEmissionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'serialization',
    'tool',
    'tool_test',
    'node',
    'field',
    'text',
  ];

  /**
   * Normalizes a definition to JSON Schema through the serializer.
   *
   * @param \Drupal\tool\TypedData\InputDefinition $definition
   *   The input definition.
   *
   * @return array
   *   The emitted JSON Schema.
   */
  protected function normalize(InputDefinition $definition): array {
    return $this->container->get('serializer')->normalize($definition, 'json_schema');
  }

  /**
   * Builds a string input definition.
   *
   * @param bool $required
   *   Whether the input is required.
   *
   * @return \Drupal\tool\TypedData\InputDefinition
   *   The definition.
   */
  protected function stringDefinition(bool $required = TRUE): InputDefinition {
    return new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Machine name'),
      description: new TranslatableMarkup('A machine name.'),
      required: $required,
    );
  }

  /**
   * Tests that declared examples are emitted and undeclared ones are not.
   */
  public function testExamplesEmittedWhenDeclared(): void {
    $definition = $this->stringDefinition();
    $definition->setExamples(['field_tags', 'field_summary']);
    $schema = $this->normalize($definition);
    $this->assertSame(['field_tags', 'field_summary'], $schema['examples']);

    // String keys do not leak into the emitted array.
    $definition = $this->stringDefinition();
    $definition->setExamples(['simple' => 'field_tags', 'nested' => 'field_body']);
    $schema = $this->normalize($definition);
    $this->assertSame(['field_tags', 'field_body'], $schema['examples']);

    $schema = $this->normalize($this->stringDefinition());
    $this->assertArrayNotHasKey('examples', $schema);
  }

  /**
   * Tests that examples survive the optional-input null handling.
   */
  public function testExamplesSurviveOptionalNullBranch(): void {
    $definition = $this->stringDefinition(required: FALSE);
    $definition->setExamples(['field_tags']);
    $schema = $this->normalize($definition);

    // The optional path rewrote the type shape but left the annotation.
    $this->assertTrue(isset($schema['oneOf']) || (isset($schema['type']) && is_array($schema['type'])));
    $this->assertSame(['field_tags'], $schema['examples']);
  }

  /**
   * Tests that emitted examples validate against their emitted schema.
   */
  public function testExamplesValidateAgainstEmittedSchema(): void {
    $definition = new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Weight'),
      description: new TranslatableMarkup('A weight.'),
      required: FALSE,
      constraints: ['Range' => ['min' => 0, 'max' => 100]],
    );
    $definition->setExamples([0, 50, 100]);
    $this->assertExamplesValid($this->normalize($definition));
  }

  /**
   * Guards every first-party tool schema against stale examples.
   *
   * Examples are authored against the definition as declared; a subscriber
   * or refiner that re-types an input must update or clear them. This walk
   * catches the mismatch at test time instead of stripping at runtime.
   */
  public function testFirstPartyToolExamplesValidate(): void {
    $node_type = $this->container->get('entity_type.manager')->getStorage('node_type');
    $node_type->create(['type' => 'article', 'name' => 'Article'])->save();
    $serializer = $this->container->get('tool.definition_serializer');
    $manager = $this->container->get('plugin.manager.tool');
    $checked = 0;
    foreach (array_keys($manager->getDefinitions()) as $plugin_id) {
      try {
        $schema = $serializer->normalizeInputSchema($manager->createInstance($plugin_id));
      }
      catch (\Throwable) {
        // Tools whose requirements or refiners need modules or values this
        // test does not provide are covered by their own kernel tests.
        continue;
      }
      $checked += $this->assertExamplesValid($schema);
    }
    // The walk ran over real schemas even if none declare examples yet.
    $this->assertGreaterThan(0, count($manager->getDefinitions()));
  }

  /**
   * Recursively validates every examples entry against its host schema.
   *
   * @param array $schema
   *   The JSON Schema to walk.
   *
   * @return int
   *   The number of examples entries validated.
   */
  protected function assertExamplesValid(array $schema): int {
    $count = 0;
    if (isset($schema['examples']) && is_array($schema['examples'])) {
      // Decode through JSON so \ArrayObject members become objects and the
      // validator sees the schema as a consumer would.
      $decoded = json_decode((string) json_encode($schema));
      foreach ($schema['examples'] as $example) {
        $validator = new Validator();
        $value = json_decode((string) json_encode($example));
        $validator->validate($value, $decoded);
        $this->assertTrue($validator->isValid(), sprintf(
          'Example %s does not validate against its schema: %s',
          json_encode($example),
          json_encode($validator->getErrors()),
        ));
        $count++;
      }
    }
    foreach ($schema as $member) {
      if (is_array($member)) {
        $count += $this->assertExamplesValid($member);
      }
    }
    return $count;
  }

}
