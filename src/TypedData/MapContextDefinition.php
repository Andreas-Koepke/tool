<?php

namespace Drupal\tool\TypedData;

/**
 * Defines a context definition for map data types.
 *
 * @deprecated in tool:1.0.0-beta10 and is removed from tool:1.0.0-rc1. Use
 *   \Drupal\tool\TypedData\MapInputDefinition or
 *   \Drupal\tool\TypedData\MapOutputDefinition instead.
 *
 * @phpcs:ignore Drupal.Commenting.Deprecated.DeprecatedWrongSeeUrlFormat -- This project's issues are GitLab work items; drupal.org issue URLs 404.
 * @see https://git.drupalcode.org/project/tool/-/work_items/3583019
 */
class MapContextDefinition extends MapDefinitionBase {

  /**
   * Constructs a new context definition object.
   *
   * @param string $data_type
   *   The required data type.
   * @param string|null|\Stringable $label
   *   The label of this context definition for the UI.
   * @param bool $required
   *   Whether the context definition is required.
   * @param bool $multiple
   *   Whether the context definition is multivalue.
   * @param string|null $description
   *   The description of this context definition for the UI.
   * @param mixed $default_value
   *   The default value of this definition.
   * @param array<string, mixed> $constraints
   *   An array of constraints keyed by the constraint name and a value of an
   *   array constraint options or a NULL.
   * @param \Drupal\Core\Plugin\Context\ContextDefinitionInterface[] $property_definitions
   *   The definition for map values.
   */
  // @phpstan-ignore constructor.unusedParameter
  public function __construct($data_type = 'map', $label = NULL, $required = TRUE, $multiple = FALSE, $description = NULL, $default_value = NULL, array $constraints = [], array $property_definitions = []) {
    // phpcs:ignore Drupal.Semantics.FunctionTriggerError.TriggerErrorSeeUrlFormat -- This project's issues are GitLab work items; drupal.org issue URLs 404.
    @trigger_error('\Drupal\tool\TypedData\MapContextDefinition is deprecated in tool:1.0.0-beta10 and is removed from tool:1.0.0-rc1. Use \Drupal\tool\TypedData\MapInputDefinition or \Drupal\tool\TypedData\MapOutputDefinition instead. See https://git.drupalcode.org/project/tool/-/work_items/3583019', E_USER_DEPRECATED);
    parent::__construct(['type' => 'map']);
    $this->initializeBridge($label, $description, $required, $multiple, $default_value, $constraints);
    $this->setPropertyDefinitions($property_definitions);
  }

}
