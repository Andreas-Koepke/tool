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
 * A tool whose readiness check throws an unexpected exception type.
 *
 * Discovery instantiates every keyword match and calls checkRequirements() on
 * it, so a tool that fails with anything other than a requirements exception
 * models a broken third-party tool on the site.
 */
#[Tool(
  id: 'unstable_probe_tool',
  label: new TranslatableMarkup('Unstable Probe Tool'),
  description: new TranslatableMarkup('A probe fixture whose readiness check throws an unexpected error.'),
  operation: ToolOperation::Read,
)]
final class UnstableProbeTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  public function checkRequirements(): void {
    throw new \RuntimeException('The probe backend is unreachable.');
  }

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
