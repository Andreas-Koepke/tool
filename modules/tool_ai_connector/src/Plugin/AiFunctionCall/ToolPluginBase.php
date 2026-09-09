<?php

namespace Drupal\tool_ai_connector\Plugin\AiFunctionCall;

use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\OperationType\Chat\Tools\ToolsFunctionInput;
use Drupal\ai\Service\FunctionCalling\FunctionCallInterface;
use Drupal\ai\Service\FunctionCalling\StructuredExecutableFunctionCallInterface;
use Drupal\tool\Normalizer\ToolDefinitionSerializer;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\Derivative\ToolPluginDeriver;
use Drupal\tool_ai_connector\SchemaToolsPropertyConverter;
use Drupal\tool_ai_connector\ToolAiConnectorInvoker;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Bridges Tool module plugins into the AI module's function calling system.
 *
 * Each Tool plugin is exposed as an AI function call via a deriver
 * (ToolPluginDeriver). This class wraps the underlying Tool plugin, translating
 * between the AI module's context/execute/output contract and the Tool module's
 * typed input/output/event pipeline.
 *
 * Lifecycle:
 * 1. The AI module sets context values via setContextValue() (LLM arguments).
 * 2. execute() passes those values to the wrapped Tool plugin as typed inputs,
 *    checks access, and triggers Tool::execute().
 * 3. getStructuredOutput() retrieves the formatted result (which has already
 *    passed through the invoker-aware output transform pipeline) and returns
 *    a normalized array the AI module can serialize as a tool response.
 * 4. getReadableOutput() produces a human-readable string from the structured
 *    output for display in explorer UIs or text-based LLM responses.
 *
 * The invoker identity (INVOKER_ID) is set on the Tool plugin so that event
 * subscribers (e.g., entity handle transforms) know to activate for AI calls.
 */
#[FunctionCall(
  id: 'tool',
  function_name: 'tool',
  name: new TranslatableMarkup('Tool Plugin Wrapper'),
  description: '',
  deriver: ToolPluginDeriver::class
)]
final class ToolPluginBase extends FunctionCallBase implements StructuredExecutableFunctionCallInterface {

  /**
   * Input values received from the AI module (LLM arguments).
   *
   * Keyed by input name. These are passed to the wrapped Tool plugin's
   * setInputValue() during execute().
   *
   * @var array
   */
  protected array $values = [];

  /**
   * An error message captured during execution, if any.
   *
   * When set, getStructuredOutput() returns a failure response with this
   * message instead of querying the Tool plugin for a result.
   *
   * @var string|null
   */
  protected ?string $errorMessage = NULL;

  /**
   * An externally set structured output override (e.g. a replay).
   *
   * When set via setStructuredOutput(), this always wins over computing the
   * output from the wrapped Tool plugin, matching the unconditional getter
   * contract of FunctionCallBase. Cleared by execute(), so a fresh execution
   * produces fresh output.
   *
   * @var array|null
   */
  protected ?array $structuredOutputOverride = NULL;

  /**
   * The lazily-instantiated wrapped Tool plugin.
   *
   * Created on first access via getPluginInstance(). The derivative ID
   * determines which Tool plugin to instantiate.
   *
   * @var \Drupal\tool\Tool\ToolInterface|null
   */
  protected ?ToolInterface $toolPluginInstance;

  /**
   * The tool plugin manager.
   *
   * @var \Drupal\tool\Tool\ToolManager
   */
  protected ToolManager $toolManager;

  /**
   * Serializes Tool input/output definitions into JSON Schema format.
   *
   * @var \Drupal\tool\Normalizer\ToolDefinitionSerializer
   */
  protected ToolDefinitionSerializer $toolDefinitionSerializer;

