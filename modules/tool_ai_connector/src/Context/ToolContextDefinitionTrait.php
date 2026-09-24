<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Context;

use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\OutputDefinitionInterface;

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
   * Derived from toToolDefinition() rather than from this adapter's flat
   * copy, so typed data created from a context minted on this definition
   * keeps map properties and entity typing while reflecting every
   * supported mutation made to the adapter.
   */
  public function getDataDefinition() {
    return EffectiveDataDefinition::createFrom($this->toToolDefinition());
  }

  /**
   * {@inheritdoc}
   */
  public function toToolDefinition(): DataDefinitionInterface {
    if ($this->getDataType() !== $this->toolDefinition->getDataType()) {
      throw new \LogicException(sprintf(
        "The data type of an adapted context definition cannot be changed: the adapter was changed to '%s' but wraps a '%s' definition.",
        $this->getDataType(),
        $this->toolDefinition->getDataType(),
      ));
    }
    $definition = clone $this->toolDefinition;
    // Every core definition class is a DataDefinition; the interface has
    // no setters.
    assert($definition instanceof DataDefinition);
    $definition->setLabel($this->getLabel())
      ->setDescription($this->getDescription())
      ->setRequired($this->isRequired());
    // Replace rather than merge, so a constraint removed from the adapter
    // is removed from the result.
    $definition->setConstraints($this->getConstraints());
    if ($definition instanceof InputDefinitionInterface || $definition instanceof OutputDefinitionInterface) {
      $definition->setMultiple($this->isMultiple());
      $definition->setDefaultValue($this->getDefaultValue());
    }
    return $definition;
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
