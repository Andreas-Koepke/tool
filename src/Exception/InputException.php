<?php

namespace Drupal\tool\Exception;

use Drupal\Component\Plugin\Exception\ExceptionInterface;

/**
 * Thrown when an input value cannot be accepted.
 *
 * Names the inputs it is about, so a caller can tell which input to fix
 * without parsing the message (#3583085). A check that spans several
 * inputs, such as an end date that must follow a start date, names them
 * all.
 */
class InputException extends \Exception implements ExceptionInterface {

  /**
   * Constructs the exception.
   *
   * @param string $message
   *   The reason, as markup-safe text.
   * @param int $code
   *   The exception code.
   * @param \Throwable|null $previous
   *   The previous exception.
   * @param string[] $inputs
   *   The names of the inputs the failure is about, when known.
   */
  public function __construct(
    string $message = '',
    int $code = 0,
    ?\Throwable $previous = NULL,
    protected readonly array $inputs = [],
  ) {
    parent::__construct($message, $code, $previous);
  }

  /**
   * Gets the names of the inputs the failure is about.
   *
   * @return string[]
   *   The input names, or [] when the exception does not name any.
   */
  public function getInputs(): array {
    return $this->inputs;
  }

}
