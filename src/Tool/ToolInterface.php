<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Plugin\PluginWithFormsInterface;
use Drupal\Core\Session\AccountInterface;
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
   * Checks whether the tool has produced an execution result.
   *
   * Unlike getResult(), this never throws, so callers can test for the
   * not-yet-executed state without exception-based control flow.
   *
   * @return bool
   *   TRUE if execute() has been called and a result is available.
   */
  public function hasResult(): bool;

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

}
