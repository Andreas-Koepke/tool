<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\OutputDefinition;

/**
 * A test tool with a datetime input of each kind, echoing what it received.
 */
#[Tool(
  id: 'datetime_input_tool',
  label: new TranslatableMarkup('Datetime Input Tool'),
  description: new TranslatableMarkup('A test tool with an unmarked, a date-only and a date and time input.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'published_at' => new InputDefinition(
      data_type: 'datetime_iso8601',
      label: new TranslatableMarkup('Published at'),
      description: new TranslatableMarkup('A datetime input.'),
      required: FALSE,
    ),
    'starts_on' => new InputDefinition(
      data_type: 'datetime_iso8601',
      label: new TranslatableMarkup('Starts on'),
      description: new TranslatableMarkup('A date-only input.'),
      required: FALSE,
      constraints: ['DateOnly' => []],
    ),
    'occurs_at' => new InputDefinition(
      data_type: 'datetime_iso8601',
      label: new TranslatableMarkup('Occurs at'),
      description: new TranslatableMarkup('A date and time input.'),
      required: FALSE,
      constraints: ['DateTime' => []],
    ),
  ],
  output_definitions: [
    'published_at' => new OutputDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Published at'),
      required: FALSE,
      description: new TranslatableMarkup('The datetime that was received.'),
    ),
    'starts_on' => new OutputDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Starts on'),
      required: FALSE,
      description: new TranslatableMarkup('The date that was received.'),
    ),
    'occurs_at' => new OutputDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Occurs at'),
      required: FALSE,
      description: new TranslatableMarkup('The date and time that was received.'),
    ),
  ],
  permission: 'operate test tools',
)]
final class DatetimeInputTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Datetime input tool executed.'),
      [
        'published_at' => $values['published_at'] ?? NULL,
        'starts_on' => $values['starts_on'] ?? NULL,
        'occurs_at' => $values['occurs_at'] ?? NULL,
      ],
    );
  }

}
