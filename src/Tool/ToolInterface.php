<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Executable\ExecutableInterface;
use Drupal\Core\Plugin\PluginWithFormsInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\tool\ExecutableResultInterface;
use Drupal\tool\TypedInputsInterface;
use Drupal\tool\TypedOutputsInterface;

/**
 * Interface for tool plugins.
 */
interface ToolInterface extends ExecutableResultInterface, TypedInputsInterface, TypedOutputsInterface, CacheableDependencyInterface, ContainerFactoryPluginInterface, PluginWithFormsInterface {

  /**
   * Checks access for the tool.
   *
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *  The account to check access for. If NULL, current user should be used.
   * @param $return_as_object
   *  Whether to return the access result as an object.
   *
   * @return bool|\Drupal\Core\Access\AccessResultInterface
   *  The Result.
   */
  public function access(?AccountInterface $account = NULL, $return_as_object = FALSE): bool|\Drupal\Core\Access\AccessResultInterface;

}
