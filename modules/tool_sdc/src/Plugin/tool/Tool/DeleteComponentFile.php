<?php

declare(strict_types=1);

namespace Drupal\tool_sdc\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Theme\ComponentPluginManager;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the delete component file tool.
 */
#[Tool(
  id: 'delete_component_file',
  label: new TranslatableMarkup('Delete component file'),
  description: new TranslatableMarkup('Deletes a file from a Single Directory Component (excluding .twig and .yml files).'),
  input_definitions: [
    'component_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Component Name'),
      required: TRUE,
      description: new TranslatableMarkup('The machine name of the component (e.g., my_button).'),
      constraints: [
        'Regex' => [
          'pattern' => '/^[a-z][a-z0-9_]*$/',
          'message' => 'Component name must start with a lowercase letter and contain only lowercase letters, numbers, and underscores.',
        ],
      ],
    ),
    'extension_type' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Extension Type'),
      required: TRUE,
      description: new TranslatableMarkup('The type of extension (theme or module).'),
      constraints: [
        'Choice' => [
          'choices' => ['theme', 'module'],
          'message' => 'Extension type must be either "theme" or "module".',
        ],
      ],
    ),
    'extension_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Extension Name'),
      required: TRUE,
      description: new TranslatableMarkup('The machine name of the theme or module where the component exists.'),
    ),
    'file_path' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('File Path'),
      required: TRUE,
      description: new TranslatableMarkup('The relative path to the file within the component directory (e.g., "styles.css", "js/script.js").'),
    ),
  ],
)]
class DeleteComponentFile extends ToolBase {

  /**
   * Protected file extensions that cannot be deleted.
   */
  protected const PROTECTED_EXTENSIONS = ['twig', 'yml', 'yaml'];

  /**
   * The module handler service.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected ModuleHandlerInterface $moduleHandler;

  /**
   * The theme handler service.
   *
   * @var \Drupal\Core\Extension\ThemeHandlerInterface
   */
  protected ThemeHandlerInterface $themeHandler;

  /**
   * The component plugin manager service.
   *
   * @var \Drupal\Core\Theme\ComponentPluginManager
   */
  protected ComponentPluginManager $componentPluginManager;

  /**
   * The application root path.
   *
   * @var string
   */
  protected string $appRoot;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->moduleHandler = \Drupal::moduleHandler();
    $instance->themeHandler = \Drupal::service('theme_handler');
    $instance->componentPluginManager = \Drupal::service('plugin.manager.sdc');
    $instance->appRoot = \Drupal::root();
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    [
      'component_name' => $component_name,
      'extension_type' => $extension_type,
      'extension_name' => $extension_name,
      'file_path' => $file_path,
    ] = $values;

    try {
      // Validate extension exists.
      $extension_path = $this->validateExtension($extension_type, $extension_name);
      if (!$extension_path) {
        return ExecutableResult::failure($this->t('The @type "@name" does not exist.', [
          '@type' => $extension_type,
          '@name' => $extension_name,
        ]));
      }

      // Validate file extension.
      $file_extension = pathinfo($file_path, PATHINFO_EXTENSION);
      if (in_array($file_extension, self::PROTECTED_EXTENSIONS, TRUE)) {
        return ExecutableResult::failure($this->t('File type "@ext" cannot be deleted. Protected file types: @protected', [
          '@ext' => $file_extension,
          '@protected' => implode(', ', self::PROTECTED_EXTENSIONS),
        ]));
      }

      // Build the full file path.
      $component_dir = $extension_path . '/components/' . $component_name;
      $full_path = $component_dir . '/' . ltrim($file_path, '/');

      // Security check: Ensure the file is within the component directory.
      $real_component_dir = realpath($component_dir);
      $real_file_path = realpath($full_path);

      if (!$real_file_path || !str_starts_with($real_file_path, $real_component_dir)) {
        return ExecutableResult::failure($this->t('Invalid file path. File must be within the component directory.'));
      }

      // Check if file exists.
      if (!file_exists($full_path)) {
        return ExecutableResult::failure($this->t('File "@file" does not exist in component "@component".', [
          '@file' => $file_path,
          '@component' => $component_name,
        ]));
      }

      // Delete the file.
      if (!unlink($full_path)) {
        return ExecutableResult::failure($this->t('Failed to delete file: @file', [
          '@file' => $file_path,
        ]));
      }

      // Clear component cache.
      $this->componentPluginManager->clearCachedDefinitions();

      return ExecutableResult::success($this->t('Successfully deleted file "@file" from component "@component"', [
        '@file' => $file_path,
        '@component' => $component_name,
      ]));

    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error deleting component file: @message', [
        '@message' => $e->getMessage(),
      ]));
    }
  }

  /**
   * Validates that the extension exists and returns its path.
   *
   * @param string $extension_type
   *   The extension type (theme or module).
   * @param string $extension_name
   *   The extension machine name.
   *
   * @return string|null
   *   The extension path or NULL if not found.
   */
  protected function validateExtension(string $extension_type, string $extension_name): ?string {
    if ($extension_type === 'module') {
      if ($this->moduleHandler->moduleExists($extension_name)) {
        return $this->appRoot . '/' . $this->moduleHandler->getModule($extension_name)->getPath();
      }
    }
    elseif ($extension_type === 'theme') {
      if ($this->themeHandler->themeExists($extension_name)) {
        return $this->appRoot . '/' . $this->themeHandler->getTheme($extension_name)->getPath();
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    // Check if user has permission to administer themes.
    $result = AccessResult::allowedIfHasPermission($account, 'administer themes')
      ->orIf(AccessResult::allowedIfHasPermission($account, 'administer site configuration'));

    return $return_as_object ? $result : $result->isAllowed();
  }

}
