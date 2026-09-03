<?php

/**
 * @file
 * Hooks provided by the Tool API module.
 */

/**
 * Alters the discovered typed data adapter plugin definitions.
 *
 * Typed data adapters map typed data definitions to form elements when tool
 * inputs are rendered as forms.
 *
 * @param array $definitions
 *   The adapter plugin definitions, keyed by plugin ID.
 *
 * @see \Drupal\tool\TypedData\Adapter\TypedDataAdapterManager
 */
function hook_tool_typed_data_adapter_info_alter(array &$definitions): void {
  if (isset($definitions['text'])) {
    $definitions['text']['weight'] = 10;
  }
}

/**
 * @defgroup tool_entity_handles Entity handle subscribers
 * @{
 * Passing content entities across a connector boundary as handle strings.
 *
 * A connector that cannot carry entity objects (an LLM function call, an MCP
 * tool call) registers an event subscriber extending
 * \Drupal\tool\EventSubscriber\EntityHandleTransformSubscriberBase and returns
 * its invoker ID from getInvokerId(). The base class then, for tools created
 * with that invoker:
 * - resolves handle strings to entities on input,
 * - stores entity outputs and replaces them with handle strings, adding a
 *   hint the model can read,
 * - describes entity inputs and outputs as strings in the normalized schema.
 *
 * @code
 * final class MyConnectorEntityHandleSubscriber extends EntityHandleTransformSubscriberBase {
 *
 *   protected function getInvokerId(): string {
 *     return 'my_connector';
 *   }
 *
 * }
 * @endcode
 *
 * Register it as an event_subscriber service with the
 * tool.entity_handle_transformer service as its only argument, and pass the
 * same invoker ID as the third argument of ToolManager::createInstance().
 *
 * @see \Drupal\tool\Handle\EntityHandleTransformer
 * @see \Drupal\tool\EventSubscriber\RecursiveToolValueTransformSubscriber
 * @}
 */
