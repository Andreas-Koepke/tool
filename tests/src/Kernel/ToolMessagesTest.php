<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Access\AccessResult;
use Drupal\KernelTests\KernelTestBase;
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
        new FormattableMarkup('Input title: This value is too long. It should have <em class="placeholder">@limit</em> characters or less.', ['@limit' => 10]),
        '', [], NULL, '', NULL,
      ),
      new ConstraintViolation(
        new FormattableMarkup('Input subject: The "@value" value is not usable.', ['@value' => 'x']),
        '', [], NULL, '', NULL,
      ),
    ]);

    $text = ToolMessages::violationList($violations);
    $this->assertSame(
      "Input title: This value is too long. It should have 10 characters or less.\nInput subject: The \"x\" value is not usable.",
      $text,
    );
    $this->assertStringNotContainsString('<em', $text);
    $this->assertStringNotContainsString('Object(', $text);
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

}
