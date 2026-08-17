<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Plugin\AiFunctionCall;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\FunctionCallInterface;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool_ai_connector\ToolAiConnectorInvoker;
use Drupal\tool_ai_connector\UnresolvedToolFactory;
use Symfony\Component\DependencyInjection\ContainerInterface;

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
   * Builds stand-in instances for tool IDs that do not resolve.
   */
  protected UnresolvedToolFactory $unresolvedToolFactory;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): FunctionCallInterface|static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->unresolvedToolFactory = $container->get('tool_ai_connector.unresolved_tool_factory');
    return $instance;
  }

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
   *
   * Direct arguments are readable through getContextValue(), so they must be
   * part of the complete set too: serializing a prepared call for later replay
   * otherwise drops the tool inputs without any signal.
   */
  public function getContextValues() {
    return parent::getContextValues() + $this->directArguments;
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
      ] + $this->responseSkeleton();
    }
  }

  /**
   * Returns the selected Tool plugin instance.
   *
   * Callers read the result off the returned instance without checking
   * hasResult() first — the ai_agents image collection loop does — so a
   * model-supplied tool ID that does not resolve must not throw here: that is
   * the abort the connector's failure-result seeding exists to prevent.
   *
   * @see \Drupal\tool_ai_connector\UnresolvedTool
   */
  public function getPluginInstance(): ToolInterface {
    if ($this->toolInstance !== NULL) {
      return $this->toolInstance;
    }
    $tool_id = '';
    try {
      $tool_id = $this->getSelectedToolId();
      $this->toolInstance = $this->toolApi->createInstance($tool_id, ToolAiConnectorInvoker::ID);
    }
    catch (\Exception $exception) {
      $this->toolInstance = $this->unresolvedToolFactory->create($tool_id, $exception->getMessage());
    }
    return $this->toolInstance;
  }

  /**
   * Returns the selected tool's refined input schema.
   */
  public function getInputSchema(): array {
    $arguments = $this->value('arguments', []);
    $arguments = is_array($arguments) ? $arguments + $this->directArguments : $this->directArguments;
    try {
      return $this->toolApi->plan($this->getSelectedToolId(), $arguments, ToolAiConnectorInvoker::ID)['input_schema'] ?? [];
    }
    catch (\Exception) {
      // The schema is a self-correction affordance for the caller, so a tool ID
      // that does not resolve degrades to no schema rather than escalating.
      return [];
    }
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
    $tool_id = (string) ($this->stringValue('tool_id')
      ?? $override_default
      ?? $this->configuration['tool_id']
      ?? '');
    if ($tool_id === '') {
      throw new \InvalidArgumentException('A tool_id is required.');
    }
    return $tool_id;
  }

  /**
   * {@inheritdoc}
   */
  protected function responseSkeleton(): array {
    return parent::responseSkeleton() + ['outputs' => []];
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
