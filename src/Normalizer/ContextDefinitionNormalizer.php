<?php

declare(strict_types=1);

namespace Drupal\tool\Normalizer;

use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Deprecated name of InputOutputDefinitionNormalizer.
 *
 * The class was named for the core context definitions it once normalized.
 * It builds the JSON Schema for the input and output definition families,
 * so it carries that name now; this shell keeps the old name resolving for
 * one release.
 *
 * @deprecated in tool:1.0.0-beta12 and is removed from tool:1.0.0-rc1. Use
 *   \Drupal\tool\Normalizer\InputOutputDefinitionNormalizer instead.
 *
 * @see https://www.drupal.org/project/tool/issues/3583075
 */
class ContextDefinitionNormalizer extends InputOutputDefinitionNormalizer {

  /**
   * Constructs a ContextDefinitionNormalizer.
   *
   * @param \Symfony\Contracts\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   The event dispatcher.
   */
  public function __construct(EventDispatcherInterface $eventDispatcher) {
    @trigger_error('\Drupal\tool\Normalizer\ContextDefinitionNormalizer is deprecated in tool:1.0.0-beta12 and is removed from tool:1.0.0-rc1. Use \Drupal\tool\Normalizer\InputOutputDefinitionNormalizer instead. See https://www.drupal.org/project/tool/issues/3583075', E_USER_DEPRECATED);
    parent::__construct($eventDispatcher);
  }

}
