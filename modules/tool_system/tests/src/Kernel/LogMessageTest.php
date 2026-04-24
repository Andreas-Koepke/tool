<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_system\Kernel;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool\TypedData\MapInputDefinition;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the log_message tool.
 */
#[Group('tool')]
final class LogMessageTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'dblog',
    'tool',
    'tool_system',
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
    $this->installSchema('dblog', ['watchdog']);
    $this->toolManager = $this->container->get('plugin.manager.tool');
  }

  /**
   * Tests that the context input exposes only supported log fields.
   */
  public function testContextDefinitionIsConstrained(): void {
    $definition = $this->toolManager->getDefinition('log_message');
    $input_definitions = $definition->getInputDefinitions();

    $this->assertArrayHasKey('message', $input_definitions);
    $this->assertArrayHasKey('level', $input_definitions);
    $this->assertArrayHasKey('context', $input_definitions);
    $this->assertArrayNotHasKey('channel', $input_definitions);

    $this->assertInstanceOf(MapInputDefinition::class, $input_definitions['context']);
    $property_definitions = $input_definitions['context']->getPropertyDefinitions();
    $this->assertSame(['link'], array_keys($property_definitions));
    $this->assertSame('string', $property_definitions['link']->getDataType());
  }

  /**
   * Tests that the tool logs to the Tool API channel.
   */
  public function testLogMessageWritesToToolChannel(): void {
    $tool = $this->toolManager->createInstance('log_message');
    $tool->setInputValue('message', 'A constrained Tool API log entry.');
    $tool->setInputValue('level', 'warning');
    $tool->setInputValue('context', [
      'link' => 'https://example.com/log-entry',
    ]);
    $tool->execute();

    $result = $tool->getResult();
    $this->assertTrue($result->isSuccess());
    $this->assertTrue($tool->getOutputValue('logged'));

    $record = $this->container->get('database')
      ->select('watchdog', 'w')
      ->fields('w', ['type', 'message', 'severity', 'link'])
      ->condition('message', 'A constrained Tool API log entry.')
      ->execute()
      ->fetchAssoc();

    $this->assertIsArray($record);
    $this->assertSame('tool', $record['type']);
    $this->assertSame(RfcLogLevel::WARNING, (int) $record['severity']);
    $this->assertSame('https://example.com/log-entry', $record['link']);
  }

}
