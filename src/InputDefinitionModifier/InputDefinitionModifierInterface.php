<?php

declare(strict_types=1);

namespace Drupal\tool\InputDefinitionModifier;

use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Core\Plugin\PluginFormInterface;

/**
 * Interface for input_definition_modifier plugins.
 */
interface InputDefinitionModifierInterface extends ConfigurableInterface, PluginFormInterface {

}
