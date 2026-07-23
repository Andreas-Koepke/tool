<?php

declare(strict_types=1);

namespace Drupal\tool_test\EventSubscriber;

use Drupal\tool\Event\ToolDefinitionNormalizeEvent;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\Event\ToolOutputTransformEvent;
use Drupal\tool\Event\ToolResultTransformEvent;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolDefinitionNormalizeDirection;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Test event subscriber that transforms tool inputs and outputs.
 *
 * This subscriber only acts when the invoker is 'test_invoker'.
 */
final class TestToolTransformSubscriber implements EventSubscriberInterface {

  /**
   * The invoker ID this subscriber responds to.
   */
  const INVOKER_ID = 'test_invoker';

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ToolInputTransformEvent::class => 'onInputTransform',
      ToolOutputTransformEvent::class => 'onOutputTransform',
      ToolResultTransformEvent::class => 'onResultTransform',
      ToolDefinitionNormalizeEvent::class => 'onDefinitionNormalize',
    ];
  }

  /**
   * Transforms input values for the test invoker.
   *
   * Simulates upcasting: if the input name is 'name' and the value looks
   * like an email, resolve it to just the username portion.
   *
   * @param \Drupal\tool\Event\ToolInputTransformEvent $event
   *   The input transform event.
   */
  public function onInputTransform(ToolInputTransformEvent $event): void {
    if ($event->getInvoker() !== self::INVOKER_ID) {
      return;
    }

    if ($event->getInputName() === 'name') {
      $value = $event->getValue();
      // Simulate resolving an email to a username.
      if (is_string($value) && str_contains($value, '@')) {
        $event->setValue(strstr($value, '@', TRUE));
      }
    }
  }

  /**
   * Transforms individual output values for the test invoker.
   *
   * Simulates downcasting: wraps output values in a token format and adds
   * a message explaining how to use the token.
   *
   * @param \Drupal\tool\Event\ToolOutputTransformEvent $event
   *   The output transform event.
   */
  public function onOutputTransform(ToolOutputTransformEvent $event): void {
    if ($event->getInvoker() !== self::INVOKER_ID) {
      return;
    }

    if ($event->getOutputName() === 'message') {
      $token = '[token:' . $event->getValue() . ']';
      $event->setValue($token);
      $event->addMessage('Use ' . $token . ' to reference this value in subsequent calls.');
    }
  }

  /**
   * Transforms the full result for the test invoker.
   *
   * Simulates encoding: wraps the entire result in a compressed format.
   *
   * @param \Drupal\tool\Event\ToolResultTransformEvent $event
   *   The result transform event.
   */
  public function onResultTransform(ToolResultTransformEvent $event): void {
    if ($event->getInvoker() !== self::INVOKER_ID) {
      return;
    }

    $original = $event->getResult();
    $encoded = json_encode($original->getContextValues());

    $event->setResult(ExecutableResult::success(
      new TranslatableMarkup('Encoded: @data', ['@data' => $encoded]),
      ['encoded' => $encoded],
    ));
  }

  /**
   * Transforms definitions during normalization for the test invoker.
   *
   * Simulates schema transformation: when the invoker is 'test_invoker' and
   * the input 'name' is being normalized, replace the description to indicate
   * it accepts an email address (since onInputTransform will upcast it).
   *
   * @param \Drupal\tool\Event\ToolDefinitionNormalizeEvent $event
   *   The definition normalize event.
   */
  public function onDefinitionNormalize(ToolDefinitionNormalizeEvent $event): void {
    if ($event->getInvoker() !== self::INVOKER_ID) {
      return;
    }

    if ($event->getDirection() === ToolDefinitionNormalizeDirection::Input && $event->getName() === 'name') {
      // Replace the definition with one that describes email input.
      $event->setDefinition(new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Email'),
        description: new TranslatableMarkup('The email address of the user. Will be resolved to a username.'),
      ));
    }

    if ($event->getDirection() === ToolDefinitionNormalizeDirection::Output && $event->getName() === 'message') {
      // Replace output definition to describe token format.
      $event->setDefinition(new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Token'),
        description: new TranslatableMarkup('A token reference that can be used in subsequent calls.'),
      ));
    }
  }

}
