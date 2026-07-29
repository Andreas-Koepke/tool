<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector;

use Drupal\ai\OperationType\Chat\Tools\ToolsPropertyInput;

/**
 * Converts JSON schema properties to AI module tool properties.
 */
final class SchemaToolsPropertyConverter {

  /**
   * Converts a JSON schema property to the AI module's property object.
   *
   * Property names are escaped at every level because the AI module rejects
   * non-alphanumeric property names outright. The AI module unescapes
   * top-level argument names when values come back; nested keys are
   * unescaped by ToolPluginBase before values reach the Tool plugin.
   *
   * @param string $name
   *   The schema property name.
   * @param array $schema
   *   The schema for this property.
   * @param bool $required
   *   Whether this property is required by its parent object.
   *
   * @return \Drupal\ai\OperationType\Chat\Tools\ToolsPropertyInput
   *   The AI module property input.
   */
  public function convert(string $name, array $schema, bool $required = FALSE): ToolsPropertyInput {
    $property_schema = $this->prepareAiPropertySchema($schema);
    $child_required = [];
    if (isset($schema['required']) && is_array($schema['required'])) {
      $child_required = $schema['required'];
    }
    unset($property_schema['required']);

    if (isset($property_schema['properties']) && is_array($property_schema['properties'])) {
      $children = [];
      foreach ($property_schema['properties'] as $child_name => $child_schema) {
        if (is_array($child_schema)) {
          $children[] = $this->convert($child_name, $child_schema, in_array($child_name, $child_required, TRUE));
        }
      }
      $property_schema['properties'] = $children;
    }

    $property = new ToolsPropertyInput($this->escapePropertyName($name), $property_schema);
    $property->setRequired($required);
    if ($child_required !== []) {
      $property->setCustomValue('required', $child_required);
    }

    return $property;
  }

  /**
   * Prepares JSON Schema for the AI module's property object.
   *
   * @param array $schema
   *   The JSON schema property.
   *
   * @return array
   *   The property schema with a type value AI can render.
   */
  protected function prepareAiPropertySchema(array $schema): array {
    if (isset($schema['type'])) {
      return $schema;
    }

    foreach (['anyOf', 'oneOf', 'allOf', 'not'] as $composition) {
      if (isset($schema[$composition]) && is_array($schema[$composition])) {
        $schema['type'] = [$composition => $schema[$composition]];
        unset($schema[$composition]);
        return $schema;
      }
    }

    if (isset($schema['properties'])) {
      $schema['type'] = 'object';
    }
    elseif (isset($schema['items'])) {
      $schema['type'] = 'array';
    }
    else {
      $schema['type'] = 'string';
    }

    return $schema;
  }

  /**
   * Escapes property names for the AI module's tool schema object.
   *
   * @param string $name
   *   The property name.
   *
   * @return string
   *   The escaped property name.
   */
  protected function escapePropertyName(string $name): string {
    return str_replace(':', '__colon__', $name);
  }

}
