<?php

namespace Drupal\tool;

use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Component\Plugin\Context\ContextInterface as ComponentContextInterface;
use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Plugin\Context\Context;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Plugin\Context\ContextInterface;
use Drupal\Core\Plugin\ContextAwarePluginTrait;
use Drupal\Core\TypedData\TypedData;
use Drupal\Core\TypedData\TypedDataTrait;
use Drupal\tool\Exception\InputException;
use Drupal\tool\TypedData\SchemaWidget\TypedDataSchemaWidgetPluginManager;
use Symfony\Component\Validator\ConstraintViolationList;

trait TypedInputsTrait {
  use DependencySerializationTrait;
  use TypedDataTrait;

  public function getInputDefinitions(): array {
    return $this->typedInputs->getInputDefinitions();
  }

  public function getInputDefinition($name): ?InputDefinitionInterface {
    return $this->typedInputs->getInputDefinition($name);
  }

  public function getExecutableValues() {
    return $this->typedInputs->getExecutableValues();
  }

  public function getContextDefinitions(): array {
    return $this->typedInputs->getContextDefinitions();
  }

  public function setContextValue($name, $value) {
    return $this->typedInputs->setContextValue($name, $value);
  }

  /**
   * @deprecated
   */
  public function getFormWidgetInstance($name) {
    return $this->typedInputs->getFormWidgetInstance($name);
  }

  /**
   * @deprecated
   */
  public function getFormElement($name, $element, SubformStateInterface $subform_state) {
    return $this->typedInputs->getFormElement($name, $element, $subform_state);
  }

  public function getConfiguration() {
    $this->typedInputs->getConfiguration();
  }

  public function setConfiguration(array $configuration) {
    $this->typedInputs->setConfiguration($configuration);
    return $this;
  }

  public function defaultConfiguration() {
    return $this->typedInputs->defaultConfiguration();
  }

  /**
   * @deprecated
   */
  public function setInputValue($name, $value) {
    return $this->typedInputs->setInputValue($name, $value);
  }

  public function validateInputs(): ConstraintViolationList {
    return $this->typedInputs->validateInputs();
  }

}
