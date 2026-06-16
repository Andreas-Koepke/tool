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
   * Tests that pre-execution structured output keeps a stable shape.
   */
  public function testStructuredOutputBeforeExecutionUsesStableShape(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');
    $this->assertInstanceOf(StructuredExecutableFunctionCallInterface::class, $function_call);

    $this->assertSame([
      'success' => FALSE,
      'message' => 'Tool has not executed yet.',
      'outputs' => [],
    ], $function_call->getStructuredOutput());
  }

  /**
   * Tests that failed tool results are available as structured output.
   */
  public function testStructuredOutputIncludesFailedToolResult(): void {
    $function_call = $this->functionCallManager->createInstance('tool:failing_tool');
    $this->assertInstanceOf(StructuredExecutableFunctionCallInterface::class, $function_call);

    $function_call->execute();
    $structured_output = $function_call->getStructuredOutput();

    $this->assertFalse($structured_output['success']);
    $this->assertSame('This tool failed.', $structured_output['message']);
    $this->assertSame([], $structured_output['outputs']);
    $this->assertArrayHasKey('input_schema', $structured_output);
    $this->assertSame('object', $structured_output['input_schema']['type']);
  }

  /**
   * Tests that execution errors include the input schema.
   */
  public function testStructuredOutputIncludesInputSchemaForExecutionErrors(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');
    $this->assertInstanceOf(StructuredExecutableFunctionCallInterface::class, $function_call);

    $function_call->execute();
    $structured_output = $function_call->getStructuredOutput();

    $this->assertFalse($structured_output['success']);
    $this->assertStringContainsString('Tool plugin execution failed:', $structured_output['message']);
    $this->assertSame([], $structured_output['outputs']);
    $this->assertSame('object', $structured_output['input_schema']['type']);
    $this->assertArrayHasKey('number', $structured_output['input_schema']['properties']);
    $this->assertStringContainsString('The tool input schema is:', $function_call->getReadableOutput());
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

  /**
   * Tests that restored failed output preserves schema in readable output.
   */
  public function testFailedStructuredOutputReplayPreservesInputSchema(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');
    $input_schema = [
      'type' => 'object',
      'properties' => [
        'number' => [
          'type' => 'integer',
        ],
      ],
    ];
    $function_call->setStructuredOutput([
      'success' => FALSE,
      'message' => 'Tool plugin execution failed.',
      'outputs' => [],
      'input_schema' => $input_schema,
    ]);

    $this->assertStringContainsString('Tool Plugin executed unsuccessfully: Tool plugin execution failed.', $function_call->getReadableOutput());
    $this->assertStringContainsString('The tool input schema is: ' . json_encode($input_schema), $function_call->getReadableOutput());
  }

  /**
   * Tests that entity outputs are excluded from structured output.
   */
  public function testStructuredOutputExcludesEntityOutputs(): void {
    $this->installEntitySchema('user');

    $function_call = $this->functionCallManager->createInstance('tool:entity_output_tool');
    $this->assertInstanceOf(StructuredExecutableFunctionCallInterface::class, $function_call);

    $function_call->execute();
    $structured_output = $function_call->getStructuredOutput();

    $this->assertTrue($structured_output['success']);
    $this->assertArrayHasKey('count', $structured_output['outputs']);
    $this->assertSame(7, $structured_output['outputs']['count']);
    $this->assertArrayNotHasKey('owner', $structured_output['outputs']);
  }

  /**
   * Tests that readable replay can render non-scalar output values.
   */
  public function testStructuredOutputReplayStringifiesNonScalarOutputValues(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');
    $function_call->setStructuredOutput([
      'success' => TRUE,
      'message' => 'Executed.',
      'outputs' => [
        'array_value' => [
          'url' => 'https://example.com/foo',
        ],
        'object_value' => (object) [
          'label' => 'Example',
        ],
      ],
    ]);

    $this->assertStringContainsString('Output for array_value: {"url":"https://example.com/foo"}', $function_call->getReadableOutput());
    $this->assertStringContainsString('Output for object_value: {"label":"Example"}', $function_call->getReadableOutput());
  }

}
