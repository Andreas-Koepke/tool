<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\ai\Service\FunctionCalling\FunctionCallPluginManager;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolDiscovery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the fixed function calls against hostile provider responses.
 *
 * Under the fixed three-call protocol the tool ID and the arguments object
 * are supplied by the model rather than derived from the plugin ID, so every
 * value reaching these plugins is untrusted input.
 *
 * @group tool_ai_connector
 */
#[Group('tool_ai_connector')]
#[RunTestsInSeparateProcesses]
final class ToolFunctionCallRobustnessTest extends KernelTestBase {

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
    'tool_api_failure_test',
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
   * Tests a non-string operation is reported, not thrown.
   *
   * Discovery casts keywords, match, and limit but passes operation straight
   * through to a ?string parameter under strict_types, so a provider answering
   * with a number or an array raises a TypeError. A TypeError is an \Error and
   * is not caught by the catch (\Exception) around the call, so it escapes
   * execute() and aborts the agent run instead of producing the structured
   * "Invalid operation" failure the code is written to return.
   */
  public function testMalformedOperationIsReportedNotThrown(): void {
    foreach ([0, 1.5, ['read'], TRUE] as $operation) {
      $function = $this->functionCallManager->createInstance('tool:discovery');
      $function->setContextValue('keywords', 'greeting');
      $function->setContextValue('operation', $operation);

      try {
        $function->execute();
      }
      catch (\Throwable $throwable) {
        $this->fail(sprintf(
          'A %s operation escaped execute() as %s: %s',
          get_debug_type($operation),
          $throwable::class,
          $throwable->getMessage(),
        ));
      }

      $output = $function->getStructuredOutput();
      $this->assertFalse($output['success'], 'A malformed operation is a structured failure.');
      $this->assertStringContainsString('operation', mb_strtolower($output['message']));
    }
  }

  /**
   * Tests a reused instance never reports a previous call's response.
   *
   * The resetResponse() helper clears only the readable string output, so any
   * execution that fails before assigning $this->response leaves the prior
   * response in place and the caller reads a stale success.
   */
  public function testReusedInstanceDoesNotReportStaleResponse(): void {
    $function = $this->functionCallManager->createInstance('tool:discovery');
    $function->setContextValue('keywords', 'greeting');
    $function->execute();
    $this->assertTrue($function->getStructuredOutput()['success']);

    $function->setContextValue('operation', ['read']);
    try {
      $function->execute();
    }
    catch (\Throwable) {
      // The escaping error is asserted separately; what matters here is that
      // the response the caller reads afterwards is not the previous one.
    }

    $this->assertFalse(
      $function->getStructuredOutput()['success'],
      'A failed execution does not leave the previous response readable.',
    );
  }

  /**
   * Tests a hallucinated tool ID does not abort a direct result read.
   *
   * The ai_agents module reads getPluginInstance()->getResult() after execute()
   * without guarding, which is why the connector seeds a failure result. The
   * tool ID is now model-supplied, so createInstance() inside
   * getPluginInstance() can throw for an ID that no longer resolves —
   * reintroducing exactly the abort the seeding was added to prevent.
   *
   * @see \Drupal\Tests\tool_ai_connector\Kernel\SeededFailureResultTest
   */
  public function testHallucinatedToolIdDoesNotAbortResultRead(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setContextValue('tool_id', 'imaginary_tool');
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertFalse($output['success']);
    $this->assertStringContainsString('not found', $output['message']);

    try {
      $tool = $function->getPluginInstance();
    }
    catch (\Throwable $throwable) {
      $this->fail('Reading the plugin instance after a failed execution threw ' . $throwable::class . ': ' . $throwable->getMessage());
    }
    $this->assertTrue($tool->hasResult(), 'A failure result is readable after a bad tool ID.');
    $this->assertFalse($tool->getResult()->isSuccess());
  }

