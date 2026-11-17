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
 * Types on @param, @return and @var tags may contain spaces and span several
 * lines, as an "array{title: string, year: int}" shape wrapped to 80 columns
 * does. A tag whose type is still open at the end of its line continues onto
 * the following lines until the type closes. Text under any other tag, such
 * as @throws, belongs to that tag and never reaches the summary.
 *
 * A @phpstan-param, @phpstan-return or @phpstan-var tag replaces the type of
 * the plain tag it refines when discovery can read the refined type, and
 * keeps the plain tag's description. A scalar refinement such as
 * positive-int or int<1, 100> has no tool data type, so the plain tag's type
 * stays (#3583100).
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
   * @param string|null $varType
   *   The @var type of a property docblock, or NULL without an @var tag.
   * @param string $varDescription
   *   The @var text.
   */
  private function __construct(
    public readonly string $summary,
    public readonly array $paramTypes,
    public readonly array $paramDescriptions,
    public readonly ?string $returnType,
    public readonly string $returnDescription,
    public readonly ?string $varType = NULL,
    public readonly string $varDescription = '',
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
    return self::fromComment($comment === FALSE ? '' : $comment);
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
   * Parses a raw docblock string, from a method or a property.
   */
  public static function fromComment(string $comment): self {
    $lines = self::lines($comment);

    $summary = [];
    $params = [];
    $refined_params = [];
    $returnType = NULL;
    $refinedReturnType = NULL;
    $returnDescription = '';
    $varType = NULL;
    $refinedVarType = NULL;
    $varDescription = '';
    $current = NULL;
    foreach ($lines as $line) {
      if (preg_match('/^@(phpstan-)?(param|return|var)\s+(.*)$/s', $line, $tag)) {
        $refined = $tag[1] !== '';
        $text = trim($tag[3]);
        if ($tag[2] === 'param') {
          [$type, $rest] = str_starts_with($text, '$') || str_starts_with($text, '...$') ? [NULL, $text] : DocType::takeFromLine($text);
          if (!preg_match('/^(?:\.\.\.)?\$(\w+)\s*(.*)$/s', $rest, $matches)) {
            $current = ['other'];
            continue;
          }
          $name = $matches[1];
          if ($refined) {
            $refined_params[$name] = $type;
            $params[$name] ??= ['type' => NULL, 'description' => ''];
            // A refining tag rarely carries text; when it does and the
            // plain tag has none, the text is kept.
            $params[$name]['description'] = $params[$name]['description'] !== '' ? $params[$name]['description'] : trim($matches[2]);
          }
          else {
            $description = trim($matches[2]);
            $params[$name] = [
              'type' => $type,
              'description' => $description !== '' ? $description : ($params[$name]['description'] ?? ''),
            ];
          }
          $current = ['param', $name];
          continue;
        }
        [$type, $rest] = DocType::takeFromLine($text);
        if ($tag[2] === 'return') {
          if ($refined) {
            $refinedReturnType = $type;
            $returnDescription = $returnDescription !== '' ? $returnDescription : $rest;
          }
          else {
            $returnType = $type;
            $returnDescription = $rest !== '' ? $rest : $returnDescription;
          }
          $current = ['return'];
          continue;
        }
        if ($refined) {
          $refinedVarType = $type;
          $varDescription = $varDescription !== '' ? $varDescription : $rest;
        }
        else {
          $varType = $type;
          $varDescription = $rest !== '' ? $rest : $varDescription;
        }
        $current = ['var'];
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
      elseif ($current[0] === 'var') {
        $varDescription = trim($varDescription . ' ' . trim($line));
      }
    }

    foreach ($refined_params as $name => $type) {
      $params[$name]['type'] = self::refinedType($type, $params[$name]['type']);
    }
    return new self(
      implode(' ', $summary),
      array_map(static fn(array $param): string => $param['type'], array_filter($params, static fn(array $param): bool => $param['type'] !== NULL)),
      array_map(static fn(array $param): string => $param['description'], $params),
      self::refinedType($refinedReturnType, $returnType),
      $returnDescription,
      self::refinedType($refinedVarType, $varType),
      $varDescription,
    );
  }

  /**
   * Picks a @phpstan-* type over the plain one when discovery can read it.
   *
   * PHPStan refinements such as positive-int or int<1, 100> have no tool
   * data type, so a method that also has a plain tag keeps it.
   */
  private static function refinedType(?string $refined, ?string $plain): ?string {
    if ($refined === NULL) {
      return $plain;
    }
    try {
      DocType::parse($refined);
      return $refined;
    }
    catch (\InvalidArgumentException) {
      // A class with type arguments, such as
      // \Drupal\tool\ExecutableResult<array{...}>, is read by the method
      // describer rather than DocType, so it stays.
      return preg_match('/^\\\\?[A-Z]\w*(?:\\\\\w+)*</', $refined) ? $refined : $plain;
    }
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
      if (preg_match('/^@(?:phpstan-)?(?:param|return|var)\s/', $line) && DocType::continuesPastLine(self::tagText($line))) {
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
   * Removes the tag name from a @param, @return or @var line.
   */
  private static function tagText(string $line): string {
    return preg_replace('/^@(?:phpstan-)?(?:param|return|var)\s+/', '', $line) ?? $line;
  }

}
