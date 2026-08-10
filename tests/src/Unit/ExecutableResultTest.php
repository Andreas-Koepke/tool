<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\ExecutableResult;

/**
 * Tests the ExecutableResult value object.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\ExecutableResult
 */
class ExecutableResultTest extends UnitTestCase {

  /**
   * Tests NULL context values normalize to an empty array (#3582962).
   *
   * getContextValues() always returns an array so consumers can iterate
   * without null checks; a tool without outputs reports [].
   *
   * @covers ::__construct
   * @covers ::getContextValues
   */
  public function testNullContextValuesNormalizeToEmptyArray(): void {
    $message = new TranslatableMarkup('Done.');

    $this->assertSame([], (new ExecutableResult(TRUE, $message, NULL))->getContextValues());
    $this->assertSame([], ExecutableResult::success($message, NULL)->getContextValues());
    $this->assertSame([], ExecutableResult::failure($message, NULL)->getContextValues());
    $this->assertSame([], ExecutableResult::success($message)->getContextValues());
  }

  /**
   * Tests provided context values pass through unchanged.
   *
   * @covers ::getContextValues
   */
  public function testContextValuesPassThrough(): void {
    $result = ExecutableResult::success(new TranslatableMarkup('Done.'), ['a' => 1]);
    $this->assertSame(['a' => 1], $result->getContextValues());
    $this->assertTrue($result->isSuccess());
  }

}
