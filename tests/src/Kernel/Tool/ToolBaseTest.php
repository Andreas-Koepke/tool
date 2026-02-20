<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Exception\RequirementsException;

/**
 * Tests ToolBase plugin behavior.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\Tool\ToolBase
 */
class ToolBaseTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * The tool plugin manager.
   *
   * @var \Drupal\tool\Tool\ToolManager
   */
  protected $toolManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->toolManager = $this->container->get('plugin.manager.tool');
  }

  /**
   * A tool with no checkRequirements() override does not throw.
   *
   * @covers ::checkRequirements
   */
  public function testNoRequirementsToolDoesNotThrow(): void {
    $tool = $this->toolManager->createInstance('no_requirements_tool');
    // Should not throw.
    $tool->checkRequirements();
    $this->assertTrue(TRUE);
  }

  /**
   * A tool overriding checkRequirements() throws the expected exception.
   *
   * @covers ::checkRequirements
   */
  public function testUnmetRequirementsToolThrows(): void {
    $tool = $this->toolManager->createInstance('unmet_requirements_tool');
    $this->expectException(RequirementsException::class);
    $this->expectExceptionMessage('Test API key is not configured.');
    $tool->checkRequirements();
  }

}
