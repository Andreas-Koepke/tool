<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\Plugin\PluginWithFormsTrait;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ContextProviderPluginTrait;
use Drupal\tool\ExecutableResult;
use Drupal\tool\TypedArguments;
use Drupal\tool\TypedArgumentsTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base class for tool plugins.
 */
abstract class ToolBase extends PluginBase implements ToolInterface {
  use PluginWithFormsTrait;
  use TypedArgumentsTrait;

  protected ?ExecutableResult $result;

  public function __construct(
    array $configuration,
          $plugin_id,
          $plugin_definition,
    protected TypedArguments $typedArguments
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->typedArguments->setArgumentDefinitions($this->getPluginDefinition()['argument_definitions'] ?? []);
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static($configuration, $plugin_id, $plugin_definition,
      $container->get('typed.arguments')
    );
  }


  /**
   * {@inheritdoc}
   */
  public function execute() {
    $this->result =  call_user_func_array([$this, 'doExecute'], $this->getExecutableValues());
    // Confirm that the result is an instance of ExecutableResult.
    assert($this->result instanceof ExecutableResult);

    // If result is successful, we need to check for provided context values.
    if ($this->result->isSuccess()) {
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
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function access(?AccountInterface $account = NULL, $return_as_object = FALSE) {
    $result = AccessResult::forbidden();
    return $return_as_object ? $result : $result->isForbidden();
  }

  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    foreach ($this->typedArguments->getArgumentDefinitions() as $name => $argument) {
      if(!$argument->isLocked()) {
        $form[$name] = [];
        $form[$name] = $this->typedArguments->getFormElement($name, $form[$name], $form_state);
      }
    }
    return $form;
  }

  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    foreach ($this->typedArguments->getArgumentDefinitions() as $name => $argument) {
      if(!$argument->isLocked()) {
        $this->typedArguments->getFormWidgetInstance($name)->validateFormElement($form[$name], $this->getConfigurationValue($name), $form_state);
      }
    }
  }


  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    foreach ($this->typedArguments->getArgumentDefinitions() as $name => $argument) {
      if(!$argument->isLocked()) {
        $data = $this->typedArguments->getConfigurationValue($name);
        $this->typedArguments->getFormWidgetInstance($name)->extractFormValues($data, $form_state);
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getResultMessage() : TranslatableMarkup {
    if ($this->result === NULL) {
      throw new \BadMethodCallException('The action message cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result->getMessage();
  }

  /**
   * {@inheritdoc}
   */
  public function getResultStatus() : bool {
    if ($this->result === NULL) {
      throw new \BadMethodCallException('The action status cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result->isSuccess();
  }

  public function getResult() : ExecutableResult {
    if ($this->result === NULL) {
      throw new \BadMethodCallException('The action result cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result;
  }

  public function getCacheContexts() {
    // TODO: Implement getCacheContexts() method.
  }

  public function getCacheTags() {
    // TODO: Implement getCacheTags() method.
  }

  public function getCacheMaxAge() {
    // TODO: Implement getCacheMaxAge() method.
  }

  public function getConfiguration() {
    $this->typedArguments->getConfiguration();
  }

  public function setConfiguration(array $configuration) {
    $this->typedArguments->setConfiguration($configuration);
  }

  public function defaultConfiguration() {
    return $this->typedArguments->defaultConfiguration();
    // TODO: Implement defaultConfiguration() method.
  }
}
