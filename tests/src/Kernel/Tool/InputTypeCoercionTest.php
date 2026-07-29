<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\Tool\ToolManager;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests InputTypeCoercionSubscriber behavior with recursive dispatch.
 *
 * @group tool
 * @coversDefaultClass \Drupal\tool\EventSubscriber\InputTypeCoercionSubscriber
 */
#[RunTestsInSeparateProcesses]
class InputTypeCoercionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'tool',
    'tool_test',
    'user',
  ];

  /**
   * The tool plugin manager.
   *
   * @var \Drupal\tool\Tool\ToolManager
   */
  protected ToolManager $toolManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->toolManager = $this->container->get('plugin.manager.tool');
  }

  /**
   * Tests that a scalar value is wrapped into an array for a multiple input.
   *
   * @covers ::onInputTransform
   */
  public function testScalarWrappedForMultipleDefinition(): void {
    $tool = $this->toolManager->createInstance('coercion_test_tool');

    // A single string should be wrapped into an array for a multiple input.
    $tool->setInputValue('tags', 'single-tag');
    $tool->setInputValue('enabled', TRUE);
    $tool->setInputValue('numbers', [1, 2]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess());
    $this->assertSame(['single-tag'], $result->getContextValues()['tags']);
  }

  /**
   * Tests that a boolean string is coerced to an actual boolean.
   *
   * @covers ::onInputTransform
   */
  public function testBooleanStringCoercion(): void {
    $tool = $this->toolManager->createInstance('coercion_test_tool');

    $tool->setInputValue('tags', ['tag1']);
    $tool->setInputValue('enabled', 'true');
    $tool->setInputValue('numbers', [1]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess());
    $this->assertTrue($result->getContextValues()['enabled']);

    // Test "false" string.
    $tool2 = $this->toolManager->createInstance('coercion_test_tool');
    $tool2->setInputValue('tags', ['tag1']);
    $tool2->setInputValue('enabled', 'false');
    $tool2->setInputValue('numbers', [1]);
    $tool2->execute();

    $result2 = $tool2->getResult();
    $this->assertTrue($result2->isSuccess());
    $this->assertFalse($result2->getContextValues()['enabled']);
  }

  /**
   * Tests that items inside a multiple definition are NOT re-wrapped.
   *
   * This is the regression guard for the recursive dispatch bug: the coercion
   * subscriber should see the item-level (non-multiple) definition during
   * recursive child dispatch, not the top-level multiple definition.
   *
   * @covers ::onInputTransform
   */
  public function testItemsInsideMultipleNotRewrapped(): void {
    $tool = $this->toolManager->createInstance('coercion_test_tool');

    // Pass an array of strings to a multiple string definition.
    // Each item should remain a plain string, not get wrapped into [['tag1']].
    $tool->setInputValue('tags', ['tag1', 'tag2', 'tag3']);
    $tool->setInputValue('enabled', TRUE);
    $tool->setInputValue('numbers', [10, 20]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame(['tag1', 'tag2', 'tag3'], $result->getContextValues()['tags']);
  }

  /**
   * Tests that integer items inside a list definition are not disturbed.
   *
   * The coercion subscriber should not attempt to wrap integer scalars inside
   * a ListInputDefinition since the item-level definition is integer (not a
   * list).
   *
   * @covers ::onInputTransform
   */
  public function testIntegerItemsInListNotWrapped(): void {
    $tool = $this->toolManager->createInstance('coercion_test_tool');

    $tool->setInputValue('tags', ['a']);
    $tool->setInputValue('enabled', TRUE);
    $tool->setInputValue('numbers', [5, 10, 15]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame([5, 10, 15], $result->getContextValues()['numbers']);
  }

  /**
   * Tests boolean coercion inside a map during recursive dispatch.
   *
   * A boolean property nested inside a map should still get coerced from
   * a string, and should NOT be wrapped into an array.
   *
   * @covers ::onInputTransform
   */
  public function testBooleanCoercionInsideMap(): void {
    $tool = $this->toolManager->createInstance('coercion_test_tool');

    $tool->setInputValue('tags', ['a']);
    $tool->setInputValue('enabled', TRUE);
    $tool->setInputValue('numbers', [1]);
    $tool->setInputValue('settings', ['verbose' => 'true', 'limit' => 5]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());

    $settings = $result->getContextValues()['settings'];
    $this->assertTrue($settings['verbose']);
    $this->assertSame(5, $settings['limit']);
  }

  /**
   * Tests that getDefinition() on the event carries the correct value.
   *
   * At the top level, the definition should match the tool's input definition.
   * During recursive dispatch for items, it should be the non-multiple/item
   * version.
   *
   * @covers ::onInputTransform
   */
  public function testEventDefinitionReflectsRecursionDepth(): void {
    $definitions_seen = [];

    $this->container->get('event_dispatcher')->addListener(
      ToolInputTransformEvent::class,
      function (ToolInputTransformEvent $event) use (&$definitions_seen): void {
        $definitions_seen[] = [
          'name' => $event->getInputName(),
          'data_type' => $event->getDefinition()->getDataType(),
          'multiple' => $event->getDefinition()->isMultiple(),
        ];
      },
      // Run at priority 200 to capture before anything transforms.
      200,
    );

    $tool = $this->toolManager->createInstance('coercion_test_tool');
    $tool->setInputValue('tags', ['tag1', 'tag2']);

    // Find events for 'tags'.
    $tags_events = array_values(array_filter(
      $definitions_seen,
      fn(array $e) => $e['name'] === 'tags',
    ));

    // First event: top-level, multiple=TRUE.
    $this->assertTrue($tags_events[0]['multiple']);
    $this->assertSame('string', $tags_events[0]['data_type']);

    // Subsequent events: item-level, multiple=FALSE.
    $this->assertFalse($tags_events[1]['multiple']);
    $this->assertSame('string', $tags_events[1]['data_type']);
    $this->assertFalse($tags_events[2]['multiple']);
    $this->assertSame('string', $tags_events[2]['data_type']);
  }

  /**
   * Tests that falsy scalars are wrapped for multiple inputs.
   *
   * Regression test: the list-wrapping guard previously used !empty(), so
   * valid falsy values (0, '0') were never wrapped and failed validation
   * with "Cannot set a list with a non-array value". Only NULL is exempt
   * from wrapping.
   *
   * @covers ::onInputTransform
   */
  public function testFalsyScalarWrappedForMultipleDefinition(): void {
    $tool = $this->toolManager->createInstance('coercion_test_tool');
    $tool->setInputValue('tags', '0');
    $tool->setInputValue('enabled', TRUE);
    $tool->setInputValue('numbers', 0);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame(['0'], $result->getContextValues()['tags']);
    $this->assertSame([0], $result->getContextValues()['numbers']);
  }

  /**
   * Tests that unrecognized boolean strings fail validation loudly.
   *
   * Regression test: filter_var() without FILTER_NULL_ON_FAILURE previously
   * coerced any unrecognized string ('enabled', '2') to FALSE, silently
   * executing the tool with the wrong value. The value must instead pass
   * through untouched so typed-data validation rejects it.
   *
   * @covers ::onInputTransform
   */
  public function testUnrecognizedBooleanStringFailsValidation(): void {
    $tool = $this->toolManager->createInstance('coercion_test_tool');
    $tool->setInputValue('tags', ['a']);
    $tool->setInputValue('enabled', 'enabled');
    $tool->setInputValue('numbers', [1]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString('invalid input', (string) $result->getMessage());
  }

  /**
   * Tests that numeric strings are coerced to actual integers.
   *
   * Tools should receive typed values (int 5, not "5"), matching the type
   * fidelity invokers had under the AI module's data type converters. This
   * also covers the float-formatted integer string case ('5.0'), which the
   * primitive type constraint would otherwise reject.
   *
   * @covers ::onInputTransform
   */
  public function testNumericStringCoercion(): void {
    $tool = $this->toolManager->createInstance('coercion_test_tool');
    $tool->setInputValue('tags', ['a']);
    $tool->setInputValue('enabled', TRUE);
    $tool->setInputValue('numbers', ['5', '10', '15.0']);
    $tool->setInputValue('settings', ['limit' => '7']);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame([5, 10, 15], $result->getContextValues()['numbers']);
    $this->assertSame(7, $result->getContextValues()['settings']['limit']);

    // A numeric string for a plain (non-list) integer input.
    $tool2 = $this->toolManager->createInstance('numeric_input_tool');
    $tool2->setInputValue('number', '21');
    $tool2->execute();

    $result2 = $tool2->getResult();
    $this->assertTrue($result2->isSuccess(), (string) $tool2->getResultMessage());
    $this->assertSame(42, $tool2->getOutputValue('doubled'));
  }

}
