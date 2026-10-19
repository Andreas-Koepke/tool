<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\TypedData\Adapter;

use Drupal\Core\Form\FormState;
use Drupal\Core\Form\SubformState;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the deprecated typed-data adapter methods still answer (#3583052).
 *
 * @group tool
 * @group legacy
 */
#[IgnoreDeprecations]
#[RunTestsInSeparateProcesses]
final class LegacyAdapterMethodsTest extends KernelTestBase {

  use AdapterTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'tool', 'tool_test', 'user'];

  /**
   * Tests formElement() still nests the element under 'value'.
   */
  public function testFormElementNestsUnderValue(): void {
    $definition = DataDefinition::create('string')->setLabel('Subject');
    $data = $this->container->get('typed_data_manager')->create($definition, 'held');
    $form = ['#parents' => []];
    $form['subject'] = ['#parents' => ['subject']];
    $subform_state = SubformState::createForSubform($form['subject'], $form, new FormState());

    $element = $this->adapterFor($definition)->formElement($data, $form['subject'], $subform_state);

    $this->assertSame('textfield', $element['value']['#type']);
    $this->assertSame('held', $element['value']['#default_value']);
    $this->assertSame(['subject'], $element['#parents'], 'The wrapper the host passed is kept.');
  }

  /**
   * Tests extractFormValues() still reads 'value' into the typed data.
   */
  public function testExtractFormValuesReadsValue(): void {
    $definition = DataDefinition::create('string');
    $data = $this->container->get('typed_data_manager')->create($definition);
    $form = ['#parents' => []];
    $form['subject'] = ['#parents' => ['subject'], 'value' => ['#type' => 'textfield']];
    $form_state = new FormState();
    $form_state->setValues(['subject' => ['value' => 'posted']]);
    $subform_state = SubformState::createForSubform($form['subject'], $form, $form_state);

    $this->adapterFor($definition)->extractFormValues($data, $form['subject'], $subform_state);
    $this->assertSame('posted', $data->getValue());

    $form_state->setValues(['subject' => ['value' => '']]);
    $this->adapterFor($definition)->extractFormValues($data, $form['subject'], $subform_state);
    $this->assertNull($data->getValue());
  }

}
