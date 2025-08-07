<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\InputDefinitionModifier;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\InputDefinitionInterface;
use Drupal\tool\Attribute\InputDefinitionModifier;
use Drupal\tool\InputDefinitionModifier\InputDefinitionModifierBase;
use Drupal\tool\TypedData\SchemaWidget\TypedDataSchemaWidgetTrait;

/**
 * Plugin implementation of the input_definition_modifier.
 */
#[InputDefinitionModifier(
  id: 'set_value',
  label: new TranslatableMarkup('Set Value'),
  description: new TranslatableMarkup('Explicitly set a value for a input definition.'),
  weight: -10,
)]
final class SetValueModifier extends InputDefinitionModifierBase {
  use TypedDataSchemaWidgetTrait;

  public function getWidgetInstance() {
    return $this->getSchemaWidgetInstance($this->getInputDefinition()->getDataDefinition(), 'value');
  }

  public static function alterInputDefinition(InputDefinitionInterface $input_definition, $configuration): void {
    $typed_data = \Drupal::typedDataManager()->create($input_definition->getDataDefinition(), null);
    $widget_manager = \Drupal::service('plugin.manager.typed_data_schema_widget');
    $schema_widget_definition = $widget_manager->getDefinitionFromDataType($input_definition->getDataDefinition());
    $widget_instance = $widget_manager->createInstance($schema_widget_definition['id']);
    $widget_instance->setConfiguration($configuration);
    $widget_instance->extractConfigurationValues($typed_data);
    // todo Test default value as entity.
    $input_definition->setDefaultValue($typed_data->getValue() ?? NULL);
    $input_definition->setLocked(TRUE);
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
    $complete_form_state = $form_state instanceof SubformStateInterface ? $form_state->getCompleteFormState() : $form_state;
    $this->getWidgetInstance()->setConfiguration($this->configuration);
    $data = $this->getTypedDataManager()->create($this->getInputDefinition()->getDataDefinition(), null);
    if ($complete_form_state->getValues()) {
      $this->getWidgetInstance()->extractFormValues($data, $complete_form_state);
    }
    else {
      $this->getWidgetInstance()->extractConfigurationValues($data);
    }
    $form += $this->getWidgetInstance()->formElement($data, $form, $form_state);
    return $form;
  }

  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    $data = $this->getTypedDataManager()->create($this->getInputDefinition()->getDataDefinition(), null);
    if (Element::getVisibleChildren($form)) {
      $this->getWidgetInstance()->validateElement($form, $data, $form_state);
    }
  }

  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $data = $this->getTypedDataManager()->create($this->getInputDefinition()->getDataDefinition(), null);
    if (Element::getVisibleChildren($form)) {
      $this->getWidgetInstance()->extractFormValues($data, $form_state);
    }
  }
}
