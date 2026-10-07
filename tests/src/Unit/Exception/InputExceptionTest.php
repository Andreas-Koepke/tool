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
   * Tests the inputs travel with the exception, and default to none.
   *
   * @covers \Drupal\tool\Exception\InputException::getInputs
   */
  public function testNamesItsInputs(): void {
    $exception = new InputException('The end must follow the start.', inputs: ['start_date', 'end_date']);
    $this->assertSame(['start_date', 'end_date'], $exception->getInputs());
    $this->assertSame('The end must follow the start.', $exception->getMessage());
    $this->assertSame([], (new InputException('Not usable.'))->getInputs());
  }

}
