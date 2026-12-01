<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Drush\DrushInvoker;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\Invoker;
use Drupal\tool\Tool\InvokerCapability;
use Drupal\tool\Tool\ToolRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that a tool can refuse clients outside the site by capability.
 *
 * The tool checks InvokerCapability::Remote, never an invoker ID, so the
 * outcome follows the capability whatever the ID is (#3583130).
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
final class RemoteInvokerCapabilityTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * Tests an invoker with the capability is denied with the tool's reason.
   *
   * @dataProvider remoteInvokers
   */
  #[DataProvider('remoteInvokers')]
  public function testRemoteInvokerIsDenied(Invoker $invoker): void {
    $result = $this->runner()->run('local_only_tool', invoker: $invoker)->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertSame(FailureCategory::Access, $result->getFailureCategory());
    $this->assertSame(
      'Access denied for tool local_only_tool. Not available to clients outside the site.',
      (string) $result->getMessage(),
    );
  }

  /**
   * Provides invokers that relay clients outside the site.
   */
  public static function remoteInvokers(): array {
    return [
      'Remote alone' => [new Invoker('test_bridge', InvokerCapability::Remote)],
      'Remote beside entity handles' => [
        new Invoker('test_bridge', InvokerCapability::EntitiesAsHandles, InvokerCapability::Remote),
      ],
      'an ID the tool has never heard of' => [
        new Invoker('an_unknown_bridge', InvokerCapability::Remote),
      ],
    ];
  }

  /**
   * Tests an invoker without the capability runs, whatever its ID.
   *
   * @dataProvider invokersWithoutRemote
   */
  #[DataProvider('invokersWithoutRemote')]
  public function testInvokerWithoutRemoteRuns(string|Invoker|null $invoker): void {
    $result = $this->runner()->run('local_only_tool', invoker: $invoker)->getResult();
    $this->assertTrue($result->isSuccess(), (string) $result->getMessage());
    $this->assertSame('Ran inside the site.', (string) $result->getMessage());
  }

  /**
   * Provides invokers that do not declare the capability.
   */
  public static function invokersWithoutRemote(): array {
    return [
      'none, so the runner substitutes php' => [NULL],
      'Drush' => [DrushInvoker::create()],
      'a plain ID string' => ['an_unknown_invoker'],
      'the bridge ID without the capability' => [
        new Invoker('mcp_server', InvokerCapability::EntitiesAsHandles),
      ],
    ];
  }

  /**
   * Tests a tool created without an invoker is not taken for a remote one.
   *
   * The Tool Explorer execute form and direct createInstance() calls leave
   * the invoker unset.
   */
  public function testToolWithoutInvokerIsNotRemote(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('local_only_tool');
    $this->assertNull($tool->getInvoker());
    $this->assertTrue($tool->access());
  }

  /**
   * Returns the tool runner.
   */
  private function runner(): ToolRunner {
    return $this->container->get('tool.runner');
  }

}
