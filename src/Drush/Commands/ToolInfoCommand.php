<?php

declare(strict_types=1);

namespace Drupal\tool\Drush\Commands;

use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Unicode;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolManager;
use Drush\Attributes\Argument;
use Drush\Attributes\Command;
use Drush\Attributes\Option;
use Drush\Attributes\Usage;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Get detailed information about a specific tool.
 */
final class ToolInfoCommand extends DrushCommands {

  use AutowireTrait;
  use ToolOutputTrait;

  /**
   * Constructs a ToolInfoCommand object.
   *
   * @param \Drupal\tool\Tool\ToolManager $toolManager
   *   The tool plugin manager.
   */
  public function __construct(
    #[Autowire(service: 'plugin.manager.tool')]
    private readonly ToolManager $toolManager,
  ) {
    parent::__construct();
  }

  /**
   * Get detailed information about a specific tool.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array $options
   *   Command options.
   */
  #[Command(name: 'tool:info', aliases: ['tinfo'])]
  #[Argument(name: 'tool_id', description: 'The tool plugin ID.')]
  #[Option(name: 'format', description: 'Output format: table (default), markdown, or json.')]
  #[Usage(name: 'drush tool:info send_email', description: 'Get information about the send_email tool.')]
  #[Usage(name: 'drush tool:info send_email --format=markdown', description: 'Get information in markdown format.')]
  #[Usage(name: 'drush tool:info send_email --format=json', description: 'Get information as JSON.')]
  public function toolInfo(
    string $tool_id,
    array $options = [
      'format' => 'table',
    ],
  ): int {
    if (!$this->toolManager->hasDefinition($tool_id)) {
      $this->io()->writeln("<error>Tool '$tool_id' not found.</error>");
      return self::EXIT_FAILURE;
    }

    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    $definition = $this->toolManager->getDefinition($tool_id);

    if ($options['format'] === 'json') {
      $this->outputInfoAsJson($tool_id, $definition);
      return self::EXIT_SUCCESS;
    }

    if ($options['format'] === 'markdown') {
      $this->outputInfoAsMarkdown($tool_id, $definition);
      return self::EXIT_SUCCESS;
    }

    $this->io()->writeln('');
    $this->io()->writeln('<info>Tool: ' . $tool_id . '</info>');
    $this->io()->writeln('<info>' . str_repeat('=', strlen('Tool: ' . $tool_id)) . '</info>');
    $this->io()->writeln('');

    $this->io()->writeln('<comment>Label:</comment> ' . (string) $definition->getLabel());
    $this->io()->writeln('<comment>Description:</comment> ' . (string) $definition->getDescription());
    $this->io()->writeln('<comment>Operation:</comment> ' . (string) $definition->getOperation()->getLabel() . ' (' . (string) $definition->getOperation()->value . ')');
    $this->io()->writeln('<comment>Destructive:</comment> ' . ($definition->isDestructive() ? 'Yes' : 'No'));
    $this->io()->writeln('<comment>Provider:</comment> ' . ($definition->getProvider() ?? 'Unknown'));
    $this->io()->writeln('');

    $this->outputInputDefinitions($definition);
    $this->outputOutputDefinitions($definition);

    $this->io()->writeln('<info>Usage Example:</info>');
    $this->printUsageExample($tool_id, $definition);
    return self::EXIT_SUCCESS;
  }

  /**
   * Output tool info as markdown format.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   */
  private function outputInfoAsMarkdown(string $tool_id, ToolDefinition $definition): void {
    $output = $this->output();

    $output->writeln('# ' . $tool_id);
    $output->writeln('');
    $output->writeln('**Label:** ' . (string) $definition->getLabel());
    $output->writeln('**Description:** ' . (string) $definition->getDescription());
    $output->writeln('**Operation:** ' . (string) $definition->getOperation()->getLabel() . ' (' . $definition->getOperation()->value . ')');
    $output->writeln('**Destructive:** ' . ($definition->isDestructive() ? 'Yes' : 'No'));
    $output->writeln('**Provider:** ' . ($definition->getProvider() ?? 'Unknown'));
    $output->writeln('');

    // Input definitions.
    $inputDefinitions = $definition->getInputDefinitions(TRUE);
    if (!empty($inputDefinitions)) {
      $output->writeln('## Input Definitions');
      $output->writeln('');
      $output->writeln('| Name | Type | Required | Multiple | Locked | Description |');
      $output->writeln('|------|------|----------|----------|--------|-------------|');
      foreach ($inputDefinitions as $name => $inputDef) {
        $output->writeln(sprintf(
          '| %s | %s | %s | %s | %s | %s |',
          $name,
          $inputDef->getDataType(),
          $inputDef->isRequired() ? 'Yes' : 'No',
          $inputDef->isMultiple() ? 'Yes' : 'No',
          $inputDef->isLocked() ? 'Yes' : 'No',
          (string) $inputDef->getDescription(),
        ));
      }
      $output->writeln('');
    }
    else {
      $output->writeln('*No input definitions.*');
      $output->writeln('');
    }

    // Output definitions.
    $outputDefinitions = $definition->getOutputDefinitions();
    if (!empty($outputDefinitions)) {
      $output->writeln('## Output Definitions');
      $output->writeln('');
      $output->writeln('| Name | Type | Required | Multiple | Description |');
      $output->writeln('|------|------|----------|----------|-------------|');
      foreach ($outputDefinitions as $name => $outputDef) {
        $output->writeln(sprintf(
          '| %s | %s | %s | %s | %s |',
          $name,
          $outputDef->getDataType(),
          $outputDef->isRequired() ? 'Yes' : 'No',
          $outputDef->isMultiple() ? 'Yes' : 'No',
          (string) $outputDef->getDescription(),
        ));
      }
      $output->writeln('');
    }
    else {
      $output->writeln('*No output definitions.*');
      $output->writeln('');
    }

    // Usage example.
    $output->writeln('## Usage Example');
    $output->writeln('');
    $output->writeln('```bash');
    $this->printUsageExample($tool_id, $definition, $output);
    $output->writeln('```');
  }

