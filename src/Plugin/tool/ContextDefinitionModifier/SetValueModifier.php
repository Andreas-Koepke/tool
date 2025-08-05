<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\ContextDefinitionModifier;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ArgumentDefinitionInterface;
use Drupal\tool\Attribute\ContextDefinitionModifier;
use Drupal\tool\ContextDefinitionModifier\ContextDefinitionModifierBase;
use Drupal\tool\TypedData\SchemaWidget\TypedDataSchemaWidgetTrait;

/**
 * Plugin implementation of the context_definition_modifier.
 */
#[ContextDefinitionModifier(
  id: 'set_value',
  label: new TranslatableMarkup('Set Value'),
  description: new TranslatableMarkup('Explicitly set a value for a context definition.'),
  weight: -10,
)]
final class SetValueModifier extends ContextDefinitionModifierBase {
  use TypedDataSchemaWidgetTrait;

  public function getWidgetInstance() {
    return $this->getSchemaWidgetInstance($this->getContextDefinition()->getDataDefinition(), 'value');
  }

  public function alterArgumentDefinition(ArgumentDefinitionInterface $argument_definition): void {
    $typed_data = $this->getTypedDataManager()->create($argument_definition->getDataDefinition(), null);
    $this->setContextDefinition($argument_definition);
    $this->getWidgetInstance()->setConfiguration($this->configuration);
    $this->getWidgetInstance()->extractConfigurationValues($typed_data);
    // todo Test default value as entity.
    $argument_definition->setDefaultValue($typed_data->getValue() ?? NULL);
    $argument_definition->setLocked(TRUE);
  }

  public function getConfiguration() {
    return $this->configuration;
    // TODO: Implement getConfiguration() method.
  }

  public function setConfiguration(array $configuration) {
    $this->configuration = $configuration + $this->defaultConfiguration();
    return $this;
  }

  public function defaultConfiguration() {
    return [];
  }

  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form['#data_definition'] = $this->getContextDefinition()->getDataDefinition();
    $this->getWidgetInstance()->setConfiguration($this->configuration);
    $form['#widget_instance'] = $this->getWidgetInstance();
    $form['#process'][] = [$this, 'processDataSchemaWidget'];

    return $form;
  }
  public function processDataSchemaWidget(&$element, FormStateInterface $form_state, array &$complete_form) {
    $typed_data_manager = \Drupal::typedDataManager();
    $widget_instance = $element['#widget_instance'];
    $data = $typed_data_manager->create($element['#data_definition'], null);
    $subform_state = SubformState::createForSubform($element, $form_state->getCompleteForm(), $form_state);
    if ($subform_state->getValues()) {
      $this->getWidgetInstance()->extractFormValues($data, $subform_state);
    }
    else {
      $this->getWidgetInstance()->extractConfigurationValues($data);
    }
    $element += $widget_instance->formElement($data, $element, $subform_state);
    return $element;
  }

  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    $data = $this->getTypedDataManager()->create($this->getContextDefinition()->getDataDefinition(), null);
    if (Element::getVisibleChildren($form)) {
      $this->getWidgetInstance()->validateElement($form, $data, $form_state);
    }
  }

  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $data = $this->getTypedDataManager()->create($this->getContextDefinition()->getDataDefinition(), null);
    if (Element::getVisibleChildren($form)) {
      $this->getWidgetInstance()->extractFormValues($data, $form_state);
    }
  }
}
