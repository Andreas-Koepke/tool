<?php

declare(strict_types=1);

namespace Drupal\tool\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolInterface;

/**
 * Event dispatched after individual output transforms when formatted results
 * are requested.
 *
 * Subscribers can use this event to transform the entire result based on the
 * invoker identity. For example, encoding the full result for reduced token
 * count when the invoker is an LLM.
 */
final class ToolResultTransformEvent extends Event {

  /**
   * Constructs a ToolResultTransformEvent.
   *
   * @param \Drupal\tool\ExecutableResult $result
   *   The result after individual output value transforms have been applied.
   * @param \Drupal\tool\Tool\ToolInterface $tool
   *   The tool instance that was executed.
   * @param string|null $invoker
   *   The invoker identifier, or NULL if no invoker is set.
   */
  public function __construct(
    protected ExecutableResult $result,
    protected readonly ToolInterface $tool,
    protected readonly ?string $invoker = NULL,
  ) {
  }

  /**
   * Gets the execution result.
   *
   * @return \Drupal\tool\ExecutableResult
   *   The result of the tool execution.
   */
  public function getResult(): ExecutableResult {
    return $this->result;
  }

  /**
   * Sets the execution result.
   *
   * Subscribers can use this to replace the result with a transformed version.
   *
   * @param \Drupal\tool\ExecutableResult $result
   *   The new result.
   *
   * @return $this
   */
  public function setResult(ExecutableResult $result): static {
    $this->result = $result;
    return $this;
  }

  /**
   * Gets the tool instance.
   *
   * @return \Drupal\tool\Tool\ToolInterface
   *   The tool instance.
   */
  public function getTool(): ToolInterface {
    return $this->tool;
  }

  /**
   * Gets the invoker identifier.
   *
   * @return string|null
   *   The invoker identifier, or NULL if no invoker is set.
   */
  public function getInvoker(): ?string {
    return $this->invoker;
  }

}
