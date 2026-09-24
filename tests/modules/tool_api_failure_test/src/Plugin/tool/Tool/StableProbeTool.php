<?php

declare(strict_types=1);

namespace Drupal\tool_api_failure_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;

/**
 * A healthy tool that shares a discovery keyword with the unstable probe.
 *
 * It must stay discoverable even when a sibling match cannot be instantiated
 * or checked.
 */
#[Tool(
  id: 'stable_probe_tool',
  label: new TranslatableMarkup('Stable Probe Tool'),
  description: new TranslatableMarkup('A probe fixture that is always ready.'),
  operation: ToolOperation::Read,
)]
final class StableProbeTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Probed.'));
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
