<?php

namespace Drupal\tool;

use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\tool\TypedData\SchemaWidget\TypedDataSchemaWidgetTrait;

class ArgumentDefinition extends ContextDefinition implements ArgumentDefinitionInterface {
  use ArgumentDefinitionTrait;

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
   * @param array $constraints
   *   An array of constraints keyed by the constraint name and a value of an
   *   array constraint options or a NULL.
   * @param bool $locked
   *   Whether the argument is locked, meaning it cannot be changed by context or configuration.
   * @param array $form_alter
   *   An array of form properties or a callback to alter the form element.
   * @param array $config_schema_override
   *   An array of config schema definitions to override the default schema for this argument.
   */
  public function __construct($data_type = 'any', $label = NULL, $required = TRUE, $multiple = FALSE, $description = NULL, $default_value = NULL, array $constraints = [], $locked = FALSE, $form_alter = [], $config_schema_override = []) {
    parent::__construct($data_type, $label, $required, $multiple, $description, $default_value, $constraints);
    $this->isLocked = $locked;
    $this->formAlter = $form_alter;
    $this->configSchemaOverride = $config_schema_override;
  }

}
