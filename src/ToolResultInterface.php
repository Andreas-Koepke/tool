<?php

namespace Drupal\tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * The value contract for a tool execution result.
 *
 * Implemented by the final ExecutableResult value object; consumers should
 * type against this interface so results can be decorated or mocked
 * (#3582964).
 */
interface ToolResultInterface {

  /**
   * Gets metadata keyed by consumer; each consumer reads only its own entry.
   *
   * Values are JSON-encodable scalars, NULL, and arrays, separate from
   * output context values and their validation and transforms.
   */
  public function getMeta(): array;

  /**
   * Indicates if the operation was successful.
   *
   * @return bool
   *   TRUE if successful, FALSE otherwise.
   */
  public function isSuccess(): bool;

  /**
   * Gets the descriptive message.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The result message.
   */
  public function getMessage(): TranslatableMarkup;

  /**
   * Gets any returned context values.
   *
   * @return array
   *   The array of values, keyed by context name. Always an array; a tool
   *   without outputs reports [].
   */
  public function getContextValues(): array;

  /**
   * Gets the failure category, if this result is a failure.
   *
   * Tells a caller whether a retry with different arguments could fix the
   * failure. See \Drupal\tool\FailureCategory for the categories.
   *
   * @return \Drupal\tool\FailureCategory|null
   *   The failure category, or NULL when isSuccess() is TRUE.
   */
  public function getFailureCategory(): ?FailureCategory;

  /**
   * Gets the violations behind an input failure.
   *
   * Each violation's property path is the failing input's machine name,
   * with any inner path appended ("product.sku"), so the input is the
   * segment before the first dot; a list item or map property still reports
   * its position in the message as "(item N)" or "(property x)" until
   * #3583065 moves it onto the path. The message is the reason alone. The
   * result's own message renders the same list through
   * ToolMessages::violationList(), which prefixes each line with its path,
   * so a text consumer needs nothing more; a consumer that renders identity
   * itself - a form error on an element, a structured field for a model -
   * reads the path from here instead of parsing the text (#3583085).
   *
   * Treat the list as read-only. Only getPropertyPath() and the message,
   * rendered through PlainTextOutput::renderFromHtml(), are meant to cross
   * a trust boundary: a violation's root, invalid value and cause are
   * internal.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationListInterface
   *   The violations; empty for a success or a failure that has none.
   */
  public function getViolations(): ConstraintViolationListInterface;

}
