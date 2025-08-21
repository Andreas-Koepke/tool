<?php

declare(strict_types=1);

namespace Drupal\tool_content\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\TypedInputs;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the entity delete tool.
 */
#[Tool(
  id: 'entity_delete',
  label: new TranslatableMarkup('Entity Delete'),
  description: new TranslatableMarkup('Delete an entity by type and ID.'),
  input_definitions: [
    'entity' => new InputDefinition(
      data_type: 'entity',
      label: new TranslatableMarkup("Entity"),
      description: new TranslatableMarkup("The entity to save.")
    ),
  ],
  output_definitions: [
    'deleted_entity_info' => new ContextDefinition(
      data_type: 'map',
      label: new TranslatableMarkup("Deleted Entity Info"),
      description: new TranslatableMarkup("Information about the deleted entity.")
    ),
  ],
  destructive: TRUE,
)]
class EntityDelete extends ToolBase {

  /**
   * Constructs an EntityDelete object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\tool\TypedInputs $typed_inputs
   *   The typed inputs service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    array $configuration,
          $plugin_id,
          $plugin_definition,
    TypedInputs $typed_inputs,
    protected EntityTypeManagerInterface $entityTypeManager
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $typed_inputs);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('typed.inputs'),
      $container->get('entity_type.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $entity = $values['entity'];
    try {
      // Store entity info before deletion
      $entity_info = [
        'id' => $entity->id(),
        'type' => $entity->getEntityTypeId(),
        'bundle' => $entity->bundle(),
        'label' => $entity->label(),
        'uuid' => $entity->uuid(),
      ];
      // Delete the entity
      $entity->delete();
      return ExecutableResult::success($this->t('Successfully deleted @type entity "@label" (ID: @id)', [
        '@type' => $entity_info['type'],
        '@label' => $entity_info['label'],
        '@id' => $entity_info['id'],
      ]), ['deleted_entity_info' => $entity_info]);

    } catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error deleting @type entity with ID @id: @message', [
        '@type' => $entity_info['type'],
        '@id' => $entity_info['id'],
        '@message' => $e->getMessage()
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface {
    $account = $account ?? \Drupal::currentUser();
    $access_result = $values['entity']->access('delete', $account, TRUE);
    return $return_as_object ? $access_result : $access_result->isAllowed();
  }

}
