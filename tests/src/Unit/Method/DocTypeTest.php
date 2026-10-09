<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit\Method;

use Drupal\tool\Tool\Method\DocType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests parsing of docblock types.
 *
 * @group tool
 */
#[Group('tool')]
final class DocTypeTest extends TestCase {

  /**
   * Named, list, map, and nullable spellings parse to the expected kinds.
   *
   * @dataProvider providerKinds
   */
  #[DataProvider('providerKinds')]
  public function testKinds(string $type, string $kind, bool $nullable, string $name = ''): void {
    $parsed = DocType::parse($type);
    $this->assertSame($kind, $parsed->kind);
    $this->assertSame($nullable, $parsed->nullable);
    $this->assertSame($name, $parsed->name);
  }

  /**
   * Cases for testKinds().
   */
  public static function providerKinds(): array {
    return [
      ['string', DocType::NAMED, FALSE, 'string'],
      ['?int', DocType::NAMED, TRUE, 'int'],
      ['string|null', DocType::NAMED, TRUE, 'string'],
      ['\\Drupal\\node\\NodeInterface', DocType::NAMED, FALSE, 'Drupal\\node\\NodeInterface'],
      ['string[]', DocType::LIST, FALSE],
      ['list<int>', DocType::LIST, FALSE],
      ['array<string>', DocType::LIST, FALSE],
      ['array', DocType::MAP, FALSE],
      ['array<string, mixed>', DocType::MAP, FALSE],
      ['\\Generator<string>', DocType::LIST, FALSE],
      ['Traversable<int>', DocType::LIST, FALSE],
      ['\\Generator<int, string>', DocType::LIST, FALSE],
      ['array<int, string>', DocType::LIST, FALSE],
      ['array<string, int>', DocType::MAP, FALSE],
      ['array{a: int}', DocType::SHAPE, FALSE],
      ['?array{a: int}', DocType::SHAPE, TRUE],
    ];
  }

  /**
   * Shapes keep their keys, optionality, and nested types.
   */
  public function testShape(): void {
    $parsed = DocType::parse('array{title: string, year?: int, cover: array{url: string}, tags: string[]}');
    $this->assertSame(['title', 'year', 'cover', 'tags'], array_keys($parsed->properties));
    $this->assertFalse($parsed->properties['title']['optional']);
    $this->assertTrue($parsed->properties['year']['optional']);
    $this->assertSame(DocType::SHAPE, $parsed->properties['cover']['type']->kind);
    $this->assertSame('string', $parsed->properties['cover']['type']->properties['url']['type']->name);
    $this->assertSame(DocType::LIST, $parsed->properties['tags']['type']->kind);
    $this->assertSame('string', $parsed->properties['tags']['type']->item->name);
  }

  /**
   * An integer-keyed array keeps its value type, nested shapes included.
   */
  public function testIntegerKeyedArrayIsList(): void {
    $parsed = DocType::parse('array{total: int, results: array<int, array{title: string, url: string}>}');
    $results = $parsed->properties['results']['type'];
    $this->assertSame(DocType::LIST, $results->kind);
    $this->assertSame(DocType::SHAPE, $results->item->kind);
    $this->assertSame(['title', 'url'], array_keys($results->item->properties));
  }

  /**
   * A list of shapes is a list whose item is the shape.
   */
  public function testListOfShapes(): void {
    $parsed = DocType::parse('array{title: string}[]');
    $this->assertSame(DocType::LIST, $parsed->kind);
    $this->assertSame(DocType::SHAPE, $parsed->item->kind);
  }

  /**
   * A union of several real types is rejected.
   */
  public function testUnionIsRejected(): void {
    $this->expectException(\InvalidArgumentException::class);
    DocType::parse('string|int');
  }

  /**
   * The type is cut from a tag line at the first space outside brackets.
   */
  public function testTakeFromLine(): void {
    [$type, $rest] = DocType::takeFromLine('array{title: string, year: int} The albums.');
    $this->assertSame('array{title: string, year: int}', $type);
    $this->assertSame('The albums.', $rest);
    $this->assertTrue(DocType::continuesPastLine('array{title: string,'));
    $this->assertFalse(DocType::continuesPastLine('array{title: string}'));
    $this->assertFalse(DocType::continuesPastLine('int $max Must be < 10.'), 'A bracket in the description does not continue the type.');
  }

}
