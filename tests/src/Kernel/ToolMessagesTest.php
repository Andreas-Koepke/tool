<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Access\AccessResult;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Exception\InputException;
use Drupal\tool\ToolMessages;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Tests the shared caller-facing text formatters.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class ToolMessagesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'tool'];

  /**
   * Tests violations format as plain text, placeholders rendered.
   *
   * A violation message is markup whose placeholders carry em tags; the
   * caller-facing form reads as the value ("10"), never as the tag, and
   * carries no typed-data root prefix.
   */
  public function testViolationList(): void {
    $violations = new ConstraintViolationList([
      new ConstraintViolation(
        new FormattableMarkup('This value is too long. It should have <em class="placeholder">@limit</em> characters or less.', ['@limit' => 10]),
        '', [], NULL, '', NULL,
      ),
      new ConstraintViolation(
        new FormattableMarkup('The "@value" value is not usable.', ['@value' => 'x']),
        '', [], NULL, '', NULL,
      ),
    ]);

    $text = ToolMessages::violationList($violations);
    $this->assertSame(
      "This value is too long. It should have 10 characters or less.\nThe \"x\" value is not usable.",
      $text,
    );
    $this->assertStringNotContainsString('<em', $text);
    $this->assertStringNotContainsString('Object(', $text);
    $this->assertStringNotContainsString('Input ', $text);
  }

  /**
   * Tests denial reasons format as plain text, with a generic fallback.
   */
  public function testDenialReason(): void {
    $this->assertSame(
      "The 'administer example' permission is required.",
      ToolMessages::denialReason(AccessResult::neutral("The 'administer example' permission is required.")),
    );
    // A reason that arrives as escaped markup reads as plain text.
    $this->assertSame(
      "The 'audit' permission is required.",
      ToolMessages::denialReason(AccessResult::neutral('The &#039;audit&#039; permission is required.')),
    );
    // No reason attached: the generic denial, never an empty string.
    $this->assertSame('Access denied.', ToolMessages::denialReason(AccessResult::neutral()));
    $this->assertSame('Access denied.', ToolMessages::denialReason(AccessResult::allowed()));
  }

  /**
   * Tests a violation carrying the input on its path is prefixed with it.
   *
   * A text surface has no element or structured field for the identity, so
   * it names the input once, as a prefix; a path-less violation prints its
   * message alone (#3583085).
   */
  public function testViolationListPrefixesPath(): void {
    $violations = new ConstraintViolationList([
      new ConstraintViolation(
        new FormattableMarkup('Expected argument of type "@a", "@b" given', ['@a' => 'string', '@b' => 'array']),
        '', [], NULL, 'code', NULL,
      ),
      new ConstraintViolation('This value should not be null.', '', [], NULL, '', NULL),
    ]);
    $this->assertSame(
      "code: Expected argument of type \"string\", \"array\" given\nThis value should not be null.",
      ToolMessages::violationList($violations),
    );
  }

  /**
   * Tests the invalid-input message renders the prefixed list once.
   */
  public function testInvalidInputRendersPrefixedList(): void {
    $violations = new ConstraintViolationList([
      new ConstraintViolation('This value should not be null.', '', [], NULL, 'number', NULL),
    ]);
    $this->assertSame(
      "Invalid input:\nnumber: This value should not be null.",
      PlainTextOutput::renderFromHtml((string) ToolMessages::invalidInput($violations)),
    );
  }

  /**
   * Tests an InputException becomes one violation per named input.
   *
   * The reason arrives decoded and is wrapped as markup-safe text, so the
   * list renders it with a single escape pass: a quote survives as a quote.
   */
  public function testInputViolationsOnePerName(): void {
    $exception = new InputException('ignored', inputNames: ['start_date', 'end_date']);
    $violations = ToolMessages::inputViolations($exception, "The 'end' must follow the start.");
    $this->assertCount(2, $violations);
    $this->assertSame('start_date', $violations->get(0)->getPropertyPath());
    $this->assertSame('end_date', $violations->get(1)->getPropertyPath());
    $this->assertSame(
      "start_date: The 'end' must follow the start.\nend_date: The 'end' must follow the start.",
      ToolMessages::violationList($violations),
    );
    $this->assertCount(0, ToolMessages::inputViolations(new InputException('x'), 'x'));
  }

}
