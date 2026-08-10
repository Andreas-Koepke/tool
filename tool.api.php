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
