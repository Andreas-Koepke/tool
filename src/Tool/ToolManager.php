<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;


use Drupal\Component\Plugin\Definition\PluginDefinitionInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\tool\Attribute\Tool;
use Drupal\Core\Plugin\Context\ContextDefinition;

/**
 * Tool plugin manager.
 */
final class ToolManager extends DefaultPluginManager {

  /**
   * Constructs the object.
   */
  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    parent::__construct('Plugin/tool/Tool', $namespaces, $module_handler, ToolInterface::class, Tool::class);
    $this->alterInfo('tool_info');
    $this->setCacheBackend($cache_backend, 'tool_plugins');
  }

    public function processDefinition(&$definition, $plugin_id) {
      $arguments = [];

      $arguments_handler = \Drupal::service('typed.arguments');
      $argument_definitions = $definition['argument_definitions'] ?? [];
      $arguments_handler->setArgumentDefinitions($argument_definitions);
      $definition['context_definitions'] = $arguments_handler->getContextDefinitions();

      // Keep class definitions standard with no leading slash.
      if ($definition instanceof PluginDefinitionInterface) {
        $arguments = $definition->getClass()::discoverArgumentDefinitions();
      }
      elseif (is_array($definition) && isset($definition['class'])) {
        if (!isset($definition['forms']['configure'])) {
          $definition['forms']['configure'] = 'Drupal\tool\Form\ConfigureToolPluginForm';
        }
        if (!isset($definition['forms']['define'])) {
          $definition['forms']['define'] = 'Drupal\tool\Form\DefineToolPluginForm';
        }
        if (!isset($definition['forms']['execute'])) {
          $definition['forms']['execute'] = 'Drupal\tool\Form\ExecuteToolPluginForm';
        }
      }
      parent::processDefinition($definition, $plugin_id);
    }

}
