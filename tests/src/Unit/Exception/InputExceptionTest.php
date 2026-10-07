<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\Exception;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\Exception\InputException;

/**
 * Tests the InputException names the inputs it is about.
 *
 * @group tool
 */
class InputExceptionTest extends UnitTestCase {

  /**
   * Tests names travel with the exception, default to none, and are strings.
   *
   * @covers \Drupal\tool\Exception\InputException::getInputNames
   */
  public function testNamesItsInputs(): void {
    $exception = new InputException('The end must follow the start.', inputNames: ['start_date', 'end_date']);
    $this->assertSame(['start_date', 'end_date'], $exception->getInputNames());
    $this->assertSame('The end must follow the start.', $exception->getMessage());
    $this->assertSame([], (new InputException('Not usable.'))->getInputNames());
    // A numeric-string input name survives array_keys() as a string, so a
    // violation's property path never receives an int.
    $this->assertSame(['123'], (new InputException('x', inputNames: [123]))->getInputNames());
  }

  /**
   * Tests literal tags and entities in plain-text reasons are preserved.
   *
   * @covers \Drupal\tool\Exception\InputException::__construct
   */
  public function testPlainTextMessageIsUnchanged(): void {
    $message = 'Use "<p>" and "&lt;p&gt;", not an empty string.';
    $this->assertSame($message, (new InputException($message))->getMessage());
  }

  /**
   * Tests explicit markup is decoded once, including escaped placeholders.
   *
   * @covers \Drupal\tool\Exception\InputException::__construct
   */
  public function testMarkupMessageBecomesPlainText(): void {
    $message = new TranslatableMarkup('Use <em>@value</em>.', ['@value' => '<p> &lt;p&gt;'], [], $this->getStringTranslationStub());
    $this->assertSame('Use <p> &lt;p&gt;.', (new InputException($message))->getMessage());
  }

}
