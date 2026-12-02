<?php

declare(strict_types=1);

namespace Drupal\tool\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\Session\AccountInterface;
use Drupal\tool\Tool\Invoker;

/**
 * Event dispatched when ToolRunner::run() starts a tool call.
 *
 * Dispatched before the permission check, so denied calls are seen too. A
 * ToolCallFinishedEvent with the same call ID follows on every exit.
 */
final class ToolCallStartedEvent extends Event {

  /**
   * Constructs a ToolCallStartedEvent.
   *
   * @param string $callId
   *   The call ID, new for each run() call.
   * @param string $toolId
   *   The tool plugin ID.
   * @param array $values
   *   The input values as the caller passed them, keyed by input name.
   * @param \Drupal\tool\Tool\Invoker $invoker
   *   The invoker.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account access is checked for.
   * @param array $context
   *   The caller's context for this call, as passed to ToolRunner::run().
   */
  public function __construct(
    protected readonly string $callId,
    protected readonly string $toolId,
    protected readonly array $values,
    protected readonly Invoker $invoker,
    protected readonly AccountInterface $account,
    protected readonly array $context = [],
  ) {
  }

  /**
   * Gets the call ID.
   *
   * @return string
   *   The call ID, shared with the finished event of the same call.
   */
  public function getCallId(): string {
    return $this->callId;
  }

  /**
   * Gets the tool plugin ID.
   *
   * @return string
   *   The tool plugin ID.
   */
  public function getToolId(): string {
    return $this->toolId;
  }

  /**
   * Gets the input values as the caller passed them.
   *
   * @return array
   *   The input values, keyed by input name.
   */
  public function getValues(): array {
    return $this->values;
  }

  /**
   * Gets the invoker.
   *
   * @return \Drupal\tool\Tool\Invoker
   *   The invoker.
   */
  public function getInvoker(): Invoker {
    return $this->invoker;
  }

  /**
   * Gets the account access is checked for.
   *
   * @return \Drupal\Core\Session\AccountInterface
   *   The account.
   */
  public function getAccount(): AccountInterface {
    return $this->account;
  }

  /**
   * Gets the caller's context for this call.
   *
   * @return array
   *   The context as the caller passed it to ToolRunner::run(), by
   *   convention keyed by the caller's module name; empty when the caller
   *   passed none.
   */
  public function getContext(): array {
    return $this->context;
  }

}
