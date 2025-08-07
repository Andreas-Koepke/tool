<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\Tool;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\tool\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the field storage exists tool.
 */
#[Tool(
  id: 'field_storage_exists',
  label: new TranslatableMarkup('Field Storage Exists'),
  description: new TranslatableMarkup('Check if a field storage exists for an entity type.'),
  input_definitions: [
    'entity_type' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Entity Type"),
      description: new TranslatableMarkup("The entity type machine name."),
      constraints: [
        "PluginExists" => [
          "manager" => "entity_type.manager",
          "interface" =>  ContentEntityInterface::class
        ],
      ],
    ),
    'field_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Field Name"),
      description: new TranslatableMarkup("The field machine name.")
    ),
  ],
  output_definitions: [
    'exists' => new ContextDefinition(
      data_type: 'boolean',
      label: new TranslatableMarkup("Exists"),
      description: new TranslatableMarkup("Whether the field storage exists.")
    ),
  ],
)]
class FieldStorageExists extends ToolBase {

  protected function doExecute(array $values): ExecutableResult {
    ['entity_type' => $entity_type, 'field_name' => $field_name] = $values;
    try {
      $field_storage = FieldStorageConfig::loadByName($entity_type, $field_name);
      $exists = $field_storage !== NULL;

      return ExecutableResult::success($this->t('Field storage @field for @type @status', [
        '@field' => $field_name,
        '@type' => $entity_type,
        '@status' => $exists ? 'exists' : 'does not exist'
      ]), ['exists' => $exists]);
    } catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error checking field storage: @message', [
        '@message' => $e->getMessage()
      ]));
    }
  }

}
