<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinition;

/**
 * Base class of the list definition family.
 *
 * Extended by ListInputDefinition, ListOutputDefinition and the deprecated
 * ListContextDefinition. Carries what ListContextDefinition used to give the
 * first two by inheritance: an item definition that survives cloning, accepts
 * core context definitions, and falls back to an "any" item when none was
 * declared.
 *
 * The ContextDefinitionInterface parentage and the bridge trait leave with
 * https://git.drupalcode.org/project/tool/-/work_items/3583019; the class
 * stays as the shared parent of the family.
 */
abstract class ListDefinitionBase extends ListDataDefinition implements ContextDefinitionInterface {
  use ContextDefinitionBridgeTrait;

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
   * The parameter is widened to the typed-data parent's type, as PHP requires
   * of an override; the context boundary ListContextDefinition enforced with
   * its signature is enforced here at runtime instead.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface|\Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   The item definition.
   *
   * @return $this
   */
  public function setItemDefinition(DataDefinitionInterface|ContextDefinitionInterface $definition): static {
    if (!$definition instanceof ContextDefinitionInterface) {
      throw new \InvalidArgumentException('The item definition must be an instance of ContextDefinitionInterface.');
    }
    // The parent declares the property as a data definition; the bridge
    // stores context definitions in it until #3583019.
    // @phpstan-ignore assign.propertyType
    $this->itemDefinition = $definition;
    return $this;
  }

  /**
   * Gets the item definition.
   */
  public function getItemDefinition(): ContextDefinitionInterface {
    if (!$this->itemDefinition instanceof ContextDefinitionInterface) {
      return new ContextDefinition('any', 'Any');
    }
    return $this->itemDefinition;
  }

}
