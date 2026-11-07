<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool_deriver_test\Plugin\Derivative\StatefulToolDeriver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests clearing the tool definitions runs the derivers again.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
class ClearCachedDefinitionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'tool',
    'tool_deriver_test',
    'user',
  ];

  /**
   * Tests a deriver that keeps its derivatives is reset on cache clear.
   */
  public function testClearCachedDefinitionsResetsDerivers(): void {
    $state = $this->container->get('state');
    $manager = $this->container->get('plugin.manager.tool');

    $state->set(StatefulToolDeriver::STATE_KEY, ['first']);
    $manager->clearCachedDefinitions();
    $definitions = $manager->getDefinitions();
    $this->assertArrayHasKey('stateful_tool:first', $definitions);
    $this->assertArrayNotHasKey('stateful_tool:second', $definitions);

    $state->set(StatefulToolDeriver::STATE_KEY, ['first', 'second']);
    $manager->clearCachedDefinitions();
    $definitions = $manager->getDefinitions();
    $this->assertArrayHasKey('stateful_tool:first', $definitions);
    $this->assertArrayHasKey('stateful_tool:second', $definitions);
  }

}
