<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\KernelTests\KernelTestBase;
use Drupal\ai_agents\PluginBase\AiAgentEntityWrapper;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that an AI Agents tool usage limit applies to a wrapped tool.
 *
 * The agent overrides the context definitions of the function call, then
 * validates the contexts and executes. For a wrapped tool both steps used to
 * skip the override, so a limit shown in the agent form had no effect
 * (#3583127).
 *
 * @group tool_ai_connector
 */
#[Group('tool_ai_connector')]
#[RunTestsInSeparateProcesses]
final class AgentToolUsageLimitTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'serialization',
    'ai',
    'modeler_api',
    'ai_agents',
    'tool',
    'tool_test',
    'tool_ai_connector',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'user', 'ai_agents']);
  }

  /**
   * Tests a forced, hidden value reaches the tool the model called.
   */
  public function testForcedHiddenValueReachesTheTool(): void {
    $agent = $this->createAgent([
      'action' => 'force_value',
      'hide_property' => TRUE,
      'values' => ['Howdy'],
    ]);
    // The model was never shown the greeting, so it sends the name only.
    $tool = $this->createToolCall(['name' => 'Ada']);

    $agent->executeTool($tool, TRUE);

    $this->assertSame('Howdy', $tool->getPluginInstance()->getInputValue('greeting'));
    $this->assertSame('Howdy, Ada!', $tool->getStructuredOutput()['outputs']['message']);
    $this->assertSame('Howdy', $tool->getContextValue('greeting'));
  }

  /**
   * Tests the model cannot replace a forced value.
   */
  public function testForcedValueCannotBeReplaced(): void {
    $agent = $this->createAgent([
      'action' => 'force_value',
      'hide_property' => FALSE,
      'values' => ['Howdy'],
    ]);
    $tool = $this->createToolCall(['name' => 'Ada', 'greeting' => 'Go away']);

    try {
      $agent->executeTool($tool, TRUE);
      $this->fail('The agent accepted a value other than the forced one.');
    }
    catch (ContextException $e) {
      $this->assertSame('Invalid value for Greeting in tool:greeting_tool: The value must be Howdy', html_entity_decode(strip_tags($e->getMessage())));
    }
    $this->assertFalse($tool->getPluginInstance()->hasExecuted());
  }

  /**
   * Tests the model can only send an allowed value.
   */
  public function testOnlyAllowedValuesAreAccepted(): void {
    $agent = $this->createAgent([
      'action' => 'only_allow',
      'hide_property' => FALSE,
      'values' => ['Hello', 'Howdy'],
    ]);

    $tool = $this->createToolCall(['name' => 'Ada', 'greeting' => 'Howdy']);
    $agent->executeTool($tool, TRUE);
    $this->assertSame('Howdy, Ada!', $tool->getStructuredOutput()['outputs']['message']);

    $tool = $this->createToolCall(['name' => 'Ada', 'greeting' => 'Go away']);
    try {
      $agent->executeTool($tool, TRUE);
      $this->fail('The agent accepted a value that is not allowed.');
    }
    catch (ContextException $e) {
      $this->assertStringStartsWith('Invalid value for Greeting in tool:greeting_tool: ', strip_tags($e->getMessage()));
    }
    $this->assertFalse($tool->getPluginInstance()->hasExecuted());
  }

  /**
   * Creates an agent that limits the greeting of the greeting tool.
   *
   * @param array $limit
   *   The tool usage limit of the 'greeting' input.
   *
   * @return \Drupal\ai_agents\PluginBase\AiAgentEntityWrapper
   *   The agent.
   */
  protected function createAgent(array $limit): AiAgentEntityWrapper {
    $this->container->get('entity_type.manager')->getStorage('ai_agent')->create([
      'id' => 'test_agent',
      'label' => 'Usage limit test agent',
      'description' => '',
      'system_prompt' => 'Prompt.',
      'tools' => [
        'tool:greeting_tool' => TRUE,
      ],
      'tool_settings' => [],
      'tool_usage_limits' => [
        'tool:greeting_tool' => [
          'greeting' => $limit,
        ],
      ],
      'orchestration_agent' => FALSE,
      'triage_agent' => FALSE,
      'max_loops' => 3,
      'masquerade_roles' => [],
      'exclude_users_role' => FALSE,
    ])->save();
    $agent = $this->container->get('plugin.manager.ai_agents')->createInstance('test_agent');
    $this->assertInstanceOf(AiAgentEntityWrapper::class, $agent);
    $agent->setRunnerId('test-runner-id');
    return $agent;
  }

  /**
   * Creates the function call the way the agent does for a model's call.
   *
   * The call is built bare, with no limit applied, and holds only the
   * arguments the model sent.
   *
   * @param array<string, mixed> $arguments
   *   The arguments of the model.
   *
   * @return \Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase
   *   The function call.
   */
  protected function createToolCall(array $arguments): ToolPluginBase {
    $tool = $this->container->get('plugin.manager.ai.function_calls')->getFunctionCallFromFunctionName('tool__greeting_tool');
    $this->assertInstanceOf(ToolPluginBase::class, $tool);
    foreach ($arguments as $name => $value) {
      $tool->setContextValue($name, $value);
    }
    return $tool;
  }

}
