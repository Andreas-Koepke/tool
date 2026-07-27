<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector;

/**
 * Defines the invoker identity for the AI connector module.
 *
 * This constant is shared between the function call plugin (ToolPluginBase)
 * and the event subscribers that respond to AI connector invocations. Placing
 * it in a dedicated class avoids coupling unrelated classes just to share a
 * string constant.
 */
final class ToolAiConnectorInvoker {

  /**
   * The invoker ID used to identify AI connector tool executions.
   */
  public const ID = 'tool_ai_connector';

}
