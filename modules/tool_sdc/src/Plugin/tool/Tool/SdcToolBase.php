<?php

declare(strict_types=1);

namespace Drupal\tool_sdc\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Theme\ComponentPluginManager;
use Drupal\tool\Tool\ToolBase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Base class for Single Directory Component (SDC) tools.
 *
 * Provides common functionality for tools that work with SDC components,
 * including extension validation, service injection, and helper methods.
 */
abstract class SdcToolBase extends ToolBase {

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
   * The file system service.
   *
   * @var \Drupal\Core\File\FileSystemInterface
   */
  protected FileSystemInterface $fileSystem;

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
    $instance->moduleHandler = $container->get('module_handler');
    $instance->themeHandler = $container->get('theme_handler');
    $file_system = $container->get('file_system');
    assert($file_system instanceof FileSystemInterface);
    $instance->fileSystem = $file_system;
    $component_plugin_manager = $container->get('plugin.manager.sdc');
    assert($component_plugin_manager instanceof ComponentPluginManager);
    $instance->componentPluginManager = $component_plugin_manager;
    $instance->appRoot = $container->getParameter('app.root');
    return $instance;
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
   * Gets the component directory path.
   *
   * @param string $extension_path
   *   The extension path.
   * @param string $component_name
   *   The component machine name.
   * @param string|null $subdirectory
   *   Optional subdirectory within the component.
   *
   * @return string
   *   The full component directory path.
   */
  protected function getComponentDirectory(string $extension_path, string $component_name, ?string $subdirectory = NULL): string {
    $component_dir = $extension_path . '/components/' . $component_name;
    if (!empty($subdirectory)) {
      $component_dir .= '/' . trim($subdirectory, '/');
    }
    return $component_dir;
  }

  /**
   * Validates that a file path is within the component directory.
   *
   * Security check to prevent path traversal attacks.
   *
   * @param string $component_dir
   *   The component directory path.
   * @param string $file_path
   *   The full file path to validate.
   *
   * @return bool
   *   TRUE if the file is within the component directory, FALSE otherwise.
   */
  protected function validateFilePath(string $component_dir, string $file_path): bool {
    $real_component_dir = realpath($component_dir);
    $real_file_path = realpath($file_path);

    if (!$real_component_dir || !$real_file_path) {
      return FALSE;
    }

    return str_starts_with($real_file_path, $real_component_dir);
  }

  /**
   * Clears the component plugin cache.
   *
   * Should be called after any modification to component files.
   */
  protected function clearComponentCache(): void {
    $this->componentPluginManager->clearCachedDefinitions();
  }

  /**
   * Determines the provider type (module or theme).
   *
   * @param string $provider
   *   The provider name.
   *
   * @return string
   *   The provider type ('module', 'theme', or 'unknown').
   */
  protected function getProviderType(string $provider): string {
    if ($this->moduleHandler->moduleExists($provider)) {
      return 'module';
    }
    if ($this->themeHandler->themeExists($provider)) {
      return 'theme';
    }
    return 'unknown';
  }

  /**
   * Provides a default access check for write-oriented SDC tools.
   *
   * Write tools will inherit this. Read/list tools should override.
   *
   * @todo once operation types exist, this can be improved.
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $result = AccessResult::allowedIfHasPermission($account, 'write filesystem components');
    return $return_as_object ? $result : $result->isAllowed();
  }

}
