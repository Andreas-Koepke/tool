<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\InputDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Validator\Constraints\Choice;

/**
 * Tests a Choice constraint object whose choices come from a callback.
 *
 * A definition constructor takes a Choice object in place of an options
 * array. On Drupal 12, addConstraint() takes options arrays only.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
#[Group('tool')]
class ChoiceConstraintObjectTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'serialization',
    'system',
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * The constraint names a Choice object can be declared under.
   */
  public static function constraintNameProvider(): \Generator {
    yield 'Choice' => ['Choice'];
    yield 'AllowedValues' => ['AllowedValues'];
  }

  /**
   * Tests that the schema lists the choices the callback returns.
   *
   * @dataProvider constraintNameProvider
   */
  #[DataProvider('constraintNameProvider')]
  public function testSchemaListsCallbackChoices(string $constraint_name): void {
    $schema = $this->container->get('serializer')->normalize($this->genreDefinition($constraint_name), 'json_schema');
    $this->assertSame(['Jazz', 'Rock'], $schema['enum']);
  }

  /**
   * Tests that a near-miss snaps onto a choice the callback returns.
   *
   * @dataProvider constraintNameProvider
   */
  #[DataProvider('constraintNameProvider')]
  public function testNearMissSnapsToCallbackChoice(string $constraint_name): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('no_requirements_tool');
    $event = new ToolInputTransformEvent('genre', ' jazz ', $tool, NULL, $this->genreDefinition($constraint_name));
    $this->container->get('event_dispatcher')->dispatch($event);
    $this->assertSame('Jazz', $event->getValue());
  }

  /**
   * A single input, and a multiple one whose item carries the constraint.
   */
  public static function declarationProvider(): \Generator {
    yield 'Choice, single' => ['Choice', FALSE];
    yield 'AllowedValues, multiple' => ['AllowedValues', TRUE];
  }

  /**
   * Tests that validation and execution apply the callback's choices.
   *
   * @dataProvider declarationProvider
   */
  #[DataProvider('declarationProvider')]
  public function testValidationAndExecutionUseCallbackChoices(string $constraint_name, bool $multiple): void {
    $tool = $this->createToolWithGenre($constraint_name, $multiple);
    $tool->setInputValue('genre', $multiple ? ['Jazz', 'Rock'] : 'Jazz');
    $violations = $tool->validateInputs();
    $this->assertCount(0, $violations, (string) $violations);
    $tool->execute();
    $this->assertTrue($tool->getResult()->isSuccess(), (string) $tool->getResultMessage());

    $tool = $this->createToolWithGenre($constraint_name, $multiple);
    $tool->setInputValue('genre', $multiple ? ['Jazz', 'Polka'] : 'Polka');
    $violations = $tool->validateInputs();
    $this->assertCount(1, $violations, (string) $violations);
    $this->assertSame($multiple ? 'genre.1' : 'genre', $violations->get(0)->getPropertyPath());
    $this->assertInstanceOf(Choice::class, $violations->get(0)->getConstraint());
    $tool->execute();
    $this->assertSame(FailureCategory::Input, $tool->getResult()->getFailureCategory());
  }

  /**
   * Creates a tool that also takes a genre input.
   *
   * @param string $constraint_name
   *   The name the Choice object is declared under.
   * @param bool $multiple
   *   Whether the genre input takes several values.
   */
  private function createToolWithGenre(string $constraint_name, bool $multiple): ToolInterface {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('plain_structure_tool');
    $this->assertInstanceOf(ToolInterface::class, $tool);
    $tool->setInputDefinitions($tool->getInputDefinitions() + [
      'genre' => $this->genreDefinition($constraint_name, $multiple),
    ]);
    return $tool;
  }

  /**
   * The genres an album can be tagged with.
   *
   * @return list<string>
   *   The genres.
   */
  public static function genres(): array {
    return ['Jazz', 'Rock'];
  }

  /**
   * Builds a genre input with a Choice object under the given name.
   */
  private function genreDefinition(string $constraint_name, bool $multiple = FALSE): InputDefinition {
    return new InputDefinition('string', 'Genre', 'The album genre.', TRUE, $multiple, NULL, [
      $constraint_name => new Choice(callback: [self::class, 'genres']),
    ]);
  }

}
