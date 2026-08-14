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
 * A tool that reports a failure while still returning diagnostic outputs.
 *
 * A soft failure is the tool's own feedback to the caller: both the message
 * and the outputs are what the caller needs in order to retry.
 */
#[Tool(
  id: 'failing_outputs_tool',
  label: new TranslatableMarkup('Failing Outputs Tool'),
  description: new TranslatableMarkup('A test tool that fails but still returns outputs.'),
  operation: ToolOperation::Read,
  output_definitions: [
    'attempted' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Attempted'),
      description: new TranslatableMarkup('Diagnostic output returned alongside the failure.'),
    ),
  ],
)]
final class FailingOutputsTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::failure(
      new TranslatableMarkup('The remote record is locked by another editor.'),
      ['attempted' => 'partial-diagnostic-data'],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
