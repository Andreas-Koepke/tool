<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Executable\ExecutableInterface;
use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\Core\Plugin\PluginWithFormsInterface;
use Drupal\tool\ExecutableResult;
use Drupal\tool\InputAwareInterface;

/**
 * Interface for tool plugins.
 */
interface ToolInterface extends ExecutableInterface, InputAwareInterface, ConfigurableInterface, CacheableDependencyInterface, ContainerFactoryPluginInterface, PluginWithFormsInterface{

}
