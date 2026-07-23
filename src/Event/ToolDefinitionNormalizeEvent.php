<?php

declare(strict_types=1);

namespace Drupal\tool\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\tool\Tool\ToolDefinitionNormalizeDirection;

/**
 * Event dispatched during normalization of a tool definition.
 *
 * This event fires for each definition node as the normalizer walks the
 * definition tree. Subscribers can replace definitions at any depth based
 * on the invoker and tool context.
 *
 * For example, a subscriber can swap an entity:user definition for a
 * string/email definition when the invoker is an AI agent, because the
 * corresponding ToolInputTransformEvent subscriber will upcast the email
 * to an entity at runtime.
 */
final class ToolDefinitionNormalizeEvent extends Event {

  /**
   * Constructs a ToolDefinitionNormalizeEvent.
   *
   * @param \Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   The definition being normalized.
   * @param string $name
   *   The name/key of this definition within its parent context.
   * @param string $toolId
   *   The tool plugin ID.
   * @param \Drupal\tool\Tool\ToolDefinitionNormalizeDirection $direction
   *   Whether this is an input or output definition.
   * @param string|null $invoker
   *   The invoker identifier, or NULL if no invoker context is set.
   */
  public function __construct(
    protected ContextDefinitionInterface $definition,
    protected readonly string $name,
    protected readonly string $toolId,
    protected readonly ToolDefinitionNormalizeDirection $direction,
    protected readonly ?string $invoker = NULL,
  ) {
  }

  /**
   * Gets the definition being normalized.
   *
   * @return \Drupal\Core\Plugin\Context\ContextDefinitionInterface
   *   The current definition (possibly transformed by a prior subscriber).
   */
  public function getDefinition(): ContextDefinitionInterface {
    return $this->definition;
  }

  /**
   * Sets the definition.
   *
   * Subscribers can use this to replace the definition with a version
   * appropriate for the invoker's schema representation.
   *
   * @param \Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   The new definition.
   *
   * @return $this
   */
  public function setDefinition(ContextDefinitionInterface $definition): static {
    $this->definition = $definition;
    return $this;
  }

  /**
   * Gets the name/key of this definition.
   *
   * @return string
   *   The name of the definition within its parent context.
   */
  public function getName(): string {
    return $this->name;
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
   * Gets the direction (input or output).
   *
   * @return \Drupal\tool\Tool\ToolDefinitionNormalizeDirection
   *   The direction enum value.
   */
  public function getDirection(): ToolDefinitionNormalizeDirection {
    return $this->direction;
  }

  /**
   * Gets the invoker identifier.
   *
   * @return string|null
   *   The invoker identifier, or NULL if no invoker context is set.
   */
  public function getInvoker(): ?string {
    return $this->invoker;
  }

}
