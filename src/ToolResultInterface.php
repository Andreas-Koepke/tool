<?php

namespace Drupal\tool;

use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * The value contract for a tool execution result.
 *
 * Implemented by the final ExecutableResult value object; consumers should
 * type against this interface so results can be decorated or mocked
 * (#3582964).
 *
 * A result carries the cacheability of the one execution that produced it,
 * since the same tool returns different data for different inputs
 * (#3583095). A result is uncacheable (max-age 0) unless the tool declared
 * what it depends on, and a failure is always uncacheable. Whether the
 * caller may run the tool at all is cached separately: merge the access
 * result's own cacheability with this one.
 */
interface ToolResultInterface extends CacheableDependencyInterface {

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
   * Gets the violations behind an input or output failure.
   *
   * Each violation's property path is the machine name of the failing
   * input, or of the failing output on a Runtime failure, with any inner
   * path appended: a map property as "product.sku", a list item as
   * "codes.0", both stacked as "rows.0.sku" (#3583065). The name is the
   * segment before the first dot, and the message is the reason alone. The
   * result's own message renders the same list through
   * ToolMessages::violationList(), which prefixes each line with its path,
   * so a text consumer needs nothing more; a consumer that renders identity
   * itself - a form error on an element, a structured field for a model -
   * reads the path from here instead of parsing the text (#3583085), and
   * reads getFailureCategory() to tell an input it can correct from an
   * output the tool got wrong.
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
