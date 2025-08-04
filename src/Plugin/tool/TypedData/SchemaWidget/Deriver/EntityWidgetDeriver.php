<?php

namespace Drupal\tool\Plugin\tool\Tool\Deriver;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\tool\ContextDefinitionModifier\ContextDefinitionModifierManagerInterface;
use Drupal\tool\Tool\ToolManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Deriver that creates a condition for each entity type with bundles.
 */
class EntityWidgetDeriver extends DeriverBase {

  /**
   * {@inheritdoc}
   */
  public function getDerivativeDefinitions($base_plugin_definition) {
    $this->derivatives = [];
    if (empty($this->derivatives)) {
      $definitions = \Drupal::entityTypeManager()->getDefinitions();
      // Filter only items of type ContentEntityTypeInterface.
      $definitions = array_filter($definitions, function ($definition) {
        return $definition->getClass() && is_subclass_of($definition->getClass(), ContentEntityInterface::class);
      });
      $this->derivatives['shared'] = $base_plugin_definition;
      // Filter only items that have bundles.
      $x=1;
//      $entities = \Drupal::entityTypeManager()->getStorage('tool')->loadMultiple();
//      foreach ($entities as $entity) {
//
//        $this->derivatives[$entity->id()] = $base_plugin_definition;
//        $this->derivatives[$entity->id()]['label'] = $entity->label();
//        $this->derivatives[$entity->id()]['description'] = $entity->getDescription();
//        // Called after initial derivative definitions are created to avoid infinite recursion.
//        $base_tool_definition = $this->toolManager->getDefinition($entity->getBaseToolId());
//
//        foreach ($base_tool_definition['argument_definitions'] as $name => $argument_definition) {
//          if (isset($entity->getSetting($name)['modifier']['plugin_id'])) {
//            $configuration = $entity->getSetting($name)['modifier']['settings'] ?? [];
//            $plugin = $this->contextDefinitionModifierManager->createInstance($entity->getSetting($name)['modifier']['plugin_id'], $configuration);
//            $plugin->alterArgumentDefinition($argument_definition);
//            $this->derivatives[$entity->id()]['argument_definitions'][$name] = $argument_definition;
//          }
//        }
//        $this->derivatives[$entity->id()]['provides_definitions'] = $base_tool_definition['provides_definitions'];
//        $this->derivatives[$entity->id()]['forms'] = $base_tool_definition['forms'];
//      }
    }
    return $this->derivatives;
  }

}
