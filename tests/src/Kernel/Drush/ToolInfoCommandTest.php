<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Drush;

use Drupal\tool\Drush\Commands\ToolInfoCommand;
use Drush\Commands\DrushCommands;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests the tool:info Drush command.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class ToolInfoCommandTest extends DrushCommandTestBase {

  /**
   * Creates a configured ToolInfoCommand instance.
   *
   * @param \Symfony\Component\Console\Input\ArrayInput $input
   *   The input.
   * @param \Symfony\Component\Console\Output\BufferedOutput $output
   *   The output.
   *
   * @return \Drupal\tool\Drush\Commands\ToolInfoCommand
   *   The command instance.
   */
  protected function createCommand(ArrayInput $input, BufferedOutput $output): ToolInfoCommand {
    $command = new ToolInfoCommand($this->toolManager);
    $this->configureCommand($command, $input, $output);
    return $command;
  }

  /**
   * Tests info for a tool with no inputs or outputs.
   */
  public function testToolInfoSimpleTool(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $result = $command->toolInfo('no_requirements_tool');

    $content = $output->fetch();
    $this->assertSame(DrushCommands::EXIT_SUCCESS, $result);
    $this->assertStringContainsString('Tool: no_requirements_tool', $content);
    $this->assertStringContainsString('No Requirements Tool', $content);
    $this->assertStringContainsString('A test tool with no requirements.', $content);
    $this->assertStringContainsString('read', $content);
    $this->assertStringContainsString('No input definitions.', $content);
    $this->assertStringContainsString('No output definitions.', $content);
  }

  /**
   * Tests info for a tool with input and output definitions.
   */
  public function testToolInfoWithInputsAndOutputs(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->toolInfo('greeting_tool');

    $content = $output->fetch();
    $this->assertStringContainsString('Tool: greeting_tool', $content);
    $this->assertStringContainsString('Greeting Tool', $content);
    $this->assertStringContainsString('A test tool that generates a greeting message.', $content);
    $this->assertStringContainsString('transform', $content);
    $this->assertStringContainsString('Destructive:', $content);
    $this->assertStringContainsString('Yes', $content);

    // Input definitions.
    $this->assertStringContainsString('Input Definitions:', $content);
    $this->assertStringContainsString('name', $content);
    $this->assertStringContainsString('greeting', $content);
    $this->assertStringContainsString('string', $content);

    // Output definitions.
    $this->assertStringContainsString('Output Definitions:', $content);
    $this->assertStringContainsString('message', $content);
  }

  /**
   * Tests info for a nonexistent tool.
   */
  public function testToolInfoNotFound(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $result = $command->toolInfo('nonexistent_tool');

    $content = $output->fetch();
    $this->assertSame(DrushCommands::EXIT_FAILURE, $result);
    $this->assertStringContainsString("Tool 'nonexistent_tool' not found.", $content);
  }

  /**
   * Tests that info shows a usage example.
   */
  public function testToolInfoUsageExample(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->toolInfo('greeting_tool');

    $content = $output->fetch();
    $this->assertStringContainsString('Usage Example:', $content);
    $this->assertStringContainsString('drush tool:run greeting_tool', $content);
    $this->assertStringContainsString('--input=', $content);
  }

  /**
   * Tests usage example for a tool with no inputs.
   */
  public function testToolInfoUsageExampleNoInputs(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->toolInfo('no_requirements_tool');

    $content = $output->fetch();
    $this->assertStringContainsString('Usage Example:', $content);
    $this->assertStringContainsString('drush tool:run no_requirements_tool', $content);
    $this->assertStringNotContainsString('--input=', $content);
  }

  /**
   * Tests info in markdown format for a tool with inputs and outputs.
   */
  public function testToolInfoMarkdown(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->toolInfo('greeting_tool', ['format' => 'markdown']);

    $content = $output->fetch();
    // Header and metadata.
    $this->assertStringContainsString('# greeting_tool', $content);
    $this->assertStringContainsString('**Label:** Greeting Tool', $content);
    $this->assertStringContainsString('**Destructive:** Yes', $content);

    // Markdown tables.
    $this->assertStringContainsString('## Input Definitions', $content);
    $this->assertStringContainsString('| name |', $content);
    $this->assertStringContainsString('| greeting |', $content);
    $this->assertStringContainsString('## Output Definitions', $content);
    $this->assertStringContainsString('| message |', $content);

    // Usage example in code block.
    $this->assertStringContainsString('```bash', $content);
    $this->assertStringContainsString('drush tool:run greeting_tool', $content);
    $this->assertStringContainsString('```', $content);
  }

  /**
   * Tests info in markdown format for a tool with no inputs.
   */
  public function testToolInfoMarkdownNoInputs(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->toolInfo('no_requirements_tool', ['format' => 'markdown']);

    $content = $output->fetch();
    $this->assertStringContainsString('# no_requirements_tool', $content);
    $this->assertStringContainsString('*No input definitions.*', $content);
    $this->assertStringContainsString('*No output definitions.*', $content);
  }

}
