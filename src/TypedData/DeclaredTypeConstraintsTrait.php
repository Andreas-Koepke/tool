<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinitionInterface;

/**
 * Scopes a definition's constraints to the type it declares.
 *
 * Constraints on a definition always describe the declared type. Setting
 * multiple: TRUE is shorthand for "a list of this" and changes nothing
 * about what the constraints describe, so they belong on each item — never
 * on the wrapping list. Core's context layer instead flattens the
 * constraint bag onto the list data definition, where item-shaped
 * constraints (Length, Choice, Regex, format markers) misfire against the
 * ItemList.
 *
 * To constrain the list itself — for example bounding the item count with
 * Count — declare a ListContextDefinition/ListInputDefinition: its own
 * constraints bind the list and its item definition carries the items'.
 * Every level is spelled explicitly; none is inferred.
 */
trait DeclaredTypeConstraintsTrait {

  /**
   * Moves this definition's constraints onto the items of a multiple list.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The data definition built for this context definition.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface
   *   The data definition with constraints scoped to the declared type.
   */
  protected function scopeConstraintsToDeclaredType(DataDefinitionInterface $definition): DataDefinitionInterface {
    if ($this->isMultiple() && $definition instanceof ListDataDefinitionInterface) {
      $item_definition = $definition->getItemDefinition();
      foreach ($this->getConstraints() as $name => $options) {
        $item_definition->addConstraint($name, $options);
      }
      // Core placed the same bag on the list definition; remove it so the
      // constraints exist at exactly one level — the declared type.
      $definition->setConstraints(array_diff_key(
        $definition->getConstraints(),
        $this->getConstraints(),
      ));
    }
    return $definition;
  }

}
