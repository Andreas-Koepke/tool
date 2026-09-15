<?php

declare(strict_types=1);

namespace Drupal\tool\FileInput\Exception;

/**
 * Exception thrown when file input normalization or access check fails.
 */
final class FileInputException extends \RuntimeException {

  /**
   * Creates an exception for file not found.
   */
  public static function notFound(string $message = 'File not found.'): self {
    return new self($message);
  }

  /**
   * Creates an exception for access denied.
   */
  public static function accessDenied(string $message = 'Access denied to file.'): self {
    return new self($message);
  }

  /**
   * Creates an exception for invalid URI or input.
   */
  public static function invalidInput(string $message = 'Invalid file URI or file ID.'): self {
    return new self($message);
  }

}
