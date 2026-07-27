<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\EventSubscriber;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\tool\Event\ToolInputDefinitionNormalizeEvent;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\Event\ToolOutputDefinitionNormalizeEvent;
use Drupal\tool\Event\ToolOutputTransformEvent;
use Drupal\tool\Handle\EntityHandleTransformer;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\ListContextDefinition;
use Drupal\tool_ai_connector\ToolAiConnectorInvoker;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Transforms content entities to and from handles for AI tool calls.
 *
 * For list/multiple output definitions that describe entities, this subscriber
 * handles the entire list in a single pass and produces one summarized hint
 * rather than per-item hints. The recursive subscriber still runs afterward
 * but finds only handle strings, so no additional hints are generated.
 */
final class ToolAiConnectorEntityHandleTransformSubscriber implements EventSubscriberInterface {

  /**
   * The invoker ID this subscriber responds to.
   *
   * @deprecated in tool_ai_connector:1.0.0 and is removed from
   *   tool_ai_connector:2.0.0. Use
   *   \Drupal\tool_ai_connector\ToolAiConnectorInvoker::ID instead.
   * @see \Drupal\tool_ai_connector\ToolAiConnectorInvoker::ID
   */
  public const INVOKER_ID = ToolAiConnectorInvoker::ID;

  /**
   * Constructs a ToolAiConnectorEntityHandleTransformSubscriber object.
   *
   * @param \Drupal\tool\Handle\EntityHandleTransformer $entityHandleTransformer
   *   The entity handle transformer.
   */
  public function __construct(
    protected readonly EntityHandleTransformer $entityHandleTransformer,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ToolInputTransformEvent::class => 'onInputTransform',
      ToolOutputTransformEvent::class => 'onOutputTransform',
      ToolInputDefinitionNormalizeEvent::class => 'onInputDefinitionNormalize',
      ToolOutputDefinitionNormalizeEvent::class => 'onOutputDefinitionNormalize',
    ];
  }

  /**
   * Transforms handle inputs to entities.
   *
   * If the input definition describes a list or multiple of entities, resolves
   * all handles in a single pass so the recursive subscriber has nothing to do.
   *
   * @param \Drupal\tool\Event\ToolInputTransformEvent $event
   *   The input transform event.
   */
  public function onInputTransform(ToolInputTransformEvent $event): void {
    if ($event->getInvoker() !== ToolAiConnectorInvoker::ID) {
      return;
    }

    $value = $event->getValue();
    $tool = $event->getTool();
    $name = $event->getInputName();

    // Check if this input has a definition that describes a list of entities.
    if ($tool->hasInputDefinition($name)) {
      $definition = $tool->getInputDefinition($name);
      if ($this->isEntityListDefinition($definition) && \is_array($value)) {
        foreach ($value as $delta => $item) {
          $value[$delta] = $this->entityHandleTransformer->resolveInput($item);
        }
        $event->setValue($value);
        return;
      }
    }

    // Single value path.
    $event->setValue($this->entityHandleTransformer->resolveInput($value));
  }

  /**
   * Transforms entity outputs to handles.
   *
   * If the output definition describes a list or multiple of entities,
   * transforms all entities in a single pass and produces one summarized hint.
   *
   * @param \Drupal\tool\Event\ToolOutputTransformEvent $event
   *   The output transform event.
   */
  public function onOutputTransform(ToolOutputTransformEvent $event): void {
    if ($event->getInvoker() !== ToolAiConnectorInvoker::ID) {
      return;
    }

    $value = $event->getValue();
    $output_name = $event->getOutputName();
    $tool = $event->getTool();
    $output_definitions = $tool->getOutputDefinitions();

    // Check if this output has a definition that describes a list of entities.
    if (isset($output_definitions[$output_name])) {
      $definition = $output_definitions[$output_name];
      if ($this->isEntityListDefinition($definition) && \is_array($value)) {
        $this->transformBatchOutput($event, $output_name, $value);
        return;
      }
    }

    // Single entity path.
    $this->transformSingleOutput($event, $output_name, $value);
  }

  /**
   * Transforms entity input definitions to handle string definitions.
   *
   * @param \Drupal\tool\Event\ToolInputDefinitionNormalizeEvent $event
   *   The input definition normalize event.
   */
  public function onInputDefinitionNormalize(ToolInputDefinitionNormalizeEvent $event): void {
    if ($event->getInvoker() !== ToolAiConnectorInvoker::ID) {
      return;
    }

    $definition = $event->getDefinition();
    if (!$definition instanceof InputDefinitionInterface) {
      return;
    }

    $transformed_definition = $this->entityHandleTransformer->transformInputDefinition($definition);
    if ($transformed_definition !== NULL) {
      $event->setDefinition($transformed_definition);
    }
  }

  /**
   * Transforms entity output definitions to handle string definitions.
   *
   * @param \Drupal\tool\Event\ToolOutputDefinitionNormalizeEvent $event
   *   The output definition normalize event.
   */
  public function onOutputDefinitionNormalize(ToolOutputDefinitionNormalizeEvent $event): void {
    if ($event->getInvoker() !== ToolAiConnectorInvoker::ID) {
      return;
    }

    $transformed_definition = $this->entityHandleTransformer->transformOutputDefinition($event->getDefinition());
    if ($transformed_definition !== NULL) {
      $event->setDefinition($transformed_definition);
    }
  }

  /**
   * Transforms a single entity output to a handle.
   *
   * @param \Drupal\tool\Event\ToolOutputTransformEvent $event
   *   The output transform event.
   * @param string $output_name
   *   The output key name.
   * @param mixed $value
   *   The output value.
   */
  private function transformSingleOutput(ToolOutputTransformEvent $event, string $output_name, mixed $value): void {
    $result = $this->entityHandleTransformer->transformOutput($output_name, $value);
    if ($result === NULL) {
      return;
    }
    $event->setValue($result->value);
    if ($result->hint !== NULL) {
      $event->addMessage($result->hint);
    }
  }

  /**
   * Transforms a list of entity outputs to handles with a single batch hint.
   *
   * @param \Drupal\tool\Event\ToolOutputTransformEvent $event
   *   The output transform event.
   * @param string $output_name
   *   The output key name.
   * @param array $value
   *   The array of output values.
   */
  private function transformBatchOutput(ToolOutputTransformEvent $event, string $output_name, array $value): void {
    $entries = [];
    foreach ($value as $delta => $item) {
      if (!$item instanceof ContentEntityInterface) {
        continue;
      }
      $result = $this->entityHandleTransformer->transformOutput($output_name, $item);
      if ($result !== NULL) {
        $value[$delta] = $result->value;
        $entries[] = [
          'handle' => $result->value,
          'entity' => $item,
        ];
      }
    }

    $event->setValue($value);

    if ($entries !== []) {
      $event->addMessage($this->buildBatchHint($output_name, $entries));
    }
  }

  /**
   * Determines if a definition describes a list of content entities.
   *
   * @param \Drupal\Core\Plugin\Context\ContextDefinitionInterface $definition
   *   The context definition.
   *
   * @return bool
   *   TRUE if the definition is a multiple or list of content entities.
   */
  private function isEntityListDefinition(ContextDefinitionInterface $definition): bool {
    // A multiple entity definition (e.g., entity:node with isMultiple=TRUE).
    if ($definition->isMultiple() && $this->entityHandleTransformer->isContentEntityDefinition($definition)) {
      return TRUE;
    }

    // A ListContextDefinition whose item definition is an entity.
    if ($definition instanceof ListContextDefinition) {
      $item_definition = $definition->getItemDefinition();
      return $this->entityHandleTransformer->isContentEntityDefinition($item_definition);
    }

    return FALSE;
  }

  /**
   * Builds a summarized hint for a batch of entity handles.
   *
   * Includes per-entity metadata (bundle, id, language) in a compact format
   * so the LLM has the same context as the single-entity hint without
   * repeating the boilerplate instructions per item.
   *
   * @param string $output_name
   *   The output key name.
   * @param array $entries
   *   Array of entries, each with 'handle' (string) and 'entity'
   *   (ContentEntityInterface).
   *
   * @return string
   *   The batch hint message.
   */
  private function buildBatchHint(string $output_name, array $entries): string {
    $count = \count($entries);
    $lines = [];

    foreach ($entries as $entry) {
      /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
      $entity = $entry['entity'];
      $handle = $entry['handle'];

      $meta = $entity->getEntityTypeId();
      if ($entity->bundle() !== $entity->getEntityTypeId()) {
        $meta .= ' (bundle: ' . $entity->bundle() . ')';
      }
      if ($entity->isNew()) {
        $meta .= ' (new, unsaved)';
      }
      else {
        $meta .= ' (id: ' . $entity->id() . ')';
      }
      if (\method_exists($entity, 'language') && $entity->language()) {
        $meta .= ' (language: ' . $entity->language()->getId() . ')';
      }
      $label = $this->entityHandleTransformer->getAccessibleLabel($entity);
      if ($label !== NULL) {
        $meta .= ' (label: ' . $label . ')';
      }

      $lines[] = "  `{$handle}`: {$meta}";
    }

    $hint = "Output `{$output_name}` contains {$count} entity handle(s):\n";
    $hint .= \implode("\n", $lines);
    $hint .= "\nPass these handles to subsequent tool calls that accept entity inputs.";

    return $hint;
  }

}
