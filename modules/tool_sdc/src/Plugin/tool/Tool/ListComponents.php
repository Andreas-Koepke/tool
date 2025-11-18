<?php

declare(strict_types=1);

namespace Drupal\tool_sdc\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;

/**
 * Plugin implementation of the list components tool.
 */
#[Tool(
  id: 'list_components',
  label: new TranslatableMarkup('List components'),
  description: new TranslatableMarkup('Lists all available Single Directory Components with their provider information.'),
  input_definitions: [],
  output_definitions: [
    'components' => new ContextDefinition(
      data_type: 'map',
      label: new TranslatableMarkup('Components'),
      description: new TranslatableMarkup('Array of all available components with their metadata and provider information.')
    ),
  ],
)]
class ListComponents extends SdcToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    try {
      // Get all component definitions from the plugin manager.
      $definitions = $this->componentPluginManager->getDefinitions();

      $components = [];
      foreach ($definitions as $plugin_id => $definition) {
        // Extract provider information (module or theme).
        $provider = $definition['provider'] ?? 'unknown';
        $provider_type = $this->getProviderType($provider);

        // Get component metadata.
        $component_data = [
          'id' => $plugin_id,
          'name' => $definition['name'] ?? $plugin_id,
          'provider' => $provider,
          'provider_type' => $provider_type,
          'path' => $definition['path'] ?? '',
          'group' => $definition['group'] ?? '',
          'status' => $definition['status'] ?? '',
          'description' => $definition['description'] ?? '',
          'machineName' => $definition['machineName'] ?? '',
        ];

        // Try to get additional metadata from the component instance.
        try {
          $component = $this->componentPluginManager->createInstance($plugin_id);
          if (isset($component->metadata)) {
            $metadata = $component->metadata;
            $component_data['display_name'] = $metadata->name ?? $component_data['name'];
            $component_data['status'] = $metadata->status ?? $component_data['status'];
            $component_data['description'] = $metadata->description ?? $component_data['description'];
          }
        }
        catch (\Exception $e) {
          // If we can't create the instance, just use the definition data.
          $component_data['error'] = $e->getMessage();
        }

        $components[$plugin_id] = $component_data;
      }

      // Sort components by ID for consistent output.
      ksort($components);

      return ExecutableResult::success(
        $this->t('Found @count components', [
          '@count' => count($components),
        ]),
        ['components' => $components]
      );

    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error listing components: @message', [
        '@message' => $e->getMessage(),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    // Check if user has permission to view components.
    $result = AccessResult::allowedIfHasPermission($account, 'administer themes')
      ->orIf(AccessResult::allowedIfHasPermission($account, 'administer site configuration'));

    return $return_as_object ? $result : $result->isAllowed();
  }

}
