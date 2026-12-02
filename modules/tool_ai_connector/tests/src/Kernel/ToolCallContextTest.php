<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\ai\OperationType\Chat\Tools\ToolsFunctionOutput;
use Drupal\tool\Event\ToolCallFinishedEvent;
use Drupal\tool\Event\ToolCallStartedEvent;
use Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolPluginBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the connector passes the model's tool call ID to the call events.
 *
 * @group tool_ai_connector
 */
#[Group('tool_ai_connector')]
#[RunTestsInSeparateProcesses]
final class ToolCallContextTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'serialization',
    'ai',
    'tool',
    'tool_test',
    'tool_ai_connector',
  ];

  /**
   * The contexts of the call events, in dispatch order.
   *
   * @var array<int, array>
   */
  private array $contexts = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    // The first account gets uid 1, which passes every permission check, so
    // it must exist before the account under test is created.
    $this->createUser();
    $this->setCurrentUser($this->createUser(['operate test tools', 'audit test tools']));
    $dispatcher = $this->container->get('event_dispatcher');
    foreach ([ToolCallStartedEvent::class, ToolCallFinishedEvent::class] as $event_name) {
      $dispatcher->addListener($event_name, function (ToolCallStartedEvent|ToolCallFinishedEvent $event): void {
        $this->contexts[] = $event->getContext();
      });
    }
  }

  /**
   * Tests the ID of a model's tool call reaches both events.
   */
  public function testToolCallIdReachesEvents(): void {
    $this->executeModelToolCall('call_abc');

    $expected = ['tool_ai_connector' => ['tool_call_id' => 'call_abc']];
    $this->assertSame([$expected, $expected], $this->contexts);
  }

  /**
   * Tests a tool call without an ID passes no context.
   */
  public function testToolCallWithoutIdPassesNoContext(): void {
    $this->executeModelToolCall('');

    $this->assertSame([[], []], $this->contexts);
  }

  /**
   * Tests only an empty ID counts as none.
   *
   * The ai module's conversion drops a falsy ID, so '0' is set directly.
   */
  public function testZeroToolCallIdIsPassed(): void {
    $function_call = $this->container->get('plugin.manager.ai.function_calls')
      ->createInstance('tool:declared_permission_tool');
    $function_call->setContextValue('subject', 'probe');
    $function_call->setToolsId('0');
    $function_call->execute();

    $expected = ['tool_ai_connector' => ['tool_call_id' => '0']];
    $this->assertSame([$expected, $expected], $this->contexts);
  }

  /**
   * Executes a tool call the way the ai module builds it from a response.
   *
   * @param string $tool_call_id
   *   The provider's ID for the tool call, or '' when it gave none.
   */
  private function executeModelToolCall(string $tool_call_id): void {
    $output = new ToolsFunctionOutput(NULL, $tool_call_id, ['subject' => 'probe']);
    $output->setName('tool__declared_permission_tool');
    $function_call = $this->container->get('plugin.manager.ai.function_calls')
      ->convertToolResponseToObject($output);
    $this->assertInstanceOf(ToolPluginBase::class, $function_call);
    $function_call->execute();
    $this->assertTrue($function_call->getPluginInstance()->getResult()->isSuccess());
  }

}
