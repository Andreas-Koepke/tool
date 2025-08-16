<?php

declare(strict_types=1);

namespace Drupal\tool\InputDefinitionModifier;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\tool\Attribute\InputDefinitionModifier;
use Drupal\tool\TypedInputsInterface;
use Drupal\tool\InputDefinitionInterface;

/**
 * InputDefinitionModifier plugin manager.
 */
final class InputDefinitionModifierManager extends DefaultPluginManager implements InputDefinitionModifierManagerInterface {

  /**
   * Constructs the object.
   */
  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    parent::__construct('Plugin/tool/InputDefinitionModifier', $namespaces, $module_handler, InputDefinitionModifierInterface::class, InputDefinitionModifier::class);
    $this->alterInfo('input_definition_modifier_info');
    $this->setCacheBackend($cache_backend, 'input_definition_modifier_plugins');
  }

  /**
   * {@inheritdoc}
   */
   public function createInstance($plugin_id, array $configuration = [], ?TypedInputsInterface $plugin = null, $name = null): InputDefinitionModifierInterface {
     $instance = parent::createInstance($plugin_id, $configuration);
     if ($plugin) {
       $instance->setTargetPlugin($plugin);
       if ($name) {
         $instance->setInputDefinitionId($name);
       }
     }
     return $instance;
   }


}
