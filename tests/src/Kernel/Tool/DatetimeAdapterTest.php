<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Datetime\Element\Datetime;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tool\Form\ConfigureToolPluginForm;
use Drupal\tool\Form\ExecuteToolPluginForm;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool_explorer\Form\ToolExecuteForm;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the tool forms for datetime inputs and inputs without a widget.
 *
 * A datetime_iso8601 input had no adapter, so the forms printed "not defined"
 * in place of a widget. A required input without a widget passed validation
 * and threw on submit (#3583117).
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class DatetimeAdapterTest extends KernelTestBase {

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
   * Tests every datetime input gets a datetime widget.
   */
  public function testBuildRendersDatetimeWidgets(): void {
    $form = $this->container->get('form_builder')
      ->getForm(ToolExecuteForm::class, 'datetime_input_tool');

    foreach (['published_at', 'starts_on', 'occurs_at'] as $name) {
      $this->assertSame('datetime', $form[$name]['value']['#type'], $name);
    }
    $this->assertSame('none', $form['starts_on']['value']['#date_time_element']);
    $this->assertSame('time', $form['occurs_at']['value']['#date_time_element']);
  }

  /**
   * Tests a submitted date and time reach the tool in the declared format.
   */
  public function testSubmitPassesDateAndTime(): void {
    $form_state = new FormState();
    $form_state->setValues([
      'published_at' => ['value' => ['date' => '2026-10-23', 'time' => '14:30:00']],
      'starts_on' => ['value' => ['date' => '2026-10-23']],
      'occurs_at' => ['value' => ['date' => '2026-10-23', 'time' => '14:30:00']],
    ]);
    $this->container->get('form_builder')
      ->submitForm(ToolExecuteForm::class, $form_state, 'datetime_input_tool');

    $this->assertSame([], $form_state->getErrors());
    $tool = $form_state->get('tool_plugin');
    $this->assertInstanceOf(ToolInterface::class, $tool);
    $this->assertTrue($tool->getResult()->isSuccess(), (string) $tool->getResult()->getMessage());
    // The element reads the date in the current user's timezone.
    $entered = new \DateTimeImmutable('2026-10-23 14:30:00', new \DateTimeZone(date_default_timezone_get()));
    $this->assertSame($entered->format('c'), $tool->getOutputValue('published_at'));
    $this->assertSame('2026-10-23', $tool->getOutputValue('starts_on'));
    $this->assertSame($entered->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s'), $tool->getOutputValue('occurs_at'));
  }

  /**
   * Tests empty optional datetime inputs reach the tool as NULL.
   */
  public function testSubmitEmptyPassesNull(): void {
    $form_state = new FormState();
    $this->container->get('form_builder')
      ->submitForm(ToolExecuteForm::class, $form_state, 'datetime_input_tool');

    $this->assertSame([], $form_state->getErrors());
    $tool = $form_state->get('tool_plugin');
    $this->assertTrue($tool->getResult()->isSuccess(), (string) $tool->getResult()->getMessage());
    foreach (['published_at', 'starts_on', 'occurs_at'] as $name) {
      $this->assertNull($tool->getOutputValue($name), $name);
    }
  }

  /**
   * Tests the configure form shows a stored value at the same moment.
   *
   * A stored date and time without an offset is UTC; a stored date is shown
   * on the same calendar day.
   */
  public function testConfigureFormShowsStoredValue(): void {
    date_default_timezone_set('Australia/Sydney');
    $tool = $this->container->get('plugin.manager.tool')->createInstance('datetime_input_tool');
    $tool->setInputValue('occurs_at', '2026-10-23T12:30:00');
    $tool->setInputValue('starts_on', '2026-10-23');
    $form_object = ConfigureToolPluginForm::create($this->container);
    $form_object->setPlugin($tool);

    $form = $form_object->buildConfigurationForm([], new FormState());

    $occurs_at = $form['occurs_at']['value']['#default_value'];
    $this->assertInstanceOf(DrupalDateTime::class, $occurs_at);
    $this->assertSame((new \DateTimeImmutable('2026-10-23T12:30:00Z'))->getTimestamp(), $occurs_at->getTimestamp());
    $starts_on = $form['starts_on']['value']['#default_value'];
    $this->assertInstanceOf(DrupalDateTime::class, $starts_on);
    $this->assertSame('2026-10-23', $starts_on->format('Y-m-d'));
  }

  /**
   * Tests a stored date stays on its day west of UTC.
   *
   * Read as UTC midnight, a date would be shown as the day before, both for
   * a date-only input and for an unmarked input holding a bare date.
   */
  public function testConfigureFormShowsStoredDateWestOfUtc(): void {
    date_default_timezone_set('America/New_York');
    $tool = $this->container->get('plugin.manager.tool')->createInstance('datetime_input_tool');
    $tool->setInputValue('starts_on', '2026-10-23');
    $tool->setInputValue('published_at', '2026-10-23');
    $form_object = ConfigureToolPluginForm::create($this->container);
    $form_object->setPlugin($tool);

    $form = $form_object->buildConfigurationForm([], new FormState());

    foreach (['starts_on', 'published_at'] as $name) {
      // The element shows its default value in the user's timezone.
      $element = $form[$name]['value'] + $this->container->get('element_info')->getInfo('datetime');
      $shown = Datetime::valueCallback($element, FALSE, new FormState());
      $this->assertSame('2026-10-23', $shown['date'], $name);
    }
  }

  /**
   * Tests the configure form stores a submitted date and time in UTC.
   */
  public function testConfigureFormStoresSubmittedValue(): void {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('datetime_input_tool');
    $form_object = ConfigureToolPluginForm::create($this->container);
    $form_object->setPlugin($tool);
    $form_state = new FormState();
    $form = $form_object->buildConfigurationForm([], $form_state);
    // The form is not run through the form builder, so give the subform
    // extraction the #parents it would have been processed with, and the
    // value the datetime element's validation would have left.
    $form['#parents'] = [];
    foreach (['published_at', 'starts_on', 'occurs_at'] as $name) {
      $form[$name]['#parents'] = [$name];
    }
    $form_state->setValues(['occurs_at' => ['value' => new DrupalDateTime('2026-10-23 23:30:00', 'Australia/Sydney')]]);

    $form_object->submitConfigurationForm($form, $form_state);

    $this->assertSame('2026-10-23T12:30:00', $tool->getInputValues()['occurs_at']);
  }

  /**
   * Tests an input without a widget is named in a warning.
   */
  public function testInputWithoutWidgetShowsWarning(): void {
    [, $form] = $this->buildRequiredBinaryForm(new FormState());

    $html = (string) $this->container->get('renderer')->renderInIsolation($form['payload']['content']);
    $this->assertStringContainsString('messages--warning', $html);
    $this->assertStringContainsString('<em class="placeholder">Payload</em> cannot be set here: the data type <em class="placeholder">binary</em> has no form widget.', $html);
    // AJAX messages go to the first data-drupal-messages wrapper on the page.
    $this->assertStringNotContainsString('data-drupal-messages', $html);
  }

  /**
   * Tests a required input without a widget fails validation.
   *
   * No #required check reports it empty, so the form must, instead of the
   * submission throwing.
   */
  public function testRequiredInputWithoutWidgetFailsValidation(): void {
    $form_state = new FormState();
    [$form_object, $form] = $this->buildRequiredBinaryForm($form_state);

    $form_object->validateConfigurationForm($form, $form_state);

    $this->assertSame(['payload' => 'Payload field is required.'], array_map('strval', $form_state->getErrors()));
  }

  /**
   * Tests an error already set inside an input is not repeated.
   *
   * The entity adapter puts #required on a child element, so its error sits
   * below the input rather than on it; the required error must not be added
   * a second time on the input itself.
   */
  public function testErrorWithinInputIsNotRepeated(): void {
    $form_state = new FormState();
    [$form_object, $form] = $this->buildRequiredBinaryForm($form_state);
    $form_state->setErrorByName('payload][entity_id', 'Select an entity.');

    $form_object->validateConfigurationForm($form, $form_state);

    $this->assertSame(['payload][entity_id' => 'Select an entity.'], array_map('strval', $form_state->getErrors()));
  }

  /**
   * Tests a required input with a widget reports one error, not two.
   */
  public function testRequiredInputWithWidgetReportsOnce(): void {
    $form_state = new FormState();
    $this->container->get('form_builder')
      ->submitForm(ToolExecuteForm::class, $form_state, 'declared_permission_tool');

    $this->assertSame(['subject][value' => 'Subject field is required.'], array_map('strval', $form_state->getErrors()));
  }

  /**
   * Builds the execute form for a tool whose only input is required binary.
   *
   * No adapter renders a widget for binary data.
   *
   * @param \Drupal\Core\Form\FormState $form_state
   *   The form state to build with.
   *
   * @return array{0: \Drupal\tool\Form\ExecuteToolPluginForm, 1: array}
   *   The form object and the built form.
   */
  private function buildRequiredBinaryForm(FormState $form_state): array {
    $tool = $this->container->get('plugin.manager.tool')->createInstance('plain_structure_tool');
    $tool->setInputDefinitions([
      'payload' => new InputDefinition(data_type: 'binary', label: 'Payload', description: 'A payload.', required: TRUE),
    ]);
    $form_object = ExecuteToolPluginForm::create($this->container);
    $form_object->setPlugin($tool);
    $form = $form_object->buildConfigurationForm([], $form_state);
    // The form is not run through the form builder, so give the subform
    // extraction the #parents it would have been processed with.
    $form['#parents'] = [];
    $form['payload']['#parents'] = ['payload'];
    return [$form_object, $form];
  }

}
