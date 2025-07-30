<?php

namespace Drupal\tool;

use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Plugin\ContextAwarePluginTrait;

trait TypedArgumentsTrait {
  use ContextAwarePluginTrait;
  use DependencySerializationTrait;


  protected ?TypedArguments $argumentsHandler;

  public function getArgumentsHandler(): TypedArguments {
    if (empty($this->argumentsHandler)) {
      $this->argumentsHandler = \Drupal::service('typed.arguments');
      $plugin_definition = $this->getPluginDefinition();
      $argument_definitions = $plugin_definition['argument_definitions'] ?? [];
      $this->argumentsHandler->setArgumentDefinitions($argument_definitions);
    }
    // todo: figure out why this is lost? serialization?
    $plugin_definition = $this->getPluginDefinition();
    $argument_definitions = $plugin_definition['argument_definitions'] ?? [];
    $this->argumentsHandler->setArgumentDefinitions($argument_definitions);
    return $this->argumentsHandler;
  }

  /**
   * Get the configuration in schema valid array.
   * @return void
   */

  public function getConfiguration() {
    $configuration = [];
    foreach (array_keys($this->getArgumentsHandler()->getArgumentDefinitions()) as $name) {
      $configuration[$name] = $this->getConfigurationValue($name);
    }
    return $configuration;
  }

  /**
   * Set the schema valid configuration to configuration instances.
   *
   * todo: give example.
   *
   * @param array $configuration
   *
   * @return void
   */
  public function setConfiguration(array $configuration) {
    foreach (array_keys($this->getArgumentsHandler()->getArgumentDefinitions()) as $name) {
      // todo: decide what to do here and with default values.
      if (array_key_exists($name, $configuration)) {
        $this->setConfigurationValue($name, $configuration[$name], TRUE);
      }
    }
  }

  public function defaultConfiguration() {
    $default_values = [];
    foreach ($this->getArgumentsHandler()->getArgumentDefinitions() as $name => $definition) {
      $default_values[$name] = $definition->getDefaultValue();
    }
    return $default_values;
  }

  public function getConfigurationValue($name) {
    return $this->getArgumentsHandler()->getConfigurationValue($name);
  }

  public function setConfigurationValue($name, $value, $skip_validation = FALSE) {
    $this->getArgumentsHandler()->setConfigurationValue($name, $value, $skip_validation);
    return $this;
  }

  public function validateConfigurationValue($name, $value) {
    return $this->getArgumentsHandler()->validateConfigurationValue($name, $value);
  }

  public function getExecutableValues() {
    // Merge the locked values from arguments, the provided context values, and the configuration values.
  }

  public function getContextDefinitions() {
    return $this->getArgumentsHandler()->getContextDefinitions();
  }

  public function getContextDefinition($name) {
    $definitions = $this->getContextDefinitions();
    if (isset($definitions[$name])) {
      return $definitions[$name];
    } else {
      throw new \InvalidArgumentException(sprintf("The %s context is not a valid context.", $name));
    }
  }
}
