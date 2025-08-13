<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;


use Drupal\Component\Plugin\Definition\PluginDefinitionInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\TypedInputs;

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
      $inputs = [];


      // Keep class definitions standard with no leading slash.
      if ($definition instanceof PluginDefinitionInterface) {
        // todo: what to do here?
//        $inputs = $definition->getClass()::discoverInputDefinitions();
      }
      elseif (is_array($definition) && isset($definition['class'])) {
        $definition['context_definitions'] = TypedInputs::extractContextDefinitions($definition['input_definitions'] ?? []);
        if (!isset($definition['forms']['configure'])) {
          $definition['forms']['configure'] = 'Drupal\tool\Form\ConfigureToolPluginForm';
        }
        if (!isset($definition['forms']['define'])) {
          $definition['forms']['define'] = 'Drupal\tool\Form\DefineToolPluginForm';
        }
        if (!isset($definition['forms']['execute'])) {
          $definition['forms']['execute'] = 'Drupal\tool\Form\ExecuteToolPluginForm';
        }
        if (is_subclass_of($definition['class'], ConditionToolInterface::class)) {
          $definition['output_definitions'] = $definition['class']::defineOutputDefinitions();
        }
      }
      parent::processDefinition($definition, $plugin_id);
    }

}
