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

/**
 * Plugin implementation of the write SDC file tool.
 */
#[Tool(
  id: 'write_sdc_file',
  label: new TranslatableMarkup('Write SDC file'),
  description: new TranslatableMarkup('Writes a (s)css, js, or json file in a component directory.'),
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
      description: new TranslatableMarkup('The machine name of the theme or module where the component exists.'),
      required: TRUE,
    ),
    'subdirectory' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Subdirectory'),
      description: new TranslatableMarkup('Optional subdirectory within the component directory (e.g., "css", "js"). Usually empty for root.'),
      required: FALSE,
      default_value: '',
    ),
    'file_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('File Name'),
      description: new TranslatableMarkup('The name of the file to create, usually matching the component name (e.g., "my_button.css", "my_button.js").'),
      required: TRUE,
    ),
    'content' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Content'),
      description: new TranslatableMarkup('The file content to write.'),
      required: TRUE,
    ),
  ],
)]
class WriteSdcFile extends SdcToolBase {

  /**
   * Allowed file extensions.
   */
  protected const ALLOWED_EXTENSIONS = ['css', 'js', 'scss', 'json'];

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
      'content' => $content,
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

      // Sanitize file name to prevent path traversal.
      if (!$file_name = $this->sanitizeFileName($file_name)) {
        return ExecutableResult::failure($this->t('Invalid file name.'));
      }

      // Build the target directory path.
      $component_dir = $this->getComponentDirectory($extension_path, $component_name, $subdirectory);
      if (!$component_dir) {
        return ExecutableResult::failure($this->t('Invalid component directory path.'));
      }

      // Ensure directory exists.
      if (!$this->fileSystem->prepareDirectory($component_dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
        return ExecutableResult::failure($this->t('Failed to create directory: @dir', [
          '@dir' => $component_dir,
        ]));
      }

      // Write the file.
      $file_path = $component_dir . '/' . $file_name;

      // Security check: Ensure the file path is within the component directory.
      if (!$this->validateFilePath($component_dir, $file_path)) {
        return ExecutableResult::failure($this->t('Invalid file path. File must be within the component directory.'));
      }

      $result = $this->fileSystem->saveData($content, $file_path, FileExists::Replace);

      if ($result === FALSE) {
        return ExecutableResult::failure($this->t('Failed to write file: @file', [
          '@file' => $file_path,
        ]));
      }

      // Clear component cache.
      $this->clearComponentCache();

      return ExecutableResult::success($this->t('Successfully wrote file "@file" for component "@component"', [
        '@file' => $file_name,
        '@component' => $component_name,
      ]));

    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error writing file: @message', [
        '@message' => $e->getMessage(),
      ]));
    }
  }

}
