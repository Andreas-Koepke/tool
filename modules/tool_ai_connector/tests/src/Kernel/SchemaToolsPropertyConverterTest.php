<?php

declare(strict_types=1);

namespace Drupal\Tests\tool_ai_connector\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\tool_ai_connector\SchemaToolsPropertyConverter;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests JSON schema conversion to AI tool properties.
 *
 * @group tool_ai_connector
 *
 * @covers \Drupal\tool_ai_connector\SchemaToolsPropertyConverter
 */
#[RunTestsInSeparateProcesses]
final class SchemaToolsPropertyConverterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'serialization',
    'ai',
    'tool',
    'tool_ai_connector',
  ];

  /**
   * Tests nested properties and required children are preserved.
   */
  public function testConvertsNestedRequiredProperties(): void {
    $property = $this->getConverter()->convert('payload:input', [
      'description' => 'Payload.',
      'properties' => [
        'count' => [
          'type' => 'integer',
          'description' => 'A count.',
        ],
        'metadata' => [
          'properties' => [
            'label' => [
              'type' => 'string',
              'description' => 'A label.',
            ],
          ],
          'required' => ['label'],
        ],
      ],
      'required' => ['count', 'metadata'],
    ], TRUE);

    $this->assertTrue($property->isRequired());
    $rendered = $property->renderPropertyArray();
    $this->assertSame('payload__colon__input', $rendered['name']);
    $this->assertSame('object', $rendered['type']);
    $this->assertSame('Payload.', $rendered['description']);
    $this->assertSame(['count', 'metadata'], $rendered['required']);
    $this->assertSame('integer', $rendered['properties']['count']['type']);
    $this->assertSame('A count.', $rendered['properties']['count']['description']);
    $this->assertSame('object', $rendered['properties']['metadata']['type']);
    $this->assertSame(['label'], $rendered['properties']['metadata']['required']);
    $this->assertSame('string', $rendered['properties']['metadata']['properties']['label']['type']);
    $this->assertSame('A label.', $rendered['properties']['metadata']['properties']['label']['description']);
  }

  /**
   * Tests schema composition is exposed as an AI-compatible type value.
   */
  public function testConvertsCompositionSchemaToAiType(): void {
    $property = $this->getConverter()->convert('value', [
      'anyOf' => [
        ['type' => 'string'],
        ['type' => 'null'],
      ],
    ]);

    $rendered = $property->renderPropertyArray();
    $this->assertSame('value', $rendered['name']);
    $this->assertSame([
      'anyOf' => [
        ['type' => 'string'],
        ['type' => 'null'],
      ],
    ], $rendered['type']);
  }

  /**
   * Tests nested property names are escaped like top-level names.
   *
   * The AI module rejects non-alphanumeric property names outright, so
   * colon-containing names must be escaped at every level. The value-side
   * counterpart (ToolPluginBase unescaping nested keys before execution)
   * is covered by ToolPluginBaseStructuredOutputTest.
   */
  public function testNestedPropertyNamesEscaped(): void {
    $property = $this->getConverter()->convert('payload:input', [
      'description' => 'Payload.',
      'properties' => [
        'field:tags' => [
          'type' => 'string',
          'description' => 'A colon-containing nested key.',
        ],
      ],
      'required' => ['field:tags'],
    ], TRUE);

    $rendered = $property->renderPropertyArray();
    $this->assertSame('payload__colon__input', $rendered['name']);
    $this->assertArrayHasKey('field__colon__tags', $rendered['properties']);
    $this->assertArrayNotHasKey('field:tags', $rendered['properties']);
  }

  /**
   * Gets the schema to tools property converter.
   *
   * @return \Drupal\tool_ai_connector\SchemaToolsPropertyConverter
   *   The converter service.
   */
  protected function getConverter(): SchemaToolsPropertyConverter {
    $converter = $this->container->get('tool_ai_connector.schema_tools_property_converter');
    $this->assertInstanceOf(SchemaToolsPropertyConverter::class, $converter);
    return $converter;
  }

}
