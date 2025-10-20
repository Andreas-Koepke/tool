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
 * Plugin implementation of the config get tool.
 */
#[Tool(
  id: 'config_get',
  label: new TranslatableMarkup('Get Configuration'),
  description: new TranslatableMarkup('Get a configuration value from the Drupal configuration system.'),
  input_definitions: [
    'config_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Config Name'),
      description: new TranslatableMarkup('The configuration object name (e.g., system.site).')
    ),
    'key' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Key'),
      required: FALSE,
      description: new TranslatableMarkup('The configuration key to get (e.g., name, slogan). Leave empty to get all configuration data.')
    ),
  ],
  output_definitions: [
    'config_value' => new ContextDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Config Value'),
      description: new TranslatableMarkup('The configuration value retrieved.')
    ),
  ],
)]
final class ConfigGet extends ToolBase implements ContainerFactoryPluginInterface {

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
      $key = $values['key'] ?? NULL;

      // Get the configuration object.
      $config = $this->configFactory->get($config_name);

      // Check if config exists.
      if ($config->isNew()) {
        return ExecutableResult::failure($this->t('Configuration object "@config" does not exist.', [
          '@config' => $config_name,
        ]));
      }

      // Get the value.
      if ($key !== NULL && $key !== '') {
        $value = $config->get($key);
        $message = $this->t('Successfully retrieved @config.@key: "@value"', [
          '@config' => $config_name,
          '@key' => $key,
          '@value' => is_scalar($value) ? $value : json_encode($value),
        ]);
      }
      else {
        // Get all config data if no key specified.
        $value = $config->getRawData();
        $message = $this->t('Successfully retrieved all data from @config', [
          '@config' => $config_name,
        ]);
      }

      return ExecutableResult::success($message, [
        'config_value' => $value,
      ]);

    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error retrieving configuration: @error', [
        '@error' => $e->getMessage(),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface {
    $account = $account ?? $this->currentUser;
    // Check if user has permission to access administration pages.
    $access = AccessResult::allowedIfHasPermission($account, 'administer site configuration');
    return $return_as_object ? $access : $access->isAllowed();
  }

}
