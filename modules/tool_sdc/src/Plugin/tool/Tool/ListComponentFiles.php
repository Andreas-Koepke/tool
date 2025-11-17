<?php

declare(strict_types=1);

namespace Drupal\tool_sdc\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Finder\Finder;

/**
 * Plugin implementation of the list component files tool.
 */
#[Tool(
  id: 'list_component_files',
  label: new TranslatableMarkup('List component files'),
  description: new TranslatableMarkup('Lists all files in a Single Directory Component.'),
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
  ],
  output_definitions: [
    'files' => new ContextDefinition(
      data_type: 'map',
      label: new TranslatableMarkup('Files'),
      description: new TranslatableMarkup('Array of files in the component directory with their relative paths.')
    ),
  ],
)]
class ListComponentFiles extends ToolBase {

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

      // Check if component directory exists.
      $component_dir = $extension_path . '/components/' . $component_name;
      if (!is_dir($component_dir)) {
        return ExecutableResult::failure($this->t('Component "@component" does not exist in @type "@extension".', [
          '@component' => $component_name,
          '@type' => $extension_type,
          '@extension' => $extension_name,
        ]));
      }

      // List all files in the component directory.
      $finder = new Finder();
      $finder->files()->in($component_dir);

      $files = [];
      foreach ($finder as $file) {
        $relative_path = $file->getRelativePathname();
        $files[] = [
          'path' => $relative_path,
          'name' => $file->getFilename(),
          'size' => $file->getSize(),
          'extension' => $file->getExtension(),
          'type' => $file->getType(),
        ];
      }

      return ExecutableResult::success(
        $this->t('Found @count files in component "@component"', [
          '@count' => count($files),
          '@component' => $component_name,
        ]),
        ['files' => $files]
      );

    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error listing component files: @message', [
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
    // Check if user has permission to view components.
    $result = AccessResult::allowedIfHasPermission($account, 'administer themes')
      ->orIf(AccessResult::allowedIfHasPermission($account, 'administer site configuration'));

    return $return_as_object ? $result : $result->isAllowed();
  }

}
