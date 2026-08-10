<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool\TypedData\InputDefinition;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests validation for typed tool inputs.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\TypedInputsTrait
 */
#[RunTestsInSeparateProcesses]
class TypedInputsValidationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * The tool plugin manager.
   */
  protected ToolManager $toolManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->toolManager = $this->container->get('plugin.manager.tool');
  }

  /**
   * Tests every item in a multiple input is validated.
   *
   * @covers ::validateInputValue
   */
  public function testValidatesAllMultipleInputItems(): void {
    $violations = $this->getTool()->validateInputValue(
      $this->getMultipleStringDefinition(),
      ['valid', 'x', 'y'],
    );

    $this->assertCount(2, $violations);
    $this->assertSame(['x', 'y'], array_map(
      static fn($violation) => $violation->getInvalidValue(),
      iterator_to_array($violations),
    ));
  }

  /**
   * Tests valid multiple input items produce no violations.
   *
   * @covers ::validateInputValue
   */
  public function testValidMultipleInputItemsPassValidation(): void {
    $violations = $this->getTool()->validateInputValue(
      $this->getMultipleStringDefinition(),
      ['valid', 'also valid'],
    );

    $this->assertCount(0, $violations);
  }

  /**
   * Tests an empty required multiple input is valid without a count constraint.
   *
   * Required validates that an input value is present; a minimum item count
   * must be expressed with an explicit Count constraint.
   *
   * @covers ::validateInputValue
   */
  public function testRequiredMultipleInputAllowsEmptyArray(): void {
    $violations = $this->getTool()->validateInputValue(
      $this->getMultipleStringDefinition(),
      [],
    );

    $this->assertCount(0, $violations);
  }

  /**
   * Gets a tool instance that exposes typed input validation.
   */
  protected function getTool(): ToolInterface {
    return $this->toolManager->createInstance('no_requirements_tool');
  }

  /**
   * Gets a required multiple string definition with a per-item constraint.
   */
  protected function getMultipleStringDefinition(): InputDefinition {
    return new InputDefinition(
      data_type: 'string',
      label: 'Tags',
      description: 'Multiple string values.',
      multiple: TRUE,
      constraints: ['Length' => ['min' => 2]],
    );
  }

}
