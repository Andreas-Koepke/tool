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
use Symfony\Component\DependencyInjection\ContainerInterface;
use Twig\Environment;
use Twig\Source;

/**
 * Plugin implementation of the write SDC twig tool.
 */
#[Tool(
  id: 'write_sdc_twig',
  label: new TranslatableMarkup('Write SDC Twig template'),
  description: new TranslatableMarkup('Writes the Twig template file of a Single Directory Component.'),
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
      description: new TranslatableMarkup('The machine name of the theme or module where the component should be created.'),
    ),
    'twig_content' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Twig Content'),
      required: TRUE,
      description: new TranslatableMarkup('The Twig template content for the component.'),
    ),
  ],
)]
class WriteSdcTwig extends ToolBase {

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
   * The Twig environment.
   *
   * @var \Twig\Environment
   */
  protected Environment $twig;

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
    $instance->twig = \Drupal::service('twig');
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
      'twig_content' => $twig_content,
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

      // Validate Twig syntax.
      try {
        $source = new Source($twig_content, $component_name . '.twig');
        $this->twig->tokenize($source);
      }
      catch (\Exception $e) {
        return ExecutableResult::failure($this->t('Invalid Twig template: @message', [
          '@message' => $e->getMessage(),
        ]));
      }

      // Ensure component directory exists.
      $component_dir = $extension_path . '/components/' . $component_name;
      if (!$this->fileSystem->prepareDirectory($component_dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
        return ExecutableResult::failure($this->t('Failed to create component directory: @dir', [
          '@dir' => $component_dir,
        ]));
      }

      // Write the Twig file.
      $twig_file = $component_dir . '/' . $component_name . '.twig';
      $result = file_put_contents($twig_file, $twig_content);

      if ($result === FALSE) {
        return ExecutableResult::failure($this->t('Failed to write Twig file: @file', [
          '@file' => $twig_file,
        ]));
      }

      // Clear component cache.
      $this->componentPluginManager->clearCachedDefinitions();

      return ExecutableResult::success($this->t('Successfully wrote Twig template for "@component" in @type "@extension"', [
        '@component' => $component_name,
        '@type' => $extension_type,
        '@extension' => $extension_name,
      ]));

    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error writing Twig template: @message', [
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
