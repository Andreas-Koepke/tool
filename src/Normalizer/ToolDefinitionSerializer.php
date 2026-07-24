<?php

declare(strict_types=1);

namespace Drupal\tool\Normalizer;

use Drupal\tool\Tool\ToolDefinitionNormalizeDirection;
use Drupal\tool\Tool\ToolInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Serializes tool definitions with invoker-aware context.
 *
 * This service wraps the serializer and builds the correct context bag
 * (invoker, tool_id, direction, definition_name) for each definition,
 * so callers don't need to assemble it manually.
 */
class ToolDefinitionSerializer {

  /**
   * Constructs a ToolDefinitionSerializer.
   *
   * @param \Symfony\Component\Serializer\Normalizer\NormalizerInterface|null $serializer
   *   The serializer service, or NULL if serialization module is not installed.
   */
  public function __construct(
    protected readonly ?NormalizerInterface $serializer,
  ) {
  }

  /**
   * Normalizes all input definitions for a tool.
   *
   * Builds the correct context bag for each input definition, including
   * invoker identity and direction, so that ToolDefinitionNormalizeEvent
   * subscribers can transform definitions during normalization.
   *
   * @param \Drupal\tool\Tool\ToolInterface $tool
   *   The tool instance.
   * @param string $format
   *   The normalization format. Defaults to 'json_schema'.
   * @param bool $include_locked
   *   Whether to include locked input definitions.
   *
   * @return array
   *   An array of normalized input definitions keyed by their names.
   */
  public function normalizeInputDefinitions(ToolInterface $tool, string $format = 'json_schema', bool $include_locked = FALSE): array {
    $this->assertSerializerAvailable();
    $normalized = [];
    $base_context = $this->buildBaseContext($tool);

    foreach ($tool->getInputDefinitions($include_locked) as $name => $definition) {
      $context = $base_context + [
        'tool_definition_name' => $name,
        'tool_direction' => ToolDefinitionNormalizeDirection::Input,
      ];
      $normalized[$name] = $this->serializer->normalize($definition, $format, $context);
    }

    return $normalized;
  }

  /**
   * Normalizes all output definitions for a tool.
   *
   * Builds the correct context bag for each output definition, including
   * invoker identity and direction, so that ToolDefinitionNormalizeEvent
   * subscribers can transform definitions during normalization.
   *
   * @param \Drupal\tool\Tool\ToolInterface $tool
   *   The tool instance.
   * @param string $format
   *   The normalization format. Defaults to 'json_schema'.
   *
   * @return array
   *   An array of normalized output definitions keyed by their names.
   */
  public function normalizeOutputDefinitions(ToolInterface $tool, string $format = 'json_schema'): array {
    $this->assertSerializerAvailable();
    $normalized = [];
    $base_context = $this->buildBaseContext($tool);

    foreach ($tool->getOutputDefinitions() as $name => $definition) {
      $context = $base_context + [
        'tool_definition_name' => $name,
        'tool_direction' => ToolDefinitionNormalizeDirection::Output,
      ];
      $normalized[$name] = $this->serializer->normalize($definition, $format, $context);
    }

    return $normalized;
  }

  /**
   * Builds the base normalizer context from a tool instance.
   *
   * @param \Drupal\tool\Tool\ToolInterface $tool
   *   The tool instance.
   *
   * @return array
   *   The base context array with tool_id and invoker.
   */
  protected function buildBaseContext(ToolInterface $tool): array {
    return [
      'tool_id' => $tool->getPluginId(),
      'tool_invoker' => $tool->getInvoker(),
    ];
  }

  /**
   * Asserts that the serializer is available.
   *
   * @throws \LogicException
   *   If the serialization module is not installed.
   */
  protected function assertSerializerAvailable(): void {
    if ($this->serializer === NULL) {
      throw new \LogicException('The serialization module must be installed to use ToolDefinitionSerializer.');
    }
  }

}
