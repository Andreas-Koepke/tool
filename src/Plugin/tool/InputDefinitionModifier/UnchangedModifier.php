<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\InputDefinitionModifier;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\InputDefinitionInterface;
use Drupal\tool\Attribute\InputDefinitionModifier;
use Drupal\tool\InputDefinitionModifier\InputDefinitionModifierBase;

/**
 * Plugin implementation of the input_definition_modifier.
 */
#[InputDefinitionModifier(
  id: 'unchanged',
  label: new TranslatableMarkup('None'),
  description: new TranslatableMarkup('Keep the input definition unchanged.  No modifications will be applied from base Tool input definition.'),
)]
final class UnchangedModifier extends InputDefinitionModifierBase {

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

  public static function alterInputDefinition(InputDefinitionInterface $input_definition): void {

  }
}
