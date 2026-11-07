<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_explorer\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tool_explorer\Controller\ToolExplorerController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the sections of a tool's View page.
 *
 * @group tool_explorer
 */
#[Group('tool_explorer')]
#[RunTestsInSeparateProcesses]
final class ToolExplorerViewTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'tool',
    'tool_explorer',
    'tool_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->setUpCurrentUser();
  }

  /**
   * The config schema section is shown for class tools only.
   *
   * A method tool is described by its attributes and signature; no module
   * reads a tool.plugin.<id> schema for it, so the page must not tell its
   * developer to add one (#3583119).
   */
  public function testConfigSchemaSectionIsSkippedForMethodTools(): void {
    $controller = ToolExplorerController::create($this->container);

    $class_tool = $controller->viewTool('numeric_input_tool');
    $this->assertArrayHasKey('inputs', $class_tool);
    $this->assertArrayHasKey('config_schema', $class_tool);

    $method_tool = $controller->viewTool('tool_test.album_lister');
    $this->assertArrayHasKey('inputs', $method_tool, 'The method tool has inputs, so the schema section was skipped for being a method tool.');
    $this->assertArrayNotHasKey('config_schema', $method_tool);
  }

}
