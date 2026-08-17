<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolApi;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;

/**
 * Tests Tool API resilience when an individual tool misbehaves.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\Tool\ToolApi
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class ToolApiFailurePathTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'serialization',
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
   * Tests one broken tool does not take the whole discovery result with it.
   *
   * Discovery instantiates every keyword match and calls checkRequirements()
   * on it, but only RequirementsException is caught. Any other throwable from
   * a single tool — a missing plugin dependency, or a readiness check that
   * probes state and fails — aborts the loop, so the caller finds no tool at
   * all instead of the healthy matches.
   */
  public function testDiscoveryTolerantOfBrokenRequirementsCheck(): void {
    $records = [];
    $logger = new class($records) extends AbstractLogger {

      public function __construct(private array &$records) {}

      /**
       * {@inheritdoc}
       */
      public function log($level, string|\Stringable $message, array $context = []): void {
        $placeholders = array_filter($context, static fn(string $key): bool => str_starts_with($key, '@'), ARRAY_FILTER_USE_KEY);
        $this->records[] = [$level, strtr((string) $message, array_map('strval', $placeholders))];
      }

    };
    $this->container->get('logger.channel.tool')->addLogger($logger);

    $response = $this->toolApi->discover('probe');

    $ids = array_column($response['tools'], 'id');
    $this->assertTrue($response['success']);
    $this->assertContains('stable_probe_tool', $ids, 'A healthy tool stays discoverable alongside a broken one.');
    // A tool that cannot even report its requirements is not usable, so it is
    // excluded on the same grounds as an unmet requirement.
    $this->assertNotContains('unstable_probe_tool', $ids);

    // Unlike unmet requirements, this is not an expected condition: the
    // exclusion is silent to the caller but must not be silent to the site.
    $this->assertCount(1, $records);
    [$level, $message] = $records[0];
    $this->assertSame(RfcLogLevel::WARNING, $level);
    $this->assertStringContainsString('unstable_probe_tool', $message);
    $this->assertStringContainsString('The probe backend is unreachable.', $message);
  }

  /**
   * Tests a requirements failure keeps the schema the known inputs refined.
   *
   * The plan() method applies known inputs and then checks requirements inside
   * one try, and its catch re-plans from a fresh instance for both failures.
   * When only the requirements check failed, refinement already succeeded and
   * the refined schema is still the correct schema to hand back.
   */
  public function testPlanFailureKeepsRefinementFromKnownInputs(): void {
    $response = $this->toolApi->plan('refining_unmet_requirements_tool', ['entity_type' => 'node']);

    $this->assertFalse($response['success']);
    $this->assertStringContainsString('Test API key is not configured', $response['message']);
    $this->assertSame(
      ['article', 'page'],
      $response['input_schema']['properties']['bundle']['enum'] ?? NULL,
      'The refinement the known inputs produced survives a requirements failure.',
    );
  }

  /**
   * Tests a rejected known input still falls back to the unrefined schema.
   *
   * This is the other half of the same catch block and must keep working:
   * refinement never ran, so there is nothing to preserve.
   */
  public function testPlanFailureOnRejectedKnownInputReturnsBaseSchema(): void {
    $response = $this->toolApi->plan('refining_unmet_requirements_tool', ['not_an_input' => 1]);

    $this->assertFalse($response['success']);
    $this->assertStringContainsString('Unknown tool input', $response['message']);
    $this->assertArrayHasKey('entity_type', $response['input_schema']['properties']);
    $this->assertArrayNotHasKey('enum', $response['input_schema']['properties']['bundle']);
  }

  /**
   * Tests a soft tool failure reports the tool's own message and outputs.
   *
   * A tool that returns a failure result is giving the caller actionable
   * feedback; the API must forward that message and any diagnostic outputs
   * rather than replace them.
   */
  public function testSoftFailureForwardsMessageAndOutputs(): void {
    $tool = $this->toolApi->createInstance('failing_outputs_tool');
    $response = $this->toolApi->execute($tool, []);

    $this->assertFalse($response['success']);
    $this->assertStringContainsString('locked by another editor', $response['message']);
    $this->assertSame(['attempted' => 'partial-diagnostic-data'], $response['outputs']);
    $this->assertArrayHasKey('input_schema', $response);
  }

}
