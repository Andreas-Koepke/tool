<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Drush;

use Drupal\tool\Drush\Commands\ToolRunCommand;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests the tool:run Drush command.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class ToolRunCommandTest extends DrushCommandTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');

    // Create user 1 so the command can switch to it.
    $this->container->get('entity_type.manager')
      ->getStorage('user')
      ->create([
        'uid' => 1,
        'name' => 'admin',
        'status' => 1,
      ])
      ->save();
  }

  /**
   * Creates a configured ToolRunCommand instance.
   *
   * @param \Symfony\Component\Console\Input\ArrayInput $input
   *   The input.
   * @param \Symfony\Component\Console\Output\BufferedOutput $output
   *   The output.
   *
   * @return \Drupal\tool\Drush\Commands\ToolRunCommand
   *   The command instance.
   */
  protected function createCommand(ArrayInput $input, BufferedOutput $output): ToolRunCommand {
    $command = new ToolRunCommand(
      $this->toolManager,
      $this->container->get('entity_type.manager'),
      $this->container->get('account_switcher'),
    );
    $this->configureCommand($command, $input, $output);
    return $command;
  }

  /**
   * Tests running a simple tool with no inputs.
   */
  public function testRunSimpleTool(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->runTool('no_requirements_tool');

    $content = $output->fetch();
    $this->assertStringContainsString('Running tool: no_requirements_tool', $content);
    $this->assertStringContainsString('Success:', $content);
    $this->assertStringContainsString('Done.', $content);
  }

  /**
   * Tests running a tool with JSON inputs.
   */
  public function testRunToolWithInputs(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->runTool('greeting_tool', [
      'input' => ['{"name":"World","greeting":"Hi"}'],
      'json' => FALSE,
      'uid' => 1,
    ]);

    $content = $output->fetch();
    $this->assertStringContainsString('Success:', $content);
    $this->assertStringContainsString('Greeting generated.', $content);
    $this->assertStringContainsString('message:', $content);
    $this->assertStringContainsString('Hi, World!', $content);
  }

  /**
   * Tests running a tool with key=value inputs.
   */
  public function testRunToolWithKeyValueInputs(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->runTool('greeting_tool', [
      'input' => ['name=Alice'],
      'json' => FALSE,
      'uid' => 1,
    ]);

    $content = $output->fetch();
    $this->assertStringContainsString('Success:', $content);
    $this->assertStringContainsString('Hello, Alice!', $content);
  }

  /**
   * Tests running a tool with JSON output.
   */
  public function testRunToolJsonOutput(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->runTool('greeting_tool', [
      'input' => ['{"name":"World"}'],
      'json' => TRUE,
      'uid' => 1,
    ]);

    $content = $output->fetch();
    $decoded = json_decode($content, TRUE);
    $this->assertNotNull($decoded);
    $this->assertTrue($decoded['success']);
    $this->assertEquals('Greeting generated.', $decoded['message']);
    $this->assertEquals('Hello, World!', $decoded['outputs']['message']);
  }

  /**
   * Tests running a nonexistent tool.
   */
  public function testRunToolNotFound(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->runTool('nonexistent_tool');

    $content = $output->fetch();
    $this->assertStringContainsString("Tool 'nonexistent_tool' not found.", $content);
  }

  /**
   * Tests running a tool with JSON output hides the "Running tool" message.
   */
  public function testRunToolJsonOutputHidesRunningMessage(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->runTool('no_requirements_tool', [
      'input' => [],
      'json' => TRUE,
      'uid' => 1,
    ]);

    $content = $output->fetch();
    $this->assertStringNotContainsString('Running tool:', $content);
    $decoded = json_decode($content, TRUE);
    $this->assertNotNull($decoded);
    $this->assertTrue($decoded['success']);
  }

  /**
   * Tests running a tool with an optional map input omitted.
   */
  public function testRunToolWithOptionalMapOmitted(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->runTool('optional_map_tool', [
      'input' => ['{"name":"Alice"}'],
      'json' => TRUE,
      'uid' => 1,
    ]);

    $content = $output->fetch();
    $decoded = json_decode($content, TRUE);
    $this->assertNotNull($decoded);
    $this->assertTrue($decoded['success']);
    $this->assertStringContainsString('Name: Alice', $decoded['outputs']['result']);
  }

}
