<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Drush;

use Drupal\tool\Drush\Commands\ToolListCommand;
use Drush\Commands\DrushCommands;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests the tool:list Drush command.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class ToolListCommandTest extends DrushCommandTestBase {

  /**
   * Creates a configured ToolListCommand instance.
   *
   * @param \Symfony\Component\Console\Input\ArrayInput $input
   *   The input.
   * @param \Symfony\Component\Console\Output\BufferedOutput $output
   *   The output.
   *
   * @return \Drupal\tool\Drush\Commands\ToolListCommand
   *   The command instance.
   */
  protected function createCommand(ArrayInput $input, BufferedOutput $output): ToolListCommand {
    $command = new ToolListCommand($this->toolManager);
    $this->configureCommand($command, $input, $output);
    return $command;
  }

  /**
   * Tests that tool:list outputs all available tools.
   */
  public function testListToolsTable(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $result = $command->listTools();

    $content = $output->fetch();
    $this->assertSame(DrushCommands::EXIT_SUCCESS, $result);
    $this->assertStringContainsString('no_requirements_tool', $content);
    $this->assertStringContainsString('greeting_tool', $content);
    $this->assertStringContainsString('Total tools:', $content);
  }

  /**
   * Tests that tool:list rejects an invalid operation filter.
   */
  public function testListToolsInvalidOperation(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $result = $command->listTools(['format' => 'table', 'operation' => 'bogus']);

    $content = $output->fetch();
    $this->assertSame(DrushCommands::EXIT_FAILURE, $result);
    $this->assertStringContainsString('Invalid operation: bogus', $content);
  }

  /**
   * Tests that tool:list with markdown format outputs markdown.
   */
  public function testListToolsMarkdown(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->listTools(['format' => 'markdown']);

    $content = $output->fetch();
    $this->assertStringContainsString('# Tools', $content);
    $this->assertStringContainsString('## no_requirements_tool', $content);
    $this->assertStringContainsString('## greeting_tool', $content);
    $this->assertStringContainsString('**Label:**', $content);
    $this->assertStringContainsString('**Operation:**', $content);
  }

  /**
   * Tests that tool:list includes the correct tool count.
   */
  public function testListToolsCount(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $definitions = $this->toolManager->getDefinitions();
    $command->listTools();

    $content = $output->fetch();
    $this->assertStringContainsString('Total tools: ' . count($definitions), $content);
  }

}
