<?php

declare(strict_types=1);

namespace Drupal\tool\ContextDefinitionModifier;

use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\Plugin\PluginBase;

/**
 * Base class for context_definition_modifier plugins.
 */
abstract class ContextDefinitionModifierBase extends PluginBase implements ContextDefinitionModifierInterface {

  protected ?ContextDefinitionInterface $contextDefinition = null;

  public function setContextDefinition(ContextDefinitionInterface $context_definition): void {
    $this->contextDefinition = $context_definition;
  }

  public function getContextDefinition(): ContextDefinitionInterface {
    if (!$this->contextDefinition) {
      throw new \LogicException('Context definition is not set.');
    }
    return $this->contextDefinition;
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