  /**
   * Output tool info as JSON format.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   */
  private function outputInfoAsJson(string $tool_id, ToolDefinition $definition): void {
    $data = [
      'id' => $tool_id,
      'label' => (string) $definition->getLabel(),
      'description' => (string) $definition->getDescription(),
      'operation' => $definition->getOperation()->value,
      'destructive' => $definition->isDestructive(),
      'provider' => $definition->getProvider() ?? 'unknown',
    ];

    $inputDefinitions = $definition->getInputDefinitions(TRUE);
    $data['inputs'] = [];
    foreach ($inputDefinitions as $name => $inputDef) {
      $data['inputs'][$name] = [
        'type' => $inputDef->getDataType(),
        'label' => (string) $inputDef->getLabel(),
        'description' => (string) $inputDef->getDescription(),
        'required' => $inputDef->isRequired(),
        'multiple' => $inputDef->isMultiple(),
        'locked' => $inputDef->isLocked(),
      ];
    }

    $outputDefinitions = $definition->getOutputDefinitions();
    $data['outputs'] = [];
    foreach ($outputDefinitions as $name => $outputDef) {
      $data['outputs'][$name] = [
        'type' => $outputDef->getDataType(),
        'label' => (string) $outputDef->getLabel(),
        'description' => (string) $outputDef->getDescription(),
        'required' => $outputDef->isRequired(),
        'multiple' => $outputDef->isMultiple(),
      ];
    }

    $this->output()->writeln(Json::encode($data));
  }

  /**
   * Output input definitions as a table.
   *
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   */
  private function outputInputDefinitions(ToolDefinition $definition): void {
    $inputDefinitions = $definition->getInputDefinitions(TRUE);
    if (!empty($inputDefinitions)) {
      $this->io()->writeln('<info>Input Definitions:</info>');
      $this->io()->writeln('');

      $table = new Table($this->output());
      $table->setHeaders(['Name', 'Type', 'Required', 'Multiple', 'Locked', 'Label', 'Description']);

      foreach ($inputDefinitions as $name => $inputDef) {
        $table->addRow([
          $name,
          $inputDef->getDataType(),
          $inputDef->isRequired() ? 'Yes' : 'No',
          $inputDef->isMultiple() ? 'Yes' : 'No',
          $inputDef->isLocked() ? 'Yes' : 'No',
          (string) $inputDef->getLabel(),
          Unicode::truncate((string) $inputDef->getDescription(), 40, TRUE, TRUE),
        ]);
      }

      $table->render();
      $this->io()->writeln('');
    }
    else {
      $this->io()->writeln('<comment>No input definitions.</comment>');
      $this->io()->writeln('');
    }
  }

  /**
   * Output output definitions as a table.
   *
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   */
  private function outputOutputDefinitions(ToolDefinition $definition): void {
    $outputDefinitions = $definition->getOutputDefinitions();
    if (!empty($outputDefinitions)) {
      $this->io()->writeln('<info>Output Definitions:</info>');
      $this->io()->writeln('');

      $table = new Table($this->output());
      $table->setHeaders(['Name', 'Type', 'Required', 'Multiple', 'Label', 'Description']);

      foreach ($outputDefinitions as $name => $outputDef) {
        $table->addRow([
          $name,
          $outputDef->getDataType(),
          $outputDef->isRequired() ? 'Yes' : 'No',
          $outputDef->isMultiple() ? 'Yes' : 'No',
          (string) $outputDef->getLabel(),
          (string) $outputDef->getDescription(),
        ]);
      }

      $table->render();
      $this->io()->writeln('');
    }
    else {
      $this->io()->writeln('<comment>No output definitions.</comment>');
      $this->io()->writeln('');
    }
  }

  /**
   * Print usage example for a tool.
   *
   * @param string $tool_id
   *   The tool ID.
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The tool definition.
   * @param \Symfony\Component\Console\Output\OutputInterface|null $output
   *   Optional output interface to write to. If null, uses $this->io().
   */
  private function printUsageExample(string $tool_id, ToolDefinition $definition, ?OutputInterface $output = NULL): void {
    $out = $output ?? $this->io();
    /** @var \Drupal\tool\TypedData\InputDefinitionInterface[] $inputDefinitions */
    $inputDefinitions = $definition->getInputDefinitions();

    if (empty($inputDefinitions)) {
      $out->writeln("drush tool:run $tool_id");
      return;
    }

    $exampleInputs = [];
    foreach ($inputDefinitions as $name => $inputDef) {
      /** @var string $name */
      $exampleInputs[$name] = $this->getExampleValue($inputDef->getDataType(), $name);
    }

    $jsonInput = Json::encode($exampleInputs);
    $out->writeln("drush tool:run $tool_id --input='$jsonInput'");
  }

  /**
   * Get an example value for a data type.
   *
   * @param string $dataType
   *   The data type.
   * @param string $name
   *   The input name.
   *
   * @return mixed
   *   Example value.
   */
  private function getExampleValue(string $dataType, string $name): mixed {
    return match ($dataType) {
      'email' => 'example@example.com',
      'string', 'text' => "example_$name",
      'integer' => 1,
      'boolean' => TRUE,
      'uri' => 'https://example.com',
      'entity:node' => 1,
      'entity:user' => 1,
      'map' => ['some' => 'object'],
      default => str_starts_with($dataType, 'entity:') ? 1 : "example_$name",
    };
  }

}
