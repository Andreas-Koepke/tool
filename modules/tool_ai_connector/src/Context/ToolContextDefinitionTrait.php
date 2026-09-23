<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Context;

use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\tool\TypedData\EffectiveDataDefinition;

/**
 * Carries the tool definition a context definition was adapted from.
 *
 * @see \Drupal\tool_ai_connector\Context\ToolContextDefinitionInterface
 */
trait ToolContextDefinitionTrait {

  /**
   * The tool definition this context definition was adapted from.
   */
  protected DataDefinitionInterface $toolDefinition;

  /**
   * {@inheritdoc}
   */
  public function getToolDefinition(): DataDefinitionInterface {
    return $this->toolDefinition;
  }

  /**
   * {@inheritdoc}
   *
   * Derived from the wrapped tool definition rather than rebuilt from this
   * adapter's flat copy, so typed data created from a context minted on
   * this definition keeps map properties and entity typing.
   */
  public function getDataDefinition() {
    return EffectiveDataDefinition::createFrom($this->toolDefinition);
  }

  /**
   * Sets the tool definition this context definition was adapted from.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The original tool input definition.
   *
   * @return $this
   *   The current instance.
   *
   * @internal
   *   Written by ToolContextDefinition::fromToolDefinition() only.
   */
  public function setToolDefinition(DataDefinitionInterface $definition): static {
    $this->toolDefinition = $definition;
    return $this;
  }

}
