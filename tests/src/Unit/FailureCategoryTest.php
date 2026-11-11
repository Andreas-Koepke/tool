<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\tool\FailureCategory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the FailureCategory enum.
 *
 * @group tool
 */
#[CoversClass(FailureCategory::class)]
#[CoversMethod(FailureCategory::class, 'isCorrectable')]
#[Group('tool')]
class FailureCategoryTest extends UnitTestCase {

  /**
   * Tests only Input is reported as correctable.
   */
  public function testOnlyInputIsCorrectable(): void {
    $this->assertTrue(FailureCategory::Input->isCorrectable());
    $this->assertFalse(FailureCategory::Access->isCorrectable());
    $this->assertFalse(FailureCategory::Runtime->isCorrectable());
  }

}
