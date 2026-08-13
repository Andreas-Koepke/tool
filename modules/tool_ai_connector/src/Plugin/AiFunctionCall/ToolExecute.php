<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Plugin\AiFunctionCall;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\FunctionCall;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool_ai_connector\ToolAiConnectorInvoker;

/**
 * Executes a Tool plugin selected through discovery and planning.
 */
#[FunctionCall(
  id: 'tool:execute',
  function_name: 'tool_execute',
  name: 'Execute a tool',
  description: 'Execute a discovered and planned Tool plugin with the supplied arguments.',
  group: 'tool',
  context_definitions: [
    'tool_id' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Tool ID'),
      description: new TranslatableMarkup('The Tool plugin ID returned by tool_discovery.'),
      required: TRUE,
    ),
    'arguments' => new MapInputDefinition(
      label: new TranslatableMarkup('Arguments'),
      description: new TranslatableMarkup('Arguments matching the schema returned by tool_planning.'),
      required: FALSE,
    ),
  ],
)]
final class ToolExecute extends ToolFunctionCallBase {

  /**
   * The selected Tool plugin instance.
   */
  protected ?ToolInterface $toolInstance = NULL;

  /**
   * Programmatic compatibility inputs supplied outside the fixed schema.
   *
   * @var array<string, mixed>
   */
  protected array $directArguments = [];

  /**
   * {@inheritdoc}
   */
  public function setContextValue($name, $value) {
    if (in_array($name, ['tool_id', 'arguments'], TRUE)) {
      return parent::setContextValue($name, $value);
    }
    $this->directArguments[$name] = $value;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getContextValue($name) {
    if ($this->toolInstance !== NULL && $this->toolInstance->hasInputDefinition($name) && $this->toolInstance->hasInputValue($name)) {
      return $this->toolInstance->getInputValue($name);
    }
    return $this->directArguments[$name] ?? parent::getContextValue($name);
  }

  /**
   * {@inheritdoc}
   */
  public function execute() {
    $this->resetResponse();
    $this->toolInstance = NULL;
    $tool_id = '';
    try {
      $tool_id = $this->getSelectedToolId();
      $arguments = $this->value('arguments', []);
      if (!is_array($arguments)) {
        throw new \InvalidArgumentException('Arguments must be an object.');
      }
      $arguments += $this->directArguments;
      $this->toolInstance = $this->toolApi->createInstance($tool_id, ToolAiConnectorInvoker::ID);
      $this->response = $this->toolApi->execute($this->toolInstance, $arguments);
    }
    catch (\Exception $exception) {
      $this->response = [
        'success' => FALSE,
        'message' => $exception->getMessage(),
        'tool_id' => $tool_id !== '' ? $tool_id : NULL,
        'outputs' => [],
      ];
    }
  }

  /**
   * Returns the selected Tool plugin instance.
   */
  public function getPluginInstance(): ToolInterface {
    if ($this->toolInstance === NULL) {
      $this->toolInstance = $this->toolApi->createInstance($this->getSelectedToolId(), ToolAiConnectorInvoker::ID);
    }
    return $this->toolInstance;
  }

  /**
   * Returns the selected tool's refined input schema.
   */
  public function getInputSchema(): array {
    $arguments = $this->value('arguments', []);
    $arguments = is_array($arguments) ? $arguments + $this->directArguments : $this->directArguments;
    return $this->toolApi->plan($this->getSelectedToolId(), $arguments, ToolAiConnectorInvoker::ID)['input_schema'] ?? [];
  }

  /**
   * Resolves the selected ID from context, overrides, or configuration.
   *
   * A context definition override's default value covers agents pinning the
   * execution to one tool (force_value, typically combined with hiding the
   * property from the model): it wins over static configuration but not over
   * an explicitly supplied context value — a supplied value contradicting a
   * FixedValue override is rejected by validateContexts() instead.
   */
  private function getSelectedToolId(): string {
    $override_default = isset($this->contextDefinitionOverrides['tool_id'])
      ? $this->contextDefinitionOverrides['tool_id']->getDefaultValue()
      : NULL;
    $tool_id = (string) $this->value('tool_id', $override_default ?? $this->configuration['tool_id'] ?? '');
    if ($tool_id === '') {
      throw new \InvalidArgumentException('A tool_id is required.');
    }
    return $tool_id;
  }

  /**
   * {@inheritdoc}
   */
  protected function getParameterSchema(): array {
    return [
      'type' => 'object',
      'properties' => [
        'tool_id' => [
          'type' => 'string',
          'description' => 'The Tool plugin ID returned by tool_discovery.',
          'minLength' => 1,
        ],
        'arguments' => [
          'type' => 'object',
          'description' => 'Arguments matching the schema returned by tool_planning.',
          'additionalProperties' => TRUE,
        ],
      ],
      'required' => ['tool_id'],
      'additionalProperties' => FALSE,
    ];
  }

}