  /**
   * Tests a non-object arguments value does not abort a direct result read.
   *
   * A model can send the arguments object as a JSON string. That fails before
   * the tool is instantiated, so nothing has seeded a failure result — and the
   * tool ID itself resolves, so getPluginInstance() would otherwise hand back
   * a fresh, result-less instance whose getResult() throws.
   */
  public function testNonObjectArgumentsDoNotAbortResultRead(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setContextValue('tool_id', 'numeric_input_tool');
    $function->setContextValue('arguments', '{"number": 21}');
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertFalse($output['success']);
    $this->assertStringContainsString('Arguments must be an object', $output['message']);
    $this->assertSame('numeric_input_tool', $output['tool_id']);

    $tool = $function->getPluginInstance();
    $this->assertTrue($tool->hasResult(), 'A failure result is readable after a malformed arguments value.');
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertStringContainsString('Arguments must be an object', (string) $tool->getResult()->getMessage());
  }

  /**
   * Tests reading the input schema for a bad tool ID does not throw.
   *
   * The getInputSchema() method is a self-correction affordance for the
   * caller, so it must degrade to an empty schema rather than escalate.
   */
  public function testInputSchemaForHallucinatedToolIdDoesNotThrow(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setContextValue('tool_id', 'imaginary_tool');

    try {
      $schema = $function->getInputSchema();
    }
    catch (\Throwable $throwable) {
      $this->fail('getInputSchema() threw ' . $throwable::class . ': ' . $throwable->getMessage());
    }
    $this->assertSame([], $schema);
  }

  /**
   * Tests a missing tool ID does not abort a direct result read either.
   */
  public function testMissingToolIdDoesNotAbortResultRead(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->execute();

    $this->assertFalse($function->getStructuredOutput()['success']);

    try {
      $function->getPluginInstance();
    }
    catch (\Throwable $throwable) {
      $this->fail('Reading the plugin instance without a tool ID threw ' . $throwable::class . ': ' . $throwable->getMessage());
    }
  }

  /**
   * Tests a replayed response keeps the documented execution shape.
   *
   * The setStructuredOutput() method backfills success, message, and tool_id
   * but not outputs, so a caller replaying a stored execution response, or
   * reading getStructuredOutput()['outputs'] before execution, hits an
   * undefined key where the shape used to be stable.
   */
  public function testReplayedResponseKeepsOutputsKey(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setStructuredOutput([
      'success' => TRUE,
      'message' => 'Replayed from a stored transcript.',
      'tool_id' => 'numeric_input_tool',
    ]);

    $output = $function->getStructuredOutput();
    $this->assertArrayHasKey('outputs', $output);
    $this->assertSame([], $output['outputs']);
  }

  /**
   * Tests one output value json_encode() rejects does not erase the rest.
   *
   * The getReadableOutput() method encodes the whole response in a single
   * json_encode() and falls back to the bare message, so a tool returning
   * non-UTF-8 text silently drops every other output and the input schema hint
   * from the text the model actually sees.
   */
  public function testReadableOutputSurvivesBinaryValue(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setContextValue('tool_id', 'binary_output_tool');
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success'], 'The structured response is unaffected.');
    $this->assertSame('keep-this-note', $output['outputs']['note']);

    $readable = $function->getReadableOutput();
    $this->assertStringContainsString('Read the remote payload', $readable);
    $this->assertStringContainsString('keep-this-note', $readable, 'An encodable output survives a non-UTF-8 sibling.');
  }

  /**
   * Tests a NULL tool ID falls back to the configured tool.
   *
   * The value() helper treats a present-but-NULL key as a supplied value, so a
   * provider response, or the AI module seeding declared-but-absent
   * properties, can shadow the configured tool ID with NULL and break an agent
   * that pinned execution to one tool.
   */
  public function testNullToolIdFallsBackToConfiguration(): void {
    $function = $this->functionCallManager->createInstance('tool:execute', ['tool_id' => 'numeric_input_tool']);
    $function->setContextValue('tool_id', NULL);
    $function->setContextValue('arguments', ['number' => 21]);
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success'], 'A NULL tool_id does not shadow the configured tool.');
    $this->assertSame('numeric_input_tool', $output['tool_id']);
    $this->assertSame(['doubled' => 42], $output['outputs']);
  }

