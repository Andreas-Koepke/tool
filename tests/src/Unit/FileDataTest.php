<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Unit;

use Drupal\Core\TypedData\Attribute\DataType;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\tool\Plugin\DataType\FileData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests FileData typed data plugin.
 *
 * @group tool
 */
#[Group('tool')]
#[CoversClass(FileData::class)]
class FileDataTest extends UnitTestCase {

  /**
   * Creates a FileData instance with the given raw value.
   *
   * StringData stores the value in a protected $value property; we set it
   * via setValue() which is inherited from PrimitiveBase.
   *
   * @param mixed $value
   *   The raw value to set.
   *
   * @return \Drupal\tool\Plugin\DataType\FileData
   *   The populated FileData instance.
   */
  protected function createFileData(mixed $value): FileData {
    $definition = $this->createMock(DataDefinitionInterface::class);
    $instance = new FileData($definition);
    $instance->setValue($value);
    return $instance;
  }

  /**
   * Tests getCastedValue() returns the string as-is for a plain string.
   */
  public function testGetCastedValueWithString(): void {
    $data = $this->createFileData('public://foo.txt');
    $this->assertSame('public://foo.txt', $data->getCastedValue());
  }

  /**
   * Tests getCastedValue() returns a numeric string as a string, not an int.
   */
  public function testGetCastedValueWithNumericString(): void {
    $data = $this->createFileData('42');
    $result = $data->getCastedValue();
    $this->assertSame('42', $result);
    // Explicitly confirm no integer cast occurs.
    $this->assertIsString($result);
  }

  /**
   * Tests getCastedValue() returns an empty string when the value is null.
   */
  public function testGetCastedValueWithNull(): void {
    $data = $this->createFileData(NULL);
    $this->assertSame('', $data->getCastedValue());
  }

  /**
   * Tests getCastedValue() returns an empty string for an empty string value.
   */
  public function testGetCastedValueWithEmptyString(): void {
    $data = $this->createFileData('');
    $this->assertSame('', $data->getCastedValue());
  }

  /**
   * Tests that the plugin id is 'file' as declared in the DataType attribute.
   */
  public function testPluginId(): void {
    // Verify the class carries the correct DataType attribute id.
    $reflection = new \ReflectionClass(FileData::class);
    $attributes = $reflection->getAttributes(DataType::class);
    $this->assertNotEmpty($attributes, 'FileData must carry a #[DataType] attribute.');
    $args = $attributes[0]->getArguments();
    $this->assertSame('file', $args['id']);
  }

  /**
   * Tests that the DataType attribute declares a non-empty label.
   */
  public function testPluginLabel(): void {
    $reflection = new \ReflectionClass(FileData::class);
    $attributes = $reflection->getAttributes(DataType::class);
    $this->assertNotEmpty($attributes);
    $args = $attributes[0]->getArguments();
    $this->assertArrayHasKey('label', $args);
    $this->assertNotEmpty($args['label']->getUntranslatedString());
  }

}
