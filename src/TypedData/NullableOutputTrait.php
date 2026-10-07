<?php

declare(strict_types=1);

namespace Drupal\tool\TypedData;

/**
 * Lets an output definition say that a present value may be null.
 *
 * JSON Schema keeps key presence (the parent's required list) apart from
 * nullability (null in the property's type). required covers the first; this
 * trait covers the second, and defaults it to "not required", which is what
 * every definition published before the flag existed (#3583043).
 */
trait NullableOutputTrait {

  /**
   * Whether the output may hold null when it is present.
   *
   * @return bool
   *   TRUE when the value may be null. Without an explicit setting, an
   *   optional output may be null and a required one may not.
   */
  public function isNullable(): bool {
    return $this->definition['nullable'] ?? !$this->isRequired();
  }

  /**
   * Sets whether the output may hold null when it is present.
   *
   * @param bool $nullable
   *   TRUE to allow null.
   *
   * @return static
   *   The definition.
   */
  public function setNullable(bool $nullable = TRUE): static {
    $this->definition['nullable'] = $nullable;
    return $this;
  }

}
