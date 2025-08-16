<?php

namespace Drupal\tool\InputDefinitionModifier;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\tool\TypedInputsInterface;

interface InputDefinitionModifierManagerInterface extends PluginManagerInterface {

  public function createInstance($plugin_id, array $configuration = [], ?TypedInputsInterface $plugin = null, $name = null): InputDefinitionModifierInterface;
}
