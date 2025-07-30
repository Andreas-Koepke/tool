<?php

declare(strict_types=1);

namespace Drupal\tool\ContextDefinitionModifier;

use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Core\Plugin\PluginFormInterface;

/**
 * Interface for context_definition_modifier plugins.
 */
interface ContextDefinitionModifierInterface extends ConfigurableInterface, PluginFormInterface {

}
