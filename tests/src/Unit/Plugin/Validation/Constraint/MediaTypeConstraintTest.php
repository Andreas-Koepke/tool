<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\Plugin\Validation\Constraint;

use Drupal\Tests\UnitTestCase;
use Drupal\tool\Plugin\Validation\Constraint\MediaTypeConstraint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Validator\Exception\MissingOptionsException;

/**
 * Tests constructing the MediaType constraint.
 *
 * @group tool
 */
#[CoversClass(MediaTypeConstraint::class)]
#[CoversMethod(MediaTypeConstraint::class, '__construct')]
#[Group('tool')]
class MediaTypeConstraintTest extends UnitTestCase {

  /**
   * Tests the named argument that Drupal 11 passes.
   */
  public function testNamedArgument(): void {
    $this->assertSame('text/html', (new MediaTypeConstraint(type: 'text/html'))->type);
  }

  /**
   * Tests the options array that Drupal 10 passes positionally.
   */
  public function testOptionsArray(): void {
    $this->assertSame('text/html', (new MediaTypeConstraint(['type' => 'text/html']))->type);
  }

  /**
   * Tests that a missing type is rejected.
   */
  public function testMissingTypeIsRejected(): void {
    $this->expectException(MissingOptionsException::class);
    new MediaTypeConstraint([]);
  }

}
