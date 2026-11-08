<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\Invoker;

/**
 * A method tool whose body reads the invoker. Not registered as a service.
 */
final class InvokerParameterFixture {

  /**
   * The invoker received by the most recent call.
   */
  public ?Invoker $lastInvoker = NULL;

  /**
   * Echoes a word and says who asked for it.
   *
   * @param \Drupal\tool\Tool\Invoker|null $caller
   *   The invoker, or NULL when the tool has none.
   * @param string $word
   *   The word to echo.
   *
   * @return string
   *   The word and the invoker ID.
   */
  #[ToolMethod(id: 'fixture.invoker_parameter', permission: 'access content')]
  public function echoFor(?Invoker $caller, string $word): string {
    $this->lastInvoker = $caller;
    return $word . ' for ' . ($caller?->id ?? 'nobody');
  }

}
