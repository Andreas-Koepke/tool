<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ai\Service\FunctionCalling\FunctionCallPluginManager;
use Drupal\ai\Service\FunctionCalling\OverridableFunctionCallInterface;
use Drupal\tool\FailureCategory;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests context definition overrides on the fixed Tool function calls.
 *
 * Agents restrict function-call properties through
 * setContextDefinitionOverride() (force_value / only_allow); the fixed
 * protocol properties must honor those restrictions in the advertised
 * schema, in validation, and in tool selection.
 *
 * @group tool_ai_connector
 */
#[RunTestsInSeparateProcesses]
final class ToolExecuteOverrideTest extends KernelTestBase {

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
   * The AI function-call plugin manager.
   */
  private FunctionCallPluginManager $functionCallManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->functionCallManager = $this->container->get('plugin.manager.ai.function_calls');
  }

  /**
   * Tests an only_allow-style Choice override on tool_id.
   */
  public function testChoiceOverrideRestrictsToolId(): void {
    $function_call = $this->functionCallManager->createInstance('tool:execute');
    $this->assertInstanceOf(OverridableFunctionCallInterface::class, $function_call);

    $definition = clone $function_call->getContextDefinition('tool_id');
    $definition->addConstraint('Choice', ['choices' => ['numeric_input_tool']]);
    $function_call->setContextDefinitionOverride('tool_id', $definition);

    // The restriction reaches the schema advertised to the model.
    $rendered = $function_call->normalize()->renderFunctionArray();
    $this->assertSame(['numeric_input_tool'], $rendered['parameters']['properties']['tool_id']['enum']);

    // A disallowed tool is rejected server-side, an allowed one passes.
    $function_call->setContextValue('tool_id', 'greeting_tool');
    $this->assertGreaterThan(0, $function_call->validateContexts()->count());
    $function_call->setContextValue('tool_id', 'numeric_input_tool');
    $this->assertCount(0, $function_call->validateContexts());
  }

  /**
   * Tests a force_value-style override pins the executed tool.
   */
  public function testForcedToolIdPinsExecution(): void {
    $function_call = $this->functionCallManager->createInstance('tool:execute');

    $definition = clone $function_call->getContextDefinition('tool_id');
    $definition->addConstraint('FixedValue', 'numeric_input_tool');
    $definition->setDefaultValue('numeric_input_tool');
    $definition->setRequired(FALSE);
    $function_call->setContextDefinitionOverride('tool_id', $definition);

    // No tool_id is supplied (the property is hidden from the model); the
    // forced default selects the tool.
    $function_call->setContextValue('arguments', ['number' => 21]);
    $function_call->execute();

    $output = $function_call->getStructuredOutput();
    $this->assertTrue($output['success']);
    $this->assertSame('numeric_input_tool', $output['tool_id']);
    $this->assertSame(['doubled' => 42], $output['outputs']);

    // A supplied tool_id contradicting the forced value is a violation.
    $function_call->setContextValue('tool_id', 'greeting_tool');
    $this->assertGreaterThan(0, $function_call->validateContexts()->count());
  }

  /**
   * Tests a force_value-style override pins the planned tool as well.
   *
   * An agent hiding tool_id from the model does so on every function it
   * enables, so planning has to resolve the pinned tool the same way execution
   * does or the model can never obtain a schema for it.
   */
  public function testForcedToolIdPinsPlanning(): void {
    $function_call = $this->functionCallManager->createInstance('tool:planning');

    $definition = clone $function_call->getContextDefinition('tool_id');
    $definition->addConstraint('FixedValue', 'numeric_input_tool');
    $definition->setDefaultValue('numeric_input_tool');
    $definition->setRequired(FALSE);
    $function_call->setContextDefinitionOverride('tool_id', $definition);

    $function_call->execute();

    $output = $function_call->getStructuredOutput();
    $this->assertTrue($output['success'], $output['message']);
    $this->assertSame('numeric_input_tool', $output['tool_id']);
    $this->assertSame(['number'], $output['input_schema']['required']);

    // A supplied tool_id contradicting the forced value is a violation.
    $function_call->setContextValue('tool_id', 'greeting_tool');
    $this->assertGreaterThan(0, $function_call->validateContexts()->count());
  }

  /**
   * Tests overrides are scoped to a single plugin instance.
   */
  public function testOverrideIsPerInstance(): void {
    $instance_a = $this->functionCallManager->createInstance('tool:execute');
    $instance_b = $this->functionCallManager->createInstance('tool:execute');

    $definition = clone $instance_a->getContextDefinition('tool_id');
    $definition->addConstraint('Choice', ['choices' => ['numeric_input_tool']]);
    $instance_a->setContextDefinitionOverride('tool_id', $definition);

    $rendered_a = $instance_a->normalize()->renderFunctionArray();
    $rendered_b = $instance_b->normalize()->renderFunctionArray();
    $this->assertSame(['numeric_input_tool'], $rendered_a['parameters']['properties']['tool_id']['enum']);
    $this->assertArrayNotHasKey('enum', $rendered_b['parameters']['properties']['tool_id']);
  }

  /**
   * Tests a tool ID rejected by an only_allow override still yields a result.
   *
   * The ai_agents module validates the call before executing it and, when a
   * restriction rejects the model's tool_id, never calls execute(); its image
   * collection loop then reads getPluginInstance()->getResult() unguarded.
   * The ID is a real tool, so the stand-in for unresolvable IDs does not
   * apply: the real instance must be handed back carrying a failure result,
   * or the whole agent run aborts on a BadMethodCallException.
   */
  public function testChoiceRejectedToolIdSeedsFailureOnInstance(): void {
    $function_call = $this->functionCallManager->createInstance('tool:execute');
    $definition = clone $function_call->getContextDefinition('tool_id');
    $definition->addConstraint('Choice', ['choices' => ['numeric_input_tool']]);
    $function_call->setContextDefinitionOverride('tool_id', $definition);
    $function_call->setContextValue('tool_id', 'greeting_tool');
    $function_call->setContextValue('arguments', ['name' => 'Ada']);

    $violations = $function_call->validateContexts();
    $this->assertGreaterThan(0, $violations->count());

    try {
      $tool = $function_call->getPluginInstance();
    }
    catch (\Throwable $throwable) {
      $this->fail('Reading the plugin instance after a rejected tool_id threw ' . $throwable::class . ': ' . $throwable->getMessage());
    }
    // The real tool is returned so callers can still read its definitions.
    $this->assertSame('greeting_tool', $tool->getPluginId());
    $this->assertTrue($tool->hasResult());
    $this->assertFalse($tool->hasExecuted());
    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString(strip_tags((string) $violations->get(0)->getMessage()), (string) $result->getMessage());
    $this->assertSame(FailureCategory::Input, $result->getFailureCategory());

    // Correcting the tool ID and executing produces a fresh, executed instance.
    $function_call->setContextValue('tool_id', 'numeric_input_tool');
    $function_call->setContextValue('arguments', ['number' => 21]);
    $this->assertCount(0, $function_call->validateContexts());
    $function_call->execute();
    $executed = $function_call->getPluginInstance();
    $this->assertNotSame($tool, $executed);
    $this->assertTrue($executed->hasExecuted());
    $this->assertTrue($executed->getResult()->isSuccess());
    $this->assertSame(['doubled' => 42], $function_call->getStructuredOutput()['outputs']);
  }

  /**
   * Tests a tool ID contradicting a force_value override still yields a result.
   *
   * @see self::testChoiceRejectedToolIdSeedsFailureOnInstance()
   */
  public function testFixedValueContradictedToolIdSeedsFailureOnInstance(): void {
    $function_call = $this->functionCallManager->createInstance('tool:execute');
    $definition = clone $function_call->getContextDefinition('tool_id');
    $definition->addConstraint('FixedValue', 'numeric_input_tool');
    $definition->setDefaultValue('numeric_input_tool');
    $definition->setRequired(FALSE);
    $function_call->setContextDefinitionOverride('tool_id', $definition);
    $function_call->setContextValue('tool_id', 'greeting_tool');

    $violations = $function_call->validateContexts();
    $this->assertGreaterThan(0, $violations->count());

    $tool = $function_call->getPluginInstance();
    $this->assertSame('greeting_tool', $tool->getPluginId());
    $this->assertTrue($tool->hasResult());
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertStringContainsString(strip_tags((string) $violations->get(0)->getMessage()), (string) $tool->getResult()->getMessage());
  }

}
