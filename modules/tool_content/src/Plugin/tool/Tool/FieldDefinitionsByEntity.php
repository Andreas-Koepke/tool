<?php

declare(strict_types=1);

namespace Drupal\tool_content\Plugin\tool\Tool;

use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\field\FieldConfigInterface;
use Drupal\tool\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\TypedInputs;
use Drupal\tool_entity\Plugin\tool\Tool\EntityFieldDefinitions;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the field definitions by entity tool.
 */
#[Tool(
  id: 'field_definitions_by_entity',
  label: new TranslatableMarkup('Field Definitions by Entity'),
  description: new TranslatableMarkup('Get field definitions and value schema for a given entity.'),
  input_definitions: [
    'entity' => new InputDefinition(
      data_type: 'entity',
      label: new TranslatableMarkup("Entity"),
      description: new TranslatableMarkup("The entity to get field definitions for.")
    ),
  ],
  output_definitions: [
    'field_definitions' => new ContextDefinition(
      data_type: 'map',
      label: new TranslatableMarkup("Field Definitions"),
      description: new TranslatableMarkup("Array of field definitions with metadata and example values.")
    ),
  ],
)]
final class FieldDefinitionsByEntity extends EntityFieldDefinitions {

  protected function doExecute(array $values): ExecutableResult {
    ['entity' => $entity] = $values;
    return parent::doExecute([
      'entity_type_id' => $entity->getEntityTypeId(),
      'bundle' => $entity->bundle()
    ]);

  }

}
