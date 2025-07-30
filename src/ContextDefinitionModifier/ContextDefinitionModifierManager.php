<?php

declare(strict_types=1);

namespace Drupal\tool\ContextDefinitionModifier;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\tool\Attribute\ContextDefinitionModifier;

/**
 * ContextDefinitionModifier plugin manager.
 */
final class ContextDefinitionModifierManager extends DefaultPluginManager implements ContextDefinitionModifierManagerInterface {

  /**
   * Constructs the object.
   */
  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    parent::__construct('Plugin/tool/ContextDefinitionModifier', $namespaces, $module_handler, ContextDefinitionModifierInterface::class, ContextDefinitionModifier::class);
    $this->alterInfo('context_definition_modifier_info');
    $this->setCacheBackend($cache_backend, 'context_definition_modifier_plugins');
  }

  /**
   * {@inheritdoc}
   */
   public function createInstance($plugin_id, array $configuration = [], ?ContextDefinitionInterface $context_definition = null): ContextDefinitionModifierInterface {
     $instance = parent::createInstance($plugin_id, $configuration);

     if ($context_definition) {
       $instance->setContextDefinition($context_definition);
     }
     return $instance;
   }


}
