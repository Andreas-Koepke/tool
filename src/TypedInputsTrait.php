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

  public function getExecutableValues() {
    return $this->typedInputs->getExecutableValues();
  }

  public function getContextDefinitions(): array {
    return $this->typedInputs->getContextDefinitions();
  }

  public function getFormElement($name, $element, SubformStateInterface $subform_state) {
    $this->typedInputs->getInputDefinitions();
  }

  public function getConfiguration() {
    $this->typedInputs->getConfiguration();
  }

  public function setConfiguration(array $configuration) {
    $this->typedInputs->setConfiguration($configuration);
  }

  public function defaultConfiguration() {
    return $this->typedInputs->defaultConfiguration();
  }

}
