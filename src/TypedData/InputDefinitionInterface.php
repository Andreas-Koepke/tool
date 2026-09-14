<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\Plugin\Context\ContextDefinitionInterface;

/**
 * Defines an interface for input definitions.
 */
interface InputDefinitionInterface extends ContextDefinitionInterface {

  /**
   * Returns if the input is locked.
   *
   * @return bool
   *   Returns TRUE if the input is locked, FALSE otherwise.
   */
  public function isLocked(): bool;

  /**
   * Sets whether the value is locked.
   *
   * @param bool $locked
   *   Whether a data value is locked.
   *
   * @return $this
   */
  public function setLocked($locked = TRUE): static;

  /**
   * Gets the example values for the input.
   *
   * Examples are illustrative values emitted as the JSON Schema examples
   * keyword; they are annotations, not validation constraints. Examples are
   * authored against the definition as declared: a subscriber that re-types
   * an input in place is responsible for updating or clearing them, the same
   * contract that applies to the default value.
   *
   * @return array
   *   The example values, or an empty array when none are set.
   */
  public function getExamples(): array;

  /**
   * Sets the example values for the input.
   *
   * @param array $examples
   *   The example values.
   *
   * @return $this
   */
  public function setExamples(array $examples): static;

}
