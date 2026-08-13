<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ai\OperationType\Chat\Tools\ToolsFunctionOutput;
use Drupal\ai\Service\FunctionCalling\FunctionCallPluginManager;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolExecute;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the fixed discovery, planning, and execution function calls.
 *
 * @group tool_ai_connector
 */
#[RunTestsInSeparateProcesses]
final class ToolFunctionCallsTest extends KernelTestBase {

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
   * Tests the connector exposes three functions regardless of Tool count.
   */
  public function testOnlyThreeToolFunctionsAreExposed(): void {
    $definitions = array_filter(
      $this->functionCallManager->getDefinitions(),
      static fn(array $definition): bool => ($definition['group'] ?? NULL) === 'tool',
    );
    $ids = array_keys($definitions);
    sort($ids);

    $this->assertSame([
      'tool:discovery',
      'tool:execute',
      'tool:planning',
    ], $ids);
    $this->assertGreaterThan(3, count($this->container->get('plugin.manager.tool')->getDefinitions()));
  }

  /**
   * Tests discovery returns compact metadata and supports filters.
   */
  public function testDiscovery(): void {
    $function = $this->functionCallManager->createInstance('tool:discovery');
    $function->setContextValue('keywords', 'refined definition');
    $function->setContextValue('match', 'and');
    $function->setContextValue('operation', 'transform');
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success']);
    $this->assertSame('refining_tool', $output['tools'][0]['id']);
    $this->assertSame('transform', $output['tools'][0]['operation']);
    $this->assertArrayNotHasKey('input_schema', $output['tools'][0]);

    $requirements = $this->functionCallManager->createInstance('tool:discovery');
    $requirements->setContextValue('keywords', 'requirements tool');
    $requirements->setContextValue('limit', 50);
    $requirements->execute();
    $requirement_ids = array_column($requirements->getStructuredOutput()['tools'], 'id');
    $this->assertContains('no_requirements_tool', $requirement_ids);
    $this->assertNotContains('unmet_requirements_tool', $requirement_ids);
  }

  /**
   * Tests planning applies known inputs before schema normalization.
   */
  public function testPlanningReturnsRefinedSchema(): void {
    $function = $this->functionCallManager->createInstance('tool:planning');
    $function->setContextValue('tool_id', 'refining_tool');
    $function->setContextValue('known_inputs', ['entity_type' => 'node']);
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success']);
    $this->assertSame('refining_tool', $output['tool_id']);
    $this->assertSame(['article', 'page'], $output['input_schema']['properties']['bundle']['enum']);
    $this->assertSame('object', $output['output_schema']['type']);
  }

  /**
   * Tests successful execution and validation feedback.
   */
  public function testExecute(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setContextValue('tool_id', 'numeric_input_tool');
    $function->setContextValue('arguments', ['number' => 21]);
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success']);
    $this->assertSame('numeric_input_tool', $output['tool_id']);
    $this->assertSame(['doubled' => 42], $output['outputs']);

    $invalid = $this->functionCallManager->createInstance('tool:execute');
    $invalid->setContextValue('tool_id', 'numeric_input_tool');
    $invalid->execute();
    $invalid_output = $invalid->getStructuredOutput();
    $this->assertFalse($invalid_output['success']);
    $this->assertStringContainsString('number', $invalid_output['message']);
    $this->assertArrayHasKey('input_schema', $invalid_output);
  }

  /**
   * Tests unknown tools and inputs are rejected without execution.
   */
  public function testUnknownToolAndInputFailures(): void {
    $planning = $this->functionCallManager->createInstance('tool:planning');
    $planning->setContextValue('tool_id', 'missing_tool');
    $planning->execute();
    $this->assertFalse($planning->getStructuredOutput()['success']);
    $this->assertStringContainsString('not found', $planning->getStructuredOutput()['message']);

    $execute = $this->functionCallManager->createInstance('tool:execute');
    $execute->setContextValue('tool_id', 'numeric_input_tool');
    $execute->setContextValue('arguments', ['unknown' => 1]);
    $execute->execute();
    $this->assertFalse($execute->getStructuredOutput()['success']);
    $this->assertStringContainsString('Unknown tool input', $execute->getStructuredOutput()['message']);
  }

  /**
   * Tests the full provider-response population path.
   *
   * Every other test sets context values directly; production goes through
   * FunctionCallPluginManager::convertToolResponseToObject(), whose
   * populateValues() applies its own top-level unescaping and definition
   * checks. This pins the one integration seam between the AI module and
   * the fixed protocol, including an escaped tool-input name nested inside
   * the arguments object.
   */
  public function testProviderResponsePopulationRoundTrip(): void {
    $input_function = $this->functionCallManager->createInstance('tool:execute')->normalize();
    $response = new ToolsFunctionOutput($input_function, 'call_123', [
      'tool_id' => 'colon_input_tool',
      'arguments' => ['field__colon__count' => 5],
    ]);

    $function = $this->functionCallManager->convertToolResponseToObject($response);
    $this->assertInstanceOf(ToolExecute::class, $function);
    $this->assertSame('call_123', $function->getToolsId());

    $function->execute();
    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success']);
    $this->assertSame('colon_input_tool', $output['tool_id']);
    $this->assertSame(['count' => 5], $output['outputs']);
  }

  /**
   * Tests a tool input named after a protocol property still works.
   *
   * 'tool_id' and 'arguments' are reserved by the fixed protocol; a tool
   * input sharing one of those names is supplied through the nested
   * arguments object, and reading it back through getContextValue() returns
   * the tool's input (documented shadowing), not the protocol value.
   */
  public function testToolInputNamedToolIdDoesNotCollide(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setContextValue('tool_id', 'tool_id_input_tool');
    $function->setContextValue('arguments', ['tool_id' => 'inner-value']);
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success']);
    $this->assertSame('tool_id_input_tool', $output['tool_id']);
    $this->assertSame(['echoed' => 'inner-value'], $output['outputs']);

    // The tool's own input shadows the protocol property on read-back.
    $this->assertSame('inner-value', $function->getContextValue('tool_id'));
  }

  /**
   * Tests the advertised schemas use the fixed three-call protocol.
   */
  public function testAdvertisedSchemas(): void {
    $discovery = $this->functionCallManager->createInstance('tool:discovery')->normalize()->renderFunctionArray();
    $this->assertSame(['keywords'], $discovery['parameters']['required']);
    $this->assertSame(['or', 'and'], $discovery['parameters']['properties']['match']['enum']);

    $planning = $this->functionCallManager->createInstance('tool:planning')->normalize()->renderFunctionArray();
    $this->assertSame(['tool_id'], $planning['parameters']['required']);
    $this->assertSame('object', $planning['parameters']['properties']['known_inputs']['type']);

    $execute = $this->functionCallManager->createInstance('tool:execute')->normalize()->renderFunctionArray();
    $this->assertSame(['tool_id'], $execute['parameters']['required']);
    $this->assertSame('object', $execute['parameters']['properties']['arguments']['type']);
  }

}
