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
   * Splits constraints declared for a single value between list and item.
   *
   * A method tool attribute with multiple: TRUE, and the ai module's core
   * multiple context definitions, declare constraints the way a single
   * value does. Count describes the list and goes to it; every other
   * constraint binds each item. Nothing else is implied for the list: a
   * required list is present and not NULL, and may be empty, and "must not
   * be empty" is a NotBlank or Count the author declares on the list itself
   * (#3583069).
   *
   * @param array<string, mixed> $constraints
   *   The constraints declared for the single value, keyed by name.
   *
   * @return array{0: array<string, mixed>, 1: array<string, mixed>}
   *   The constraints of the list, then those of its item.
   *
   * @internal
   *   Shared by the method describer and tool_ai_connector; not a public
   *   API.
   */
  public static function splitMultipleConstraints(array $constraints): array {
    return [
      array_intersect_key($constraints, ['Count' => TRUE]),
      array_diff_key($constraints, ['Count' => TRUE]),
    ];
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
