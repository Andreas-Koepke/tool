<?php

declare(strict_types=1);

namespace Drupal\tool\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\tool\Tool\ToolInterface;

/**
 * Event dispatched per output value when formatted results are requested.
 *
 * Subscribers can use this event to transform individual output values based
 * on the invoker identity. For example, downcasting a Drupal entity to a
 * token representation for an AI agent.
 */
final class ToolOutputTransformEvent extends Event {

  /**
   * Constructs a ToolOutputTransformEvent.
   *
   * @param string $outputName
   *   The name of the output being transformed.
   * @param mixed $value
   *   The output value being transformed.
   * @param \Drupal\tool\Tool\ToolInterface $tool
   *   The tool instance that produced the output.
   * @param string|null $invoker
   *   The invoker identifier, or NULL if no invoker is set.
   */
  public function __construct(
    protected readonly string $outputName,
    protected mixed $value,
    protected readonly ToolInterface $tool,
    protected readonly ?string $invoker = NULL,
  ) {
  }

  /**
   * Gets the output name.
   *
   * @return string
   *   The name of the output being transformed.
   */
  public function getOutputName(): string {
    return $this->outputName;
  }

  /**
   * Gets the output value.
   *
   * @return mixed
   *   The current output value (possibly transformed by a prior subscriber).
   */
  public function getValue(): mixed {
    return $this->value;
  }

  /**
   * Sets the output value.
   *
   * Subscribers can use this to replace the value with a transformed version.
   *
   * @param mixed $value
   *   The new value.
   *
   * @return $this
   */
  public function setValue(mixed $value): static {
    $this->value = $value;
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
