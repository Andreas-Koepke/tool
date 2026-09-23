<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Context;

use Drupal\Core\TypedData\DataDefinitionInterface;

/**
 * Marks a core context definition adapted from a tool definition.
 *
 * The ai module's function-call contract is typed on core context
 * definitions, while the Tool API's input definitions are typed data
 * (#3583016). The adapter classes carry the original tool definition so
 * consumers that need the richer typed-data shape - notably the map
 * property expansion in hook_ai_tools_property_alter() - can recover it.
 */
interface ToolContextDefinitionInterface {

  /**
   * Gets the tool definition this context definition was adapted from.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface
   *   The original tool input definition.
   */
  public function getToolDefinition(): DataDefinitionInterface;

}
