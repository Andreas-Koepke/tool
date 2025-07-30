<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\ContextDefinitionModifier;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ArgumentDefinitionInterface;
use Drupal\tool\Attribute\ContextDefinitionModifier;
use Drupal\tool\ContextDefinitionModifier\ContextDefinitionModifierBase;

/**
 * Plugin implementation of the context_definition_modifier.
 */
#[ContextDefinitionModifier(
  id: 'unchanged',
  label: new TranslatableMarkup('None'),
  description: new TranslatableMarkup('Keep the context definition unchanged.  No modifications will be applied from base Tool context definition.'),
)]
final class UnchangedModifier extends ContextDefinitionModifierBase {

  public function getConfiguration() {
    // TODO: Implement getConfiguration() method.
  }

  public function setConfiguration(array $configuration) {
    // TODO: Implement setConfiguration() method.
  }

  public function defaultConfiguration() {
    // TODO: Implement defaultConfiguration() method.
  }

  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    return $form;
    // TODO: Implement buildConfigurationForm() method.
  }

  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    // TODO: Implement validateConfigurationForm() method.
  }

  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    // TODO: Implement submitConfigurationForm() method.
  }

  public function alterArgumentDefinition(ArgumentDefinitionInterface $argument_definition): void {

  }
}
