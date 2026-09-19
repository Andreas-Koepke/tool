<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\tool\Attribute\Tool;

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

  /**
   * Creates a tool plugin instance with an optional invoker.
   *
   * @param string $plugin_id
   *   The ID of the plugin being instantiated.
   * @param array $configuration
   *   An array of configuration relevant to the plugin instance.
   * @param string|\Drupal\tool\Tool\Invoker|null $invoker
   *   (optional) The invoker identifier, or an Invoker that also declares
   *   what the caller needs from Tool API. Used to contextually alter tool
   *   inputs/outputs via events. If provided, it will be set on the tool
   *   instance after creation.
   *
   * @return \Drupal\tool\Tool\ToolInterface
   *   A fully configured plugin instance.
   *
   * @throws \Drupal\Component\Plugin\Exception\PluginException
   *   If the instance cannot be created, such as if the ID is invalid.
   */
  public function createInstance($plugin_id, array $configuration = [], string|Invoker|null $invoker = NULL): ToolInterface {
    $instance = parent::createInstance($plugin_id, $configuration);
    assert($instance instanceof ToolInterface);
    if ($invoker !== NULL) {
      $instance->setInvoker($invoker);
    }
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function processDefinition(&$definition, $plugin_id): void {
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    parent::processDefinition($definition, $plugin_id);

    if ($definition instanceof ToolDefinition) {
      $forms = $definition->getForms();
      if (!isset($forms['configure'])) {
        $definition->addForm('configure', 'Drupal\tool\Form\ConfigureToolPluginForm');
      }
      if (!isset($forms['execute'])) {
        $definition->addForm('execute', 'Drupal\tool\Form\ExecuteToolPluginForm');
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getDefinitions() {
    $definitions = parent::getDefinitions();
    return $this->flagExecutableDefinitions($definitions);
  }

  /**
   * Gets only executable tool plugin definitions.
   *
   * @return array
   *   An array of executable tool plugin definitions (fully built by
   *   getDefinition()).
   */
  public function getExecutableDefinitions(): array {
    $definitions = $this->getDefinitions();
    return $this->filterExecutableDefinitions($definitions);
  }

  /**
   * Flags definitions with their executable status.
   *
   * @param array $definitions
   *   An array of plugin definitions.
   *
   * @return array
   *   The definitions array with executable flag set.
   */
  protected function flagExecutableDefinitions(array $definitions): array {
    foreach ($definitions as $plugin_id => $definition) {
      if ($definition instanceof ToolDefinition && $definition->isExecutable() === NULL) {
        $is_executable = $this->checkIfExecutable($plugin_id);
        $definition->setExecutable($is_executable);
      }
    }
    return $definitions;
  }

  /**
   * Filters definitions to only include executable plugins.
   *
   * @param array $definitions
   *   An array of plugin definitions.
   *
   * @return array
   *   An array of only executable plugin definitions.
   */
  protected function filterExecutableDefinitions(array $definitions): array {
    return array_filter($definitions, function ($definition) {
      return $definition instanceof ToolDefinition && $definition->isExecutable() === TRUE;
    });
  }

  /**
   * Checks if a plugin is executable.
   *
   * @param string $plugin_id
   *   The plugin ID to check.
   *
   * @return bool
   *   TRUE if the plugin is executable, FALSE otherwise.
   */
  protected function checkIfExecutable(string $plugin_id): bool {
    try {
      $instance = $this->createInstance($plugin_id);
      if ($instance instanceof ToolInterface) {
        return $instance->isExecutable();
      }
    }
    catch (\Exception $e) {
      // If we can't instantiate the plugin, it's not executable.
      return FALSE;
    }
    return FALSE;
  }

}
