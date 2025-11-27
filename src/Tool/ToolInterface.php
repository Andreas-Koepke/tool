<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Plugin\PluginWithFormsInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\tool\ExecutableResultInterface;
use Drupal\tool\TypedInputsInterface;
use Drupal\tool\TypedOutputsInterface;

/**
 * Interface for tool plugins.
 */
interface ToolInterface extends ExecutableResultInterface, TypedInputsInterface, TypedOutputsInterface, CacheableDependencyInterface, PluginWithFormsInterface {

  /**
   * Checks access for the tool.
   *
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The account to check access for. If NULL, current user should be used.
   * @param bool $return_as_object
   *   Whether to return the access result as an object.
   *
   * @return bool|\Drupal\Core\Access\AccessResultInterface
   *   The Result.
   */
  public function access(?AccountInterface $account = NULL, bool $return_as_object = FALSE): bool|AccessResultInterface;

  /**
   * Checks if the tool is executable.
   *
   * This method determines whether the tool meets all requirements to be
   * executed. This can include checking for required services, configuration,
   * dependencies, or any other conditions that must be met.
   *
   * @return bool
   *   TRUE if the tool is executable, FALSE otherwise.
   */
  public function isExecutable(): bool;

}
