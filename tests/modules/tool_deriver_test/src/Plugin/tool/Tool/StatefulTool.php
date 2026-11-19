<?php

declare(strict_types=1);

namespace Drupal\tool_deriver_test\Plugin\tool\Tool;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool_deriver_test\Plugin\Derivative\StatefulToolDeriver;

/**
 * A test tool whose derivatives come from state.
 */
#[Tool(
  id: 'stateful_tool',
  label: new TranslatableMarkup('Stateful Tool'),
  description: new TranslatableMarkup('A test tool whose derivatives are listed in state.'),
  operation: ToolOperation::Read,
  permission: 'use stateful test tools',
  deriver: StatefulToolDeriver::class,
)]
final class StatefulTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Done.'));
  }

}
