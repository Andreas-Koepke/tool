<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\InvokerCapability;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;

/**
 * A test tool that refuses invokers relaying clients outside the site.
 *
 * Its access check is the one the docs show for the Remote capability.
 */
#[Tool(
  id: 'local_only_tool',
  label: new TranslatableMarkup('Local Only Tool'),
  description: new TranslatableMarkup('A tool that does not run for clients outside the site.'),
  operation: ToolOperation::Read,
)]
final class LocalOnlyTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Ran inside the site.'), []);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $access = $this->getInvoker()?->has(InvokerCapability::Remote)
      ? AccessResult::forbidden('Not available to clients outside the site.')
      : AccessResult::allowed();
    $access->setCacheMaxAge(0);
    return $return_as_object ? $access : $access->isAllowed();
  }

}
