<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Hook;

use Drupal\ai\OperationType\Chat\Tools\ToolsPropertyInputInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\tool_ai_connector\Context\ToolContextDefinitionInterface;

/**
 * Implements hook_ai_tools_property_alter().
 */
final class AiToolsPropertyHooks {

  /**
   * Implements hook_ai_tools_property_alter() via the Alter attribute.
   */
  #[Hook('ai_tools_property_alter')]
  public function aiToolsPropertyAlter(ToolsPropertyInputInterface $property, ContextDefinitionInterface $definition): void {
    // A definition adapted at the connector boundary (#3583018) hides its
    // structure behind the core context shape; recover the tool definition
    // to expand map properties.
    $target = $definition instanceof ToolContextDefinitionInterface
      ? $definition->getToolDefinition()
      : $definition;
    if ($target instanceof MapDataDefinition) {
      // @phpstan-ignore-next-line
      $properties = \Drupal::service('ai.context_definition_normalizer')->normalize($target->getPropertyDefinitions()); // phpcs:ignore
      $property->setType('object');
      $property->setProperties($properties);
    }
  }

}
