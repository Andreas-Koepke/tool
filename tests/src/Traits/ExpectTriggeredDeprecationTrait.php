<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Traits;

/**
 * Expects a deprecation on every supported Drupal core version.
 *
 * Drupal 12 removes expectDeprecation() in favor of PHPUnit's
 * expectUserDeprecationMessage(). That one doesn't exist in PHPUnit 9
 * (Drupal 10), and on Drupal 11.3 the deprecation handler keeps the
 * deprecation from reaching it.
 */
trait ExpectTriggeredDeprecationTrait {

  /**
   * Expects the given deprecation to be triggered.
   *
   * @param string $message
   *   The expected deprecation message.
   */
  protected function expectTriggeredDeprecation(string $message): void {
    $method = method_exists($this, 'expectDeprecation') ? 'expectDeprecation' : 'expectUserDeprecationMessage';
    $this->$method($message);
  }

}
