<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;

/**
 * A stand-in tool for a tool ID that could not be resolved to a plugin.
 *
 * Under the fixed three-call protocol the tool ID is supplied by the model, so
 * it may name a tool that never existed or one that has since been uninstalled.
 * Callers read the result off the plugin instance directly — the ai_agents
 * image collection loop does — and must be handed an instance carrying the
 * failure rather than an exception that aborts the whole agent run.
 *
 * Deliberately outside the Plugin namespace: this is never a discoverable tool,
 * only a carrier for a failure result, and it is instantiated by
 * UnresolvedToolFactory rather than by the Tool plugin manager.
 *
 * @see \Drupal\tool_ai_connector\UnresolvedToolFactory
 * @see \Drupal\tool_ai_connector\Plugin\AiFunctionCall\ToolExecute::getPluginInstance()
 */
final class UnresolvedTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    throw new \LogicException('An unresolved tool cannot be executed.');
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::forbidden('The tool could not be resolved.') : FALSE;
  }

}
