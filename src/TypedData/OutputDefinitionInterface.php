<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\Plugin\Context\ContextDefinitionInterface;

/**
 * Defines an interface for output definitions.
 *
 * Outputs must implement this interface rather than passing a core context
 * definition directly. The interface owns the type boundary so output-only
 * metadata can be added later without narrowing a frozen parameter type.
 */
interface OutputDefinitionInterface extends ContextDefinitionInterface {

  /**
   * Gets the example values for the output.
   *
   * Examples are illustrative values emitted as the JSON Schema examples
   * keyword; they are annotations, not validation constraints. An example
   * shows the value as published, after output transforms, so a client
   * reading the schema sees what it will receive. A subscriber that re-types
   * an output in place is responsible for updating or clearing them.
   *
   * @return array
   *   The example values, or an empty array when none are set.
   */
  public function getExamples(): array;

  /**
   * Sets the example values for the output.
   *
   * @param array $examples
   *   The example values.
   *
   * @return $this
   */
  public function setExamples(array $examples): static;

}
