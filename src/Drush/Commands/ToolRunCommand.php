<?php

declare(strict_types=1);

namespace Drupal\tool\Drush\Commands;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\tool\Tool\ToolManager;
use Drush\Attributes\Argument;
use Drush\Attributes\Command;
use Drush\Attributes\Option;
use Drush\Attributes\Usage;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Run a tool with the specified inputs.
 */
final class ToolRunCommand extends DrushCommands {

  use AutowireTrait;
  use ToolOutputTrait;

  /**
   * Constructs a ToolRunCommand object.
   *
   * @param \Drupal\tool\Tool\ToolManager $toolManager
   *   The tool plugin manager.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Session\AccountSwitcherInterface $accountSwitcher
   *   The account switcher service.
   */
  public function __construct(
    #[Autowire(service: 'plugin.manager.tool')]
    private readonly ToolManager $toolManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AccountSwitcherInterface $accountSwitcher,
  ) {
    parent::__construct();
  }

  /**
   * Run a tool with the specified inputs.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array $options
   *   Command options.
   */
  #[Command(name: 'tool:run', aliases: ['trun'])]
  #[Argument(name: 'tool_id', description: 'The tool plugin ID.')]
  #[Option(name: 'input', description: 'Input values as JSON or key=value pairs. Can be used multiple times.')]
  #[Option(name: 'json', description: 'Output result as JSON.')]
  #[Option(name: 'uid', description: 'Run as the given user ID. Defaults to 1.')]
  #[Usage(name: 'drush tool:run send_email --input=\'{"recipient":"test@example.com","subject":"Test","message":"Hello"}\'', description: 'Run send_email as admin with JSON input.')]
  #[Usage(name: 'drush tool:run system_status', description: 'Run system_status tool.')]
  #[Usage(name: 'drush tool:run send_email --uid=2 --input=recipient=test@example.com --input=subject=Test --input=message=Hello', description: 'Run send_email as user 2 with key=value inputs.')]
  public function runTool(
    string $tool_id,
    array $options = [
      'input' => [],
      'json' => FALSE,
      'uid' => 1,
    ],
  ): int {
    if (!$this->toolManager->hasDefinition($tool_id)) {
      $this->writeError("Tool '$tool_id' not found.", $options['json']);
      return self::EXIT_FAILURE;
    }

    // Switch to the requested user for execution.
    /** @var \Drupal\user\UserInterface|null $account */
    $account = $this->entityTypeManager
      ->getStorage('user')
      ->load((int) $options['uid']);
    if (!$account) {
      $this->writeError("User '{$options['uid']}' not found.", $options['json']);
      return self::EXIT_FAILURE;
    }
    $this->accountSwitcher->switchTo($account);

    try {
      return $this->executeTool($tool_id, $options);
    }
    finally {
      $this->accountSwitcher->switchBack();
    }
  }

  /**
   * Execute the tool after user switching.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array $options
   *   Command options.
   */
  private function executeTool(string $tool_id, array $options): int {
    // Parse input values.
    $inputValues = $this->parseInputValues($options['input']);

    // Create tool instance.
    /** @var \Drupal\tool\Tool\ToolInterface $tool */
    $tool = $this->toolManager->createInstance($tool_id);

    // Set input values.
    foreach ($inputValues as $name => $value) {
      try {
        $tool->setInputValue($name, $value);
      }
      catch (\Exception $e) {
        $this->writeError("Error setting input '$name': " . $e->getMessage(), $options['json']);
        return self::EXIT_FAILURE;
      }
    }

    // Check access.
    if (!$tool->access()) {
      $this->writeError("Access denied for tool '$tool_id'.", $options['json']);
      return self::EXIT_FAILURE;
    }

    if (!$options['json']) {
      $this->io()->writeln("<info>Running tool: $tool_id</info>");
      $this->io()->writeln('');
    }

    // Execute the tool.
    try {
      $tool->execute();
    }
    catch (\Exception $e) {
      $this->writeError('Execution failed: ' . $e->getMessage(), $options['json']);
      return self::EXIT_FAILURE;
    }

    // Get result.
    $success = $tool->getResultStatus();
    $message = (string) $tool->getResultMessage();
    // Outputs are only populated on success. A failed tool leaves its declared
    // output contexts unset, and getOutputValues() throws a ContextException on
    // those, which would mask the failure message. Mirror the MCP bridge, which
    // reads outputs only when the result is successful.
    $outputs = $success ? $tool->getOutputValues() : [];

    if ($options['json']) {
      $result = [
        'success' => $success,
        'message' => $message,
        'outputs' => $this->serializeOutputs($outputs),
      ];
      $this->io()->writeln(Json::encode($result));
    }
    else {
      if ($success) {
        $this->io()->writeln('<info>Success:</info> ' . $message);
      }
      else {
        $this->io()->writeln('<error>Failed:</error> ' . $message);
      }

      if (!empty($outputs)) {
        $this->io()->writeln('');
        $this->io()->writeln('<info>Outputs:</info>');
        foreach ($outputs as $name => $value) {
          $this->io()->writeln("  <comment>$name:</comment> " . $this->formatOutputValue($value));
        }
      }
    }

    return $success ? self::EXIT_SUCCESS : self::EXIT_FAILURE;
  }

  /**
   * Parse input values from command options.
   *
   * @param array|string $inputs
   *   The input option values.
   *
   * @return array
   *   Parsed input values.
   */
  private function parseInputValues(array|string $inputs): array {
    if (empty($inputs)) {
      return [];
    }

    // Ensure array.
    if (!is_array($inputs)) {
      $inputs = [$inputs];
    }

    $values = [];

    foreach ($inputs as $input) {
      // Try to parse as JSON first.
      try {
        $decoded = json_decode($input, TRUE, 512, JSON_THROW_ON_ERROR);
        if (is_array($decoded)) {
          $values = array_merge($values, $decoded);
          continue;
        }
      }
      catch (\JsonException) {
        // Not valid JSON, fall through to key=value parsing.
      }

      // Parse as key=value.
      if (str_contains($input, '=')) {
        [$key, $value] = explode('=', $input, 2);
        $key = trim($key);
        $value = trim($value);

        // Try to decode value as JSON for complex types.
        try {
          $values[$key] = json_decode($value, TRUE, 512, JSON_THROW_ON_ERROR);
        }
        catch (\JsonException) {
          $values[$key] = $value;
        }
      }
    }

    return $values;
  }

  /**
   * Serialize output values for JSON output.
   *
   * @param array $outputs
   *   The output values.
   *
   * @return array
   *   Serialized outputs.
   */
  private function serializeOutputs(array $outputs): array {
    $result = [];
    foreach ($outputs as $name => $value) {
      if (is_object($value)) {
        if (method_exists($value, 'toArray')) {
          $result[$name] = $value->toArray();
        }
        elseif (method_exists($value, '__toString')) {
          $result[$name] = (string) $value;
        }
        else {
          $result[$name] = get_class($value);
        }
      }
      else {
        $result[$name] = $value;
      }
    }
    return $result;
  }

  /**
   * Write an error message, respecting the --json flag.
   *
   * @param string $message
   *   The error message.
   * @param bool $json
   *   Whether to output as JSON.
   */
  private function writeError(string $message, bool $json): void {
    if ($json) {
      $this->io()->writeln(Json::encode([
        'success' => FALSE,
        'error' => $message,
      ]));
    }
    else {
      $this->io()->writeln("<error>$message</error>");
    }
  }

}
