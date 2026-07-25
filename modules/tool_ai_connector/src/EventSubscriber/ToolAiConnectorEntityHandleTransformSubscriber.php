<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\EventSubscriber;

use Drupal\tool\Event\ToolInputDefinitionNormalizeEvent;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\Event\ToolOutputDefinitionNormalizeEvent;
use Drupal\tool\Event\ToolOutputTransformEvent;
use Drupal\tool\Handle\EntityHandleTransformer;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Transforms content entities to and from handles for AI tool calls.
 */
final class ToolAiConnectorEntityHandleTransformSubscriber implements EventSubscriberInterface {

  /**
   * The invoker ID this subscriber responds to.
   */
  const INVOKER_ID = 'tool_ai_connector';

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
   * @param \Drupal\tool\Event\ToolInputTransformEvent $event
   *   The input transform event.
   */
  public function onInputTransform(ToolInputTransformEvent $event): void {
    if ($event->getInvoker() !== self::INVOKER_ID) {
      return;
    }

    $event->setValue($this->entityHandleTransformer->resolveInput($event->getValue()));
  }

  /**
   * Transforms entity outputs to handles.
   *
   * @param \Drupal\tool\Event\ToolOutputTransformEvent $event
   *   The output transform event.
   */
  public function onOutputTransform(ToolOutputTransformEvent $event): void {
    if ($event->getInvoker() !== self::INVOKER_ID) {
      return;
    }

    $result = $this->entityHandleTransformer->transformOutput($event->getOutputName(), $event->getValue());
    if ($result === NULL) {
      return;
    }

    $event->setValue($result->value);
    if ($result->hint !== NULL) {
      $event->addMessage($result->hint);
    }
  }

  /**
   * Transforms entity input definitions to handle string definitions.
   *
   * @param \Drupal\tool\Event\ToolInputDefinitionNormalizeEvent $event
   *   The input definition normalize event.
   */
  public function onInputDefinitionNormalize(ToolInputDefinitionNormalizeEvent $event): void {
    if ($event->getInvoker() !== self::INVOKER_ID) {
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
    if ($event->getInvoker() !== self::INVOKER_ID) {
      return;
    }

    $transformed_definition = $this->entityHandleTransformer->transformOutputDefinition($event->getDefinition());
    if ($transformed_definition !== NULL) {
      $event->setDefinition($transformed_definition);
    }
  }

}
