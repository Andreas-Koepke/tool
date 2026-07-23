<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Event\ToolDefinitionNormalizeEvent;
use Drupal\tool\Tool\ToolDefinitionNormalizeDirection;
use Drupal\tool_test\EventSubscriber\TestToolTransformSubscriber;

/**
 * Tests invoker-aware definition normalization via ToolDefinitionSerializer.
 *
 * @group tool
 */
class ToolDefinitionNormalizeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'tool',
    'tool_test',
    'user',
    'serialization',
  ];

  /**
   * The tool plugin manager.
   *
   * @var \Drupal\tool\Tool\ToolManager
   */
  protected $toolManager;

  /**
   * The tool definition serializer.
   *
   * @var \Drupal\tool\Normalizer\ToolDefinitionSerializer
   */
  protected $definitionSerializer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->toolManager = $this->container->get('plugin.manager.tool');
    $this->definitionSerializer = $this->container->get('tool.definition_serializer');
  }

  /**
   * Tests that input definitions are normalized without transformation when
   * no invoker is set.
   */
  public function testInputDefinitionsWithoutInvoker(): void {
    $tool = $this->toolManager->createInstance('greeting_tool');

    $normalized = $this->definitionSerializer->normalizeInputDefinitions($tool);

    $this->assertArrayHasKey('name', $normalized);
    // Without invoker, the definition should remain as-is (string type).
    $this->assertEquals('string', $normalized['name']['type']);
    // Description should come from the original definition.
    $this->assertStringContainsString('Name', $normalized['name']['description']);
  }

  /**
   * Tests that input definitions are transformed when invoker is set.
   *
   * The test subscriber replaces the 'name' input definition with one
   * describing an email address.
   */
  public function testInputDefinitionsWithInvoker(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], TestToolTransformSubscriber::INVOKER_ID);

    $normalized = $this->definitionSerializer->normalizeInputDefinitions($tool);

    $this->assertArrayHasKey('name', $normalized);
    // The subscriber should have replaced the definition.
    $this->assertStringContainsString('email', strtolower($normalized['name']['description']));
  }

  /**
   * Tests that output definitions are transformed when invoker is set.
   *
   * The test subscriber replaces the 'message' output definition with one
   * describing a token format.
   */
  public function testOutputDefinitionsWithInvoker(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], TestToolTransformSubscriber::INVOKER_ID);

    $normalized = $this->definitionSerializer->normalizeOutputDefinitions($tool);

    $this->assertArrayHasKey('message', $normalized);
    // The subscriber should have replaced the definition.
    $this->assertStringContainsString('token', strtolower($normalized['message']['description']));
  }

  /**
   * Tests that output definitions are NOT transformed for a different invoker.
   */
  public function testOutputDefinitionsWithDifferentInvoker(): void {
    $tool = $this->toolManager->createInstance('greeting_tool', [], 'some_other_invoker');

    $normalized = $this->definitionSerializer->normalizeOutputDefinitions($tool);

    $this->assertArrayHasKey('message', $normalized);
    // Should remain as original — no token description.
    $this->assertStringContainsString('Message', $normalized['message']['description']);
  }

  /**
   * Tests that the event carries the correct direction for inputs.
   */
  public function testEventDirectionForInputs(): void {
    $directions = [];

    $this->container->get('event_dispatcher')->addListener(
      ToolDefinitionNormalizeEvent::class,
      function (ToolDefinitionNormalizeEvent $event) use (&$directions) {
        $directions[] = $event->getDirection();
      }
    );

    $tool = $this->toolManager->createInstance('greeting_tool', [], 'test_direction');
    $this->definitionSerializer->normalizeInputDefinitions($tool);

    foreach ($directions as $direction) {
      $this->assertSame(ToolDefinitionNormalizeDirection::Input, $direction);
    }
  }

  /**
   * Tests that the event carries the correct direction for outputs.
   */
  public function testEventDirectionForOutputs(): void {
    $directions = [];

    $this->container->get('event_dispatcher')->addListener(
      ToolDefinitionNormalizeEvent::class,
      function (ToolDefinitionNormalizeEvent $event) use (&$directions) {
        $directions[] = $event->getDirection();
      }
    );

    $tool = $this->toolManager->createInstance('greeting_tool', [], 'test_direction');
    $this->definitionSerializer->normalizeOutputDefinitions($tool);

    foreach ($directions as $direction) {
      $this->assertSame(ToolDefinitionNormalizeDirection::Output, $direction);
    }
  }

  /**
   * Tests that the event carries the correct tool ID and definition name.
   */
  public function testEventCarriesCorrectContext(): void {
    $events = [];

    $this->container->get('event_dispatcher')->addListener(
      ToolDefinitionNormalizeEvent::class,
      function (ToolDefinitionNormalizeEvent $event) use (&$events) {
        $events[] = [
          'name' => $event->getName(),
          'tool_id' => $event->getToolId(),
          'invoker' => $event->getInvoker(),
        ];
      }
    );

    $tool = $this->toolManager->createInstance('greeting_tool', [], 'my_invoker');
    $this->definitionSerializer->normalizeInputDefinitions($tool);

    $this->assertNotEmpty($events);
    // Should have events for 'name' and 'greeting' inputs.
    $names = array_column($events, 'name');
    $this->assertContains('name', $names);
    $this->assertContains('greeting', $names);

    // All should carry the correct tool ID and invoker.
    foreach ($events as $event) {
      $this->assertEquals('greeting_tool', $event['tool_id']);
      $this->assertEquals('my_invoker', $event['invoker']);
    }
  }

  /**
   * Tests that definitions without invoker context are not dispatched.
   *
   * When no invoker is set on the tool, the normalizer context won't have
   * the required fields, so no event should fire.
   */
  public function testNoEventWithoutInvoker(): void {
    $eventCount = 0;

    $this->container->get('event_dispatcher')->addListener(
      ToolDefinitionNormalizeEvent::class,
      function () use (&$eventCount) {
        $eventCount++;
      }
    );

    $tool = $this->toolManager->createInstance('greeting_tool');
    $this->definitionSerializer->normalizeInputDefinitions($tool);

    // No invoker set = no events dispatched (context check fails in normalizer).
    $this->assertEquals(0, $eventCount);
  }

}
