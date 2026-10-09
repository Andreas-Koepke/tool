<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;

/**
 * Takes and returns values whose NULL is only in the native type.
 *
 * Not registered as a service.
 */
final class NullabilityFixture {

  /**
   * Filters tags.
   *
   * @param string[] $tags
   *   The tags, or NULL for every tag.
   * @param int|null $limit
   *   The most tags to return.
   *
   * @return string[]
   *   The tags, or NULL when there are none.
   */
  #[ToolMethod(id: 'fixture.filter_tags', permission: 'access content')]
  public function filter(?array $tags, ?int $limit = 10): ?array {
    return $tags;
  }

  /**
   * Reads the chosen tags.
   */
  #[ToolMethod(id: 'fixture.chosen_tags', permission: 'access content')]
  public function chosen(): NullableTags {
    return new NullableTags();
  }

}
