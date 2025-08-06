<?php

namespace Drupal\tool\Plugin\tool\Tool\Deriver;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\tool\ContextDefinitionModifier\ContextDefinitionModifierManagerInterface;
use Drupal\tool\Tool\ToolManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Deriver that creates a condition for each entity type with bundles.
 */
class ConfigToolDeriver extends DeriverBase implements ContainerDeriverInterface{

  public function __construct(
    protected ContextDefinitionModifierManagerInterface $contextDefinitionModifierManager,
    protected ToolManager $toolManager,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, $base_plugin_id) {
    return new static(
      $container->get('plugin.manager.context_definition_modifier'),
      $container->get('plugin.manager.tool')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getDerivativeDefinitions($base_plugin_definition) {
    if (empty($this->derivatives)) {
      $entities = \Drupal::entityTypeManager()->getStorage('tool')->loadMultiple();
      foreach ($entities as $entity) {

        $this->derivatives[$entity->id()] = $base_plugin_definition;
        $this->derivatives[$entity->id()]['label'] = $entity->label();
        $this->derivatives[$entity->id()]['description'] = $entity->getDescription();
        // Called after initial derivative definitions are created to avoid infinite recursion.
        $base_tool_definition = $this->toolManager->getDefinition($entity->getBaseToolId());

        foreach ($base_tool_definition['argument_definitions'] as $name => $argument_definition) {
          if (isset($entity->getSetting($name)['modifier']['plugin_id'])) {
            $configuration = $entity->getSetting($name)['modifier']['configuration'] ?? [];
            $plugin = $this->contextDefinitionModifierManager->createInstance($entity->getSetting($name)['modifier']['plugin_id'], $configuration);
            $plugin->alterArgumentDefinition($argument_definition);
            $this->derivatives[$entity->id()]['argument_definitions'][$name] = $argument_definition;
          }
        }
        $this->derivatives[$entity->id()]['provides_definitions'] = $base_tool_definition['provides_definitions'];
        $this->derivatives[$entity->id()]['forms'] = $base_tool_definition['forms'];
      }
    }
    return $this->derivatives;
  }

}
