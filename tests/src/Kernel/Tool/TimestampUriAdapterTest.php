<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tool\Form\ConfigureToolPluginForm;
use Drupal\tool_explorer\Form\ToolExecuteForm;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the tool forms for timestamp and uri inputs.
 *
 * Neither data type had an adapter, so the forms printed "not defined" in
 * place of a widget (#3583123).
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class TimestampUriAdapterTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'serialization',
    'tool',
    'tool_explorer',
    'tool_test',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->installEntitySchema('user');
    // The first account gets uid 1, which passes every access check.
    $this->setCurrentUser($this->createUser());
  }

  /**
   * Tests a timestamp gets a datetime widget and a uri a textfield.
   */
  public function testBuildRendersWidgets(): void {
    $form = $this->container->get('form_builder')
      ->getForm(ToolExecuteForm::class, 'timestamp_uri_input_tool');

    $this->assertSame('datetime', $form['happened_at']['value']['#type']);
    $this->assertSame('textfield', $form['link']['value']['#type']);
    $this->assertSame(2048, $form['link']['value']['#maxlength']);
  }

  /**
   * Tests a submitted date reaches the tool as a Unix timestamp.
   */
  public function testSubmitPassesTimestamp(): void {
    $form_state = $this->submit(['happened_at' => ['value' => ['date' => '2026-10-23', 'time' => '14:30:00']]]);

    $this->assertSame([], $form_state->getErrors());
    // The element reads the date in the current user's timezone.
    $entered = new \DateTimeImmutable('2026-10-23 14:30:00', new \DateTimeZone(date_default_timezone_get()));
    $this->assertSame($entered->getTimestamp(), $form_state->get('tool_plugin')->getOutputValue('happened_at'));
  }

  /**
   * Tests a uri that a url element would refuse reaches the tool.
   */
  public function testSubmitPassesUri(): void {
    $form_state = $this->submit(['link' => ['value' => 'internal:/node/1']]);

    $this->assertSame([], $form_state->getErrors());
    $this->assertSame('internal:/node/1', $form_state->get('tool_plugin')->getOutputValue('link'));
  }

  /**
   * Tests a uri without a scheme fails validation on its field.
   */
  public function testSubmitRejectsUriWithoutScheme(): void {
    $form_state = $this->submit(['link' => ['value' => 'node/1']]);

    $this->assertArrayHasKey('link][value', $form_state->getErrors());
    $this->assertFalse($form_state->get('tool_plugin')->hasExecuted());
  }

  /**
   * Tests empty optional inputs reach the tool as NULL.
   */
  public function testSubmitEmptyPassesNull(): void {
    $form_state = $this->submit([]);

    $this->assertSame([], $form_state->getErrors());
    $tool = $form_state->get('tool_plugin');
    $this->assertNull($tool->getOutputValue('happened_at'));
    $this->assertNull($tool->getOutputValue('link'));
  }

  /**
   * Tests the configure form shows a stored timestamp at the same moment.
   */
  public function testConfigureFormShowsStoredTimestamp(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('timestamp_uri_input_tool');
    $tool->setInputValue('happened_at', 1792758600);
    $form_object = ConfigureToolPluginForm::create($this->container);
    $form_object->setPlugin($tool);

    $form = $form_object->buildConfigurationForm([], new FormState());

    $default = $form['happened_at']['value']['#default_value'];
    $this->assertInstanceOf(DrupalDateTime::class, $default);
    $this->assertSame(1792758600, $default->getTimestamp());
  }

  /**
   * Submits the Explorer's execute form for the test tool.
   *
   * @param array $values
   *   The submitted values.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   The form state after submission.
   */
  private function submit(array $values): FormStateInterface {
    $form_state = new FormState();
    $form_state->setValues($values);
    $this->container->get('form_builder')
      ->submitForm(ToolExecuteForm::class, $form_state, 'timestamp_uri_input_tool');
    return $form_state;
  }

}
