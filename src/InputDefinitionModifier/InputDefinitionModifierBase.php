<?php

declare(strict_types=1);

namespace Drupal\tool\InputDefinitionModifier;

use Drupal\Core\Plugin\PluginBase;
use Drupal\tool\InputDefinitionInterface;

/**
 * Base class for input_definition_modifier plugins.
 */
abstract class InputDefinitionModifierBase extends PluginBase implements InputDefinitionModifierInterface {

  protected ?InputDefinitionInterface $inputDefinition = null;

  public function setInputDefinition(InputDefinitionInterface $input_definition): void {
    $this->inputDefinition = $input_definition;
  }

  public function getInputDefinition(): InputDefinitionInterface {
    if (!$this->inputDefinition) {
      throw new \LogicException('Context definition is not set.');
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
