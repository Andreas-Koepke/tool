<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;

/**
 * A test tool for verifying input type coercion behavior.
 */
#[Tool(
  id: 'coercion_test_tool',
  label: new TranslatableMarkup('Coercion Test Tool'),
  description: new TranslatableMarkup('A test tool with various input types for coercion testing.'),
  operation: ToolOperation::Transform,
  input_definitions: [
    'tags' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Tags'),
      description: new TranslatableMarkup('A multiple string input.'),
      multiple: TRUE,
    ),
    'enabled' => new InputDefinition(
      data_type: 'boolean',
      label: new TranslatableMarkup('Enabled'),
      description: new TranslatableMarkup('A boolean input.'),
    ),
    'numbers' => new ListInputDefinition(
      label: new TranslatableMarkup('Numbers'),
      description: new TranslatableMarkup('A list of integers.'),
      item_definition: new InputDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('Number'),
        description: new TranslatableMarkup('An integer item.'),
      ),
    ),
    'settings' => new MapInputDefinition(
      label: new TranslatableMarkup('Settings'),
      description: new TranslatableMarkup('A map with a boolean property.'),
      required: FALSE,
      property_definitions: [
        'verbose' => new InputDefinition(
          data_type: 'boolean',
          label: new TranslatableMarkup('Verbose'),
          description: new TranslatableMarkup('Whether verbose output is enabled.'),
          required: FALSE,
        ),
        'limit' => new InputDefinition(
          data_type: 'integer',
          label: new TranslatableMarkup('Limit'),
          description: new TranslatableMarkup('A numeric limit.'),
          required: FALSE,
        ),
      ],
    ),
  ],
  output_definitions: [
    'tags' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Tags'),
      multiple: TRUE,
      description: new TranslatableMarkup('The tags that were received.'),
    ),
    'enabled' => new ContextDefinition(
      data_type: 'boolean',
      label: new TranslatableMarkup('Enabled'),
      description: new TranslatableMarkup('The boolean that was received.'),
    ),
    'numbers' => new ContextDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Numbers'),
      multiple: TRUE,
      description: new TranslatableMarkup('The numbers that were received.'),
    ),
    'settings' => new ContextDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Settings'),
      required: FALSE,
      description: new TranslatableMarkup('The settings map that was received.'),
    ),
  ],
)]
final class CoercionTestTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Coercion test executed.'),
      [
        'tags' => $values['tags'],
        'enabled' => $values['enabled'],
        'numbers' => $values['numbers'],
        'settings' => $values['settings'],
      ],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
