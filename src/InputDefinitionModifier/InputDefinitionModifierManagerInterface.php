<?php

namespace Drupal\tool\InputDefinitionModifier;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\tool\InputAwareInterface;

interface InputDefinitionModifierManagerInterface extends PluginManagerInterface {

  public function createInstance($plugin_id, array $configuration = [], ?InputAwareInterface $plugin = null, $name = null): InputDefinitionModifierInterface;
}
