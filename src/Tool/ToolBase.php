<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\Plugin\PluginWithFormsTrait;
use Drupal\Core\Session\AccountInterface;
use Drupal\tool\ExecutableResult;
use Drupal\tool\TypedArgumentsTrait;

/**
 * Base class for tool plugins.
 */
abstract class ToolBase extends PluginBase implements ToolInterface {
  use PluginWithFormsTrait;
  use TypedArgumentsTrait;

  protected ?ExecutableResult $result;

  /**
   * {@inheritdoc}
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition) {
    parent::__construct([], $plugin_id, $plugin_definition);
    $this->setConfiguration($configuration + $this->defaultConfiguration());
  }

  /**
   * {@inheritdoc}
   */
  public function execute(): void {
    $this->result = $this->doExecute($this->getExecutableValues());
    // If the action provides context values, we need to set the values.
    if ($provided_definitions = $this->getProvidedContextDefinitions()) {
      $this->providedContext = [];
      foreach ($this->result->getContextValues() as $context_name => $value) {
        if (isset($provided_definitions[$context_name])) {
          $this->setProvidedContextValue($context_name, $value);
        }
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function access(?AccountInterface $account = NULL, $return_as_object = FALSE) {
    $result = AccessResult::forbidden();
    return $return_as_object ? $result : $result->isForbidden();
  }

  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    foreach ($this->getArgumentsHandler()->getArgumentDefinitions() as $name => $argument) {
      if(!$argument->isLocked()) {
        $form[$name] = $this->getArgumentsHandler()->getFormElement($name, $form_state);
      }
    }
    return $form;
  }

  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    foreach ($this->getArgumentsHandler()->getArgumentDefinitions() as $name => $argument) {
      if(!$argument->isLocked()) {
        $this->getFormWidgetInstance($name)->validateFormElement($form[$name], $this->getConfigurationValue($name), $form_state);
      }
    }
  }


  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    foreach ($this->getArgumentsHandler()->getArgumentDefinitions() as $name => $argument) {
      if(!$argument->isLocked()) {
        $data = $this->getConfigurationValue($name);
        $this->getFormWidgetInstance($name)->extractFormValues($data, $form_state);
      }
    }
  }

}
