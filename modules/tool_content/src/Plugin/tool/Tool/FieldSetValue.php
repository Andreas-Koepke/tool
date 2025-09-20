<?php

declare(strict_types=1);

namespace Drupal\tool_content\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Tool\DynamicToolBase;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\TypedData\MapContextDefinition;
use Drupal\tool\TypedData\MapInputDefinition;

/**
 * Plugin implementation of the field set value tool.
 */
#[Tool(
  id: 'field_set_value',
  label: new TranslatableMarkup('Field Set Value'),
  description: new TranslatableMarkup('Set a field value on an entity.'),
  input_definitions: [
    'entity' => new InputDefinition(
      data_type: 'entity',
      label: new TranslatableMarkup("Entity"),
      description: new TranslatableMarkup("The entity to modify.")
    ),
    'field_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Field Name"),
      description: new TranslatableMarkup("The machine name of the field to set.")
    ),
    'value' => new InputDefinition(
      data_type: 'map',
      label: new TranslatableMarkup("Value"),
      required: FALSE,
      description: new TranslatableMarkup("The value(s) to set for the field. Can be a single value or multiple values for multi-value fields. Should follow accepted field definition schema."),
    ),
  ],
  output_definitions: [
    'updated_entity' => new ContextDefinition(
      data_type: 'entity',
      label: new TranslatableMarkup("Updated Entity"),
      description: new TranslatableMarkup("The entity with the updated field value.")
    ),
  ],
)]
class FieldSetValue extends DynamicToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    ['entity' => $entity, 'field_name' => $field_name, 'value' => $value] = $values;

    try {
      // Check if the field exists on the entity
      if (!$entity->hasField($field_name)) {
        // Provide a list of available fields for better error messaging
        $available_fields = array_filter(array_map(function($field) {
          if ($field->isComputed() || $field->isReadOnly() || !$field->isDisplayConfigurable('form')) {
            return; // Skip computed fields
          }
          return $field->getName();
        }, $entity->getFieldDefinitions()));

        return ExecutableResult::failure($this->t('Field "@field" does not exist on @type entity.  Field should be one of @available_fields', [
          '@field' => $field_name,
          '@type' => $entity->getEntityTypeId(),
          '@available_fields' => implode(', ', $available_fields),
        ]));
      }

      // Get the field definition to understand the field structure
      $field_definition = $entity->getFieldDefinition($field_name);

      $cardinality = $field_definition->getFieldStorageDefinition()->getCardinality();

      // Todo: Deal with values as single value, single complex value, multiple values, etc.
      // Todo: Determine what to do with base fields.

      // Validate cardinality
      if ($cardinality !== -1 && is_array($value) && isset($value[0]) && count($value) > $cardinality) {
        return ExecutableResult::failure($this->t('Field "@field" accepts maximum @max values, @count provided.', [
          '@field' => $field_name,
          '@max' => $cardinality,
          '@count' => count($value)
        ]));
      }

      // Set the field value
      $entity->set($field_name, $value);

      // Validate the field value
      $violations = $entity->get($field_name)->validate();
      if ($violations->count() > 0) {
        $violation_messages = [];
        foreach ($violations as $violation) {
          $violation_messages[] = $violation->getMessage();
        }
        return ExecutableResult::failure($this->t('Field validation failed: @violations', [
          '@violations' => implode(', ', $violation_messages)
        ]));
      }

      return ExecutableResult::success($this->t('Successfully set field "@field" on @type entity.', [
        '@field' => $field_name,
        '@type' => $entity->getEntityTypeId()
      ]), ['updated_entity' => $entity]);

    } catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error setting field "@field": @message', [
        '@field' => $field_name,
        '@message' => $e->getMessage()
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface {
    $account = $account ?? \Drupal::currentUser();
    ['entity' => $entity, 'field_name' => $field_name, 'value' => $value] = $values;

    if (!$entity->get($field_name)->access('edit', $account)) {
      return $return_as_object ? AccessResult::forbidden() : AccessResult::forbidden()->isForbidden();
    }
    return $return_as_object ? AccessResult::allowed() : AccessResult::allowed()->isAllowed();
  }

  public function setInputValue($name, $value): self {
    // @todo Move to unified place.
    if ($name == 'value') {
      $definition = $this->getInputDefinition('value');
      if ($definition instanceof MapContextDefinition) {
        $property_definitions = $definition->getPropertyDefinitions();
        if (count($property_definitions) === 1) {
          $first_key = array_key_first($property_definitions);
          if(!is_array($value)) {
            // Wrap the value with first key of value definitions.
            $value = [$first_key => $value];
          }
          if (is_array($value) && !array_key_exists($first_key, $value)) {
            foreach ($value as $i => $item) {
              if (is_array($item) && array_key_exists($first_key, $item)) {
                continue;
              }
              // Wrap the value with first key of value definitions.
              $value[$i] = [$first_key => $item];
            }

          }
        }
      }
    }
    return parent::setInputValue($name, $value);
  }

  public function refineInputDefinitions(): self {

    if ($this->typedInputs->hasInputValue('entity') && $this->typedInputs->hasInputValue('field_name')) {
      $entity = $this->typedInputs->getInputValue('entity');
      // Just for testing.
      if (is_string($entity) && str_starts_with($entity, '{{') && str_ends_with($entity, '}}')) {
        if (preg_match('/{{(.*?)}}/', $entity, $matches)) {
          $artifact_id = trim($matches[1]);

          $tempstore = \Drupal::service('tempstore.private')
            ->get('ai_tool_artifacts');
          // Load the artifact from the temp store.
          $entity = $tempstore->get('artifact__' . $artifact_id);
        }
      }

      $field_name = $this->typedInputs->getInputValue('field_name');
      $input_definitions = $this->typedInputs->getInputDefinitions(TRUE);
      if ($entity && $entity->hasField($field_name)) {
        $field_definition = $entity->getFieldDefinition($field_name);

        $property_definitions = [];
        $typed_data_manager = \Drupal::service('typed_data_manager');

        // Create a detached item (not bound to an entity).
        $field_item = $typed_data_manager->create(
          $field_definition->getItemDefinition()
        );

        $item_properties = $field_item->getProperties();
        foreach ($field_definition->getItemDefinition()->getPropertyDefinitions() as $property_name => $property_definition) {
          if ($property_definition->isComputed() || !isset($item_properties[$property_name])) {
            continue; // Skip computed properties
          }
          $property_definitions[$property_name] = new InputDefinition(
            data_type: $property_definition->getDataType(),
            label: $property_definition->getLabel(),
            required: $property_definition->isRequired(),
            description: $property_definition->getDescription(),
            constraints: $property_definition->getConstraints()
          );
        }

        $properties = [];

        foreach (\Drupal::service('ai.context_definition_normalizer')->normalize($property_definitions) as $property) {
          $properties[$property->getName()] = $property->renderPropertyArray();
        }

        $object = [
          'type' => 'object',
          'properties' => $properties,
        ];

        $input_definitions['value'] =  new MapInputDefinition(
          data_type: 'map',
          label: new TranslatableMarkup('Value'),
          required: $field_definition->isRequired(),
          multiple: $field_definition->getFieldStorageDefinition()->getCardinality() !== 1,
          description: new TranslatableMarkup('The value(s) to set for the field "@field". Should follow accepted field definition schema: @schema', ['@field' => $field_name, '@schema' => json_encode($object)]),
          property_definitions: $property_definitions
        );
      }
      $this->typedInputs->setInputDefinitions($input_definitions);
    }

    return $this;
  }

}
