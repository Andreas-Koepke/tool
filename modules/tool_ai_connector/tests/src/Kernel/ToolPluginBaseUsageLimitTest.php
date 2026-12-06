<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that ToolPluginBase applies context definition overrides to a call.
 *
 * AI Agents applies a tool usage limit by overriding a context definition:
 * a forced value becomes a FixedValue constraint and the default value, a
 * list of allowed values a Choice constraint. These tests build the same
 * overrides by hand, so they run without AI Agents;
 * AgentToolUsageLimitTest covers the path through an agent.
 *
 * @group tool_ai_connector
 *
 * @covers \Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase::execute
 * @covers \Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase::validateContexts
 */
#[Group('tool_ai_connector')]
#[RunTestsInSeparateProcesses]
final class ToolPluginBaseUsageLimitTest extends KernelTestBase {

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
   * Tests a forced value reaches the tool when the caller sends none.
   */
  public function testForcedValueReachesTheTool(): void {
    $instance = $this->createFunctionCall('tool:greeting_tool');
    $this->forceValue($instance, 'greeting', 'Howdy');
    $instance->setContextValue('name', 'Ada');

    $this->assertCount(0, $instance->validateContexts());
    $instance->execute();

    $output = $instance->getStructuredOutput();
    $this->assertTrue($output['success']);
    $this->assertSame('Howdy, Ada!', $output['outputs']['message']);
    $this->assertSame('Howdy', $instance->getPluginInstance()->getInputValue('greeting'));
    // The forced value is mirrored into the contexts with the other inputs.
    $this->assertSame('Howdy', $instance->getContextValue('greeting'));
  }

  /**
   * Tests a forced value replaces a NULL the caller sent.
   *
   * The tool resolves an explicit NULL through its own default, which would
   * drop the forced value just as a missing argument did.
   */
  public function testForcedValueReplacesNull(): void {
    $instance = $this->createFunctionCall('tool:greeting_tool');
    $this->forceValue($instance, 'greeting', 'Howdy');
    $instance->setContextValue('name', 'Ada');
    $instance->setContextValue('greeting', NULL);

    $this->assertCount(0, $instance->validateContexts());
    $instance->execute();

    $this->assertSame('Howdy, Ada!', $instance->getStructuredOutput()['outputs']['message']);
  }

  /**
   * Tests a forced value the caller repeats is accepted.
   */
  public function testForcedValueSentByTheCallerIsAccepted(): void {
    $instance = $this->createFunctionCall('tool:greeting_tool');
    $this->forceValue($instance, 'greeting', 'Howdy');
    $instance->setContextValue('name', 'Ada');
    $instance->setContextValue('greeting', 'Howdy');

    $this->assertCount(0, $instance->validateContexts());
    $instance->execute();

    $this->assertSame('Howdy, Ada!', $instance->getStructuredOutput()['outputs']['message']);
  }

  /**
   * Tests a value other than the forced one is refused.
   */
  public function testValueOtherThanTheForcedOneIsRefused(): void {
    $instance = $this->createFunctionCall('tool:greeting_tool');
    $this->forceValue($instance, 'greeting', 'Howdy');
    $instance->setContextValue('name', 'Ada');
    $instance->setContextValue('greeting', 'Go away');

    $violations = $instance->validateContexts();
    $this->assertCount(1, $violations);
    $this->assertSame('The value must be Howdy', strip_tags((string) $violations->get(0)->getMessage()));
    // AI Agents names the input in its error by the label of the root's
    // definition.
    $this->assertSame('Greeting', (string) $violations->get(0)->getRoot()->getDataDefinition()->getLabel());

    // A caller that does not validate the contexts is refused by execute().
    $instance->execute();
    $output = $instance->getStructuredOutput();
    $this->assertFalse($output['success']);
    $this->assertSame("Invalid input:\ngreeting: The value must be Howdy", $output['message']);
    $this->assertArrayHasKey('input_schema', $output);
    $this->assertFalse($instance->getPluginInstance()->hasExecuted());
  }

  /**
   * Tests a list of allowed values is enforced.
   */
  public function testOnlyAllowedValuesAreAccepted(): void {
    $instance = $this->createFunctionCall('tool:greeting_tool');
    $override = clone $instance->getContextDefinition('greeting');
    $override->addConstraint('Choice', ['Hello', 'Howdy']);
    $instance->setContextDefinitionOverride('greeting', $override);
    $instance->setContextValue('name', 'Ada');

    // An optional input the caller leaves out has nothing to check.
    $this->assertCount(0, $instance->validateContexts());

    $instance->setContextValue('greeting', 'Howdy');
    $this->assertCount(0, $instance->validateContexts());
    $instance->execute();
    $this->assertSame('Howdy, Ada!', $instance->getStructuredOutput()['outputs']['message']);

    $instance = $this->createFunctionCall('tool:greeting_tool');
    $instance->setContextDefinitionOverride('greeting', $override);
    $instance->setContextValue('name', 'Ada');
    $instance->setContextValue('greeting', 'Go away');
    $this->assertCount(1, $instance->validateContexts());
    $instance->execute();
    $output = $instance->getStructuredOutput();
    $this->assertFalse($output['success']);
    $this->assertStringStartsWith("Invalid input:\ngreeting: ", $output['message']);
    $this->assertFalse($instance->getPluginInstance()->hasExecuted());
  }

