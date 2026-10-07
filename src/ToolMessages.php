<?php

declare(strict_types=1);

namespace Drupal\tool;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Formats the caller-facing text every invoker needs, in one place.
 *
 * Two pieces of text recur at every boundary that surfaces Tool API
 * outcomes: the failure list built from validateInputs() violations, and
 * the denial built from an access result. Hand-rolled copies drift - one
 * invoker printed the typed-data root prefix, two joined the lines
 * differently (#3583082) - so the shape is decided here: plain text per
 * the #3583042 convention, no typed-data root prefix, one message per
 * violation.
 */
final class ToolMessages {

  /**
   * Formats a violation list as plain text, one message per line.
   *
   * Each violation's own message is rendered to plain text, so markup
   * placeholders read as their values ("10", not an em tag), and the
   * list's root prefix (`Object(...):` or a bare leading colon) never
   * appears: it is log detail, not caller detail (#3583057). A violation
   * that carries the input's name on its property path is prefixed with it
   * ("code: ..."): a text surface has no form element or structured field
   * to carry the identity, so it names the input once, here (#3583085).
   *
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $violations
   *   The violations, as validateInputs() returns them.
   *
   * @return string
   *   The plain-text messages, newline-joined.
   */
  public static function violationList(ConstraintViolationListInterface $violations): string {
    $messages = [];
    foreach ($violations as $violation) {
      $message = PlainTextOutput::renderFromHtml((string) $violation->getMessage());
      $path = (string) $violation->getPropertyPath();
      $messages[] = $path === '' ? $message : "$path: $message";
    }
    return implode("\n", $messages);
  }

  /**
   * Formats an access result's denial as plain text.
   *
   * @param \Drupal\Core\Access\AccessResultInterface $access
   *   The denying access result.
   *
   * @return string
   *   The plain-text reason the result carries, or "Access denied." when
   *   it carries none.
   */
  public static function denialReason(AccessResultInterface $access): string {
    $reason = $access instanceof AccessResultReasonInterface ? (string) $access->getReason() : '';
    if ($reason === '') {
      return 'Access denied.';
    }
    return PlainTextOutput::renderFromHtml($reason);
  }

}
