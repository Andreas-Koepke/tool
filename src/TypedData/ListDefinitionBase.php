<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinition;

/**
 * Base class of the list definition family.
 *
 * Extended by ListInputDefinition and ListOutputDefinition. Carries an
 * item definition that survives cloning; each family falls back to an
 * "any" item of its own kind when none was declared.
 */
abstract class ListDefinitionBase extends ListDataDefinition {
  use ToolDataDefinitionTrait;

  /**
   * Ensures the item definition is not shared by cloned definitions.
   *
   * ListDataDefinition::__clone() clones unconditionally and would fail on a
   * list declared without an item definition.
   */
  public function __clone() {
    if (isset($this->itemDefinition)) {
      $this->itemDefinition = clone $this->itemDefinition;
    }
  }

  /**
   * Sets the item definition.
   *
   * The parameter matches the typed-data parent's type, as PHP requires of
   * an override; the family boundary is enforced at runtime instead.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The item definition.
   *
   * @return $this
   */
  public function setItemDefinition(DataDefinitionInterface $definition): static {
    if (!$definition instanceof InputDefinitionInterface && !$definition instanceof OutputDefinitionInterface) {
      throw new \InvalidArgumentException('The item definition must be an input or output definition.');
    }
    $this->itemDefinition = $definition;
    return $this;
  }

}
