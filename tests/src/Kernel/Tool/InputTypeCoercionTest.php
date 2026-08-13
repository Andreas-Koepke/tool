<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\Exception\InputException;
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

  /**
   * Creates the coercion test tool with valid required inputs preset.
   */
  protected function createToolWithRequiredInputs(): mixed {
    $tool = $this->toolManager->createInstance('coercion_test_tool');
    $tool->setInputValue('tags', ['a']);
    $tool->setInputValue('enabled', TRUE);
    $tool->setInputValue('numbers', [1]);
    return $tool;
  }

  /**
   * Tests that a JSON string for a map input is decoded.
   *
   * Child dispatch must still coerce the decoded members ("true" → TRUE,
   * "7" → 7), proving the decode happens before the recursive subscriber.
   *
   * @covers ::onInputTransform
   */
  public function testJsonStringDecodedForMap(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('settings', '{"verbose": "true", "limit": "7"}');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertTrue($result->getContextValues()['settings']['verbose']);
    $this->assertSame(7, $result->getContextValues()['settings']['limit']);
  }

  /**
   * Tests that malformed JSON for a map input is not silently decoded.
   *
   * Coercion must leave the broken string untouched; storing a raw string
   * on a map input then fails, surfaced as an InputException naming the
   * input (#3582981) so invokers can echo which input failed.
   *
   * @covers ::onInputTransform
   */
  public function testMalformedJsonForMapIsNotDecoded(): void {
    $tool = $this->createToolWithRequiredInputs();
    $this->expectException(InputException::class);
    $this->expectExceptionMessage('The settings input value is invalid');
    $tool->setInputValue('settings', '{"verbose": tru');
  }

  /**
   * Tests that a JSON string for a list input is decoded.
   *
   * @covers ::onInputTransform
   */
  public function testJsonStringDecodedForList(): void {
    $tool = $this->createToolWithRequiredInputs();
    // Items decoded from JSON still get per-item numeric coercion.
    $tool->setInputValue('numbers', '["5", "10", 15]');
    $tool->setInputValue('tags', '["x", "y"]');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame([5, 10, 15], $result->getContextValues()['numbers']);
    $this->assertSame(['x', 'y'], $result->getContextValues()['tags']);
  }

  /**
   * Tests JSON shape mismatches for lists.
   *
   * A JSON object sent to a list input must not be accepted as the list
   * value; the string falls through to plain wrapping untouched, and item
   * validation then rejects it for the integer list (#3582982). A non-JSON
   * string that merely starts with a brace is likewise wrapped as a single
   * item, which is a valid value for a string list.
   *
   * @covers ::onInputTransform
   */
  public function testJsonShapeMismatchForList(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('numbers', '{"a": 1}');
    $tool->execute();
    $result = $tool->getResult();
    $this->assertFalse($result->isSuccess());
    $this->assertStringContainsString('invalid input', (string) $result->getMessage());
    $this->assertStringContainsString('numbers', (string) $result->getMessage());

    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('tags', '{not json');
    $tool2->execute();
    $result2 = $tool2->getResult();
    $this->assertTrue($result2->isSuccess(), (string) $tool2->getResultMessage());
    $this->assertSame(['{not json'], $result2->getContextValues()['tags']);
  }

  /**
   * Tests that a single property map is wrapped for a multiple map input.
   *
   * A single item expressed as its property map is an array but not a list.
   * Without wrapping, typed data rejects it outright when a list of items is
   * expected, so callers supplying one item would have to know to wrap it
   * themselves. Nested properties must still be coerced through child
   * dispatch ("7" → 7), proving the wrap happens before the recursive
   * subscriber.
   *
   * @covers ::onInputTransform
   */
  public function testSingleMapWrappedForMultipleMapInput(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('variants', ['sku' => 'AB-1', 'quantity' => '7']);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame(
      [['sku' => 'AB-1', 'quantity' => 7]],
      $result->getContextValues()['variants'],
    );
  }

  /**
   * Tests that an existing list of maps is not wrapped again.
   *
   * @covers ::onInputTransform
   */
  public function testListOfMapsIsNotWrapped(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('variants', [
      ['sku' => 'AB-1', 'quantity' => 1],
      ['sku' => 'CD-2', 'quantity' => 2],
    ]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertCount(2, $result->getContextValues()['variants']);
    $this->assertSame(
      [
        ['sku' => 'AB-1', 'quantity' => 1],
        ['sku' => 'CD-2', 'quantity' => 2],
      ],
      $result->getContextValues()['variants'],
    );
  }

  /**
   * Tests that an empty array stays an empty list rather than being wrapped.
   *
   * An empty array is already a valid empty list, because array_is_list()
   * reports TRUE for it, so it must not become a list containing one empty
   * item.
   *
   * @covers ::onInputTransform
   */
  public function testEmptyArrayIsNotWrappedForMultipleMapInput(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('variants', []);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame([], $result->getContextValues()['variants']);
  }

  /**
   * Tests that enum near-misses snap to the canonical choice.
   *
   * @covers ::onInputTransform
   */
  public function testEnumNearMissSnapsToChoice(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('category', 'Article');
    $tool->execute();
    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame('article', $result->getContextValues()['category']);

    // Whitespace and case combined.
    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('category', ' NEWS_ITEM ');
    $tool2->execute();
    $result2 = $tool2->getResult();
    $this->assertTrue($result2->isSuccess(), (string) $tool2->getResultMessage());
    $this->assertSame('news_item', $result2->getContextValues()['category']);
  }

  /**
   * Tests that anything fuzzier than a case/whitespace miss stays invalid.
   *
   * @covers ::onInputTransform
   */
  public function testEnumTypoStillFailsValidation(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('category', 'articles');
    $tool->execute();

    $this->assertFalse($tool->getResult()->isSuccess());
  }

  /**
   * Tests that parsable datetime strings are re-emitted as ISO 8601.
   *
   * @covers ::onInputTransform
   */
  public function testDateTimeStringCoercedToIso8601(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('published_at', '2026-08-10 14:30:00');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $expected = (new \DateTimeImmutable('2026-08-10 14:30:00'))->format('c');
    $this->assertSame($expected, $result->getContextValues()['published_at']);

    // Purely numeric strings are ambiguous (PHP parses "2026" as a time of
    // day) and must pass through untouched.
    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('published_at', '2026');
    $tool2->execute();
    $result2 = $tool2->getResult();
    $this->assertTrue($result2->isSuccess(), (string) $tool2->getResultMessage());
    $this->assertSame('2026', $result2->getContextValues()['published_at']);
  }

  /**
   * Tests coercion to the datetime storage format under a DateTime marker.
   *
   * Datetime fields store UTC in an offset-less format, so emitting full ISO
   * 8601 with an offset guarantees rejection. A value with no timezone is
   * read as UTC so the wall-clock time the caller wrote is the one stored,
   * and a value carrying an offset is converted rather than refused.
   *
   * @covers ::onInputTransform
   */
  public function testDateTimeConstraintCoercedToStorageFormat(): void {
    // RFC 3339, the format the emitted JSON Schema advertises.
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('occurs_at', '2026-11-14T09:32:00-07:00');
    $tool->execute();
    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame('2026-11-14T16:32:00', $result->getContextValues()['occurs_at']);

    // Already in UTC: converted to the offset-less storage format.
    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('occurs_at', '2026-11-14T09:32:00+00:00');
    $tool2->execute();
    $result2 = $tool2->getResult();
    $this->assertTrue($result2->isSuccess(), (string) $tool2->getResultMessage());
    $this->assertSame('2026-11-14T09:32:00', $result2->getContextValues()['occurs_at']);

    // The legacy ISO 8601 offset spelling is accepted too.
    $tool3 = $this->createToolWithRequiredInputs();
    $tool3->setInputValue('occurs_at', '2026-11-14T09:32:00-0700');
    $tool3->execute();
    $result3 = $tool3->getResult();
    $this->assertTrue($result3->isSuccess(), (string) $tool3->getResultMessage());
    $this->assertSame('2026-11-14T16:32:00', $result3->getContextValues()['occurs_at']);

    // A value already in the storage format carries no offset to convert and
    // is passed through untouched. The storage format is itself offset-less
    // and understood as UTC, so this is a no-op rather than a guess.
    $tool4 = $this->createToolWithRequiredInputs();
    $tool4->setInputValue('occurs_at', '2026-11-14T09:32:00');
    $tool4->execute();
    $result4 = $tool4->getResult();
    $this->assertTrue($result4->isSuccess(), (string) $tool4->getResultMessage());
    $this->assertSame('2026-11-14T09:32:00', $result4->getContextValues()['occurs_at']);
  }

  /**
   * Tests coercion to the date storage format under a DateOnly marker.
   *
   * Date-only targets store Y-m-d and carry no time to convert, so the value
   * is formatted in its own timezone. Converting to UTC first could roll the
   * value onto a different calendar day than the caller named.
   *
   * @covers ::onInputTransform
   */
  public function testDateOnlyConstraintCoercedToDateStorageFormat(): void {
    // A bare date is already in the target format.
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('starts_on', '2026-11-14');
    $tool->execute();
    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame('2026-11-14', $result->getContextValues()['starts_on']);

    // A date carrying a time is not a date: which calendar day it lands on
    // depends on a timezone the target has no way to apply. Coercion leaves
    // it untouched rather than silently truncating, and the DateOnly
    // constraint then reports it.
    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('starts_on', '2026-11-14T23:30:00-07:00');
    $tool2->execute();
    $result2 = $tool2->getResult();
    $this->assertFalse($result2->isSuccess());
    $this->assertStringContainsString('starts_on', (string) $result2->getMessage());
    $this->assertStringContainsString('Y-m-d', (string) $result2->getMessage());
  }

  /**
   * Tests that values a declared target cannot resolve are never invented.
   *
   * PHP's constructor reads whitespace as the current time and "tomorrow" as
   * a real date, neither of which the caller asked for. None of these match
   * an accepted format, so coercion leaves them exactly as supplied and the
   * target's own constraints decide — for a real datetime field, none of them
   * match the storage format, so validation reports them.
   *
   * @covers ::onInputTransform
   */
  public function testAmbiguousDateTimeNeverInvented(): void {
    $cases = [
      'bare date for a datetime target' => '2026-11-14',
      'relative expression' => 'tomorrow',
      'whitespace' => '   ',
    ];
    foreach ($cases as $label => $value) {
      $tool = $this->createToolWithRequiredInputs();
      $tool->setInputValue('occurs_at', $value);
      $tool->execute();
      $result = $tool->getResult();
      $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
      $this->assertSame($value, $result->getContextValues()['occurs_at'], $label);
    }

    // A genuinely unparsable value is reported by the constraint.
    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('occurs_at', 'not-a-date');
    $tool2->execute();
    $result2 = $tool2->getResult();
    $this->assertFalse($result2->isSuccess());
    $this->assertStringContainsString('occurs_at', (string) $result2->getMessage());
  }

  /**
   * Tests that an empty string on an optional datetime input becomes NULL.
   *
   * The empty string must never reach the parser: PHP reads it as the current
   * time, so a required datetime input given '' would silently store "now".
   * For an optional input the earlier empty-string branch resolves it to NULL,
   * and for a required one no accepted format matches, so validation reports
   * it instead.
   *
   * @covers ::onInputTransform
   */
  public function testEmptyStringDateTimeIsNotReadAsNow(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('occurs_at', '');
    $tool->execute();
    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertNull($result->getContextValues()['occurs_at']);
  }

  /**
   * Tests timestamp coercion from numeric strings, dates, and floats.
   *
   * @covers ::onInputTransform
   */
  public function testTimestampCoercion(): void {
    // Numeric string → int.
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('happened_at', '1700000000');
    $tool->execute();
    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame(1700000000, $result->getContextValues()['happened_at']);

    // Parseable date string → Unix timestamp.
    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('happened_at', '2023-11-14T22:13:20+00:00');
    $tool2->execute();
    $result2 = $tool2->getResult();
    $this->assertTrue($result2->isSuccess(), (string) $tool2->getResultMessage());
    $this->assertSame(1700000000, $result2->getContextValues()['happened_at']);

    // Integral float → int.
    $tool3 = $this->createToolWithRequiredInputs();
    $tool3->setInputValue('happened_at', 1700000000.0);
    $tool3->execute();
    $result3 = $tool3->getResult();
    $this->assertTrue($result3->isSuccess(), (string) $tool3->getResultMessage());
    $this->assertSame(1700000000, $result3->getContextValues()['happened_at']);

    // Unparsable strings stay for validation.
    $tool4 = $this->createToolWithRequiredInputs();
    $tool4->setInputValue('happened_at', 'not-a-date');
    $tool4->execute();
    $this->assertFalse($tool4->getResult()->isSuccess());
  }

  /**
   * Tests that integral floats are coerced for integer inputs.
   *
   * @covers ::onInputTransform
   */
  public function testIntegralFloatCoercedForInteger(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('threshold', 7.0);
    $tool->setInputValue('numbers', [5.0, 10.0]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame(7, $result->getContextValues()['threshold']);
    $this->assertSame([5, 10], $result->getContextValues()['numbers']);

    // Fractional floats stay for validation.
    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('threshold', 7.5);
    $tool2->execute();
    $this->assertFalse($tool2->getResult()->isSuccess());
  }

  /**
   * Tests that JSON numbers are coerced to strings for decimal inputs.
   *
   * Decimals travel as strings to preserve precision, but the schema's
   * numeric look invites bare JSON numbers.
   *
   * @covers ::onInputTransform
   */
  public function testNumberCoercedToStringForDecimal(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('price', 19.99);
    $tool->execute();
    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertSame('19.99', $result->getContextValues()['price']);

    // Integers and integral floats coerce to their canonical string form.
    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('price', 5);
    $tool2->execute();
    $result2 = $tool2->getResult();
    $this->assertTrue($result2->isSuccess(), (string) $tool2->getResultMessage());
    $this->assertSame('5', $result2->getContextValues()['price']);

    // Small-magnitude floats must emit fixed-point form, never the exponent
    // notation a plain cast produces ("1.0E-7"), which validation rejects.
    $tool4 = $this->createToolWithRequiredInputs();
    $tool4->setInputValue('price', 0.0000001);
    $tool4->execute();
    $result4 = $tool4->getResult();
    $this->assertTrue($result4->isSuccess(), (string) $tool4->getResultMessage());
    $this->assertSame('0.0000001', $result4->getContextValues()['price']);

    // Non-scalar values stay for validation.
    $tool3 = $this->createToolWithRequiredInputs();
    $tool3->setInputValue('price', ['not', 'a', 'decimal']);
    $tool3->execute();
    $this->assertFalse($tool3->getResult()->isSuccess());
  }

  /**
   * Tests that integers 0/1 are coerced for boolean inputs.
   *
   * @covers ::onInputTransform
   */
  public function testIntegerCoercedForBoolean(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('enabled', 1);
    $tool->execute();
    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertTrue($result->getContextValues()['enabled']);

    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('enabled', 0);
    $tool2->execute();
    $result2 = $tool2->getResult();
    $this->assertTrue($result2->isSuccess(), (string) $tool2->getResultMessage());
    $this->assertFalse($result2->getContextValues()['enabled']);

    // Other integers stay for validation.
    $tool3 = $this->createToolWithRequiredInputs();
    $tool3->setInputValue('enabled', 2);
    $tool3->execute();
    $this->assertFalse($tool3->getResult()->isSuccess());
  }

  /**
   * Tests that an empty string means "no value" for optional inputs.
   *
   * @covers ::onInputTransform
   */
  public function testEmptyStringCoercedToNullForOptionalNonString(): void {
    $tool = $this->createToolWithRequiredInputs();
    $tool->setInputValue('threshold', '');
    $tool->setInputValue('settings', '');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess(), (string) $tool->getResultMessage());
    $this->assertNull($result->getContextValues()['threshold']);
    $this->assertNull($result->getContextValues()['settings']);

    // Optional string inputs keep an empty string — it is a valid value.
    $tool2 = $this->createToolWithRequiredInputs();
    $tool2->setInputValue('category', '');
    $tool2->execute();
    // '' is not among the choices, so Choice validation must reject it
    // rather than the coercion silently nulling it.
    $this->assertFalse($tool2->getResult()->isSuccess());
  }

}
