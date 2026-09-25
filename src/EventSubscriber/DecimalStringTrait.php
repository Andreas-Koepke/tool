<?php

declare(strict_types=1);

namespace Drupal\tool\EventSubscriber;

/**
 * Spells a float as the decimal string the advertised schema describes.
 */
trait DecimalStringTrait {

  /**
   * Formats a float as a fixed-point decimal string.
   *
   * Rounds to 14 decimal places (PHP's default string precision) and trims
   * insignificant trailing zeros, emitting the canonical human-scale form
   * ("0.3", not "0.30000000000000004") without exponent notation.
   *
   * @param float $value
   *   The float value.
   *
   * @return string
   *   The fixed-point decimal string.
   */
  private function formatDecimalString(float $value): string {
    $formatted = \number_format($value, 14, '.', '');
    if (\str_contains($formatted, '.')) {
      $formatted = \rtrim(\rtrim($formatted, '0'), '.');
    }
    return $formatted === '' || $formatted === '-' ? '0' : $formatted;
  }

}
