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
use Drupal\tool\TypedData\ListContextDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\MapContextDefinition;
use Drupal\tool\TypedData\MapInputDefinition;

/**
 * A test tool with scalar integer values nested in several structure types.
 */
#[Tool(
  id: 'recursive_scalar_transform_tool',
  label: new TranslatableMarkup('Recursive Scalar Transform Tool'),
  description: new TranslatableMarkup('A test tool with scalar values in nested structures.'),
  operation: ToolOperation::Transform,
  input_definitions: [
    'multiple_numbers' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Multiple numbers'),
      description: new TranslatableMarkup('Integer values using a multiple definition.'),
      multiple: TRUE,
    ),
    'number_list' => new ListInputDefinition(
      label: new TranslatableMarkup('Number list'),
      description: new TranslatableMarkup('Integer values using a list definition.'),
      item_definition: new InputDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('List number'),
        description: new TranslatableMarkup('An integer list item.'),
      ),
    ),
    'number_map' => new MapInputDefinition(
      label: new TranslatableMarkup('Number map'),
      description: new TranslatableMarkup('Integer values using a map definition.'),
      property_definitions: [
        'map_number' => new InputDefinition(
          data_type: 'integer',
          label: new TranslatableMarkup('Map number'),
          description: new TranslatableMarkup('An integer map property.'),
        ),
      ],
    ),
    'multiple_number_lists' => new ListInputDefinition(
      label: new TranslatableMarkup('Multiple number lists'),
      description: new TranslatableMarkup('Integer values using a multiple list definition.'),
      multiple: TRUE,
      item_definition: new InputDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('Multiple list number'),
        description: new TranslatableMarkup('An integer multiple list item.'),
      ),
    ),
  ],
  output_definitions: [
    'multiple_numbers' => new ContextDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Multiple numbers'),
      required: TRUE,
      multiple: TRUE,
      description: new TranslatableMarkup('Integer values using a multiple definition.'),
    ),
    'number_list' => new ListContextDefinition(
      label: new TranslatableMarkup('Number list'),
      description: new TranslatableMarkup('Integer values using a list definition.'),
      item_definition: new ContextDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('List number'),
        description: new TranslatableMarkup('An integer list item.'),
      ),
    ),
    'number_map' => new MapContextDefinition(
      label: new TranslatableMarkup('Number map'),
      description: new TranslatableMarkup('Integer values using a map definition.'),
      property_definitions: [
        'map_number' => new ContextDefinition(
          data_type: 'integer',
          label: new TranslatableMarkup('Map number'),
          description: new TranslatableMarkup('An integer map property.'),
        ),
      ],
    ),
    'multiple_number_lists' => new ListContextDefinition(
      label: new TranslatableMarkup('Multiple number lists'),
      description: new TranslatableMarkup('Integer values using a multiple list definition.'),
      multiple: TRUE,
      item_definition: new ContextDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('Multiple list number'),
        description: new TranslatableMarkup('An integer multiple list item.'),
      ),
    ),
  ],
)]
final class RecursiveScalarTransformTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Scalar structures transformed.'),
      [
        'multiple_numbers' => $values['multiple_numbers'],
        'number_list' => $values['number_list'],
        'number_map' => $values['number_map'],
        'multiple_number_lists' => $values['multiple_number_lists'],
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
