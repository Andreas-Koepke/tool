<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Tests output validation treats a present null on a nullable output as set.
 *
 * Definitions are added to the plugin definition inside each test, as in
 * RequiredEmptyListTest, so the discovery-wide schema matrix never feeds them
 * samples (#3583043).
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class NullableOutputTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'serialization', 'tool', 'tool_test'];

  /**
   * Tests a required nullable output set to NULL is provided.
   */
  public function testNullOnRequiredNullableOutputIsProvided(): void {
    $tool = $this->createPlainStructureTool('date', new OutputDefinition('integer', 'Date', 'When.', nullable: TRUE));
    $tool->setOutputValue('date', NULL);
    $this->assertMessages([], $tool->validateOutputs());
  }

  /**
   * Tests a required nullable output still has to be set.
   */
  public function testUnsetRequiredNullableOutputIsNotProvided(): void {
    $tool = $this->createPlainStructureTool('date', new OutputDefinition('integer', 'Date', 'When.', nullable: TRUE));
    $this->assertMessages(['The date output is required but was not provided.'], $tool->validateOutputs());
  }

  /**
   * Tests a required output that may not be null rejects NULL as before.
   */
  public function testNullOnRequiredOutputIsNotProvided(): void {
    $tool = $this->createPlainStructureTool('date', new OutputDefinition('integer', 'Date', 'When.'));
    $tool->setOutputValue('date', NULL);
    $this->assertMessages(['The date output is required but was not provided.'], $tool->validateOutputs());
  }

  /**
   * Tests an optional output that may not be null rejects NULL.
   *
   * It may be left out, which is what optional means, but once set it has
   * to hold a value: its schema offers no null branch (#3583043).
   */
  public function testNullOnOptionalOutputThatMayNotBeNullIsRejected(): void {
    $definition = new OutputDefinition('integer', 'Date', 'When.', required: FALSE, nullable: FALSE);
    $tool = $this->createPlainStructureTool('date', $definition);
    $this->assertMessages([], $tool->validateOutputs(), 'Left out is fine.');

    $tool = $this->createPlainStructureTool('date', $definition);
    $tool->setOutputValue('date', NULL);
    $this->assertMessages(['The date output may not be null.'], $tool->validateOutputs());
  }

  /**
   * Tests an optional map property that may not be null rejects NULL.
   */
  public function testNullOnOptionalMapPropertyThatMayNotBeNullIsRejected(): void {
    $image = new MapOutputDefinition('Image', 'A photo.', property_definitions: [
      'rating' => new OutputDefinition('integer', 'Rating', 'The rating.', required: FALSE, nullable: FALSE),
      'id' => new OutputDefinition('integer', 'ID', 'The ID.'),
    ]);
    $tool = $this->createPlainStructureTool('image', $image);
    $tool->setOutputValue('image', ['id' => 1]);
    $this->assertMessages([], $tool->validateOutputs(), 'Left out is fine.');

    $tool = $this->createPlainStructureTool('image', $image);
    $tool->setOutputValue('image', ['rating' => NULL, 'id' => 1]);
    $this->assertMessages(['Output image: (property rating) This value should not be null.'], $tool->validateOutputs());
  }

  /**
   * Tests a nullable property inside a required map accepts NULL.
   */
  public function testNullOnNullableMapPropertyIsValid(): void {
    $image = new MapOutputDefinition('Image', 'A photo.', property_definitions: [
      'date' => new OutputDefinition('integer', 'Date', 'When.', nullable: TRUE),
      'id' => new OutputDefinition('integer', 'ID', 'The ID.'),
    ]);
    $tool = $this->createPlainStructureTool('image', $image);
    $tool->setOutputValue('image', ['date' => NULL, 'id' => 1]);
    $this->assertMessages([], $tool->validateOutputs());

    $tool = $this->createPlainStructureTool('image', $image);
    $tool->setOutputValue('image', ['date' => 1, 'id' => NULL]);
    $this->assertMessages(['Output image: (property id) This value should not be null.'], $tool->validateOutputs());
  }

  /**
   * Adds an output to the plain structure tool and returns the instance.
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
   * Asserts the violation messages in order.
   *
   * @param string[] $expected
   *   The expected messages.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $violations
   *   The violations.
   * @param string $message
   *   (optional) The assertion message.
   */
  private function assertMessages(array $expected, ConstraintViolationListInterface $violations, string $message = ''): void {
    $actual = [];
    foreach ($violations as $violation) {
      $actual[] = (string) $violation->getMessage();
    }
    $this->assertSame($expected, $actual, $message);
  }

}
