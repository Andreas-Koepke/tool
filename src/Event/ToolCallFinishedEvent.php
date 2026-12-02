<?php

declare(strict_types=1);

namespace Drupal\tool\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\Session\AccountInterface;
use Drupal\tool\Tool\Invoker;
use Drupal\tool\Tool\ToolInvocation;

/**
 * Event dispatched on every exit from ToolRunner::run().
 *
 * Dispatched after the account switch-back. It carries either the returned
 * invocation or the throwable run() let through. A call denied before the
 * tool was instantiated has an invocation without a tool or resolved inputs.
 */
final class ToolCallFinishedEvent extends Event {

  /**
   * Constructs a ToolCallFinishedEvent.
   *
   * @param string $callId
   *   The call ID of the matching ToolCallStartedEvent.
   * @param string $toolId
   *   The tool plugin ID.
   * @param \Drupal\tool\Tool\Invoker $invoker
   *   The invoker.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account access was checked for.
   * @param \Drupal\tool\Tool\ToolInvocation|null $invocation
   *   The returned invocation, or NULL when run() threw.
   * @param \Throwable|null $throwable
   *   The throwable, or NULL when run() returned.
   * @param array $context
   *   The caller's context for this call, as passed to ToolRunner::run().
   */
  public function __construct(
    protected readonly string $callId,
    protected readonly string $toolId,
    protected readonly Invoker $invoker,
    protected readonly AccountInterface $account,
    protected readonly ?ToolInvocation $invocation,
    protected readonly ?\Throwable $throwable,
    protected readonly array $context = [],
  ) {
  }

  /**
   * Gets the call ID.
   *
   * @return string
   *   The call ID, shared with the started event of the same call.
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
   * Gets the invoker.
   *
   * @return \Drupal\tool\Tool\Invoker
   *   The invoker.
   */
  public function getInvoker(): Invoker {
    return $this->invoker;
  }

  /**
   * Gets the account access was checked for.
   *
   * @return \Drupal\Core\Session\AccountInterface
   *   The account.
   */
  public function getAccount(): AccountInterface {
    return $this->account;
  }

  /**
   * Gets the returned invocation.
   *
   * @return \Drupal\tool\Tool\ToolInvocation|null
   *   The invocation, or NULL when run() threw.
   */
  public function getInvocation(): ?ToolInvocation {
    return $this->invocation;
  }

  /**
   * Gets the throwable run() let through.
   *
   * @return \Throwable|null
   *   The throwable, or NULL when run() returned.
   */
  public function getThrowable(): ?\Throwable {
    return $this->throwable;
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
