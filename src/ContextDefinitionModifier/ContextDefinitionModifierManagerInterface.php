<?php

namespace Drupal\tool\ContextDefinitionModifier;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Core\Plugin\Context\ContextDefinitionInterface;

interface ContextDefinitionModifierManagerInterface extends PluginManagerInterface {

  public function createInstance($plugin_id, array $configuration = [], ?ContextDefinitionInterface $context_definition = null): ContextDefinitionModifierInterface;
}
