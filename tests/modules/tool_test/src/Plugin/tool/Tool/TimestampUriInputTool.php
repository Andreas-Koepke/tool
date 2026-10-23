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
 * A test tool with a timestamp and a uri input, echoing what it received.
 */
#[Tool(
  id: 'timestamp_uri_input_tool',
  label: new TranslatableMarkup('Timestamp and URI Input Tool'),
  description: new TranslatableMarkup('A test tool with a timestamp and a uri input.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'happened_at' => new InputDefinition(
      data_type: 'timestamp',
      label: new TranslatableMarkup('Happened at'),
      description: new TranslatableMarkup('A timestamp input.'),
      required: FALSE,
    ),
    'link' => new InputDefinition(
      data_type: 'uri',
      label: new TranslatableMarkup('Link'),
      description: new TranslatableMarkup('A uri input.'),
      required: FALSE,
    ),
  ],
  output_definitions: [
    'happened_at' => new OutputDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Happened at'),
      required: FALSE,
      description: new TranslatableMarkup('The timestamp that was received.'),
    ),
    'link' => new OutputDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Link'),
      required: FALSE,
      description: new TranslatableMarkup('The uri that was received.'),
    ),
  ],
  permission: 'operate test tools',
)]
final class TimestampUriInputTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Timestamp and URI input tool executed.'),
      [
        'happened_at' => $values['happened_at'] ?? NULL,
        'link' => $values['link'] ?? NULL,
      ],
    );
  }

}
