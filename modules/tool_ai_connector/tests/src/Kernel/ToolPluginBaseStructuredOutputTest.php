<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ai\Service\FunctionCalling\StructuredExecutableFunctionCallInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\tool\Handle\ToolHandleStore;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests structured output from wrapped tool plugins.
 *
 * @group tool_ai_connector
 */
#[RunTestsInSeparateProcesses]
final class ToolPluginBaseStructuredOutputTest extends KernelTestBase {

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
    'node',
    'field',
    'text',
  ];

  /**
   * The function call plugin manager.
   *
   * @var \Drupal\ai\Service\FunctionCalling\FunctionCallPluginManager
   */
  protected $functionCallManager;

  /**
   * The tool definition serializer.
   *
   * @var \Drupal\tool\Normalizer\ToolDefinitionSerializer
   */
  protected $definitionSerializer;

  /**
   * The handle store.
   *
   * @var \Drupal\tool\Handle\ToolHandleStore
   */
  protected ToolHandleStore $handleStore;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installSchema('node', ['node_access']);

    NodeType::create([
      'type' => 'article',
      'name' => 'Article',
    ])->save();

    $this->functionCallManager = $this->container->get('plugin.manager.ai.function_calls');
    $this->definitionSerializer = $this->container->get('tool.definition_serializer');
    $this->handleStore = $this->container->get('tool.handle_store');
  }

  /**
   * Tests structured output has a stable shape before execution.
   */
  public function testStructuredOutputBeforeExecutionUsesStableShape(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');

    $this->assertInstanceOf(StructuredExecutableFunctionCallInterface::class, $function_call);
    $this->assertSame([
      'success' => FALSE,
      'message' => 'Tool has not executed yet.',
      'outputs' => [],
    ], $function_call->getStructuredOutput());
    $this->assertStringContainsString('Tool has not executed yet.', $function_call->getReadableOutput());
  }

  /**
   * Tests successful tool output is exposed as structured output.
   */
  public function testStructuredOutputIncludesFormattedToolOutputs(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');
    $function_call->setContextValue('number', 42);
    $function_call->execute();

    $structured_output = $function_call->getStructuredOutput();
    $this->assertTrue($structured_output['success']);
    $this->assertSame('Executed with number: 42', $structured_output['message']);
    $this->assertSame(['doubled' => 84], $structured_output['outputs']);
    $this->assertArrayNotHasKey('input_schema', $structured_output);

    $readable_output = $function_call->getReadableOutput();
    $this->assertStringContainsString('Tool Plugin executed successfully: Executed with number: 42', $readable_output);
    $this->assertStringContainsString('Output for doubled: 84', $readable_output);
  }

  /**
   * Tests execution errors include the invoker-aware input schema.
   */
  public function testStructuredOutputIncludesInputSchemaForExecutionErrors(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');
    $function_call->execute();

    $structured_output = $function_call->getStructuredOutput();
    $this->assertFalse($structured_output['success']);
    $this->assertStringContainsString('Tool plugin execution failed:', $structured_output['message']);
    $this->assertSame([], $structured_output['outputs']);
    $this->assertSame('object', $structured_output['input_schema']['type']);
    $this->assertSame('integer', $structured_output['input_schema']['properties']['number']['type']);
    $this->assertSame(['number'], $structured_output['input_schema']['required']);

    $this->assertStringContainsString('The tool input schema is:', $function_call->getReadableOutput());
  }

  /**
   * Tests replayed structured output also drives readable output.
   */
  public function testStructuredOutputReplayProvidesReadableOutput(): void {
    $function_call = $this->functionCallManager->createInstance('tool:numeric_input_tool');
    $function_call->setStructuredOutput([
      'success' => TRUE,
      'message' => "Replayed result.\nA replay hint.",
      'outputs' => [
        'doubled' => 12,
      ],
    ]);

    $structured_output = $function_call->getStructuredOutput();
    $this->assertTrue($structured_output['success']);
    $this->assertSame("Replayed result.\nA replay hint.", $structured_output['message']);
    $this->assertSame(['doubled' => 12], $structured_output['outputs']);

    $readable_output = $function_call->getReadableOutput();
    $this->assertStringContainsString('Tool Plugin executed successfully: Replayed result.', $readable_output);
    $this->assertStringContainsString('Output for doubled: 12', $readable_output);
    $this->assertStringContainsString('A replay hint.', $readable_output);
  }

  /**
   * Tests normalized AI input schemas use handles for nested entity inputs.
   */
  public function testNormalizeUsesHandleSchemasForNestedEntityInputs(): void {
    $function_call = $this->functionCallManager->createInstance('tool:complex_entity_event_tool');

    $rendered = $function_call->normalize()->renderFunctionArray();
    $payload_schema = $rendered['parameters']['properties']['payload'];

    $featured_entity_schema = $payload_schema['properties']['profile']['properties']['featured_entity'];
    $this->assertSame('string', $featured_entity_schema['type']);
    $this->assertStringContainsString('pass a handle', $featured_entity_schema['description']);

    $related_entity_schema = $payload_schema['properties']['items']['items']['properties']['metadata']['properties']['related_entity'];
    $this->assertSame('string', $related_entity_schema['type']);
    $this->assertStringContainsString('pass a handle', $related_entity_schema['description']);
  }

  /**
   * Tests nested entity handles round-trip through tool input and output.
   */
  public function testNestedEntityHandlesRoundTripThroughStructuredOutput(): void {
    $featured = Node::create([
      'type' => 'article',
      'title' => 'Featured entity input',
    ]);
    $featured->save();
    $related = Node::create([
      'type' => 'article',
      'title' => 'Related entity input',
    ]);
    $related->save();

    $featured_handle = $this->handleStore->store($featured);
    $related_handle = $this->handleStore->store($related);

    $function_call = $this->functionCallManager->createInstance('tool:complex_entity_event_tool');
    $this->assertInstanceOf(ToolPluginBase::class, $function_call);
    $output_schema = $this->definitionSerializer->normalizeOutputDefinitions($function_call->getPluginInstance());
    $related_output_schema = $output_schema['report']['properties']['items']['items']['properties']['metadata']['properties']['related_entity'];
    $this->assertSame('string', $related_output_schema['type']);
    $this->assertStringContainsString('returns a handle', $related_output_schema['description']);

    $function_call->setContextValue('payload', [
      'title' => 'Launch',
      'profile' => [
        'alias' => 'Ada',
        'featured_entity' => $featured_handle,
      ],
      'items' => [
        [
          'label' => 'First',
          'metadata' => [
            'related_entity' => $related_handle,
          ],
        ],
      ],
    ]);
    $function_call->execute();

    $structured_output = $function_call->getStructuredOutput();
    $this->assertTrue($structured_output['success'], $structured_output['message']);
    $this->assertStringContainsString('Complex entity report generated.', $structured_output['message']);

    $report = $structured_output['outputs']['report'];
    $this->assertSame('Launch / Ada', $report['summary']);
    $this->assertSame($featured_handle, $report['profile']['featured_entity']);
    $this->assertSame($related_handle, $report['items'][0]['metadata']['related_entity']);

    $resolved_featured = $this->handleStore->resolve($featured_handle);
    $resolved_related = $this->handleStore->resolve($related_handle);
    $this->assertInstanceOf(Node::class, $resolved_featured);
    $this->assertInstanceOf(Node::class, $resolved_related);
    $this->assertSame('Featured entity returned', $resolved_featured->getTitle());
    $this->assertSame('Related entity returned 1', $resolved_related->getTitle());

    // Hints are now embedded in the message rather than a separate key.
    $this->assertStringContainsString($featured_handle, $structured_output['message']);
    $this->assertStringContainsString($related_handle, $structured_output['message']);

    $readable_output = $function_call->getReadableOutput();
    $this->assertStringContainsString($featured_handle, $readable_output);
    $this->assertStringContainsString($related_handle, $readable_output);
  }

}
