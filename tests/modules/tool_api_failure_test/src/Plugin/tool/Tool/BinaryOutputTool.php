<?php

declare(strict_types=1);

namespace Drupal\tool_api_failure_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;

/**
 * A tool returning one JSON-encodable output and one that is not.
 *
 * Tools wrapping remote APIs or file contents can return latin-1 or binary
 * text, which json_encode() rejects outright.
 */
#[Tool(
  id: 'binary_output_tool',
  label: new TranslatableMarkup('Binary Output Tool'),
  description: new TranslatableMarkup('A test tool returning a non-UTF-8 output value.'),
  operation: ToolOperation::Read,
  output_definitions: [
    'note' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Note'),
      description: new TranslatableMarkup('A plain, encodable output value.'),
    ),
    'blob' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Blob'),
      description: new TranslatableMarkup('An output value that is not valid UTF-8.'),
    ),
  ],
)]
final class BinaryOutputTool extends ToolBase {

  /**
   * An output value json_encode() cannot represent.
   */
  public const INVALID_UTF8 = "caf\xE9 \xB1\x31";

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Read the remote payload.'),
      [
        'note' => 'keep-this-note',
        'blob' => self::INVALID_UTF8,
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
