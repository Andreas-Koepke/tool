<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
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
   * Tests discovery argument validation.
   */
  public function testDiscoverRejectsInvalidArguments(): void {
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
