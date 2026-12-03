<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\Exception;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\Exception\InputException;
use Drupal\tool\FileInput\Exception\FileInputException;

/**
 * Tests the exception the file input normalizer throws.
 *
 * @group tool
 */
class FileInputExceptionTest extends UnitTestCase {

  /**
   * Tests a file input failure is an input failure with a plain reason.
   *
   * @covers \Drupal\tool\FileInput\Exception\FileInputException::accessDenied
   */
  public function testIsAnInputExceptionWithPlainReason(): void {
    $exception = FileInputException::accessDenied(new TranslatableMarkup("The file's owner did not share it.", [], [], $this->getStringTranslationStub()));
    $this->assertInstanceOf(InputException::class, $exception);
    $this->assertSame("The file's owner did not share it.", $exception->getMessage());
    $this->assertSame([], $exception->getInputNames());
  }

  /**
   * Tests naming the input keeps the reason and puts the name on the path.
   *
   * @covers \Drupal\tool\FileInput\Exception\FileInputException::forInput
   */
  public function testForInputNamesTheInput(): void {
    $previous = new \RuntimeException('inner');
    $exception = new FileInputException('File not found.', 0, $previous);
    $named = $exception->forInput('document');
    $this->assertSame('File not found.', $named->getMessage());
    $this->assertSame(['document'], $named->getInputNames());
    $this->assertSame($previous, $named->getPrevious());
  }

}
