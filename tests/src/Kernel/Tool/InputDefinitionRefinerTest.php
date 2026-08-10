<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolManager;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the input-definition refiner flow in TypedInputsTrait.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\TypedInputsTrait
 */
#[RunTestsInSeparateProcesses]
class InputDefinitionRefinerTest extends KernelTestBase {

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
   *
   * @var \Drupal\tool\Tool\ToolManager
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
   * Tests that setting a dependency refines the target definition.
   *
   * @covers ::setInputValue
   */
  public function testDependencyValueTriggersRefinement(): void {
    $tool = $this->toolManager->createInstance('refining_tool');

    // Before refinement the bundle input carries no Choice constraint.
    $this->assertArrayNotHasKey('Choice', $tool->getInputDefinition('bundle')->getConstraints());

    $tool->setInputValue('entity_type', 'node');

    $constraints = $tool->getInputDefinition('bundle')->getConstraints();
    $this->assertSame(['article', 'page'], $constraints['Choice']['choices']);

    // Refinement follows the dependency when it changes again.
    $tool->setInputValue('entity_type', 'taxonomy_term');
    $constraints = $tool->getInputDefinition('bundle')->getConstraints();
    $this->assertSame(['tags'], $constraints['Choice']['choices']);
  }

  /**
   * Tests the refined constraint is enforced for the target input.
   *
   * @covers ::setInputValue
   * @covers ::validateInputValues
   */
  public function testRefinedConstraintValidates(): void {
    $tool = $this->toolManager->createInstance('refining_tool');
    $tool->setInputValue('entity_type', 'node');

    $this->assertCount(0, $tool->validateInputValues(['bundle' => 'article']));
    $this->assertCount(1, $tool->validateInputValues(['bundle' => 'tags']));
  }

  /**
   * Tests that an invalid dependency reverts the refined definition.
   *
   * When the dependency value fails validation, the target reverts to its
   * original plugin-definition state rather than keeping a refinement based
   * on stale data.
   *
   * @covers ::setInputValue
   */
  public function testInvalidDependencyRevertsRefinement(): void {
    $tool = $this->toolManager->createInstance('refining_tool');

    $tool->setInputValue('entity_type', 'node');
    $this->assertArrayHasKey('Choice', $tool->getInputDefinition('bundle')->getConstraints());

    // 'bogus' violates the entity_type Choice constraint, so the bundle
    // definition reverts to its original, unconstrained form.
    $tool->setInputValue('entity_type', 'bogus');
    $this->assertArrayNotHasKey('Choice', $tool->getInputDefinition('bundle')->getConstraints());
  }

  /**
   * Tests that a value set before refinement survives the definition swap.
   *
   * SetInputDefinitions() migrates existing values onto swapped definitions,
   * so a bundle chosen before the entity type arrives is preserved.
   *
   * @covers ::setInputValue
   * @covers ::setInputDefinitions
   */
  public function testValueSetBeforeRefinementSurvives(): void {
    $tool = $this->toolManager->createInstance('refining_tool');
    $tool->setInputValue('bundle', 'article');
    $tool->setInputValue('entity_type', 'node');

    $this->assertSame('article', $tool->getInputValue('bundle'));
    // And the refined constraint now applies to it cleanly.
    $this->assertCount(0, $tool->validateInputValues(['bundle' => 'article']));
  }

}