  /**
   * Tests allowed values on a list input are checked for each item.
   *
   * The advertised schema puts the allowed values on the items of the list
   * (ToolPluginBaseOverrideTest::testOnlyAllowOverrideAdvertisesItemEnum()),
   * so the check has to read the constraint the same way.
   */
  public function testOnlyAllowedValuesAreCheckedForEachListItem(): void {
    $this->container->get('plugin.manager.tool')->getDefinition('greeting_tool')->addInputDefinition('tags', new ListInputDefinition(
      label: new TranslatableMarkup('Tags'),
      description: new TranslatableMarkup('Some tags.'),
      required: FALSE,
      item_definition: new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Tag'),
        description: new TranslatableMarkup('A tag.'),
      ),
    ));
    $instance = $this->createFunctionCall('tool:greeting_tool');
    $override = clone $instance->getContextDefinition('tags');
    $override->addConstraint('Choice', ['news', 'sports']);
    $instance->setContextDefinitionOverride('tags', $override);
    $instance->setContextValue('name', 'Ada');

    $instance->setContextValue('tags', ['news', 'sports']);
    $this->assertCount(0, $instance->validateContexts());

    $instance->setContextValue('tags', ['news', 'weather']);
    $this->assertCount(1, $instance->validateContexts());
    $instance->execute();
    $output = $instance->getStructuredOutput();
    $this->assertFalse($output['success']);
    $this->assertStringStartsWith("Invalid input:\ntags.1: ", $output['message']);
  }

  /**
   * Tests the tool's own constraints are left to the tool.
   *
   * An override cloned from the tool's definition carries the constraints
   * the tool declares. The tool validates those itself, on transformed
   * values, and reports them in its own result.
   */
  public function testConstraintsOfTheToolAreNotCheckedTwice(): void {
    $instance = $this->createFunctionCall('tool:regex_constrained_tool');
    $override = clone $instance->getContextDefinition('code');
    $override->setRequired(FALSE);
    $instance->setContextDefinitionOverride('code', $override);
    $instance->setContextValue('code', 'not a code');

    $this->assertCount(0, $instance->validateContexts());
    $instance->execute();
    $output = $instance->getStructuredOutput();
    $this->assertFalse($output['success']);
    $this->assertStringStartsWith("Invalid input:\ncode: ", $output['message']);
  }

  /**
   * Tests an override that changes no default passes no value of its own.
   *
   * The tool resolves its own default; passing it as a value would turn a
   * default into an input.
   */
  public function testUnchangedDefaultIsNotPassedOn(): void {
    $this->container->get('plugin.manager.tool')->getDefinition('greeting_tool')->getInputDefinition('greeting')->setDefaultValue('Hi');
    $instance = $this->createFunctionCall('tool:greeting_tool');
    $override = clone $instance->getContextDefinition('greeting');
    $override->addConstraint('Choice', ['Hi', 'Howdy']);
    $instance->setContextDefinitionOverride('greeting', $override);
    $instance->setContextValue('name', 'Ada');

    $instance->execute();

    $this->assertSame('Hi, Ada!', $instance->getStructuredOutput()['outputs']['message']);
    $this->assertFalse($instance->getPluginInstance()->hasInputValue('greeting'));
  }

  /**
   * Creates the function call that wraps a tool.
   *
   * @param string $plugin_id
   *   The function call plugin ID.
   *
   * @return \Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase
   *   The function call.
   */
  protected function createFunctionCall(string $plugin_id): ToolPluginBase {
    $instance = $this->container->get('plugin.manager.ai.function_calls')->createInstance($plugin_id);
    $this->assertInstanceOf(ToolPluginBase::class, $instance);
    return $instance;
  }

  /**
   * Forces a value the way AI Agents does for a force_value usage limit.
   *
   * @param \Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase $instance
   *   The function call.
   * @param string $name
   *   The input name.
   * @param mixed $value
   *   The forced value.
   *
   * @see \Drupal\ai_agents\PluginBase\AiAgentEntityWrapper::applyToolUsageLimitsToContext()
   */
  protected function forceValue(ToolPluginBase $instance, string $name, mixed $value): void {
    $override = clone $instance->getContextDefinition($name);
    $override->addConstraint('FixedValue', $value);
    $override->setDefaultValue($value);
    $override->setRequired(FALSE);
    $instance->setContextDefinitionOverride($name, $override);
  }

}
