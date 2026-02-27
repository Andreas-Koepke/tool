<?php

declare(strict_types=1);

namespace Drupal\tool_sdc\Plugin\tool\Tool;

use Drupal\ai\Attribute\OperationType;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Theme\ComponentPluginManager;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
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
    /** @var \Drupal\Core\File\FileSystemInterface $file_system */
    $file_system = $container->get('file_system');
    $instance->fileSystem = $file_system;
    /** @var \Drupal\Core\Theme\ComponentPluginManager $component_plugin_manager */
    $component_plugin_manager = $container->get('plugin.manager.sdc');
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
    $handler = $extension_type === 'module' ? $this->moduleHandler : $this->themeHandler;
    $exists_method = $extension_type === 'module' ? 'moduleExists' : 'themeExists';
    $get_method = $extension_type === 'module' ? 'getModule' : 'getTheme';

    if ($handler->$exists_method($extension_name)) {
      return $this->appRoot . '/' . $handler->$get_method($extension_name)->getPath();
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
   * @return string|null
   *   The resolved component directory path, or NULL if path traversal is
   *   detected.
   */
  protected function getComponentDirectory(string $extension_path, string $component_name, ?string $subdirectory = NULL): ?string {
    $components_base = $extension_path . '/components';
    $component_dir = $components_base . '/' . $component_name;

    if (!empty($subdirectory)) {
      $component_dir .= '/' . trim($subdirectory, '/');
    }

    // Use realpath if the directory already exists (most reliable).
    $real_dir = realpath($component_dir);
    $real_base = realpath($components_base);

    if ($real_dir && $real_base) {
      // Confirm the resolved path is still within the components base.
      if (!str_starts_with($real_dir, rtrim($real_base, '/') . '/')) {
        return NULL;
      }
      return $real_dir;
    }

    // Directory doesn't exist yet (will be created). Fall back to a
    // string-level check on the un-resolved path for obvious traversal.
    if (str_contains($component_dir, "\0") || str_contains($component_dir, '..')) {
      return NULL;
    }

    return $component_dir;
  }

  /**
   * Sanitizes a relative file path to prevent path traversal attacks.
   *
   * @param string $file_path
   *   The relative file path to sanitize.
   *
   * @return string|null
   *   The sanitized path, or NULL if the path contains traversal patterns.
   */
  protected function sanitizeFilePath(string $file_path): ?string {
    // Remove leading slashes and sanitize null bytes.
    $file_path = str_replace(["\0"], '', ltrim($file_path, '/'));

    // Check for directory traversal patterns.
    if (str_contains($file_path, '..')) {
      return NULL;
    }

    return $file_path;
  }

  /**
   * Sanitizes a file name to prevent path traversal attacks.
   *
   * @param string $file_name
   *   The file name to sanitize.
   *
   * @return string|null
   *   The sanitized file name, or NULL if invalid.
   */
  protected function sanitizeFileName(string $file_name): ?string {
    // Use basename to strip any path components.
    $file_name = basename($file_name);

    // Check for traversal patterns and null bytes.
    if (str_contains($file_name, '..') || str_contains($file_name, "\0")) {
      return NULL;
    }

    return $file_name;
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
    // Normalize paths for comparison.
    $real_component_dir = realpath($component_dir);

    // For new files that don't exist yet, validate the directory of the file.
    if (!file_exists($file_path)) {
      $file_dir = dirname($file_path);
      $real_file_dir = realpath($file_dir);

      // If directory doesn't exist yet, check parent directories.
      if (!$real_file_dir) {
        // Check that the path doesn't contain traversal patterns.
        if (str_contains($file_path, '..') || str_contains($file_path, "\0")) {
          return FALSE;
        }
        // Build the expected path and ensure it starts with component dir.
        return str_starts_with($file_path, rtrim($component_dir, '/') . '/');
      }

      return $real_component_dir && str_starts_with($real_file_dir, rtrim($real_component_dir, '/') . '/');
    }

    // For existing files, use realpath for both.
    $real_file_path = realpath($file_path);

    if (!$real_component_dir || !$real_file_path) {
      return FALSE;
    }

    return str_starts_with($real_file_path, rtrim($real_component_dir, '/') . '/');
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
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $permission = 'write filesystem components';
    $operation = $this->getPluginDefinition()->getOperation();
    if ($operation === ToolOperation::Read) {
      $permission = 'read filesystem components';
    }
    $result = AccessResult::allowedIfHasPermission($account, $permission);
    return $return_as_object ? $result : $result->isAllowed();
  }

}
