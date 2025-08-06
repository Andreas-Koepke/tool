<?php

namespace Drupal\tool\InputDefinitionModifier;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\tool\InputDefinitionInterface;

interface InputDefinitionModifierManagerInterface extends PluginManagerInterface {

  public function createInstance($plugin_id, array $configuration = [], ?InputDefinitionInterface $input_definition = null): InputDefinitionModifierInterface;
}
