<?php

declare(strict_types=1);

namespace Drupal\tool_system\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the config set tool.
 */
#[Tool(
  id: 'config_set',
  label: new TranslatableMarkup('Set Configuration'),
  description: new TranslatableMarkup('Set a configuration value in the Drupal configuration system.'),
  input_definitions: [
    'config_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Config Name'),
      description: new TranslatableMarkup('The configuration object name (e.g., system.site).')
    ),
    'key' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Key'),
      description: new TranslatableMarkup('The configuration key to set (e.g., name, slogan).')
    ),
    'value' => new InputDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Value'),
      description: new TranslatableMarkup('The value to set for the configuration key.')
    ),
  ],
  output_definitions: [
    'updated_config' => new ContextDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Updated Config'),
      description: new TranslatableMarkup('The updated configuration data.')
    ),
  ],
)]
final class ConfigSet extends ToolBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected ConfigFactoryInterface $configFactory,
    protected AccountProxyInterface $currentUser,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('config.factory'),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    try {
      $config_name = $values['config_name'];
      $key = $values['key'];
      $new_value = $values['value'];

      // Get the configuration object.
      $config = $this->configFactory->getEditable($config_name);

      // Check if config exists.
      if ($config->isNew()) {
        return ExecutableResult::failure($this->t('Configuration object "@config" does not exist.', [
          '@config' => $config_name,
        ]));
      }

      // Get the old value.
      $old_value = $config->get($key);

      // Set the new value.
      $config->set($key, $new_value);
      $config->save();

      $message = $this->t('Successfully set @config.@key from "@old" to "@new"', [
        '@config' => $config_name,
        '@key' => $key,
        '@old' => is_scalar($old_value) ? $old_value : json_encode($old_value),
        '@new' => is_scalar($new_value) ? $new_value : json_encode($new_value),
      ]);

      return ExecutableResult::success($message, [
        'updated_config' => [
          'config_name' => $config_name,
          'key' => $key,
          'old_value' => $old_value,
          'new_value' => $new_value,
        ],
      ]);

    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error setting configuration: @error', [
        '@error' => $e->getMessage(),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface {
    $account = $account ?? $this->currentUser;
    // Check if user has permission to administer site configuration.
    $access = AccessResult::allowedIfHasPermission($account, 'administer site configuration');
    return $return_as_object ? $access : $access->isAllowed();
  }

}
