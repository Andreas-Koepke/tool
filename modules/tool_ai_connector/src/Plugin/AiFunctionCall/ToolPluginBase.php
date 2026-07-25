<?php

namespace Drupal\tool_ai_connector\Plugin\AiFunctionCall;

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
use Drupal\tool_ai_connector\EventSubscriber\ToolAiConnectorEntityHandleTransformSubscriber;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\Derivative\ToolPluginDeriver;
use Drupal\tool_ai_connector\SchemaToolsPropertyConverter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Plugin implementation of the action plugin function.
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
   * The context values.
   *
   * @var array
   */
  protected array $values = [];

  /**
   * The error message, if any.
   *
   * @var string|null
   */
  protected ?string $errorMessage = NULL;

  /**
   * The tool plugin instance.
   *
   * @var \Drupal\tool\Tool\ToolInterface|null
   */
  protected ?ToolInterface $toolPluginInstance;

  /**
   * The tool manager.
   *
   * @var \Drupal\tool\Tool\ToolManager
   */
  protected ToolManager $toolManager;

  /**
   * The tool definition serializer.
   *
   * @var \Drupal\tool\Normalizer\ToolDefinitionSerializer
   */
  protected ToolDefinitionSerializer $toolDefinitionSerializer;

  /**
   * The schema to AI tools property converter.
   *
   * @var \Drupal\tool_ai_connector\SchemaToolsPropertyConverter
   */
  protected SchemaToolsPropertyConverter $schemaToolsPropertyConverter;

  /**
   * Load from dependency injection container.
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
   */
  public function execute() {
    $this->errorMessage = NULL;
    $this->structuredOutput = [];

    try {
      foreach (array_keys($this->getPluginInstance()->getInputDefinitions()) as $name) {
        if (array_key_exists($name, $this->values)) {
          $this->getPluginInstance()->setInputValue($name, $this->values[$name]);
        }
      }
      if ($this->getPluginInstance()->access()) {
        $this->getPluginInstance()->execute();
      }
      else {
        $this->errorMessage = 'Tool plugin access denied.';
      }
    }
    catch (\Exception $e) {
      $this->errorMessage = 'Tool plugin execution failed: ' . $e->getMessage();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getReadableOutput(): string {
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

    foreach ($structured_output['hints'] ?? [] as $hint) {
      $output .= "\n" . $hint;
    }

    if (isset($structured_output['input_schema'])) {
      $output .= "\nThe tool input schema is: " . json_encode($structured_output['input_schema']);
    }

    return $output;
  }

  /**
   * {@inheritdoc}
   */
  public function getStructuredOutput(): array {
    if ($this->structuredOutput !== [] && $this->errorMessage === NULL && !$this->hasToolResult()) {
      return $this->structuredOutput + $this->getDefaultStructuredOutput();
    }

    if ($this->errorMessage !== NULL) {
      return [
        'success' => FALSE,
        'message' => $this->errorMessage,
        'outputs' => [],
        'input_schema' => $this->getInputSchema(),
      ];
    }

    if (!$this->hasToolResult()) {
      return $this->getDefaultStructuredOutput();
    }

    $formatted_result = $this->getPluginInstance()->getFormattedResult();
    $output = [
      'success' => $formatted_result->isSuccess(),
      'message' => (string) $formatted_result->getMessage(),
      'outputs' => $formatted_result->getContextValues(),
    ];

    if ($formatted_result->getHints() !== []) {
      $output['hints'] = $formatted_result->getHints();
    }

    if (!$formatted_result->isSuccess()) {
      $output['input_schema'] = $this->getInputSchema();
    }

    return $output;
  }

  /**
   * {@inheritdoc}
   */
  public function setStructuredOutput(array $output): void {
    $this->structuredOutput = $output + $this->getDefaultStructuredOutput();
  }

  /**
   * {@inheritdoc}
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
   * Gets the invoker-aware tool input schema.
   *
   * @return array
   *   A JSON schema object describing the tool inputs.
   */
  public function getInputSchema(): array {
    $tool = $this->getPluginInstance();
    $schema = [
      'type' => 'object',
      'properties' => $this->toolDefinitionSerializer->normalizeInputDefinitions($tool),
    ];

    foreach ($tool->getInputDefinitions() as $name => $definition) {
      if ($definition->isRequired()) {
        $schema['required'] ??= [];
        $schema['required'][] = $name;
      }
    }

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
   */
  public function getContextDefinitions() {
    // phpcs:ignore
    // @see https://git.drupalcode.org/project/ai/-/work_items/3584421
    // Merge parent context definitions (overrides + annotation definitions)
    // with the tool plugin's input definitions. The + operator gives
    // precedence to the left operand, so overrides always win.
    return parent::getContextDefinitions() + $this->getPluginInstance()->getInputDefinitions();
  }

  /**
   * {@inheritdoc}
   */
  public function getContextDefinition($name) {
    // phpcs:ignore
    // @see https://git.drupalcode.org/project/ai/-/work_items/3584421
    // Derive from getContextDefinitions() so both methods share the same
    // source of truth (overrides + annotation defs + plugin input defs).
    // The parent fallback is only reached when $name is absent from all
    // three sources, at which point parent::getContextDefinition() throws
    // the appropriate exception.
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
   * Gets the tool plugin instance.
   */
  public function getPluginInstance(): ToolInterface {
    if (!isset($this->toolPluginInstance)) {
      $this->toolPluginInstance = $this->toolManager->createInstance(
        $this->getDerivativeId(),
        [],
        ToolAiConnectorEntityHandleTransformSubscriber::INVOKER_ID,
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
   * @param array $schema
   *   The schema to alter.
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
   * Determines whether the wrapped tool has executed.
   *
   * @return bool
   *   TRUE if a tool result is available, FALSE otherwise.
   */
  protected function hasToolResult(): bool {
    try {
      $this->getPluginInstance()->getResult();
      return TRUE;
    }
    catch (\BadMethodCallException) {
      return FALSE;
    }
  }

  /**
   * Gets the default structured output shape.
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
   * Formats an output value for readable text.
   *
   * @param mixed $value
   *   The value to format.
   *
   * @return string
   *   The formatted value.
   */
  protected function stringifyOutputValue(mixed $value): string {
    if ($value === NULL) {
      return 'NULL';
    }
    if (is_scalar($value)) {
      return (string) $value;
    }
    $encoded = json_encode($value);
    return $encoded === FALSE ? '' : $encoded;
  }

}
