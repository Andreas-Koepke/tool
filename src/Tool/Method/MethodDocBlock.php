<?php

declare(strict_types=1);

namespace Drupal\tool\Tool\Method;

/**
 * Reads the parts of a method docblock that describe a tool.
 *
 * A method documented with {@inheritdoc}, in any letter case, or with no
 * docblock at all, borrows the docblock of the same method on an interface or
 * parent class. That keeps the description on the contract, where Drupal
 * code already puts it.
 *
 * Types on @param and @return tags may contain spaces and span several
 * lines, as an "array{title: string, year: int}" shape wrapped to 80 columns
 * does. A tag whose type is still open at the end of its line continues onto
 * the following lines until the type closes. Text under any other tag, such
 * as @throws, belongs to that tag and never reaches the summary.
 *
 * @internal
 *   Docblock parsing for tool discovery.
 */
final class MethodDocBlock {

  /**
   * Constructs a MethodDocBlock.
   *
   * @param string $summary
   *   The first paragraph of the docblock.
   * @param array<string, string> $paramTypes
   *   Docblock types keyed by parameter name.
   * @param array<string, string> $paramDescriptions
   *   Docblock descriptions keyed by parameter name.
   * @param string|null $returnType
   *   The @return type, or NULL when the docblock has no @return.
   * @param string $returnDescription
   *   The @return description.
   */
  private function __construct(
    public readonly string $summary,
    public readonly array $paramTypes,
    public readonly array $paramDescriptions,
    public readonly ?string $returnType,
    public readonly string $returnDescription,
  ) {}

  /**
   * Builds the docblock for a method, following {@inheritdoc}.
   */
  public static function fromMethod(\ReflectionMethod $method): self {
    $comment = $method->getDocComment();
    if ($comment === FALSE || preg_match('/{?@inheritdoc}?/i', $comment)) {
      foreach (self::inheritedMethods($method) as $inherited) {
        $parent = self::fromMethod($inherited);
        if ($parent->summary !== '') {
          return $parent;
        }
      }
    }
    return self::parse($comment === FALSE ? '' : $comment);
  }

  /**
   * Yields the same method on each interface and parent class.
   *
   * @return \Generator<\ReflectionMethod>
   *   The inherited methods.
   */
  private static function inheritedMethods(\ReflectionMethod $method): \Generator {
    $class = $method->getDeclaringClass();
    foreach ($class->getInterfaces() as $interface) {
      if ($interface->hasMethod($method->getName())) {
        yield $interface->getMethod($method->getName());
      }
    }
    $parent = $class->getParentClass();
    if ($parent && $parent->hasMethod($method->getName())) {
      yield $parent->getMethod($method->getName());
    }
  }

  /**
   * Parses a raw docblock string.
   */
  private static function parse(string $comment): self {
    $lines = self::lines($comment);

    $summary = [];
    $params = [];
    $returnType = NULL;
    $returnDescription = '';
    $current = NULL;
    foreach ($lines as $line) {
      if (str_starts_with($line, '@param ')) {
        $text = trim(substr($line, 7));
        [$type, $rest] = str_starts_with($text, '$') || str_starts_with($text, '...$') ? [NULL, $text] : DocType::takeFromLine($text);
        if (preg_match('/^(?:\.\.\.)?\$(\w+)\s*(.*)$/s', $rest, $matches)) {
          $params[$matches[1]] = ['type' => $type, 'description' => trim($matches[2])];
          $current = ['param', $matches[1]];
        }
        else {
          $current = ['other'];
        }
        continue;
      }
      if (str_starts_with($line, '@return ')) {
        [$returnType, $returnDescription] = DocType::takeFromLine(trim(substr($line, 8)));
        $current = ['return'];
        continue;
      }
      if (str_starts_with($line, '@')) {
        $current = ['other'];
        continue;
      }
      if ($current === NULL) {
        if ($line === '' && $summary !== []) {
          $current = ['done'];
          continue;
        }
        if ($line !== '') {
          $summary[] = trim($line);
        }
        continue;
      }
      if ($current[0] === 'param') {
        $params[$current[1]]['description'] = trim($params[$current[1]]['description'] . ' ' . trim($line));
      }
      elseif ($current[0] === 'return') {
        $returnDescription = trim($returnDescription . ' ' . trim($line));
      }
    }

    return new self(
      implode(' ', $summary),
      array_map(static fn(array $param): string => $param['type'], array_filter($params, static fn(array $param): bool => $param['type'] !== NULL)),
      array_map(static fn(array $param): string => $param['description'], $params),
      $returnType,
      $returnDescription,
    );
  }

  /**
   * Strips comment decoration and joins tag lines whose type wraps.
   *
   * @return string[]
   *   The cleaned lines.
   */
  private static function lines(string $comment): array {
    $lines = [];
    foreach (preg_split('/\R/', $comment) ?: [] as $line) {
      $line = preg_replace('~^\s*(/\*\*|\*/|\*)\s?~', '', $line) ?? '';
      $line = preg_replace('~\s*\*/\s*$~', '', $line) ?? '';
      $lines[] = rtrim($line);
    }

    $joined = [];
    $pending = NULL;
    foreach ($lines as $line) {
      if ($pending !== NULL) {
        $pending .= ' ' . trim($line);
        if (!DocType::continuesPastLine(self::tagText($pending))) {
          $joined[] = $pending;
          $pending = NULL;
        }
        continue;
      }
      if ((str_starts_with($line, '@param ') || str_starts_with($line, '@return ')) && DocType::continuesPastLine(self::tagText($line))) {
        $pending = $line;
        continue;
      }
      $joined[] = $line;
    }
    if ($pending !== NULL) {
      $joined[] = $pending;
    }
    return $joined;
  }

  /**
   * Removes the tag name from a @param or @return line.
   */
  private static function tagText(string $line): string {
    return preg_replace('/^@(param|return)\s+/', '', $line) ?? $line;
  }

}
