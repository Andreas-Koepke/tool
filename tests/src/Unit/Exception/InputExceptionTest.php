<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\Exception;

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

}