  /**
   * Converts JSON Schema properties into the AI module's ToolsPropertyInput.
   *
   * @var \Drupal\tool_ai_connector\SchemaToolsPropertyConverter
   */
  protected SchemaToolsPropertyConverter $schemaToolsPropertyConverter;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): FunctionCallInterface|static {
    $instance = parent::create(
      $container,
      $configuration,
      $plugin_id,
      $plugin_definition,
    );
    $instance->toolManager = $container->get('plugin.manager.tool');
    $instance->toolDefinitionSerializer = $container->get('tool.definition_serializer');
    $instance->schemaToolsPropertyConverter = $container->get('tool_ai_connector.schema_tools_property_converter');
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * Passes each context value to the Tool plugin as a typed input (triggering
   * input transform events for handle resolution, etc.), checks access, and
   * then executes. Any exception is caught and stored as an error message
   * rather than propagating — the AI module expects a result, not an exception.
   */
  public function execute() {
    $this->errorMessage = NULL;
    $this->structuredOutputOverride = NULL;
    $this->stringOutput = '';

    try {
      // Pass LLM-provided values to the Tool plugin as typed inputs.
      // Only values matching declared input definitions are forwarded.
      // Each setInputValue() dispatches a ToolInputTransformEvent, allowing
      // subscribers to resolve handles, validate formats, etc.
      foreach (array_keys($this->getPluginInstance()->getInputDefinitions()) as $name) {
        if (array_key_exists($name, $this->values)) {
          $this->getPluginInstance()->setInputValue($name, $this->unescapePropertyKeys($this->values[$name]));
          // Mirror the tool's input context into the parent contexts so
          // context data is readable after execution (#3576586). Done here
          // rather than in setContextValue() so contexts hold transformed
          // values (upcasted entities, not handle strings).
          $this->setContext($name, $this->getPluginInstance()->getInput($name));
        }
      }
      // Validate explicitly before the access check: access() fails closed
      // with a generic reason on invalid input (#3582961), but the model
      // needs the violation detail — and "access denied" would wrongly tell
      // it to give up rather than correct its arguments.
      $violations = $this->getPluginInstance()->validateInputs();
      if ($violations->count() > 0) {
        $this->errorMessage = 'Tool plugin execution failed: ' . $violations;
      }
      elseif (($access = $this->getPluginInstance()->access(NULL, TRUE))->isAllowed()) {
        $this->getPluginInstance()->execute();
        // Materialize the formatted result now so output transforms (entity →
        // handle downcasting into the handle store) run at execute time, not
        // as a render-time side effect. Later tool calls in the same batch
        // resolve handles from this call regardless of when the runner
        // collects its output. getFormattedResult() is memoized, so output
        // getters reuse this result.
        $this->getPluginInstance()->getFormattedResult();
      }
      else {
        $reason = $access instanceof AccessResultReasonInterface ? $access->getReason() : NULL;
        $this->errorMessage = $reason
          ? 'Tool plugin access denied: ' . $reason
          : 'Tool plugin access denied.';
      }
    }
    catch (\Exception $e) {
      $this->errorMessage = 'Tool plugin execution failed: ' . $e->getMessage();
    }

    // If the tool never executed (input failure or access denial), record a
    // failure result on it so external callers that read the result
    // directly — e.g. ai_agents' image collection loop, which calls
    // getResult() without checking hasResult() — receive the failure
    // instead of a BadMethodCallException masking the error feedback above.
    if ($this->errorMessage !== NULL && !$this->getPluginInstance()->hasResult()) {
      $this->getPluginInstance()->setFailureResult(new TranslatableMarkup('@message', ['@message' => $this->errorMessage]));
    }
  }

  /**
   * {@inheritdoc}
   *
   * A readable output stored via setOutput() (e.g. restored from a
   * serialized function call) takes precedence, honoring the
   * FunctionCallBase contract; execute() clears it so a fresh execution
   * produces fresh output. Otherwise this delegates to getStructuredOutput()
   * so both methods share the same source of truth (including hints already
   * embedded in the message).
   */
  public function getReadableOutput(): string {
    if ($this->stringOutput !== '') {
      return $this->stringOutput;
    }

    $structured_output = $this->getStructuredOutput();
    $message = (string) ($structured_output['message'] ?? '');

    if (!empty($structured_output['success'])) {
      $output = (string) $this->t('Tool Plugin executed successfully: @result', [
        '@result' => $message,
      ]);
    }
    else {
      $output = (string) $this->t('Tool Plugin executed unsuccessfully: @result', [
        '@result' => $message,
      ]);
    }

    foreach ($structured_output['outputs'] ?? [] as $key => $value) {
      $output .= "\nOutput for " . $key . ": " . $this->stringifyOutputValue($value);
    }

    if (isset($structured_output['input_schema'])) {
      $output .= "\nThe tool input schema is: " . json_encode($structured_output['input_schema']);
    }

    return $output;
  }

  /**
   * {@inheritdoc}
   *
   * State handling:
   * - If setStructuredOutput() was called (replay/override), that always
   *   takes precedence over computing from the Tool plugin, until the next
   *   execute() clears it.
   * - If an error was captured during execute(), returns a failure with the
   *   error message and input schema.
   * - If the tool hasn't executed yet, returns the default
   *   "not executed" shape.
   *
   * Hints (e.g., entity handle metadata) are appended directly to
   * 'message' rather than a separate key, because the AI module renders
   * 'message' as the tool response content seen by the LLM.
   */
  public function getStructuredOutput(): array {
    // External override (e.g., replayed from a previous execution).
    if ($this->structuredOutputOverride !== NULL) {
      return $this->structuredOutputOverride;
    }

    // Execution failed before the Tool plugin could produce a result.
    if ($this->errorMessage !== NULL) {
      return [
        'success' => FALSE,
        'message' => $this->errorMessage,
        'outputs' => [],
        'input_schema' => $this->getInputSchema(),
      ];
    }

    // Tool hasn't been executed yet.
    if (!$this->hasToolResult()) {
      return $this->getDefaultStructuredOutput();
    }

    // Normal path: get the formatted result from the Tool plugin.
    // getFormattedResult() dispatches ToolOutputTransformEvent per output,
    // which transforms entities to handles and collects hints.
    $formatted_result = $this->getPluginInstance()->getFormattedResult();
    $message = (string) $formatted_result->getMessage();

    // Append hints (handle metadata, usage instructions) directly to the
    // message so they appear in the tool response the LLM sees.
    if ($formatted_result->getHints() !== []) {
      $message .= "\n" . implode("\n", $formatted_result->getHints());
    }

    $output = [
      'success' => $formatted_result->isSuccess(),
      'message' => $message,
      'outputs' => $formatted_result->getContextValues(),
    ];

    // On failure, include the input schema so the LLM can self-correct.
    if (!$formatted_result->isSuccess()) {
      $output['input_schema'] = $this->getInputSchema();
    }

    return $output;
  }

  /**
   * {@inheritdoc}
   */
  public function setStructuredOutput(array $output): void {
    $this->structuredOutputOverride = $output + $this->getDefaultStructuredOutput();
  }

  /**
   * {@inheritdoc}
   *
   * Converts the Tool plugin's input definitions (via JSON Schema) into
   * the AI module's ToolsFunctionInput property objects.
   */
  public function normalize(): ToolsFunctionInput {
    $function_attributes = $this->pluginDefinition;
    $function = new ToolsFunctionInput($function_attributes['function_name'], []);
    $function->setDescription($function_attributes['description']);

    $input_schema = $this->getInputSchema();
    $required = $input_schema['required'] ?? [];
    foreach ($input_schema['properties'] ?? [] as $name => $property_schema) {
      $function->setProperty($this->schemaToolsPropertyConverter->convert($name, $property_schema, in_array($name, $required, TRUE)));
    }

    return $function;
  }

  /**
   * Builds the JSON Schema for this tool's inputs, including overrides.
   *
   * The schema is built from the Tool plugin's input definitions, serialized
   * through the definition normalizer (which dispatches
   * ToolInputDefinitionNormalizeEvent to allow entity definitions to be
   * rewritten as handle string descriptions).
   *
   * Context definition overrides (set by the AI module for agent-level
   * constraints) are applied on top, potentially adding/removing required
   * fields or replacing definitions entirely.
   *
   * @return array
   *   A JSON Schema object with 'type', 'properties', and 'required'.
   */
  public function getInputSchema(): array {
    $tool = $this->getPluginInstance();
    $schema = $this->toolDefinitionSerializer->normalizeInputSchema($tool);

    // Apply per-instance overrides (e.g., agent pinning a value or changing
    // a field's required status).
    if ($this->contextDefinitionOverrides !== []) {
      $this->applyContextDefinitionOverridesToInputSchema($schema);
    }

    if (isset($schema['required'])) {
      $schema['required'] = array_values(array_unique($schema['required']));
    }

    return $schema;
  }

  /**
   * {@inheritdoc}
   *
   * Merges the AI module's context definition overrides with the Tool plugin's
   * input definitions. The + operator gives precedence to the left operand,
   * so overrides always win over the tool's declared inputs.
   */
  public function getContextDefinitions() {
    // phpcs:ignore
    // @see https://git.drupalcode.org/project/ai/-/work_items/3584421
    return parent::getContextDefinitions() + $this->getPluginInstance()->getInputDefinitions();
  }

  /**
   * {@inheritdoc}
   *
   * Derives from getContextDefinitions() so both methods share the same
   * source of truth (overrides + annotation defs + plugin input defs).
   */
  public function getContextDefinition($name) {
    // phpcs:ignore
    // @see https://git.drupalcode.org/project/ai/-/work_items/3584421
    $definitions = $this->getContextDefinitions();
    return $definitions[$name] ?? parent::getContextDefinition($name);
  }

  /**
   * {@inheritdoc}
   */
  public function getContextValues() {
    return $this->values;
  }

  /**
   * {@inheritdoc}
   */
  public function setContextValue($name, $value) {
    $this->values[$name] = $value;
    return $this;
  }

  /**
   * Gets or lazily creates the wrapped Tool plugin instance.
   *
   * The derivative ID maps 1:1 to a Tool plugin ID. The invoker is set so
   * that event subscribers (handle transforms, definition normalizers) know
   * this execution originates from the AI connector.
   */
  public function getPluginInstance(): ToolInterface {
    if (!isset($this->toolPluginInstance)) {
      $this->toolPluginInstance = $this->toolManager->createInstance(
        $this->getDerivativeId(),
        [],
        ToolAiConnectorInvoker::create(),
      );
    }
    return $this->toolPluginInstance;
  }

  /**
   * {@inheritdoc}
   */
  public function validateContexts() {
    return new ConstraintViolationList();
  }

  /**
   * Applies per-instance context definition overrides to the input schema.
   *
   * Overrides can add new properties, change required status, or replace
   * existing definitions. This is used by the AI module when an agent or
   * automation needs to pin certain inputs or alter the tool's interface.
   *
   * @param array $schema
   *   The schema to alter (passed by reference).
   */
  protected function applyContextDefinitionOverridesToInputSchema(array &$schema): void {
    $schema['properties'] ??= [];
    $schema['required'] ??= [];

    $tool = $this->getPluginInstance();
    foreach ($this->contextDefinitionOverrides as $name => $definition) {
      $schema['properties'][$name] = $this->toolDefinitionSerializer->normalizeInputDefinition(
        $tool,
        $name,
        $definition,
      );
      if ($definition instanceof ContextDefinitionInterface && $definition->isRequired()) {
        $schema['required'][] = $name;
      }
      else {
        $schema['required'] = array_values(array_diff($schema['required'], [$name]));
      }
    }
  }

  /**
   * Checks whether the wrapped Tool plugin has produced an execution result.
   *
   * @return bool
   *   TRUE if a tool result is available, FALSE otherwise.
   */
  protected function hasToolResult(): bool {
    return $this->getPluginInstance()->hasResult();
  }

  /**
   * Recursively unescapes reserved characters in a value's array keys.
   *
   * Property names are escaped (':' as '__colon__') when advertised to the
   * AI provider, because the AI module requires alphanumeric property names.
   * The AI module unescapes top-level argument names when populating values,
   * but nested keys inside array values arrive still escaped; they are
   * unescaped here so they match the tool's property definitions.
   *
   * @param mixed $value
   *   The value to unescape.
   *
   * @return mixed
   *   The value with unescaped array keys.
   */
  protected function unescapePropertyKeys(mixed $value): mixed {
    if (!is_array($value)) {
      return $value;
    }
    $unescaped = [];
    foreach ($value as $key => $item) {
      if (is_string($key)) {
        $key = str_replace('__colon__', ':', $key);
      }
      $unescaped[$key] = $this->unescapePropertyKeys($item);
    }
    return $unescaped;
  }

  /**
   * Returns the default structured output shape for "not yet executed" state.
   *
   * @return array
   *   The default structured output.
   */
  protected function getDefaultStructuredOutput(): array {
    return [
      'success' => FALSE,
      'message' => 'Tool has not executed yet.',
      'outputs' => [],
    ];
  }

  /**
   * Converts an output value to a string for human-readable rendering.
   *
   * @param mixed $value
   *   The value to format.
   *
   * @return string
   *   The formatted value (scalar cast, JSON for arrays/objects, 'NULL').
   */
  protected function stringifyOutputValue(mixed $value): string {
    if ($value === NULL) {
      return 'NULL';
    }
    // Render booleans explicitly — a plain string cast would print TRUE as
    // '1' and FALSE as '', which is ambiguous in LLM-facing output and
    // inconsistent with the Drush output formatting.
    if (is_bool($value)) {
      return $value ? 'true' : 'false';
    }
    if (is_scalar($value)) {
      return (string) $value;
    }
    if (is_object($value) && method_exists($value, '__toString')) {
      return (string) $value;
    }
    $encoded = json_encode($value);
    return $encoded === FALSE ? '' : $encoded;
  }

}
