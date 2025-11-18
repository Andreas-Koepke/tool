<?php

declare(strict_types=1);

namespace Drupal\tool_sdc\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\TypedData\InputDefinition;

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
class DeleteComponentFile extends SdcToolBase {

  /**
   * Protected file extensions that cannot be deleted.
   */
  protected const PROTECTED_EXTENSIONS = ['twig', 'yml', 'yaml'];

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
      $component_dir = $this->getComponentDirectory($extension_path, $component_name);
      $full_path = $component_dir . '/' . ltrim($file_path, '/');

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

      // Delete the file.
      if (!unlink($full_path)) {
        return ExecutableResult::failure($this->t('Failed to delete file: @file', [
          '@file' => $file_path,
        ]));
      }

      // Clear component cache.
      $this->clearComponentCache();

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
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    // Check if user has permission to write filesystem components.
    $result = AccessResult::allowedIfHasPermission($account, 'write filesystem components');

    return $return_as_object ? $result : $result->isAllowed();
  }

}
