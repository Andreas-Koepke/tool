<?php

namespace Drupal\tool\TypedData;

/**
 * Trait for input definitions.
 */
trait InputDefinitionTrait {

  /**
   * Determines whether the value is locked.
   *
   * @var bool
   *   Whether a data value is locked.
   */
  protected $isLocked = FALSE;

  /**
   * Example values for the input.
   *
   * @var array
   *   Illustrative values emitted as the JSON Schema examples keyword.
   */
  protected array $examples = [];

  /**
   * {@inheritdoc}
   */
  public function isLocked(): bool {
    return $this->isLocked;
  }

  /**
   * {@inheritdoc}
   */
  public function setLocked($locked = TRUE): static {
    $this->isLocked = $locked;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getExamples(): array {
    return $this->examples;
  }

  /**
   * {@inheritdoc}
   */
  public function setExamples(array $examples): static {
    $this->examples = $examples;
    return $this;
  }

}
