<?php

namespace Drupal\tool;

use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Defines an interface for plugins with typed outputs.
 */
interface TypedOutputsInterface {

  /**
   * Sets the value for a specific output context.
   *
   * @param string $name
   *   The name of the output context.
   * @param mixed $value
   *   The value to set for the output context.
   *
   * @return $this
   *   The current instance for method chaining.
   */
  public function setOutputValue(string $name, mixed $value): static;

  /**
   * Gets the typed data holding a specific output's value.
   *
   * @param string $name
   *   The name of the output.
   *
   * @return \Drupal\Core\TypedData\TypedDataInterface
   *   The stored typed data, or, for an output without a stored value,
   *   fresh typed data carrying the definition's default value. The fresh
   *   object is not stored.
   */
  public function getOutputData(string $name): TypedDataInterface;

  /**
   * Gets the value of a specific output context.
   *
   * @param string $name
   *   The name of the output context.
   *
   * @return mixed
   *   The value of the output context. An optional output the tool did not
   *   set reads as its default value (usually NULL).
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   If the output is not declared by the tool, or is required but was
   *   never set.
   */
  public function getOutputValue(string $name): mixed;

  /**
   * Gets all output values.
   *
   * @return array<string, mixed>
   *   An array of output values keyed by their names. Optional outputs the
   *   tool did not set read as their default values (usually NULL).
   *
   * @throws \Drupal\Component\Plugin\Exception\ContextException
   *   If a required output was never set.
   */
  public function getOutputValues(): array;

  /**
   * Gets the definition of a specific output context.
   *
   * @param string $name
   *   The name of the output context.
   *
   * @return \Drupal\tool\TypedData\OutputDefinitionInterface
   *   The output definition object.
   */
  public function getOutputDefinition(string $name): OutputDefinitionInterface;

  /**
   * Gets all output definitions.
   *
   * @return \Drupal\tool\TypedData\OutputDefinitionInterface[]
   *   An array of output definitions keyed by their names.
   */
  public function getOutputDefinitions(): array;

  /**
   * Validates the output values against their definitions.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationList
   *   A list of constraint violations, if any.
   */
  public function validateOutputs(): ConstraintViolationList;

}
