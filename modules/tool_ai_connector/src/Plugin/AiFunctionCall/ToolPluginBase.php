<?php

namespace Drupal\tool_ai_connector\Plugin\AiFunctionCall;

use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\FunctionCallInterface;
use Drupal\ai\Service\FunctionCalling\StructuredExecutableFunctionCallInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\Derivative\ToolPluginDeriver;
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
   * The status of the action execution.
   *
   * @var string|null
   */
  protected $executionStatus;

  /**
   * The error message, if any.
   *
   * @var string|null
   */
  protected $errorMessage;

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
   * The private temp store.
   *
   * @var \Drupal\Core\TempStore\PrivateTempStoreFactory
   */
  protected PrivateTempStoreFactory $privateTempStore;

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
    $instance->privateTempStore = $container->get('tempstore.private');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function execute() {
    try {
      // We defer upcasting until execution time, so that any context
      // modifications are taken into account.
      foreach ($this->getPluginInstance()->getInputDefinitions() as $name => $definition) {
        if (isset($this->values[$name])) {
          $this->setInputValue($name, $this->values[$name]);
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
    if (!empty($this->structuredOutput)) {
      return $this->formatStructuredOutput($this->structuredOutput);
    }

    // @todo move to unified artifact solution.
    $tempstore = $this->privateTempStore->get('ai_tool_artifacts');

    if (isset($this->errorMessage)) {
      $output = $this->errorMessage;
      $object = $this->getInputSchema();
      $output .= "\nThe tool input schema is: " . json_encode($object);
    }
    elseif ($this->getPluginInstance()?->getResult()?->isSuccess()) {
      $output = (string) $this->t('Tool Plugin executed successfully: @result',
        [
          '@result' => (string) $this->getPluginInstance()->getResult()->getMessage(),
        ]);
      foreach ($this->getPluginInstance()->getOutputDefinitions() as $key => $definition) {
        if ($definition instanceof EntityContextDefinition || $definition->getDataType() === 'entity') {
          // If the output is an entity, we can provide a link to it.
          $entity = $this->getPluginInstance()->getOutputValue($key);
          if (!$entity) {
            $output .= "\nOutput for " . $key . ": NULL (no entity)";
            continue;
          }
          $output .= "\n";

          // Get the entity's langcode for the artifact.
          // Default to 'undefined' if no language.
          $langcode = 'und';
          if (method_exists($entity, 'language')) {
            $langcode = $entity->language()->getId();
          }

          if ($entity->isNew()) {
            if (!isset($entity->ai_hash)) {
              $hash = substr(md5(serialize($entity)), 0, 6);
              $entity->ai_hash = $hash;
            }
            $artifact_key = "{{entity:" . $entity->getEntityTypeId() . ":new:" . $entity->ai_hash . ":" . $langcode . "}}";
            $output .= "An artifact has been created for the returned " . $key . " output.  To use this new entity for subsequent tool input arguments, pass the artifact string '" . $artifact_key . "' for entity inputs.\n";
          }
          else {
            $artifact_key = "{{entity:" . $entity->getEntityTypeId() . ":" . $entity->id() . ":" . $langcode . "}}";
            $output .= "An artifact has been created for the returned " . $key . " output.  To use this entity for subsequent tool input arguments, pass the artifact string '" . $artifact_key . "' for entity inputs.\n";
            $output .= "The artifact entity(" . $entity->getEntityTypeId() . ") id(" . $entity->id() . ") langcode(" . $langcode . ") and revision id(" . $entity->getRevisionId() . ")\n";
          }

          $artifact_key = str_replace('{{', 'artifact__', $artifact_key);
          $artifact_key = str_replace('}}', '', $artifact_key);
          $tempstore->delete($artifact_key);
          $tempstore->set($artifact_key, $entity);
        }
        else {
          $value = $this->getPluginInstance()->getOutputValue($key);
          $output .= "\n";
          $output .= "Output for " . $key . ": " . $this->stringifyOutputValue($value);
        }
      }
    }
    else {
      $output = (string) $this->t('Tool Plugin executed unsuccessfully: @result',
        [
          '@result' => (string) $this->getPluginInstance()->getResult()->getMessage(),
        ]);
    }
    return $output;
  }

  /**
   * {@inheritdoc}
   */
  public function getStructuredOutput(): array {
    if (!empty($this->structuredOutput)) {
      return $this->structuredOutput;
    }

    if (isset($this->errorMessage)) {
      return [
        'success' => FALSE,
        'message' => $this->errorMessage,
        'outputs' => [],
        'input_schema' => $this->getInputSchema(),
      ];
    }

    try {
      $result = $this->getPluginInstance()->getResult();
    }
    catch (\BadMethodCallException) {
      return [
        'success' => FALSE,
        'message' => 'Tool has not executed yet.',
        'outputs' => [],
      ];
    }

    $outputs = [];
    if ($result->isSuccess()) {
      foreach ($this->getPluginInstance()->getOutputDefinitions() as $key => $definition) {
        if ($definition instanceof EntityContextDefinition || $definition->getDataType() === 'entity') {
          continue;
        }
        $outputs[$key] = $this->getPluginInstance()->getOutputValue($key);
      }
    }

    $structured = [
      'success' => $result->isSuccess(),
      'message' => (string) $result->getMessage(),
      'outputs' => $outputs,
    ];
    if (!$result->isSuccess()) {
      $structured['input_schema'] = $this->getInputSchema();
    }
    return $structured;
  }

  /**
   * {@inheritdoc}
   */
  public function setStructuredOutput(array $output): void {
    $this->structuredOutput = $output + [
      'success' => FALSE,
      'message' => '',
      'outputs' => [],
    ];
  }

  /**
   * Builds the input schema array used for tool execution errors.
   *
   * @return array
   *   An associative array with a 'type' key set to 'object' and a
   *   'properties' key containing per-input definitions.
   */
  protected function getInputSchema(): array {
    $properties = [];
    foreach ($this->contextDefinitionNormalizer->normalize($this->getPluginInstance()->getInputDefinitions()) as $property) {
      $properties[$property->getName()] = $property->renderPropertyArray();
    }

    return [
      'type' => 'object',
      'properties' => $properties,
    ];
  }

  /**
   * Formats restored structured output as readable tool output.
   *
   * @param array $structured_output
   *   The structured output array as returned by getStructuredOutput().
   *
   * @return string
   *   A human-readable string representation of the structured output.
   */
  protected function formatStructuredOutput(array $structured_output): string {
    if ($structured_output['success']) {
      $output = (string) $this->t('Tool Plugin executed successfully: @result',
        [
          '@result' => $structured_output['message'],
        ]);
      foreach ($structured_output['outputs'] as $key => $value) {
        $output .= "\n";
        $output .= "Output for " . $key . ": " . $this->stringifyOutputValue($value);
      }
      return $output;
    }

    $output = (string) $this->t('Tool Plugin executed unsuccessfully: @result',
      [
        '@result' => $structured_output['message'],
      ]);
    if (isset($structured_output['input_schema'])) {
      $output .= "\nThe tool input schema is: " . json_encode($structured_output['input_schema']);
    }
    return $output;
  }

  /**
   * Converts a tool output value to readable text.
   *
   * @param mixed $value
   *   The output value to stringify. May be scalar, array, or object.
   *
   * @return string
   *   The string representation: scalars are cast directly; arrays and objects
   *   are JSON-encoded, falling back to print_r() if encoding fails.
   */
  protected function stringifyOutputValue(mixed $value): string {
    if ($value === NULL || is_scalar($value)) {
      return (string) $value;
    }

    $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return $encoded !== FALSE ? $encoded : print_r($value, TRUE);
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
   * Set the input value with proper upcasting.
   */
  protected function setInputValue($name, $value) {
    if ($this->getContextDefinition($name)->isMultiple()) {
      $value = $this->dataTypeConverterManager()->convert('list', $value);
      foreach ($value as $delta => $item) {
        $value[$delta] = $this->dataTypeConverterManager()->convert($this->getContextDefinition($name)->getDataType(), $item);
        $value[$delta] = static::handleArtifactConversion($value[$delta]);
      }
    }
    else {
      $value = $this->dataTypeConverterManager()->convert($this->getContextDefinition($name)->getDataType(), $value);
      $value = static::handleArtifactConversion($value);
    }
    $this->getPluginInstance()->setInputValue($name, $value);
  }

  /**
   * Gets the tool plugin instance.
   */
  public function getPluginInstance(): ?ToolInterface {
    if (!isset($this->toolPluginInstance)) {
      $this->toolPluginInstance = $this->toolManager->createInstance($this->getDerivativeId());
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
   * A short term solution to handle artifact conversion for tool inputs.
   *
   * @todo move to unified solution.
   *
   * @param mixed $value
   *   The value to check for artifact conversion.
   *
   * @return mixed
   *   The converted value if artifact was found, otherwise the original value.
   */
  public static function handleArtifactConversion(mixed $value) {
    if (is_string($value) && str_starts_with($value, '{{') && str_ends_with($value, '}}')) {
      if (preg_match('/{{(.*?)}}/', $value, $matches)) {
        $artifact_id = trim($matches[1]);

        $tempstore = \Drupal::service('tempstore.private')
          ->get('ai_tool_artifacts');
        // Load the artifact from the temp store.
        $value = $tempstore->get('artifact__' . $artifact_id);
      }
    }
    return $value;
  }

}
