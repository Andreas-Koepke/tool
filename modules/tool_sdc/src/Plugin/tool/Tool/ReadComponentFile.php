<?php

declare(strict_types=1);

namespace Drupal\tool_sdc\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;

/**
 * Plugin implementation of the read component file tool.
 */
#[Tool(
  id: 'read_component_file',
  label: new TranslatableMarkup('Read component file'),
  description: new TranslatableMarkup('Reads a specific file from a Single Directory Component.'),
  operation: ToolOperation::Read,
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
    'file_path' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('File Path'),
      description: new TranslatableMarkup('The relative path to the file within the component directory (e.g., "styles.css", "js/script.js").'),
      required: TRUE,
    ),
  ],
  output_definitions: [
    'content' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Content'),
      description: new TranslatableMarkup('The content of the file.')
    ),
  ],
)]
class ReadComponentFile extends SdcToolBase {

  /**
   * Allowed file extensions for reading.
   */
  protected const ALLOWED_EXTENSIONS = ['css', 'js', 'scss', 'twig', 'yml', 'yaml', 'json'];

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
      if (!in_array($file_extension, self::ALLOWED_EXTENSIONS, TRUE)) {
        return ExecutableResult::failure($this->t('File type "@ext" cannot be read. Allowed types: @allowed', [
          '@ext' => $file_extension,
          '@allowed' => implode(', ', self::ALLOWED_EXTENSIONS),
        ]));
      }

      // Sanitize file path to prevent path traversal.
      if (!$file_path = $this->sanitizeFilePath($file_path)) {
        return ExecutableResult::failure($this->t('Invalid file path.'));
      }

      // Build the full file path.
      $component_dir = $this->getComponentDirectory($extension_path, $component_name);
      $full_path = $component_dir . '/' . $file_path;

      // Security check: Ensure the file is within the component directory.
      if (!$this->validateFilePath($component_dir, $full_path)) {
        return ExecutableResult::failure($this->t('Invalid file path. File must be within the component directory.'));
      }

      // Check if file exists.
      if (!file_exists($full_path)) {
        return ExecutableResult::failure($this->t('File "@file" does not exist in component "@component".', [
          '@file' => $file_path,
          '@component' => $component_name,
        ]));
      }

      // Read the file.
      $content = file_get_contents($full_path);
      if ($content === FALSE) {
        return ExecutableResult::failure($this->t('Failed to read file: @file', [
          '@file' => $file_path,
        ]));
      }

      return ExecutableResult::success(
        $this->t('Successfully read file "@file" from component "@component"', [
          '@file' => $file_path,
          '@component' => $component_name,
        ]),
        ['content' => $content]
      );

    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error reading component file: @message', [
        '@message' => $e->getMessage(),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $result = AccessResult::allowedIfHasPermission($account, 'read filesystem components');
    return $return_as_object ? $result : $result->isAllowed();
  }

}
