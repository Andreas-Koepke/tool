<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Plugin\AiFunctionCall;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\FunctionCallInterface;
use Drupal\tool\FailureCategory;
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
    if ($name === 'tool_id') {
      // The instance is bound to the previously selected tool; a call whose
      // tool ID changes must not keep serving it.
      $this->toolInstance = NULL;
    }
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
      $this->toolInstance = $this->toolApi->createInstance($tool_id, ToolAiConnectorInvoker::create());
      $this->response = $this->toolApi->execute($this->toolInstance, $arguments);
    }
    catch (\Exception $exception) {
      $this->response = [
        'success' => FALSE,
        'message' => $exception->getMessage(),
        'tool_id' => $tool_id !== '' ? $tool_id : NULL,
      ] + $this->responseSkeleton();
      // A failure before the tool was instantiated (unresolvable ID, or an
      // arguments value that is not an object) must still leave a result on
      // the instance getPluginInstance() hands out; the Tool API only seeds
      // one once execution reached it.
      $this->toolInstance ??= $this->unresolvedToolFactory->create($tool_id, $exception->getMessage());
    }
  }

  /**
   * Returns the selected Tool plugin instance.
   *
   * Callers read the result off the returned instance without checking
   * hasResult() first — the ai_agents image collection loop does — so the
   * instance handed out here must always carry a result:
   * - A model-supplied tool ID that does not resolve yields a stand-in
   *   carrying the resolution failure, not an exception.
   * - A tool ID that resolves but was never executed through this function
   *   call (execute() always leaves an instance behind, so reaching the lazy
   *   branch means it has not run for this ID) is seeded with a failure
   *   result before it is returned. That covers an agent restriction on
   *   tool_id (only_allow / force_value) rejecting the call in
   *   validateContexts() before execute() ran: the real instance is still
   *   returned, so callers can read its definitions, but getResult() reports
   *   the rejection instead of throwing.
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
      $tool = $this->toolApi->createInstance($tool_id, ToolAiConnectorInvoker::create());
    }
    catch (\Exception $exception) {
      return $this->toolInstance = $this->unresolvedToolFactory->create($tool_id, $exception->getMessage());
    }
    // Choosing an allowed tool ID (or calling execute()) is what fixes this,
    // so the failure is categorized as correctable input.
    $tool->setFailureResult(
      new TranslatableMarkup('@message', ['@message' => $this->pendingFailureMessage()]),
      FailureCategory::Input,
    );
    return $this->toolInstance = $tool;
  }

  /**
   * Describes why the selected tool has no execution result yet.
   *
   * @return string
   *   The context violations when a restriction rejected the call, otherwise
   *   the generic not-executed message.
   */
  protected function pendingFailureMessage(): string {
    $violations = $this->validateContexts();
    if ($violations->count() === 0) {
      return self::PENDING_RESPONSE['message'];
    }
    $messages = [];
    foreach ($violations as $violation) {
      // Constraint messages carry placeholder markup meant for HTML output;
      // the result is read as plain text.
      $messages[] = strip_tags((string) $violation->getMessage());
    }
    return 'Tool function call rejected: ' . implode("\n", $messages);
  }

  /**
   * Returns the selected tool's refined input schema.
   */
  public function getInputSchema(): array {
    $arguments = $this->value('arguments', []);
    $arguments = is_array($arguments) ? $arguments + $this->directArguments : $this->directArguments;
    try {
      return $this->toolApi->plan($this->getSelectedToolId(), $arguments, ToolAiConnectorInvoker::create())['input_schema'] ?? [];
    }
    catch (\Exception) {
      // The schema is a self-correction affordance for the caller, so a tool ID
      // that does not resolve degrades to no schema rather than escalating.
      return [];
    }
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