  /**
   * Tests an empty tool ID falls back to the configured tool as NULL does.
   */
  public function testEmptyToolIdFallsBackToConfiguration(): void {
    $function = $this->functionCallManager->createInstance('tool:execute', ['tool_id' => 'numeric_input_tool']);
    $function->setContextValue('tool_id', '');
    $function->setContextValue('arguments', ['number' => 21]);
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success'], 'An empty tool_id does not shadow the configured tool.');
    $this->assertSame('numeric_input_tool', $output['tool_id']);
  }

  /**
   * Tests a NULL limit falls back to the default instead of failing.
   *
   * Strings treat a present-but-NULL value as absent; the integer limit must
   * not be stricter, or "limit": null turns into an out-of-range failure.
   */
  public function testNullLimitFallsBackToDefault(): void {
    $function = $this->functionCallManager->createInstance('tool:discovery');
    $function->setContextValue('keywords', 'numeric');
    $function->setContextValue('limit', NULL);
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success'], $output['message']);
    $this->assertContains('numeric_input_tool', array_column($output['tools'], 'id'));
  }

  /**
   * Tests a non-integer limit is reported, not coerced or thrown.
   */
  public function testMalformedLimitIsReportedNotThrown(): void {
    foreach ([['ten'], 'ten', 2.5, TRUE] as $limit) {
      $function = $this->functionCallManager->createInstance('tool:discovery');
      $function->setContextValue('keywords', 'numeric');
      $function->setContextValue('limit', $limit);
      $function->execute();

      $output = $function->getStructuredOutput();
      $this->assertFalse($output['success'], sprintf('A %s limit is a structured failure.', get_debug_type($limit)));
      $this->assertStringContainsString('limit', mb_strtolower($output['message']));
    }

    // A numeric string is what some providers send for integers; accept it.
    $function = $this->functionCallManager->createInstance('tool:discovery');
    $function->setContextValue('keywords', 'numeric');
    $function->setContextValue('limit', '5');
    $function->execute();
    $this->assertTrue($function->getStructuredOutput()['success']);
  }

  /**
   * Tests an integral float limit is accepted as the integer it denotes.
   *
   * JSON providers emit 10.0 for whole numbers and the connector stores
   * provider values without the AI module's data-type coercion, so a float
   * with no fractional part must count as an integer here just as it does for
   * tool inputs (InputTypeCoercionSubscriber); 2.5 stays a wrong type.
   */
  public function testIntegralFloatLimitIsAccepted(): void {
    $function = $this->functionCallManager->createInstance('tool:discovery');
    $function->setContextValue('keywords', 'tool');
    $function->setContextValue('limit', 1.0);
    $function->execute();

    $output = $function->getStructuredOutput();
    $this->assertTrue($output['success'], $output['message']);
    $this->assertCount(1, $output['tools'], 'The float limit was applied as the integer 1.');

    $function = $this->functionCallManager->createInstance('tool:discovery');
    $function->setContextValue('keywords', 'tool');
    $function->setContextValue('limit', 51.0);
    $function->execute();
    $this->assertFalse($function->getStructuredOutput()['success'], 'An integral float is still range-checked as an integer.');
  }

