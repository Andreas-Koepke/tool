<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Plugin\AiFunctionCall;

use Drupal\Core\Plugin\Context\Context;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\OperationType\Chat\Tools\ToolsFunctionInput;
use Drupal\ai\Service\FunctionCalling\FunctionCallInterface;
use Drupal\ai\Service\FunctionCalling\StructuredExecutableFunctionCallInterface;
use Drupal\tool\Tool\ToolApi;
use Drupal\tool_ai_connector\SchemaToolsPropertyConverter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Base class for the fixed Tool API function calls.
 */
abstract class ToolFunctionCallBase extends FunctionCallBase implements StructuredExecutableFunctionCallInterface {

  /**
   * The response reported before an execution has produced one.
   */
  protected const PENDING_RESPONSE = [
    'success' => FALSE,
    'message' => 'Tool function has not executed yet.',
    'tool_id' => NULL,
  ];

  /**
   * Values supplied by the AI function-call response.
   *
   * @var array<string, mixed>
   */
  protected array $values = [];

  /**
   * The latest structured response.
   */
  protected array $response = self::PENDING_RESPONSE;

  /**
   * The reusable Tool API service.
   */
  protected ToolApi $toolApi;

  /**
   * Converts JSON Schema properties to AI tool properties.
   */
  protected SchemaToolsPropertyConverter $schemaConverter;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): FunctionCallInterface|static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->toolApi = $container->get('tool.api');
    $instance->schemaConverter = $container->get('tool_ai_connector.schema_tools_property_converter');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function setContextValue($name, $value) {
    $this->values[$name] = $value;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getContextValue($name) {
    return $this->values[$name] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getContextValues() {
    return $this->values;
  }

  /**
   * {@inheritdoc}
   *
   * Tool input validation happens in the Tool plugin itself during execution,
   * so only per-instance context definition overrides are validated here:
   * they carry restrictions an agent added on top of the protocol properties
   * (e.g. only_allow on tool_id), which nothing else enforces server-side.
   */
  public function validateContexts() {
    $violations = new ConstraintViolationList();
    foreach ($this->contextDefinitionOverrides as $name => $definition) {
      if (!array_key_exists($name, $this->values)) {
        continue;
      }
      $context = new Context($definition, $this->values[$name]);
      $violations->addAll($context->validate());
    }
    return $violations;
  }

  /**
   * {@inheritdoc}
   */
  public function normalize(): ToolsFunctionInput {
    $function = new ToolsFunctionInput($this->pluginDefinition['function_name'], []);
    $function->setDescription((string) $this->pluginDefinition['description']);
    $schema = $this->getParameterSchema();
    $required = $schema['required'] ?? [];
    foreach ($schema['properties'] ?? [] as $name => $property_schema) {
      $function->setProperty($this->schemaConverter->convert(
        $name,
        $property_schema,
        in_array($name, $required, TRUE),
      ));
    }
    // Per-instance context definition overrides replace the fixed protocol
    // property so agent restrictions reach the advertised schema
    // (FixedValue as const, Choice as enum).
    if ($this->contextDefinitionOverrides !== []) {
      foreach ($this->contextDefinitionNormalizer->normalize($this->contextDefinitionOverrides) as $property) {
        $function->setProperty($property);
      }
    }
    return $function;
  }

  /**
   * {@inheritdoc}
   */
  public function getStructuredOutput(): array {
    return $this->response;
  }

  /**
   * {@inheritdoc}
   */
  public function setStructuredOutput(array $output): void {
    $this->response = $output + $this->responseSkeleton();
  }

  /**
   * {@inheritdoc}
   */
  public function getReadableOutput(): string {
    if ($this->stringOutput !== '') {
      return $this->stringOutput;
    }
    $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $encoded = json_encode($this->response, $flags);
    if ($encoded === FALSE) {
      // A tool wrapping a remote API or file contents can return latin-1 or
      // binary text, which json_encode() rejects outright. Substituting the
      // offending bytes keeps every other output, and the schema hint, in the
      // text the model actually reads; falling back to the bare message would
      // silently discard all of it.
      $encoded = json_encode($this->response, $flags | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    return $encoded === FALSE ? (string) ($this->response['message'] ?? '') : $encoded;
  }

  /**
   * Prepares state for a fresh execution.
   */
  protected function resetResponse(): void {
    $this->stringOutput = '';
    // An execution failing before it assigns a response must not leave the
    // previous call's response readable as this call's result.
    $this->response = self::PENDING_RESPONSE;
  }

  /**
   * Returns the keys every response of this function call carries.
   *
   * Backfilled into a response supplied from outside so a caller replaying a
   * stored execution reads the same shape a live execution produces.
   *
   * @return array
   *   The response keys with their empty values.
   */
  protected function responseSkeleton(): array {
    return [
      'success' => FALSE,
      'message' => '',
      'tool_id' => NULL,
    ];
  }

  /**
   * Returns a context value or its execution-time default.
   */
  protected function value(string $name, mixed $default = NULL): mixed {
    return array_key_exists($name, $this->values) ? $this->values[$name] : $default;
  }

  /**
   * Returns a context value as a string.
   *
   * Every value reaching these plugins comes from a provider response, so the
   * wrong type is untrusted input and not a programming error: casting one
   * under strict_types raises a TypeError, which is an \Error and escapes the
   * catch around execution instead of being reported to the caller. A
   * present-but-NULL value is treated as absent for the same reason — a
   * provider, or the AI module seeding declared-but-absent properties, must not
   * be able to shadow a configured value with NULL.
   *
   * @param string $name
   *   The context value name.
   * @param string|null $default
   *   The value to use when none was supplied.
   *
   * @return string|null
   *   The supplied string, or the default.
   *
   * @throws \InvalidArgumentException
   *   When a value was supplied but is not a string.
   */
  protected function stringValue(string $name, ?string $default = NULL): ?string {
    $value = $this->value($name);
    if ($value === NULL) {
      return $default;
    }
    if (!is_string($value)) {
      throw new \InvalidArgumentException(sprintf(
        'The %s value must be a string, %s given.',
        $name,
        get_debug_type($value),
      ));
    }
    return $value;
  }

  /**
   * Returns a context value as an integer.
   *
   * The same reasoning as stringValue() applies: a present-but-NULL value is
   * treated as absent, and a value of the wrong type is reported to the caller
   * instead of being coerced into a misleading argument error (an array cast
   * to int is 1; a word cast to int is 0). Two spellings providers use for
   * whole numbers are accepted as well: a numeric string ("10") and a float
   * without a fractional part (10.0, which JSON decoders produce for "10.0").
   * A float with a fractional part is still the wrong type.
   *
   * @param string $name
   *   The context value name.
   * @param int $default
   *   The value to use when none was supplied.
   *
   * @return int
   *   The supplied integer, or the default.
   *
   * @throws \InvalidArgumentException
   *   When a value was supplied but is not an integer.
   */
  protected function intValue(string $name, int $default): int {
    $value = $this->value($name);
    if ($value === NULL) {
      return $default;
    }
    if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
      $value = (int) $value;
    }
    elseif (is_float($value) && is_finite($value) && floor($value) === $value && $value >= PHP_INT_MIN && $value <= PHP_INT_MAX) {
      $value = (int) $value;
    }
    if (!is_int($value)) {
      throw new \InvalidArgumentException(sprintf(
        'The %s value must be an integer, %s given.',
        $name,
        get_debug_type($value),
      ));
    }
    return $value;
  }

  /**
   * Resolves the selected tool ID from context, overrides, or configuration.
   *
   * A context definition override's default value covers agents pinning the
   * call to one tool (force_value, typically combined with hiding the property
   * from the model): it wins over static configuration but not over an
   * explicitly supplied context value — a supplied value contradicting a
   * FixedValue override is rejected by validateContexts() instead. An empty
   * or NULL supplied value counts as absent so it cannot shadow a pinned tool.
   *
   * @throws \InvalidArgumentException
   *   When no tool ID can be resolved.
   */
  protected function getSelectedToolId(): string {
    $override_default = isset($this->contextDefinitionOverrides['tool_id'])
      ? $this->contextDefinitionOverrides['tool_id']->getDefaultValue()
      : NULL;
    $tool_id = (string) (($this->stringValue('tool_id') ?: NULL)
      ?? $override_default
      ?? $this->configuration['tool_id']
      ?? '');
    if ($tool_id === '') {
      throw new \InvalidArgumentException('A tool_id is required.');
    }
    return $tool_id;
  }

  /**
   * Returns the JSON Schema for this fixed function's parameters.
   */
  abstract protected function getParameterSchema(): array;

}
