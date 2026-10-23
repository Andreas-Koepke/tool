<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool\TypedData\OutputDefinition;

/**
 * A test tool with a list input and a list inside a map, echoing both.
 */
#[Tool(
  id: 'list_input_tool',
  label: new TranslatableMarkup('List Input Tool'),
  description: new TranslatableMarkup('A test tool with a list of strings and a map holding one.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'tags' => new ListInputDefinition(
      label: new TranslatableMarkup('Tags'),
      description: new TranslatableMarkup('A list of strings.'),
      required: FALSE,
      item_definition: new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Tag'),
        description: new TranslatableMarkup('A tag.'),
      ),
    ),
    'settings' => new MapInputDefinition(
      label: new TranslatableMarkup('Settings'),
      description: new TranslatableMarkup('A map with a list property.'),
      required: FALSE,
      property_definitions: [
        'labels' => new ListInputDefinition(
          label: new TranslatableMarkup('Labels'),
          description: new TranslatableMarkup('A list of strings inside a map.'),
          required: FALSE,
          item_definition: new InputDefinition(
            data_type: 'string',
            label: new TranslatableMarkup('Label'),
            description: new TranslatableMarkup('A label.'),
          ),
        ),
      ],
    ),
  ],
  output_definitions: [
    'tags' => new OutputDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Tags'),
      required: FALSE,
      description: new TranslatableMarkup('The tags that were received.'),
    ),
  ],
  permission: 'operate test tools',
)]
final class ListInputTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('List input tool executed.'),
      ['tags' => $values['tags'] ?? NULL],
    );
  }

}
