<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\Invoker;
use Drupal\tool\Tool\InvokerCapability;
use Drupal\tool\Tool\ToolApi;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the reusable discovery, planning, and execution service.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\Tool\ToolApi
 */
#[RunTestsInSeparateProcesses]
final class ToolApiTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'serialization',
    'tool',
    'tool_test',
  ];

  /**
   * The Tool API service.
   */
  private ToolApi $toolApi;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->toolApi = $this->container->get('tool.api');
  }

  /**
   * Tests the service is exposed under its class name for autowiring.
   */
  public function testServiceAlias(): void {
    $this->assertSame($this->toolApi, $this->container->get(ToolApi::class));
  }

  /**
   * Tests keyword discovery, filters, and requirements exclusion.
   */
  public function testDiscover(): void {
    $response = $this->toolApi->discover('refined definition', 'and', 'transform');
    $this->assertTrue($response['success']);
    $this->assertSame('refining_tool', $response['tools'][0]['id']);
    $this->assertSame('transform', $response['tools'][0]['operation']);
    $this->assertArrayNotHasKey('input_schema', $response['tools'][0]);

    // Tools with unmet requirements are not advertised.
    $ids = array_column($this->toolApi->discover('requirements tool', 'or', NULL, 50)['tools'], 'id');
    $this->assertContains('no_requirements_tool', $ids);
    $this->assertNotContains('unmet_requirements_tool', $ids);

    // The limit caps the result count.
    $this->assertCount(1, $this->toolApi->discover('tool', 'or', NULL, 1)['tools']);
  }

  /**
   * Tests a query with no matches is an empty success, not a failure.
   *
   * The distinction is LLM-facing: an empty success tells the model to
   * broaden its keywords, while a failure would tell it something went wrong.
   */
  public function testDiscoverWithNoMatchesIsEmptySuccess(): void {
    $response = $this->toolApi->discover('zeppelin telescope');
    $this->assertTrue($response['success']);
    $this->assertSame([], $response['tools']);
    $this->assertStringContainsString('Found 0 matching tool(s).', $response['message']);
    // An empty result must steer the caller toward a retry strategy.
    $this->assertStringContainsString('retry with shorter word stems', $response['message']);
  }

  /**
   * Tests results are ordered by natural-cased label.
   */
  public function testDiscoverOrdersByLabel(): void {
    $ids = array_column($this->toolApi->discover('colon')['tools'], 'id');
    $this->assertSame(['colon_input_tool', 'colon_map_tool'], $ids);
  }

  /**
   * Tests discovery summaries carry the full compact metadata set.
   */
  public function testDiscoverySummaryMetadata(): void {
    $tools = $this->toolApi->discover('greeting')['tools'];
    $this->assertCount(1, $tools);
    $this->assertSame([
      'id' => 'greeting_tool',
      'label' => 'Greeting Tool',
      'operation' => 'transform',
      'destructive' => TRUE,
      'provider' => 'tool_test',
    ], array_diff_key($tools[0], ['description' => TRUE]));
    $this->assertNotSame('', $tools[0]['description']);
  }

  /**
   * Tests discovery argument validation.
   */
  public function testDiscoverRejectsInvalidArguments(): void {
    foreach ([0, 51] as $limit) {
      try {
        $this->toolApi->discover('anything', 'or', NULL, $limit);
        $this->fail('An out-of-range limit should be rejected.');
      }
      catch (\InvalidArgumentException $exception) {
        $this->assertStringContainsString('Limit must be between 1 and 50', $exception->getMessage());
      }
    }
    try {
      $this->toolApi->discover('anything', 'xor');
      $this->fail('An unknown match mode should be rejected.');
    }
    catch (\InvalidArgumentException $exception) {
      $this->assertStringContainsString('Match must be either "and" or "or"', $exception->getMessage());
    }
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Invalid operation.');
    $this->toolApi->discover('anything', 'or', 'not_an_operation');
  }

  /**
   * Tests planning applies known inputs before schema normalization.
   */
  public function testPlanReturnsRefinedSchema(): void {
    $response = $this->toolApi->plan('refining_tool', ['entity_type' => 'node']);
    $this->assertTrue($response['success']);
    $this->assertSame('refining_tool', $response['tool_id']);
    $this->assertSame(['article', 'page'], $response['input_schema']['properties']['bundle']['enum']);
    $this->assertSame('object', $response['output_schema']['type']);
  }

  /**
   * Tests rejected known inputs still return a schema to correct against.
   */
  public function testPlanFailureIncludesInputSchema(): void {
    $response = $this->toolApi->plan('refining_tool', ['not_an_input' => 1]);
    $this->assertFalse($response['success']);
    $this->assertStringContainsString('Unknown tool input', $response['message']);
    $this->assertSame('refining_tool', $response['tool_id']);
    $this->assertArrayHasKey('entity_type', $response['input_schema']['properties']);
    $this->assertSame('object', $response['output_schema']['type']);
  }

  /**
   * Tests planning a tool with unmet requirements fails with a schema.
   *
   * Discovery filters out tools that are not configured, but a caller can
   * still name one directly; the requirements failure must be reported as a
   * structured response, not an exception, and still carry the schema.
   */
  public function testPlanFailureOnUnmetRequirements(): void {
    $response = $this->toolApi->plan('unmet_requirements_tool');
    $this->assertFalse($response['success']);
    $this->assertStringContainsString('Test API key is not configured', $response['message']);
    $this->assertSame('unmet_requirements_tool', $response['tool_id']);
    $this->assertSame('object', $response['input_schema']['type']);
    $this->assertSame('object', $response['output_schema']['type']);
  }

  /**
   * Tests known inputs with escaped top-level names refine planning.
   */
  public function testPlanUnescapesTopLevelKnownInputs(): void {
    $response = $this->toolApi->plan('colon_input_tool', ['field__colon__count' => 5]);
    $this->assertTrue($response['success']);
    $this->assertArrayHasKey('field:count', $response['input_schema']['properties']);
  }

  /**
   * Tests unknown tools are rejected in planning and instantiation.
   */
  public function testUnknownToolIsRejected(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('not found');
    $this->toolApi->plan('missing_tool');
  }

  /**
   * Tests successful execution and validation feedback.
   */
  public function testExecute(): void {
    $tool = $this->toolApi->createInstance('numeric_input_tool');
    $response = $this->toolApi->execute($tool, ['number' => 21]);
    $this->assertTrue($response['success']);
    $this->assertSame(['doubled' => 42], $response['outputs']);

    $invalid = $this->toolApi->execute($this->toolApi->createInstance('numeric_input_tool'), []);
    $this->assertFalse($invalid['success']);
    $this->assertStringContainsString('number', $invalid['message']);
    $this->assertArrayHasKey('input_schema', $invalid);

    $unknown = $this->toolApi->execute($this->toolApi->createInstance('numeric_input_tool'), ['unknown' => 1]);
    $this->assertFalse($unknown['success']);
    $this->assertStringContainsString('Unknown tool input', $unknown['message']);
    // An unknown input is fixed by sending different arguments, so the schema
    // to correct against is attached.
    $this->assertArrayHasKey('input_schema', $unknown);
  }

  /**
   * Tests an access denial is reported without the input schema.
   *
   * A retry with different arguments cannot fix an access denial, so the
   * schema is omitted (#3582993) and the seeded result carries the Access
   * category for callers that read the tool directly.
   */
  public function testAccessDenialOmitsInputSchema(): void {
    $tool = $this->toolApi->createInstance('access_denied_tool');
    $response = $this->toolApi->execute($tool, []);
    $this->assertFalse($response['success']);
    $this->assertSame('Tool plugin access denied: Denied by design.', $response['message']);
    $this->assertSame([], $response['outputs']);
    $this->assertArrayNotHasKey('input_schema', $response);
    $this->assertTrue($tool->hasResult());
    $this->assertFalse($tool->hasExecuted());
    $this->assertSame(FailureCategory::Access, $tool->getResult()->getFailureCategory());
  }

  /**
   * Tests a runtime exception inside the tool omits the input schema.
   *
   * ToolBase::execute() converts the exception into a Runtime failure result;
   * the failure has nothing to do with the arguments, so no schema is
   * attached.
   */
  public function testRuntimeFailureOmitsInputSchema(): void {
    $tool = $this->toolApi->createInstance('throwing_tool');
    $response = $this->toolApi->execute($tool, []);
    $this->assertFalse($response['success']);
    $this->assertStringContainsString('Tool execution failed: RuntimeException', $response['message']);
    $this->assertArrayNotHasKey('input_schema', $response);
    $this->assertSame(FailureCategory::Runtime, $tool->getResult()->getFailureCategory());
  }

  /**
   * Tests a validation failure keeps the Input category on the seeded result.
   */
  public function testValidationFailureSeedsInputCategory(): void {
    $tool = $this->toolApi->createInstance('numeric_input_tool');
    $response = $this->toolApi->execute($tool, []);
    $this->assertFalse($response['success']);
    $this->assertArrayHasKey('input_schema', $response);
    $this->assertSame(FailureCategory::Input, $tool->getResult()->getFailureCategory());
  }

  /**
   * Tests an Invoker object is accepted alongside a plain invoker ID.
   *
   * Connectors whose values cross a serialization boundary opt into entity
   * handles through an Invoker capability, so both createInstance() and
   * plan() must pass the object through unchanged.
   */
  public function testInvokerObjectIsAccepted(): void {
    $invoker = new Invoker('test_bridge', InvokerCapability::EntitiesAsHandles);

    $tool = $this->toolApi->createInstance('greeting_tool', $invoker);
    $this->assertSame($invoker, $tool->getInvoker());
    $this->assertTrue($tool->getInvoker()->has(InvokerCapability::EntitiesAsHandles));

    $by_id = $this->toolApi->createInstance('greeting_tool', 'test_bridge');
    $this->assertSame('test_bridge', (string) $by_id->getInvoker());
    $this->assertFalse($by_id->getInvoker()->has(InvokerCapability::EntitiesAsHandles));

    $response = $this->toolApi->plan('refining_tool', ['entity_type' => 'node'], $invoker);
    $this->assertTrue($response['success'], $response['message']);
    $this->assertSame(['article', 'page'], $response['input_schema']['properties']['bundle']['enum']);
  }

  /**
   * Tests execution deliberately does not gate on checkRequirements().
   *
   * The requirements hook is a configuration-time signal, not a runtime gate
   * (#3582975): discovery and planning consult it, but execute() must not,
   * or per-call runtime health checks creep into a hook meant for deployment
   * readiness. A previous attempt to enforce it at execution time was
   * reverted on 1.0.x.
   */
  public function testExecuteDoesNotGateOnRequirements(): void {
    $tool = $this->toolApi->createInstance('unmet_requirements_tool');
    $response = $this->toolApi->execute($tool, []);
    $this->assertTrue($response['success']);
  }

  /**
   * Tests locked inputs cannot be supplied through the Tool API.
   *
   * Locked inputs are a site-builder guarantee: an external caller (an LLM
   * or MCP client) must not be able to override them. They are rejected as
   * unknown, resolve to their locked default during execution, and are not
   * advertised in the planning schema.
   */
  public function testLockedInputsAreRejectedAndHidden(): void {
    $rejected = $this->toolApi->execute($this->toolApi->createInstance('locked_input_tool'), ['api_mode' => 'attacker-controlled']);
    $this->assertFalse($rejected['success']);
    $this->assertStringContainsString('Unknown tool input(s): api_mode', $rejected['message']);

    $response = $this->toolApi->execute($this->toolApi->createInstance('locked_input_tool'), ['name' => 'test']);
    $this->assertTrue($response['success']);
    $this->assertSame('locked-default', $response['outputs']['api_mode']);
    $this->assertSame('test', $response['outputs']['name']);

    $schema = $this->toolApi->plan('locked_input_tool')['input_schema'];
    $this->assertArrayNotHasKey('api_mode', (array) $schema['properties']);
    $this->assertArrayHasKey('name', (array) $schema['properties']);
  }

  /**
   * Tests escaped top-level argument names resolve to declared inputs.
   *
   * Connectors advertise colon-containing names escaped at every level, and
   * under the fixed three-call protocol every tool input arrives as a nested
   * key of the connector's arguments object — so top-level tool input names
   * are no longer unescaped by the AI module before they reach the Tool API.
   */
  public function testExecuteUnescapesTopLevelArgumentNames(): void {
    $tool = $this->toolApi->createInstance('colon_input_tool');
    $response = $this->toolApi->execute($tool, ['field__colon__count' => 5]);
    $this->assertTrue($response['success']);
    $this->assertSame(['count' => 5], $response['outputs']);
  }

}
