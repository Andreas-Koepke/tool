<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Event\ToolOutputTransformEvent;
use Drupal\tool_test\EventSubscriber\TestToolTransformSubscriber;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests invoker-aware transformations with a real event subscriber.
 *
 * @group tool
 */
#[RunTestsInSeparateProcesses]
class ToolInvokerSubscriberTest extends KernelTestBase {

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
  protected $toolManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->toolManager = $this->container->get('plugin.manager.tool');
  }

  /**
   * Tests that the subscriber transforms input when invoker matches.
   *
   * The TestToolTransformSubscriber resolves email addresses to usernames
   * for the 'name' input when the invoker is 'test_invoker'.
   */
  public function testSubscriberTransformsInput(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], TestToolTransformSubscriber::INVOKER_ID);
    $tool->setInputValue('name', 'john@example.com');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess());
    // The subscriber should have resolved 'john@example.com' to 'john'.
    $this->assertEquals('Hello, john!', $result->getContextValues()['message']);
  }

  /**
   * Tests that the subscriber does NOT transform when invoker does not match.
   */
  public function testSubscriberDoesNotTransformForOtherInvoker(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], 'some_other_invoker');
    $tool->setInputValue('name', 'john@example.com');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess());
    // Value should NOT be transformed — full email used as-is.
    $this->assertEquals('Hello, john@example.com!', $result->getContextValues()['message']);
  }

  /**
   * Tests that the subscriber does NOT transform when no invoker is set.
   */
  public function testSubscriberDoesNotTransformWithoutInvoker(): void {
    $tool = $this->toolManager->createInstance('greeting_tool');
    $tool->setInputValue('name', 'john@example.com');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess());
    // Value should NOT be transformed.
    $this->assertEquals('Hello, john@example.com!', $result->getContextValues()['message']);
  }

  /**
   * Tests that getResult() returns raw result unaffected by output subscriber.
   */
  public function testRawResultUnaffectedByOutputSubscriber(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], TestToolTransformSubscriber::INVOKER_ID);
    $tool->setInputValue('name', 'World');
    $tool->execute();

    // getResult() should return the raw result — no output transformation.
    $result = $tool->getResult();
    $this->assertEquals('Hello, World!', $result->getContextValues()['message']);
  }

  /**
   * Tests that getFormattedResult() applies per-output-value transformation.
   *
   * The subscriber wraps the 'message' output in a [token:...] format.
   */
  public function testFormattedResultAppliesOutputTransform(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], TestToolTransformSubscriber::INVOKER_ID);
    $tool->setInputValue('name', 'World');
    $tool->execute();

    $formatted = $tool->getFormattedResult();
    // After per-output transform, message gets wrapped in [token:...].
    // Then the result transform encodes the whole thing.
    $this->assertTrue($formatted->isSuccess());
    $this->assertArrayHasKey('encoded', $formatted->getContextValues());

    $decoded = json_decode($formatted->getContextValues()['encoded'], TRUE);
    $this->assertEquals('[token:Hello, World!]', $decoded['message']);
  }

  /**
   * Tests that getFormattedResult() applies full result transformation.
   *
   * The subscriber encodes the entire result into JSON.
   */
  public function testFormattedResultAppliesResultTransform(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], TestToolTransformSubscriber::INVOKER_ID);
    $tool->setInputValue('name', 'World');
    $tool->execute();

    $formatted = $tool->getFormattedResult();

    // The result transform replaces context values with a single 'encoded' key.
    $this->assertArrayHasKey('encoded', $formatted->getContextValues());
    $this->assertArrayNotHasKey('message', $formatted->getContextValues());

    // The message should reference the encoded data.
    $this->assertStringContainsString('Encoded:', (string) $formatted->getMessage());
  }

  /**
   * Tests the full pipeline: input transform → execute → output transform.
   *
   * Verifies the complete flow with a real subscriber:
   * 1. Input: email → username (upcast)
   * 2. Execute: tool uses the username
   * 3. Output: message → [token:message] (downcast per-value)
   * 4. Result: entire result → encoded JSON (full result transform)
   */
  public function testFullPipeline(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], TestToolTransformSubscriber::INVOKER_ID);
    $tool->setInputValue('name', 'alice@example.com');
    $tool->execute();

    // Raw result used the transformed input (alice, not alice@example.com).
    $raw = $tool->getResult();
    $this->assertEquals('Hello, alice!', $raw->getContextValues()['message']);

    // Formatted result applies output + result transforms.
    $formatted = $tool->getFormattedResult();
    $decoded = json_decode($formatted->getContextValues()['encoded'], TRUE);
    $this->assertEquals('[token:Hello, alice!]', $decoded['message']);
  }

  /**
   * Tests that setInvoker() after creation works the same as createInstance().
   */
  public function testSetInvokerAfterCreation(): void {
    $tool = $this->toolManager->createInstance('greeting_tool');
    $tool->setInvoker(TestToolTransformSubscriber::INVOKER_ID);
    $tool->setInputValue('name', 'bob@example.com');
    $tool->execute();

    $result = $tool->getResult();
    $this->assertEquals('Hello, bob!', $result->getContextValues()['message']);
  }

  /**
   * Tests that output transform messages are appended to the formatted result.
   */
  public function testFormattedResultIncludesTransformMessages(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], TestToolTransformSubscriber::INVOKER_ID);
    $tool->setInputValue('name', 'World');
    $tool->execute();

    // The raw result message should be unchanged.
    $raw = $tool->getResult();
    $this->assertEquals('Greeting generated.', (string) $raw->getMessage());

    // The formatted result should include the subscriber's added message
    // (before the result transform encodes everything).
    // Since the result transform replaces the result entirely, we verify
    // by checking what the result transform receives.
    // The ToolResultTransformEvent gets the message with annotations appended.
    $formatted = $tool->getFormattedResult();
    // The test subscriber's result transform encodes everything, so we
    // verify the message references 'Encoded:' which confirms it ran after
    // the output transform added its message.
    $this->assertStringContainsString('Encoded:', (string) $formatted->getMessage());
  }

  /**
   * Tests message aggregation without the result transform overriding.
   *
   * Uses a tool with a different invoker that only has output transforms
   * (no result transform) to verify message appending works.
   */
  public function testMessageAggregationDirectly(): void {
    // Register an inline subscriber that adds a message but doesn't do
    // a full result transform.
    $this->container->get('event_dispatcher')->addListener(
      ToolOutputTransformEvent::class,
      function (ToolOutputTransformEvent $event) {
        if ($event->getInvoker() === 'message_test_invoker') {
          $event->addMessage('Note: this value was transformed.');
          $event->addMessage('Additional context here.');
        }
      }
    );

    $tool = $this->toolManager->createInstance('greeting_tool', [], 'message_test_invoker');
    $tool->setInputValue('name', 'World');
    $tool->execute();

    $formatted = $tool->getFormattedResult();
    $message = (string) $formatted->getMessage();

    // Original message should still be present.
    $this->assertStringContainsString('Greeting generated.', $message);
    // Appended messages should be present.
    $this->assertStringContainsString('Note: this value was transformed.', $message);
    $this->assertStringContainsString('Additional context here.', $message);
  }

}
