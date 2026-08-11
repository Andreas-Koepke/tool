<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Drush;

use Drupal\tool\Drush\Commands\ToolSearchCommand;
use Drush\Commands\DrushCommands;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests the tool:search Drush command.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class ToolSearchCommandTest extends DrushCommandTestBase {

  /**
   * Creates a configured ToolSearchCommand instance.
   *
   * @param \Symfony\Component\Console\Input\ArrayInput $input
   *   The input.
   * @param \Symfony\Component\Console\Output\BufferedOutput $output
   *   The output.
   *
   * @return \Drupal\tool\Drush\Commands\ToolSearchCommand
   *   The command instance.
   */
  protected function createCommand(ArrayInput $input, BufferedOutput $output): ToolSearchCommand {
    $command = new ToolSearchCommand($this->toolManager);
    $this->configureCommand($command, $input, $output);
    return $command;
  }

  /**
   * Tests searching with a keyword that matches tools.
   */
  public function testSearchFindsMatchingTools(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $result = $command->searchTools('greeting');

    $content = $output->fetch();
    $this->assertSame(DrushCommands::EXIT_SUCCESS, $result);
    $this->assertStringContainsString('greeting_tool', $content);
    $this->assertStringContainsString('Found 1 tool(s) matching: greeting', $content);
  }

  /**
   * Tests that tool:search rejects an invalid operation filter.
   */
  public function testSearchInvalidOperation(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $result = $command->searchTools('greeting', ['match' => 'or', 'format' => 'table', 'operation' => 'bogus']);

    $content = $output->fetch();
    $this->assertSame(DrushCommands::EXIT_FAILURE, $result);
    $this->assertStringContainsString('Invalid operation: bogus', $content);
  }

  /**
   * Tests that tool:search rejects empty keywords.
   */
  public function testSearchEmptyKeywords(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $result = $command->searchTools('   ');

    $content = $output->fetch();
    $this->assertSame(DrushCommands::EXIT_FAILURE, $result);
    $this->assertStringContainsString('Please provide at least one search keyword.', $content);
  }

  /**
   * Tests OR search with multiple keywords.
   */
  public function testSearchOrFilter(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->searchTools('greeting requirements');

    $content = $output->fetch();
    $this->assertStringContainsString('greeting_tool', $content);
    $this->assertStringContainsString('no_requirements_tool', $content);
    $this->assertStringContainsString(' OR ', $content);
  }

  /**
   * Tests AND search with multiple keywords.
   */
  public function testSearchAndFilter(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->searchTools('test tool', ['match' => 'and', 'format' => 'table']);

    $content = $output->fetch();
    // All test tools have "test" and "tool" in their text.
    $this->assertStringContainsString(' AND ', $content);
  }

  /**
   * Tests AND search that is too restrictive matches nothing.
   */
  public function testSearchAndFilterNoResults(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->searchTools('greeting requirements', ['match' => 'AND', 'format' => 'table']);

    $content = $output->fetch();
    $this->assertStringContainsString('No tools found matching:', $content);
  }

  /**
   * Tests search with no matching keyword.
   */
  public function testSearchNoResults(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->searchTools('nonexistentkeyword');

    $content = $output->fetch();
    $this->assertStringContainsString('No tools found matching:', $content);
  }

  /**
   * Tests search with markdown output format.
   */
  public function testSearchMarkdownFormat(): void {
    $input = new ArrayInput([]);
    $output = new BufferedOutput();
    $command = $this->createCommand($input, $output);

    $command->searchTools('greeting', ['match' => 'or', 'format' => 'markdown']);

    $content = $output->fetch();
    $this->assertStringContainsString('# Tools', $content);
    $this->assertStringContainsString('## greeting_tool', $content);
  }

}
