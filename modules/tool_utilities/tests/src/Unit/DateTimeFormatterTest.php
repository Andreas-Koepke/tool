<?php

namespace Drupal\Tests\tool_utilities\Unit;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\Entity\DateFormat;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\ExecutableResult;
use Drupal\tool_utilities\Plugin\tool\Tool\DateTimeFormatter;

/**
 * Tests the DateTimeFormatter tool.
 *
 * @coversDefaultClass \Drupal\tool_utilities\Plugin\tool\Tool\DateTimeFormatter
 * @group tool_utilities
 */
class DateTimeFormatterTest extends UnitTestCase {

  /**
   * The date formatter service mock.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $dateFormatter;

  /**
   * The entity type manager service mock.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $entityTypeManager;

  /**
   * The tool instance.
   *
   * @var \Drupal\tool_utilities\Plugin\tool\Tool\DateTimeFormatter
   */
  protected DateTimeFormatter $tool;

  /**
   * The container builder.
   *
   * @var \Drupal\Core\DependencyInjection\ContainerBuilder
   */
  protected ContainerBuilder $container;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->dateFormatter = $this->createMock(DateFormatterInterface::class);
    $this->entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);

    $configuration = [];
    $plugin_id = 'date_time_formatter';
    $plugin_definition = [];

    $account = $this->createMock(AccountInterface::class);

    $this->container = new ContainerBuilder();
    $this->container->set('date.formatter', $this->dateFormatter);
    $this->container->set('entity_type.manager', $this->entityTypeManager);
    $this->container->set('current_user', $account);

    \Drupal::setContainer($this->container);

    $this->tool = DateTimeFormatter::create($this->container, $configuration, $plugin_id, $plugin_definition);
    $this->tool->setStringTranslation($this->getStringTranslationStub());
  }

  /**
   * Tests the tool with a timestamp input.
   */
  public function testTimestampInput(): void {
    // 2026-02-07 00:00:00 UTC.
    $timestamp = 1770422400;
    $formatted = '2026-02-07 00:00:00';

    $this->dateFormatter->expects($this->once())
      ->method('format')
      ->with($timestamp, 'custom', 'Y-m-d H:i:s', NULL, NULL)
      ->willReturn($formatted);

    $this->entityTypeManager->expects($this->any())
      ->method('hasDefinition')
      ->willReturn(FALSE);

    $values = [
      'input_value' => (string) $timestamp,
      'output_format' => 'Y-m-d H:i:s',
    ];

    $result = $this->invokeDoExecute($values);
    $this->assertTrue($result->isSuccess());
    $this->assertEquals($formatted, $result->getContextValues()['formatted_date']);
  }

  /**
   * Tests the tool with a string input.
   */
  public function testStringInput(): void {
    $input = '2026-02-07 12:00:00';
    $timestamp = strtotime($input);
    $formatted = '2026-02-07 12:00:00';

    $this->dateFormatter->expects($this->once())
      ->method('format')
      ->with($timestamp, 'custom', 'Y-m-d H:i:s', NULL, NULL)
      ->willReturn($formatted);

    $this->entityTypeManager->expects($this->any())
      ->method('hasDefinition')
      ->willReturn(FALSE);

    $values = ['input_value' => $input];
    $result = $this->invokeDoExecute($values);
    $this->assertTrue($result->isSuccess());
  }

  /**
   * Tests the tool with a timezone input.
   */
  public function testTimezoneInput(): void {
    $input = '2026-02-07 12:00:00';
    $timezone = 'America/New_York';

    $date = new \DateTime($input, new \DateTimeZone($timezone));
    $timestamp = $date->getTimestamp();

    $this->dateFormatter->expects($this->once())
      ->method('format')
      ->with($timestamp, 'custom', 'Y-m-d H:i:s', $timezone, NULL)
      ->willReturn('formatted');

    $this->entityTypeManager->expects($this->any())
      ->method('hasDefinition')
      ->willReturn(FALSE);

    $values = [
      'input_value' => $input,
      'timezone' => $timezone,
    ];
    $result = $this->invokeDoExecute($values);
    $this->assertTrue($result->isSuccess());
  }

  /**
   * Tests the tool with relative output enabled.
   */
  public function testRelativeOutput(): void {
    // 1 hour ago.
    $timestamp = time() - 3600;
    $formatted = '1 hour ago';

    $this->dateFormatter->expects($this->once())
      ->method('formatTimeDiffSince')
      ->with($timestamp, [])
      ->willReturn($formatted);

    $values = [
      'input_value' => (string) $timestamp,
      'relative' => TRUE,
    ];
    $result = $this->invokeDoExecute($values);
    $this->assertTrue($result->isSuccess());
    $this->assertEquals($formatted, $result->getContextValues()['formatted_date']);
  }

  /**
   * Tests the tool with a custom date format entity.
   */
  public function testDateFormatType(): void {
    // 2026-02-07 00:00:00 UTC
    $timestamp = 1770422400;
    $formatted = '02/07/2026';

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->expects($this->once())
      ->method('load')
      ->with('short')
      ->willReturn($this->createMock(DateFormat::class));

    $this->entityTypeManager->expects($this->once())
      ->method('hasDefinition')
      ->with('date_format')
      ->willReturn(TRUE);

    $this->entityTypeManager->expects($this->once())
      ->method('getStorage')
      ->with('date_format')
      ->willReturn($storage);

    $this->dateFormatter->expects($this->once())
      ->method('format')
      ->with($timestamp, 'short', '', NULL, NULL)
      ->willReturn($formatted);

    $values = [
      'input_value' => (string) $timestamp,
      'output_format' => 'short',
    ];
    $result = $this->invokeDoExecute($values);
    $this->assertTrue($result->isSuccess());
  }

  /**
   * Invokes the protected doExecute method on the tool.
   *
   * @param array $values
   *   The input values for the tool.
   *
   * @return \Drupal\tool\ExecutableResult
   *   The result of the tool execution.
   */
  protected function invokeDoExecute(array $values): ExecutableResult {
    if (!isset($values['output_format'])) {
      $values['output_format'] = 'Y-m-d H:i:s';
    }
    $reflection = new \ReflectionClass($this->tool);
    $method = $reflection->getMethod('doExecute');
    $method->setAccessible(TRUE);
    return $method->invoke($this->tool, $values);
  }

}
