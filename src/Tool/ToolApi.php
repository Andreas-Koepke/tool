<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Exception\InputException;
use Drupal\tool\Exception\RequirementsException;
use Drupal\tool\FailureCategory;
use Drupal\tool\Handle\HandleExceptionInterface;
use Drupal\tool\Normalizer\ToolDefinitionSerializer;

/**
 * Provides discovery, planning, and execution operations for Tool plugins.
 *
 * Invokers such as AI Agents and MCP expose a small, stable interface while
 * this service keeps the Tool plugin details and execution lifecycle in one
 * reusable place.
 */
final class ToolApi {

  /**
   * Constructs the Tool API service.
   */
  public function __construct(
    private readonly ToolManager $toolManager,
    private readonly ToolDefinitionSerializer $definitionSerializer,
    private readonly LoggerChannelInterface $logger,
  ) {
  }

  /**
   * Discovers tools matching a keyword query.
   *
   * @param string $keywords
   *   Space-separated search terms.
   * @param string $match
   *   Either "or" or "and".
   * @param string|null $operation
   *   An optional ToolOperation value.
   * @param int $limit
   *   The maximum number of results, from 1 to 50.
   *
   * @return array
   *   A structured discovery response.
   */
  public function discover(string $keywords, string $match = 'or', ?string $operation = NULL, int $limit = 10): array {
    $terms = preg_split('/\s+/', mb_strtolower(trim($keywords)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if ($terms === []) {
      throw new \InvalidArgumentException('At least one search keyword is required.');
    }

    $match = mb_strtolower($match);
    if (!in_array($match, ['and', 'or'], TRUE)) {
      throw new \InvalidArgumentException('Match must be either "and" or "or".');
    }
    if ($limit < 1 || $limit > 50) {
      throw new \InvalidArgumentException('Limit must be between 1 and 50.');
    }

    $operation_filter = NULL;
    if ($operation !== NULL && $operation !== '') {
      $operation_filter = ToolOperation::tryFrom(mb_strtolower($operation));
      if ($operation_filter === NULL) {
        throw new \InvalidArgumentException('Invalid operation. Valid values are: ' . implode(', ', array_column(ToolOperation::cases(), 'value')) . '.');
      }
    }

    $matches = [];
    foreach ($this->toolManager->getDefinitions() as $plugin_id => $definition) {
      assert($definition instanceof ToolDefinition);
      if ($operation_filter !== NULL && $definition->getOperation() !== $operation_filter) {
        continue;
      }
      $searchable = mb_strtolower(implode(' ', [
        $plugin_id,
        (string) $definition->getLabel(),
        (string) $definition->getDescription(),
      ]));
      $term_matches = array_map(
        static fn(string $term): bool => str_contains($searchable, $term),
        $terms,
      );
      $is_match = $match === 'and'
        ? !in_array(FALSE, $term_matches, TRUE)
        : in_array(TRUE, $term_matches, TRUE);
      if (!$is_match) {
        continue;
      }
      try {
        $this->toolManager->createInstance($plugin_id)->checkRequirements();
      }
      catch (RequirementsException) {
        // Discovery only advertises tools that are configured for use. The
        // requirements hook is explicitly a configuration-time signal.
        continue;
      }
      catch (\Throwable $throwable) {
        // A tool that cannot even report its requirements — a missing plugin
        // dependency, a readiness check probing an unreachable backend — is no
        // more usable than one with unmet requirements, so it is excluded on
        // the same grounds. Crucially, one broken tool on the site must not
        // take every healthy match with it and leave the caller believing no
        // tool exists. Unlike unmet requirements this is not an expected
        // condition, so the site owner is told which tool is broken and why.
        $this->logger->warning('Tool "@tool_id" was excluded from discovery because its requirements check failed unexpectedly: @type: @message', [
          '@tool_id' => $plugin_id,
          '@type' => $throwable::class,
          '@message' => $throwable->getMessage(),
        ]);
        continue;
      }
      $matches[$plugin_id] = $definition;
    }

    uasort($matches, static fn(ToolDefinition $a, ToolDefinition $b): int => strnatcasecmp((string) $a->getLabel(), (string) $b->getLabel()));
    $matches = array_slice($matches, 0, $limit, TRUE);
    $tools = [];
    foreach ($matches as $plugin_id => $definition) {
      $tools[] = $this->summarizeDefinition($plugin_id, $definition);
    }

    $message = sprintf('Found %d matching tool(s).', count($tools));
    if ($tools === []) {
      // Callers are typically language models; an empty result needs a next
      // step or they conclude no tool exists after a single unlucky query.
      $message .= ' Matching is substring-based, so retry with shorter word stems, broader terms, or synonyms.';
    }

    return [
      'success' => TRUE,
      'message' => $message,
      'tool_id' => NULL,
      'tools' => $tools,
    ];
  }

  /**
   * Plans a tool call and returns its current invoker-aware schemas.
   *
   * Known inputs are applied before serialization so dependent definitions
   * can be refined by InputDefinitionRefinerInterface implementations.
   *
   * @param string $tool_id
   *   The Tool plugin ID.
   * @param array $known_inputs
   *   Inputs already chosen by the caller, keyed by input name.
   * @param string|\Drupal\tool\Tool\Invoker|null $invoker
   *   (optional) The invoker identifier, or an Invoker that also declares
   *   what the caller needs from Tool API (for example entities as handles).
   *
   * @return array
   *   A structured planning response.
   */
  public function plan(string $tool_id, array $known_inputs = [], string|Invoker|null $invoker = NULL): array {
    $tool = $this->createInstance($tool_id, $invoker);
    $definition = $tool->getPluginDefinition();
    assert($definition instanceof ToolDefinition);

    try {
      $this->applyArguments($tool, $known_inputs);
    }
    catch (\Throwable $throwable) {
      // Rejected known inputs must not leave the caller without a schema to
      // correct against, so fall back to the unrefined schema of a fresh
      // instance (the failed instance may hold partially refined state).
      return $this->planFailure($tool_id, $definition, $throwable, $this->toolManager->createInstance($tool_id, [], $invoker));
    }

    try {
      $tool->checkRequirements();
    }
    catch (\Throwable $throwable) {
      // The known inputs were accepted, so whatever refinement they produced
      // is still the schema the caller needs; only the separate requirements
      // check failed. Re-planning from a fresh instance here would silently
      // hand back a less specific schema than the one already computed.
      return $this->planFailure($tool_id, $definition, $throwable, $tool);
    }

    return [
      'success' => TRUE,
      'message' => sprintf('Input and output schemas for tool "%s".', $tool_id),
      'tool_id' => $tool_id,
      'tool' => $this->summarizeDefinition($tool_id, $definition),
      'input_schema' => $this->definitionSerializer->normalizeInputSchema($tool),
      'output_schema' => $this->normalizeOutputSchema($tool),
    ];
  }

  /**
   * Creates a Tool plugin instance for an invoker.
   *
   * @param string $tool_id
   *   The Tool plugin ID.
   * @param string|\Drupal\tool\Tool\Invoker|null $invoker
   *   (optional) The invoker identifier, or an Invoker that also declares
   *   what the caller needs from Tool API. Connectors whose values cross a
   *   serialization boundary should pass an Invoker with
   *   InvokerCapability::EntitiesAsHandles so entities travel as handles.
   *
   * @return \Drupal\tool\Tool\ToolInterface
   *   The tool instance.
   *
   * @throws \InvalidArgumentException
   *   If no Tool plugin with that ID exists.
   */
  public function createInstance(string $tool_id, string|Invoker|null $invoker = NULL): ToolInterface {
    if (!$this->toolManager->hasDefinition($tool_id)) {
      throw new \InvalidArgumentException(sprintf('Tool "%s" was not found.', $tool_id));
    }
    return $this->toolManager->createInstance($tool_id, [], $invoker);
  }

  /**
   * Executes an instantiated Tool plugin with supplied arguments.
   *
   * Arguments are applied, validated, and access-checked before the tool
   * runs, and every failure is reported as a structured response rather than
   * an exception. A failure detected here, before the tool's own execute()
   * produced a result, is categorized by this method
   * (\Drupal\tool\FailureCategory); a failure produced by the tool already
   * carries its category on the result. The category decides whether the
   * input schema is attached: only a failure that different arguments could
   * fix (invalid or unknown inputs, values that cannot be stored, bad
   * handles) includes it, so
   * an access denial or a runtime error does not invite a wasted retry
   * (#3582993).
   *
   * @param \Drupal\tool\Tool\ToolInterface $tool
   *   The tool instance, typically from createInstance().
   * @param array $arguments
   *   Input values keyed by input name.
   *
   * @return array
   *   A structured execution response with success, message, tool_id, and
   *   outputs keys, plus input_schema when a corrected retry could succeed.
   */
  public function execute(ToolInterface $tool, array $arguments): array {
    $tool_id = $tool->getPluginId();
    try {
      $this->applyArguments($tool, $arguments);

      // Validate explicitly before the access check: access() fails closed
      // with a generic reason on invalid input, but the caller needs the
      // violation detail, and "access denied" would wrongly tell it to give
      // up rather than correct its arguments.
      $violations = $tool->validateInputs();
      if ($violations->count() > 0) {
        return $this->failure($tool, 'Tool plugin execution failed: ' . $violations, FailureCategory::Input);
      }

      $access = $tool->access(NULL, TRUE);
      if (!$access->isAllowed()) {
        $reason = $access instanceof AccessResultReasonInterface ? $access->getReason() : NULL;
        $message = $reason
          ? 'Tool plugin access denied: ' . $reason
          : 'Tool plugin access denied.';
        return $this->failure($tool, $message, FailureCategory::Access);
      }

      $tool->execute();
      // Materialize transformed output during execution so handle write-back
      // is available to later calls in the same batch.
      $result = $tool->getFormattedResult();
      $message = (string) $result->getMessage();
      if ($result->getHints() !== []) {
        $message .= "\n" . implode("\n", $result->getHints());
      }

      $response = [
        'success' => $result->isSuccess(),
        'message' => $message,
        'tool_id' => $tool_id,
        'outputs' => $result->getContextValues(),
      ];
      if (!$result->isSuccess() && $result->getFailureCategory()?->isCorrectable()) {
        // A soft failure is the tool's own feedback to the caller; decorating
        // it with a schema must not be able to throw away the message, hints,
        // and diagnostic outputs it is decorating.
        $response['input_schema'] = $this->normalizeInputSchemaSafely($tool);
      }
      return $response;
    }
    catch (\InvalidArgumentException | InputException | HandleExceptionInterface $throwable) {
      // Unknown inputs (applyArguments()), values that cannot be stored at
      // all (a scalar for a map input), and malformed, missing, or wrong-type
      // entity handles are all the caller's arguments to fix.
      return $this->failure($tool, 'Tool plugin execution failed: ' . $throwable->getMessage(), FailureCategory::Input);
    }
    catch (\Throwable $throwable) {
      // ToolBase::execute() never rethrows, so anything else caught here comes
      // from this service's own pipeline (for example an output transform in
      // getFormattedResult()); reshaping the arguments cannot fix it.
      return $this->failure($tool, 'Tool plugin execution failed: ' . $throwable->getMessage(), FailureCategory::Runtime);
    }
  }

  /**
   * Applies supplied arguments to a Tool plugin.
   */
  private function applyArguments(ToolInterface $tool, array $arguments): void {
    // Unescape before the unknown-input check so escaped top-level names
    // ('field__colon__tags') resolve to their declared definitions instead of
    // being rejected as unknown.
    $arguments = $this->unescapePropertyKeys($arguments);
    $definitions = $tool->getInputDefinitions();
    $unknown = array_diff(array_keys($arguments), array_keys($definitions));
    if ($unknown !== []) {
      throw new \InvalidArgumentException('Unknown tool input(s): ' . implode(', ', $unknown) . '.');
    }
    foreach ($arguments as $name => $value) {
      $tool->setInputValue($name, $value);
    }
  }

  /**
   * Returns a structured failure and seeds the Tool result if necessary.
   *
   * @param \Drupal\tool\Tool\ToolInterface $tool
   *   The tool that failed.
   * @param string $message
   *   The failure message.
   * @param \Drupal\tool\FailureCategory $category
   *   Why it failed; also recorded on the seeded result so callers reading
   *   the tool directly see the same classification. Controls whether the
   *   input schema is attached.
   *
   * @return array
   *   A structured execution failure response.
   */
  private function failure(ToolInterface $tool, string $message, FailureCategory $category): array {
    if (!$tool->hasResult()) {
      $tool->setFailureResult(new TranslatableMarkup('@message', ['@message' => $message]), $category);
    }
    $response = [
      'success' => FALSE,
      'message' => $message,
      'tool_id' => $tool->getPluginId(),
      'outputs' => [],
    ];
    if ($category->isCorrectable()) {
      $response['input_schema'] = $this->normalizeInputSchemaSafely($tool);
    }
    return $response;
  }

  /**
   * Builds the structured response for a failed planning attempt.
   *
   * @param string $tool_id
   *   The planned tool ID.
   * @param \Drupal\tool\Tool\ToolDefinition $definition
   *   The planned tool's plugin definition.
   * @param \Throwable $throwable
   *   The failure to report.
   * @param \Drupal\tool\Tool\ToolInterface $tool
   *   The instance whose schemas describe the state the caller should correct
   *   against.
   *
   * @return array
   *   A structured planning failure response.
   */
  private function planFailure(string $tool_id, ToolDefinition $definition, \Throwable $throwable, ToolInterface $tool): array {
    return [
      'success' => FALSE,
      'message' => 'Tool planning failed: ' . $throwable->getMessage(),
      'tool_id' => $tool_id,
      'tool' => $this->summarizeDefinition($tool_id, $definition),
      'input_schema' => $this->normalizeInputSchemaSafely($tool),
      'output_schema' => $this->normalizeOutputSchemaSafely($tool),
    ];
  }

  /**
   * Normalizes an input schema without letting normalization mask a failure.
   *
   * The schema in a failure response is a best-effort self-correction hint;
   * failure reporting must not depend on the serializer being available or
   * schema normalization succeeding (this is also called from catch blocks,
   * where a second throw would escape the caller's error handling entirely).
   */
  private function normalizeInputSchemaSafely(ToolInterface $tool): ?array {
    try {
      return $this->definitionSerializer->normalizeInputSchema($tool);
    }
    catch (\Throwable) {
      return NULL;
    }
  }

  /**
   * Normalizes an output schema without letting normalization mask a failure.
   *
   * @see \Drupal\tool\Tool\ToolApi::normalizeInputSchemaSafely()
   */
  private function normalizeOutputSchemaSafely(ToolInterface $tool): ?array {
    try {
      return $this->normalizeOutputSchema($tool);
    }
    catch (\Throwable) {
      return NULL;
    }
  }

  /**
   * Builds a JSON Schema object for Tool outputs.
   */
  private function normalizeOutputSchema(ToolInterface $tool): array {
    $schema = [
      'type' => 'object',
      'properties' => $this->definitionSerializer->normalizeOutputDefinitions($tool) ?: new \ArrayObject(),
      'additionalProperties' => FALSE,
    ];
    foreach ($tool->getOutputDefinitions() as $name => $definition) {
      if ($definition->isRequired()) {
        $schema['required'][] = $name;
      }
    }
    return $schema;
  }

  /**
   * Builds compact discovery metadata for a Tool definition.
   */
  private function summarizeDefinition(string $plugin_id, ToolDefinition $definition): array {
    return [
      'id' => $plugin_id,
      'label' => (string) $definition->getLabel(),
      'description' => (string) $definition->getDescription(),
      'operation' => $definition->getOperation()->value,
      'destructive' => $definition->isDestructive(),
      'provider' => $definition->getProvider(),
    ];
  }

  /**
   * Recursively unescapes property names altered for AI providers.
   */
  private function unescapePropertyKeys(mixed $value): mixed {
    if (!is_array($value)) {
      return $value;
    }
    $unescaped = [];
    foreach ($value as $key => $item) {
      $key = is_string($key) ? str_replace('__colon__', ':', $key) : $key;
      $unescaped[$key] = $this->unescapePropertyKeys($item);
    }
    return $unescaped;
  }

}
