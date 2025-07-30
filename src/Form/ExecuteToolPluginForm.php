<?php

namespace Drupal\tool\Form;

use Drupal\Core\Form\FormStateInterface;

class ExecuteToolPluginForm extends ToolPluginFormBase {
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    foreach ($this->plugin->getContextDefinitions() as $name => $definition) {
      $form[$name] = $this->plugin->getSchemaWidgetInstance($definition->getDataDefinition(), $name)->formElement($this->plugin->getConfigurationValue($name), $form_state);
    }
    return $form;
    // TODO: Implement buildConfigurationForm() method.
  }

  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    // TODO: Implement submitConfigurationForm() method.
  }
}
