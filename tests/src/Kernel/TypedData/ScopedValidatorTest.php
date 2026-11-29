<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData;

use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\Core\TypedData\Validation\ContextualValidatorInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\TypedData\Validation\ScopedValidator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the validator that does not descend on a non-root call.
 *
 * The tool uses it below core 11.3 only, where core descends; it is tested
 * on every core so that it keeps the behavior core 11.3 has (#3583093).
 *
 * @coversDefaultClass \Drupal\tool\TypedData\Validation\ScopedValidator
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class ScopedValidatorTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * A non-root call with constraints runs those constraints only.
   *
   * @covers ::startContext
   */
  public function testNonRootCallSkipsMembers(): void {
    $data = $this->createMap(['code' => 'x']);
    $count = $this->container->get('validation.constraint')->create('Count', ['min' => 2]);

    $contextual_validator = $this->createValidator()->startContext($data);
    $this->assertInstanceOf(ContextualValidatorInterface::class, $contextual_validator);
    $violations = $contextual_validator->validate($data, $count, NULL, FALSE)->getViolations();

    $this->assertCount(1, $violations);
    $this->assertSame('This collection should contain 2 elements or more.', strip_tags((string) $violations->get(0)->getMessage()));
  }

  /**
   * A root call still validates every member.
   *
   * @covers ::startContext
   */
  public function testRootCallValidatesMembers(): void {
    $data = $this->createMap(['code' => 'x']);

    $violations = $this->createValidator()->validate($data);

    $this->assertCount(1, $violations);
    $this->assertSame('code', $violations->get(0)->getPropertyPath());
    $this->assertSame('This value is too short. It should have 3 characters or more.', strip_tags((string) $violations->get(0)->getMessage()));
  }

  /**
   * Creates a scoped validator from the typed data manager's own.
   */
  private function createValidator(): ScopedValidator {
    return ScopedValidator::createFrom($this->container->get('typed_data_manager')->getValidator());
  }

  /**
   * Creates a map whose code property must be at least 3 characters long.
   *
   * @param array $value
   *   The map value.
   */
  private function createMap(array $value): TypedDataInterface {
    $definition = MapDataDefinition::create()
      ->setPropertyDefinition('code', DataDefinition::create('string')->addConstraint('Length', ['min' => 3]));
    // A non-root call appends the data's name to the violation path, so the
    // root is named with the empty string.
    return $this->container->get('typed_data_manager')->create($definition, $value, '');
  }

}
