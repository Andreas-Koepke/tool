<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ai\Service\FunctionCalling\StructuredExecutableFunctionCallInterface;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests structured output for Tool API function call wrappers.
 */
#[Group('tool')]
final class ToolPluginBaseStructuredOutputTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'ai',
    'key',
    'system',
    'tool',
    'tool_ai_connector',
    'tool_test',
    'user',
  ];

  /**
   * The function call plugin manager.
   *
   * @var \Drupal\ai\Service\FunctionCalling\FunctionCallPluginManager
   */
  protected $functionCallManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->functionCallManager = $this->container->get('plugin.manager.ai.function_calls');
  }

  /**
   * Tests that tool wrappers expose raw tool outputs as structured output.
   */
  public function testStructuredOutputIncludesRawToolOutputs(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');
    $this->assertInstanceOf(ToolPluginBase::class, $function_call);
    $this->assertInstanceOf(StructuredExecutableFunctionCallInterface::class, $function_call);

    $function_call->setContextValue('number', 42);
    $function_call->execute();

    $this->assertStringContainsString('Tool Plugin executed successfully: Executed with number: 42', $function_call->getReadableOutput());
    $this->assertStringContainsString('Output for doubled: 84', $function_call->getReadableOutput());

    $this->assertSame([
      'success' => TRUE,
      'message' => 'Executed with number: 42',
      'outputs' => [
        'doubled' => 84,
      ],
    ], $function_call->getStructuredOutput());
  }

  /**
   * Tests that failed tool results are available as structured output.
   */
  public function testStructuredOutputIncludesFailedToolResult(): void {
    $function_call = $this->functionCallManager->createInstance('tool:failing_tool');
    $this->assertInstanceOf(StructuredExecutableFunctionCallInterface::class, $function_call);

    $function_call->execute();

    $this->assertSame([
      'success' => FALSE,
      'message' => 'This tool failed.',
      'outputs' => [],
    ], $function_call->getStructuredOutput());
  }

  /**
   * Tests that restored structured output can still provide readable output.
   */
  public function testStructuredOutputReplayProvidesReadableOutput(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');
    $function_call->setStructuredOutput([
      'success' => TRUE,
      'message' => 'Executed with number: 42',
      'outputs' => [
        'doubled' => 84,
      ],
    ]);

    $this->assertSame([
      'success' => TRUE,
      'message' => 'Executed with number: 42',
      'outputs' => [
        'doubled' => 84,
      ],
    ], $function_call->getStructuredOutput());
    $this->assertSame("Tool Plugin executed successfully: Executed with number: 42\nOutput for doubled: 84", $function_call->getReadableOutput());
  }

}
