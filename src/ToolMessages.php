<?php

declare(strict_types=1);

namespace Drupal\tool;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Exception\InputException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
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
   * The output is caller-facing contract: text consumers print it as is.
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
      // A third-party thrower may name any input; strip control characters
      // so a path cannot forge a line in the text that follows.
      $path = preg_replace('/[\x00-\x1F\x7F]/', '', $violation->getPropertyPath());
      $messages[] = $path === '' ? $message : "$path: $message";
    }
    return implode("\n", $messages);
  }

  /**
   * Builds the "Invalid input" failure message for a violation list.
   *
   * One template for every path that refuses a call on its inputs - the
   * runner's validation step, its InputException catch, and the stateful
   * ToolBase::execute() - so the wording cannot drift between them. The
   * list renders through violationList(), so the placeholder escapes plain
   * text exactly once (#3583082).
   *
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $violations
   *   The violations behind the failure.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The failure message.
   */
  public static function invalidInput(ConstraintViolationListInterface $violations): TranslatableMarkup {
    return new TranslatableMarkup("Invalid input:\n@violations", ['@violations' => self::violationList($violations)]);
  }

  /**
   * Builds one violation per input an InputException names.
   *
   * The shape the validation path produces - the reason as the message,
   * the input's machine name as the property path - so a caller reads
   * which input failed as data (#3583085). The reason arrives already
   * decoded to plain text and is wrapped as markup-safe text here, so the
   * rest of the pipeline escapes it exactly once.
   *
   * @param \Drupal\tool\Exception\InputException $exception
   *   The exception.
   * @param string $reason
   *   Its message, decoded to plain text.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationList
   *   One violation per named input; empty when it names none.
   */
  public static function inputViolations(InputException $exception, string $reason): ConstraintViolationList {
    $violations = new ConstraintViolationList();
    foreach ($exception->getInputNames() as $name) {
      $violations->add(new ConstraintViolation(new FormattableMarkup('@message', ['@message' => $reason]), '', [], NULL, $name, NULL));
    }
    return $violations;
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
