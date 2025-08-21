<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;

/**
 * Plugin implementation of the entity URL links tool.
 */
#[Tool(
  id: 'entity_url_links',
  label: new TranslatableMarkup('Entity URL Links'),
  description: new TranslatableMarkup('Get all defined URL links for the provided entity from entity type metadata.'),
  input_definitions: [
    'entity' => new InputDefinition(
      data_type: 'entity',
      label: new TranslatableMarkup("Entity"),
      description: new TranslatableMarkup("The entity object to extract URL links from.")
    ),
  ],
  output_definitions: [
    'url_links' => new ContextDefinition(
      data_type: 'map',
      label: new TranslatableMarkup("URL Links"),
      description: new TranslatableMarkup("Array of defined URL links from the entity type.")
    ),
  ],
)]
final class EntityUrlLinks extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    ['entity' => $entity] = $values;

    try {
      $entity_type = $entity->getEntityType();
      $links = $entity_type->get('links') ?: [];

      $url_links = [];

      foreach ($links as $link_name => $link_template) {
        $url_links[$link_name] = [
          'name' => $link_name,
          'template' => $link_template,
        ];

        // Try to generate the actual URL if possible
        if ($entity->hasLinkTemplate($link_name)) {
          try {
            $url = $entity->toUrl($link_name, ['absolute' => TRUE]);
            $url_links[$link_name]['url'] = $url->toString();
            $url_links[$link_name]['internal'] = $url->isExternal() ? FALSE : TRUE;
          } catch (\Exception $e) {
            $url_links[$link_name]['error'] = $e->getMessage();
          }
        }
      }

      return ExecutableResult::success($this->t('Found @count URL links for @type entity', [
        '@count' => count($url_links),
        '@type' => $entity->getEntityTypeId()
      ]), ['url_links' => $url_links]);

    } catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error extracting URL links: @message', [
        '@message' => $e->getMessage()
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface {
    $account = $account ?? \Drupal::currentUser();
    // Check if the user has access to view the entity.
    $entity = $values['entity'] ?? NULL;
    if ($entity && $entity->access('view', $account, TRUE)) {
      return $return_as_object ? AccessResult::allowed() : AccessResult::allowed()->isAllowed();
    }
    return $return_as_object ? AccessResult::forbidden() : AccessResult::forbidden()->isForbidden();
  }

}