  /**
   * Tests changing tool_id invalidates a cached plugin instance.
   *
   * The getPluginInstance() method caches the instance it built — including
   * an unresolved stand-in — so a call whose tool_id is set afterwards must
   * not keep serving the instance bound to the previous ID.
   */
  public function testChangedToolIdInvalidatesCachedInstance(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setContextValue('tool_id', 'imaginary_tool');
    $stale = $function->getPluginInstance();
    $this->assertTrue($stale->hasResult());
    $this->assertStringContainsString('not found', (string) $stale->getResult()->getMessage());

    $function->setContextValue('tool_id', 'numeric_input_tool');
    $fresh = $function->getPluginInstance();
    $this->assertNotSame($stale, $fresh);
    $this->assertSame('numeric_input_tool', $fresh->getPluginId());
    // The fresh instance has not run either, so it carries the pending
    // failure rather than the previous ID's resolution failure.
    $this->assertTrue($fresh->hasResult());
    $this->assertFalse($fresh->hasExecuted());
    $this->assertSame('Tool function has not executed yet.', (string) $fresh->getResult()->getMessage());
  }

  /**
   * Tests reading the plugin instance before execution reports a failure.
   *
   * A resolvable tool ID used to hand back a real, result-less instance, so
   * any caller reading getResult() before execute() — or after a
   * validateContexts() rejection skipped execute() — hit a
   * BadMethodCallException. The instance is now seeded with the pending
   * failure so such reads degrade to a readable failure.
   */
  public function testUnexecutedReadReportsPendingFailure(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setContextValue('tool_id', 'numeric_input_tool');

    $tool = $function->getPluginInstance();
    $this->assertSame('numeric_input_tool', $tool->getPluginId());
    $this->assertTrue($tool->hasResult());
    $this->assertFalse($tool->hasExecuted());
    $this->assertFalse($tool->getResult()->isSuccess());
    $this->assertSame('Tool function has not executed yet.', (string) $tool->getResult()->getMessage());
    $this->assertSame($tool, $function->getPluginInstance(), 'The seeded instance is cached until the call runs or its tool_id changes.');

    // Executing afterwards is unaffected by the seeded read.
    $function->setContextValue('arguments', ['number' => 21]);
    $function->execute();
    $this->assertTrue($function->getStructuredOutput()['success']);
    $this->assertTrue($function->getPluginInstance()->hasExecuted());
  }

  /**
   * Tests direct arguments are readable through getContextValues().
   *
   * Programmatic callers may set tool inputs directly instead of nesting them
   * under 'arguments'. getContextValue() reads those back, but the inherited
   * getContextValues() only returns the protocol properties, so serializing a
   * prepared call for later replay loses them without any signal.
   */
  public function testDirectArgumentsAreVisibleInAllContextValues(): void {
    $function = $this->functionCallManager->createInstance('tool:execute');
    $function->setContextValue('tool_id', 'numeric_input_tool');
    $function->setContextValue('number', 21);

    $this->assertSame(21, $function->getContextValue('number'));
    $values = $function->getContextValues();
    $this->assertArrayHasKey('number', $values);
    $this->assertSame(21, $values['number']);
  }

  /**
   * Tests the advertised operation filter and its description cannot drift.
   *
   * The schema derives its enum from ToolOperation, but the context
   * definition description spells the same list out by hand, so a new case
   * updates one and not the other.
   */
  public function testOperationDescriptionCoversEveryOperation(): void {
    $definitions = $this->functionCallManager->getDefinition('tool:discovery')['context_definitions'];
    $description = mb_strtolower((string) $definitions['operation']->getDescription());
    $schema = $this->functionCallManager->createInstance('tool:discovery')
      ->normalize()
      ->renderFunctionArray()['parameters']['properties']['operation']['enum'];

    $cases = array_column(ToolOperation::cases(), 'value');
    $this->assertSame($cases, $schema);
    foreach ($cases as $case) {
      $this->assertStringContainsString($case, $description, sprintf(
        'The "%s" operation is advertised in the schema but missing from the description.',
        $case,
      ));
    }
  }

  /**
   * Tests the discovery plugin is the one under test.
   */
  public function testDiscoveryPluginClass(): void {
    $this->assertInstanceOf(ToolDiscovery::class, $this->functionCallManager->createInstance('tool:discovery'));
  }

}
