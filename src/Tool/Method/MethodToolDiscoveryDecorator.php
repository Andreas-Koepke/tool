<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

use Drupal\Component\Plugin\Discovery\CachedDiscoveryInterface;
use Drupal\Component\Plugin\Discovery\DiscoveryInterface;
use Drupal\Component\Plugin\Discovery\DiscoveryTrait;

/**
 * Adds tools built from #[ToolMethod] attributes to class-based discovery.
 *
 * Wraps the attribute class discovery of the tool manager. Tool plugin
 * classes are found the usual way, then the definitions built from
 * attributed service methods are merged in. A method tool that reuses the ID
 * of a plugin class is left out. Cache calls reach the decorated discovery,
 * so clearing the tool manager's definitions also resets its derivers.
 *
 * @internal
 *   Wired by ToolManager::getDiscovery().
 */
final class MethodToolDiscoveryDecorator implements CachedDiscoveryInterface {

  use DiscoveryTrait;

  /**
   * Constructs a MethodToolDiscoveryDecorator.
   *
   * @param \Drupal\Component\Plugin\Discovery\DiscoveryInterface $decorated
   *   The discovery that finds tool plugin classes.
   * @param \Drupal\tool\Tool\Method\MethodToolDefinitionBuilder $builder
   *   Builds definitions from attributed methods.
   * @param array<string, class-string> $services
   *   Service classes keyed by service ID, from the tool.method_tools
   *   container parameter.
   */
  public function __construct(
    private readonly DiscoveryInterface $decorated,
    private readonly MethodToolDefinitionBuilder $builder,
    private readonly array $services,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getDefinitions(): array {
    $definitions = $this->decorated->getDefinitions();
    return $definitions + $this->builder->build($this->services, $definitions);
  }

  /**
   * {@inheritdoc}
   */
  public function clearCachedDefinitions(): void {
    if ($this->decorated instanceof CachedDiscoveryInterface) {
      $this->decorated->clearCachedDefinitions();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function useCaches($use_caches = FALSE): void {
    if ($this->decorated instanceof CachedDiscoveryInterface) {
      $this->decorated->useCaches($use_caches);
    }
  }

  /**
   * Passes unknown calls through to the decorated discovery.
   */
  public function __call(string $method, array $arguments): mixed {
    return $this->decorated->{$method}(...$arguments);
  }

}
