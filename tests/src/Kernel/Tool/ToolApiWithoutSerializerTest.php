<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolApi;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Tool API on a site without the serialization module.
 *
 * The tool module does not depend on serialization and
 * tool.definition_serializer takes an optional '@?serializer', so this is a
 * supported configuration. Schema normalization is unavailable here, which
 * makes it the cheapest way to prove that failure reporting does not depend
 * on schema normalization succeeding — the same thing happens on a site whose
 * ToolDefinitionNormalizeEvent subscriber throws.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\Tool\ToolApi
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class ToolApiWithoutSerializerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'tool',
    'tool_test',
    'tool_api_failure_test',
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
   * Tests the fixture site really has no serializer.
   *
   * Without this the tests below could pass for the wrong reason.
   */
  public function testSerializerIsUnavailable(): void {
    $this->assertFalse($this->container->has('serializer'));
    $this->expectException(\LogicException::class);
    $this->container->get('tool.definition_serializer')
      ->normalizeInputSchema($this->toolApi->createInstance('numeric_input_tool'));
  }

  /**
   * Tests execution still works when no schema can be produced.
   */
  public function testExecuteSucceedsWithoutSerializer(): void {
    $response = $this->toolApi->execute($this->toolApi->createInstance('numeric_input_tool'), ['number' => 21]);

    $this->assertTrue($response['success']);
    $this->assertSame(['doubled' => 42], $response['outputs']);
  }

  /**
   * Tests a tool's own failure message survives an unavailable schema.
   *
   * The execute() method appends the input schema to a soft-failure response
   * inside the same try that catches execution errors, so a throw from
   * normalization is swallowed and discards the response it was decorating:
   * the tool's own message, hints, and outputs are replaced by a generic error
   * about the serializer, which is not something the caller can act on.
   */
  public function testSoftFailureMessageSurvivesUnavailableSchema(): void {
    $tool = $this->toolApi->createInstance('failing_outputs_tool');
    $response = $this->toolApi->execute($tool, []);

    $this->assertFalse($response['success']);
    $this->assertStringContainsString('locked by another editor', $response['message']);
    $this->assertStringNotContainsString('serialization module', $response['message']);
    $this->assertSame(['attempted' => 'partial-diagnostic-data'], $response['outputs']);
    // The schema is a best-effort self-correction hint, so its absence is
    // acceptable; losing the tool's feedback is not.
    $this->assertNull($response['input_schema'] ?? NULL);
  }

  /**
   * Tests a validation failure reports the invalid input, not the serializer.
   */
  public function testValidationFailureMessageSurvivesUnavailableSchema(): void {
    $response = $this->toolApi->execute($this->toolApi->createInstance('numeric_input_tool'), []);

    $this->assertFalse($response['success']);
    $this->assertStringContainsString('number', $response['message']);
    $this->assertStringNotContainsString('serialization module', $response['message']);
  }

  /**
   * Tests planning failures stay structured when no schema can be produced.
   *
   * The plan() method guards its failure-path input schema with
   * normalizeInputSchemaSafely() but calls normalizeOutputSchema() unguarded
   * on the same array, so the second throw escapes the catch block and the
   * documented structured failure never reaches the caller.
   */
  public function testPlanFailureStaysStructuredWithoutSerializer(): void {
    $response = $this->toolApi->plan('unmet_requirements_tool');

    $this->assertFalse($response['success']);
    $this->assertStringContainsString('Test API key is not configured', $response['message']);
    $this->assertSame('unmet_requirements_tool', $response['tool_id']);
  }

}
