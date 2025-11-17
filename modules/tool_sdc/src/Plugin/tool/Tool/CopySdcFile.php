<?php

declare(strict_types=1);

namespace Drupal\tool_sdc\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Theme\ComponentPluginManager;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\TypedData\InputDefinition;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the copy SDC file tool.
 */
#[Tool(
  id: 'copy_sdc_file',
  label: new TranslatableMarkup('Copy SDC file'),
  description: new TranslatableMarkup('Copies a CSS, JS, image, or font file from a URL or URI into a component directory.'),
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
    'subdirectory' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Subdirectory'),
      required: FALSE,
      description: new TranslatableMarkup('Optional subdirectory within the component directory (e.g., "images", "fonts"). Leave empty for root.'),
      default_value: '',
    ),
    'file_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('File Name'),
      required: TRUE,
      description: new TranslatableMarkup('The name to save the file as (e.g., "logo.png", "font.woff2").'),
    ),
    'source' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Source URL or URI'),
      required: TRUE,
      description: new TranslatableMarkup('The URL (http/https) or file URI (e.g., public://files/image.png) to copy from.'),
    ),
  ],
)]
class CopySdcFile extends ToolBase {

  /**
   * Allowed file extensions.
   */
  protected const ALLOWED_EXTENSIONS = [
    'css',
    'js',
    'scss',
    'jpg',
    'jpeg',
    'png',
    'gif',
    'svg',
    'webp',
    'woff',
    'woff2',
    'ttf',
    'eot',
    'otf',
  ];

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
   * The HTTP client.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected ClientInterface $httpClient;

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
    $instance->fileSystem = \Drupal::service('file_system');
    $instance->componentPluginManager = \Drupal::service('plugin.manager.sdc');
    $instance->httpClient = \Drupal::service('http_client');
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
      'subdirectory' => $subdirectory,
      'file_name' => $file_name,
      'source' => $source,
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
      $file_extension = pathinfo($file_name, PATHINFO_EXTENSION);
      if (!in_array($file_extension, self::ALLOWED_EXTENSIONS, TRUE)) {
        return ExecutableResult::failure($this->t('File type "@ext" is not allowed. Allowed types: @allowed', [
          '@ext' => $file_extension,
          '@allowed' => implode(', ', self::ALLOWED_EXTENSIONS),
        ]));
      }

      // Build the target directory path.
      $component_dir = $extension_path . '/components/' . $component_name;
      if (!empty($subdirectory)) {
        $component_dir .= '/' . trim($subdirectory, '/');
      }

      // Ensure directory exists.
      if (!$this->fileSystem->prepareDirectory($component_dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
        return ExecutableResult::failure($this->t('Failed to create directory: @dir', [
          '@dir' => $component_dir,
        ]));
      }

      // Get file content.
      $content = $this->fetchFileContent($source);
      if ($content === FALSE) {
        return ExecutableResult::failure($this->t('Failed to fetch file from source: @source', [
          '@source' => $source,
        ]));
      }

      // Write the file.
      $file_path = $component_dir . '/' . $file_name;
      $result = file_put_contents($file_path, $content);

      if ($result === FALSE) {
        return ExecutableResult::failure($this->t('Failed to write file: @file', [
          '@file' => $file_path,
        ]));
      }

      // Clear component cache.
      $this->componentPluginManager->clearCachedDefinitions();

      return ExecutableResult::success($this->t('Successfully copied file "@file" to component "@component"', [
        '@file' => $file_name,
        '@component' => $component_name,
      ]));

    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error copying file: @message', [
        '@message' => $e->getMessage(),
      ]));
    }
  }

  /**
   * Fetches file content from a URL or URI.
   *
   * @param string $source
   *   The source URL or URI.
   *
   * @return string|false
   *   The file content or FALSE on failure.
   */
  protected function fetchFileContent(string $source): string|false {
    // Check if it's a URL.
    if (str_starts_with($source, 'http://') || str_starts_with($source, 'https://')) {
      try {
        $response = $this->httpClient->request('GET', $source);
        if ($response->getStatusCode() === 200) {
          return (string) $response->getBody();
        }
      }
      catch (GuzzleException $e) {
        return FALSE;
      }
    }
    // Check if it's a stream wrapper URI.
    elseif (strpos($source, '://') !== FALSE) {
      return file_get_contents($source);
    }
    // Treat as local file path.
    else {
      $full_path = $this->appRoot . '/' . ltrim($source, '/');
      if (file_exists($full_path)) {
        return file_get_contents($full_path);
      }
    }

    return FALSE;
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
