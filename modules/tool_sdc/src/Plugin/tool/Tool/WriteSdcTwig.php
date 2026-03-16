<?php

declare(strict_types=1);

namespace Drupal\tool_sdc\Plugin\tool\Tool;

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolOperation;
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
  operation: ToolOperation::Write,
  input_definitions: [
    'component_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Component Name'),
      description: new TranslatableMarkup('The machine name of the component (e.g., my_button).'),
      required: TRUE,
      constraints: [
        'Regex' => [
          'pattern' => '/^[a-z][a-z0-9_-]*$/',
          'message' => 'Component name must start with a lowercase letter and contain only lowercase letters, numbers, and underscores.',
        ],
      ],
    ),
    'extension_type' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Extension Type'),
      description: new TranslatableMarkup('The type of extension (theme or module).'),
      required: TRUE,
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
      description: new TranslatableMarkup('The machine name of the theme or module where the component should be created.'),
      required: TRUE,
    ),
    'twig_content' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Twig Content'),
      description: new TranslatableMarkup('The Twig template content for the component.'),
      required: TRUE,
    ),
  ],
)]
class WriteSdcTwig extends SdcToolBase {

  /**
   * The Twig environment.
   *
   * @var \Twig\Environment
   */
  protected Environment $twig;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    /** @var \Twig\Environment $twig */
    $twig = $container->get('twig');
    $instance->twig = $twig;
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
      $component_dir = $this->getComponentDirectory($extension_path, $component_name);
      if (!$component_dir) {
        return ExecutableResult::failure($this->t('Invalid component directory path.'));
      }
      if (!$this->fileSystem->prepareDirectory($component_dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
        return ExecutableResult::failure($this->t('Failed to create component directory: @dir', [
          '@dir' => $component_dir,
        ]));
      }

      // Write the Twig file.
      $twig_file = $component_dir . '/' . $component_name . '.twig';
      $result = $this->fileSystem->saveData($twig_content, $twig_file, FileExists::Replace);

      if ($result === FALSE) {
        return ExecutableResult::failure($this->t('Failed to write Twig file: @file', [
          '@file' => $twig_file,
        ]));
      }

      // Clear component cache.
      $this->clearComponentCache();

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

}
