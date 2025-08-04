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
    // Test default value as entity.
    $argument_definition->setDefaultValue($this->configuration['value'] ?? NULL);
    $argument_definition->setLocked(TRUE);
  }

  public function getConfiguration() {
    return $this->configuration;
    // TODO: Implement getConfiguration() method.
  }

  public function setConfiguration(array $configuration) {
    $this->configuration = $configuration;
  }

  public function defaultConfiguration() {
    // TODO: Implement defaultConfiguration() method.
  }

  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $complete_form_state = $form_state instanceof SubformStateInterface ? $form_state->getCompleteFormState() : $form_state;
    $data = $this->getTypedDataManager()->create($this->getContextDefinition()->getDataDefinition(), null);
    $this->getWidgetInstance()->setConfiguration($this->configuration);
    $values = $complete_form_state->getValues();
    if ($values) {
      $this->getWidgetInstance()->extractFormValues($data, $complete_form_state);
    }
    else {
      $this->getWidgetInstance()->extractConfigurationValues($data);
    }
    $form += $this->getWidgetInstance()->formElement($data, $form_state);
    return $form;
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
