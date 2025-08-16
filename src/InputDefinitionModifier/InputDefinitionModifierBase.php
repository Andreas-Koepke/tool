<?php

declare(strict_types=1);

namespace Drupal\tool\InputDefinitionModifier;

use Drupal\Core\Plugin\PluginBase;
use Drupal\tool\TypedInputsInterface;
use Drupal\tool\InputDefinitionInterface;

/**
 * Base class for input_definition_modifier plugins.
 */
abstract class InputDefinitionModifierBase extends PluginBase implements InputDefinitionModifierInterface {

  protected ?InputDefinitionInterface $inputDefinition = null;

  protected ?TypedInputsInterface $targetPluginInstance = null;

  public function setTargetPlugin(TypedInputsInterface $tool_plugin_instance): void {
    $this->targetPluginInstance = $tool_plugin_instance;
  }

  public function getTargetPlugin(): TypedInputsInterface {
    if (!$this->targetPluginInstance) {
      throw new \LogicException('Target plugin instance is not set.');
    }
    return $this->targetPluginInstance;
  }

  public function setInputDefinitionId($name): void {
    $this->inputDefinition = $this->getTargetPlugin()->getInputDefinition($name);
  }

  public function getInputDefinition(): InputDefinitionInterface {
    if (!isset($this->inputDefinition)) {
      throw new \LogicException('Input definition is not set.');
    }
    return $this->inputDefinition;
  }

  public function getConfiguration() {
    return [
      'plugin_id' => $this->getPluginId(),
    ];
  }

  public function setConfiguration(array $configuration) {
    // TODO: Implement setConfiguration() method.
  }

  public function defaultConfiguration() {
    // TODO: Implement defaultConfiguration() method.
  }

}
