<?php

namespace Drupal\tool\Exception;

use Drupal\Component\Plugin\Exception\ExceptionInterface;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Render\PlainTextOutput;

/**
 * Thrown when an input value cannot be accepted.
 *
 * Names the inputs it is about, so a caller can tell which input to fix
 * without parsing the message (#3583085). A check that spans several
 * inputs, such as an end date that must follow a start date, names them
 * all; the result then carries one violation per name, each with the same
 * reason.
 */
final class InputException extends \Exception implements ExceptionInterface {

  /**
   * The machine names of the inputs the failure is about.
   *
   * @var list<string>
   */
  private readonly array $inputNames;

  /**
   * Constructs the exception.
   *
   * @param string|\Drupal\Component\Render\MarkupInterface $message
   *   The reason as plain text or a markup object such as TranslatableMarkup.
   *   Pass markup objects directly, without casting to string: only these
   *   are decoded to plain text. Literal tags and entities in strings are
   *   preserved. getMessage() always returns plain text; consumers must not
   *   decode it again.
   * @param int $code
   *   The exception code.
   * @param \Throwable|null $previous
   *   The previous exception.
   * @param array $inputNames
   *   The machine names of the inputs the failure is about, when known.
   *   Pass it as a named argument: `inputNames: ['end_date']`.
   */
  public function __construct(string|MarkupInterface $message = '', int $code = 0, ?\Throwable $previous = NULL, array $inputNames = []) {
    parent::__construct($message instanceof MarkupInterface ? PlainTextOutput::renderFromHtml($message) : $message, $code, $previous);
    $this->inputNames = array_values(array_map('strval', $inputNames));
  }

  /**
   * Gets the machine names of the inputs the failure is about.
   *
   * @return list<string>
   *   The input names, or [] when the exception does not name any.
   */
  public function getInputNames(): array {
    return $this->inputNames;
  }

}
