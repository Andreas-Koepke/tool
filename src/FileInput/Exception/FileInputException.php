<?php

declare(strict_types=1);

namespace Drupal\tool\FileInput\Exception;

use Drupal\Component\Render\MarkupInterface;
use Drupal\tool\Exception\InputException;

/**
 * Exception thrown when file input normalization or access check fails.
 *
 * An InputException, so the runner and ToolBase::execute() report it as an
 * input the caller can correct rather than a runtime failure. The message is
 * a reason only: it never carries paths or filesystem errors, which the
 * normalizer logs instead.
 */
final class FileInputException extends InputException {

  /**
   * Creates an exception for file not found.
   */
  public static function notFound(string|MarkupInterface $message = 'File not found.'): self {
    return new self($message);
  }

  /**
   * Creates an exception for access denied.
   */
  public static function accessDenied(string|MarkupInterface $message = 'Access denied to file.'): self {
    return new self($message);
  }

  /**
   * Creates an exception for invalid URI or input.
   */
  public static function invalidInput(string|MarkupInterface $message = 'Invalid file URI or file ID.'): self {
    return new self($message);
  }

  /**
   * Returns a copy that names the input the failure is about.
   *
   * The normalizer does not know which input it resolves; the caller does.
   * Naming it puts the input's machine name on the violation path.
   *
   * @param string $name
   *   The machine name of the input.
   *
   * @return self
   *   The exception with one violation for the input.
   */
  public function forInput(string $name): self {
    return new self($this->getMessage(), $this->getCode(), $this->getPrevious(), inputNames: [$name]);
  }

}
