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
   * Values supplied by the AI function-call response.
   *
   * @var array<string, mixed>
   */
  protected array $values = [];

  /**
   * The latest structured response.
   */
  protected array $response = [
    'success' => FALSE,
    'message' => 'Tool function has not executed yet.',
    'tool_id' => NULL,
  ];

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
    $this->response = $output + [
      'success' => FALSE,
      'message' => '',
      'tool_id' => NULL,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getReadableOutput(): string {
    if ($this->stringOutput !== '') {
      return $this->stringOutput;
    }
    $encoded = json_encode($this->response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return $encoded === FALSE ? (string) ($this->response['message'] ?? '') : $encoded;
  }

  /**
   * Prepares state for a fresh execution.
   */
  protected function resetResponse(): void {
    $this->stringOutput = '';
  }

  /**
   * Returns a context value or its execution-time default.
   */
  protected function value(string $name, mixed $default = NULL): mixed {
    return array_key_exists($name, $this->values) ? $this->values[$name] : $default;
  }

  /**
   * Returns the JSON Schema for this fixed function's parameters.
   */
  abstract protected function getParameterSchema(): array;

}
