<?php

declare(strict_types=1);

namespace Drupal\tool\Drush\Commands;

use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Unicode;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shared helper methods for Tool Drush commands.
 */
trait ToolOutputTrait {

  /**
   * Output tools as a table.
   *
   * @param \Drupal\tool\Tool\ToolDefinition[] $definitions
   *   The tool definitions keyed by plugin ID.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output interface.
   */
  private function outputToolsAsTable(array $definitions, OutputInterface $output): void {
    $table = new Table($output);
    $table->setHeaders(['ID', 'Label', 'Operation', 'Description']);

    foreach ($definitions as $plugin_id => $definition) {
      $description = (string) $definition->getDescription();
      $description = Unicode::truncate($description, 60, TRUE, TRUE);
      $table->addRow([
        $plugin_id,
        (string) $definition->getLabel(),
        $definition->getOperation()->value,
        $description,
      ]);
    }

    $table->render();
  }

  /**
   * Output tools as markdown format.
   *
   * @param \Drupal\tool\Tool\ToolDefinition[] $definitions
   *   The tool definitions keyed by plugin ID.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output interface.
   * @param string|null $summary
   *   Optional summary line to display at the end.
   */
  private function outputToolsAsMarkdown(array $definitions, OutputInterface $output, ?string $summary = NULL): void {
    $output->writeln('# Tools');
    $output->writeln('');

    // Go through each definition and output it in markdown format.
    foreach ($definitions as $plugin_id => $definition) {
      $output->writeln('## ' . $plugin_id);
      $output->writeln('');
      $output->writeln('**Label:** ' . (string) $definition->getLabel());
      $output->writeln('**Operation:** ' . $definition->getOperation()->value);
      $output->writeln('');
      $output->writeln('**Description:**');
      $output->writeln((string) $definition->getDescription());
      $output->writeln('');
      $output->writeln('---');
      $output->writeln('');
    }

    if ($summary) {
      $output->writeln('*' . $summary . '*');
    }
    else {
      $output->writeln('*Total tools: ' . count($definitions) . '*');
    }
  }

  /**
   * Format an output value for display.
   *
   * @param mixed $value
   *   The value to format.
   *
   * @return string
   *   Formatted string.
   */
  private function formatOutputValue(mixed $value): string {
    if (is_null($value)) {
      return 'null';
    }
    if (is_bool($value)) {
      return $value ? 'true' : 'false';
    }
    if (is_array($value)) {
      return Json::encode($value);
    }
    if (is_object($value)) {
      if (method_exists($value, '__toString')) {
        return (string) $value;
      }
      return get_class($value);
    }
    return (string) $value;
  }

}
