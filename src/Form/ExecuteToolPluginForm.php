<?php

namespace Drupal\tool\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\TypedData\TypedDataTrait;

/**
 * Form for executing tool plugins.
 */
class ExecuteToolPluginForm extends ToolPluginFormBase {
  use TypedDataTrait;

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    foreach ($this->plugin->getContextDefinitions() as $name => $definition) {
      $form[$name] = [];
    }
    return $form;
    // @todo Implement buildConfigurationForm() method.
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $this->plugin->execute();
    \Drupal::messenger()->addMessage($this->plugin->getResultMessage()); // phpcs:ignore
  }

}
