<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Plugin\PluginWithFormsInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ExecutableResultInterface;
use Drupal\tool\FormattedExecutableResult;
use Drupal\tool\TypedInputsInterface;
use Drupal\tool\TypedOutputsInterface;

/**
 * Interface for tool plugins.
 */
interface ToolInterface extends ExecutableResultInterface, TypedInputsInterface, TypedOutputsInterface, CacheableDependencyInterface, PluginWithFormsInterface {

  /**
   * Sets the invoker for this tool.
   *
   * An invoker represents the context in which a tool is being called (e.g.,
   * an AI Agent, MCP server, or deterministic caller). The invoker identity
   * is carried on pre/post-invocation events, allowing external modules to
   * subscribe and conditionally apply input/output transformations.
   *
   * @param string $invoker
   *   The invoker identifier (e.g., AiAgentsInvoker::ID).
   *
   * @return $this
   */
  public function setInvoker(string $invoker): static;

  /**
   * Gets the invoker for this tool.
   *
   * @return string|null
   *   The invoker identifier, or NULL if no invoker has been set.
   */
  public function getInvoker(): ?string;

  /**
   * Checks whether an invoker has been set.
   *
   * @return bool
   *   TRUE if an invoker is set, FALSE otherwise.
   */
  public function hasInvoker(): bool;

  /**
   * Gets the formatted result, transformed for the invoker.
   *
   * This method applies output transformations based on the invoker identity:
   * 1. Per-output-value transforms (e.g., entity to token).
   * 2. Full result transforms (e.g., encoding/reducing for LLMs).
   *
   * Use getResult() to access the raw, untransformed result.
   *
   * @return \Drupal\tool\FormattedExecutableResult
   *   The transformed result ready for the invoker.
   */
  public function getFormattedResult(): FormattedExecutableResult;

  /**
   * Checks whether a result is available.
   *
   * Unlike getResult(), this never throws, so callers can test for the
   * no-result state without exception-based control flow. A result exists
   * after execute() has run, or after setFailureResult() has recorded a
   * failure without execution — use hasExecuted() to distinguish the two.
   *
   * @return bool
   *   TRUE if a result is available.
   */
  public function hasResult(): bool;

  /**
   * Checks whether execute() has been called on this instance.
   *
   * A tool can have a result without having executed (via
   * setFailureResult()); this reports actual execution, so consumers such
   * as retry logic or telemetry can tell the difference.
   *
   * @return bool
   *   TRUE if execute() has been called.
   */
  public function hasExecuted(): bool;

  /**
   * Records a failure result without executing the tool.
   *
   * For invokers whose input stage fails before execute() can be called
   * (invalid input, access denial), so consumers reading the result always
   * receive the failure rather than a BadMethodCallException.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $message
   *   The failure message.
   *
   * @return static
   *   The tool instance.
   *
   * @throws \LogicException
   *   If the tool already has a result.
   */
  public function setFailureResult(TranslatableMarkup $message): static;

  /**
   * Checks that requirements for this tool are met.
   *
   * Override this method to verify static prerequisites such as API keys or
   * Drupal configuration values being present. This is not intended to
   * validate runtime state (e.g. stale credentials, network availability).
   *
   * @throws \Drupal\tool\Exception\RequirementsException
   *   Thrown when a required configuration dependency is absent, with a
   *   message describing what is missing.
   */
  public function checkRequirements(): void;

  /**
   * Checks access for the tool.
   *
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The account to check access for. If NULL, current user should be used.
   * @param bool $return_as_object
   *   Whether to return the access result as an object.
   *
   * @return bool|\Drupal\Core\Access\AccessResultInterface
   *   The Result.
   */
  public function access(?AccountInterface $account = NULL, bool $return_as_object = FALSE): bool|AccessResultInterface;

  /**
   * Gets extended help text for the tool.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|null
   *   Extended help text providing verbose documentation, or NULL if not set.
   */
  public static function getHelp(): ?TranslatableMarkup;

}
