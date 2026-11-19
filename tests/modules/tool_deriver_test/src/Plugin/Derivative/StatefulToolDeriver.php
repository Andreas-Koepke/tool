<?php

declare(strict_types=1);

namespace Drupal\tool_deriver_test\Plugin\Derivative;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\Core\State\StateInterface;
use Drupal\tool\Tool\ToolDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Derives one tool per ID listed in state, keeping them in memory.
 *
 * The derivatives are built once per deriver instance, as many contributed
 * derivers do, so a stale list means the deriver was not reset.
 */
final class StatefulToolDeriver extends DeriverBase implements ContainerDeriverInterface {

  /**
   * The state key that lists the derivative IDs.
   */
  public const STATE_KEY = 'tool_deriver_test.derivative_ids';

  /**
   * Constructs a StatefulToolDeriver.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(
    private readonly StateInterface $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, $base_plugin_id) {
    return new self($container->get('state'));
  }

  /**
   * {@inheritdoc}
   */
  public function getDerivativeDefinitions($base_plugin_definition) {
    assert($base_plugin_definition instanceof ToolDefinition);
    if ($this->derivatives === []) {
      foreach ($this->state->get(self::STATE_KEY, []) as $derivative_id) {
        $this->derivatives[$derivative_id] = clone $base_plugin_definition;
      }
    }
    return $this->derivatives;
  }

}
