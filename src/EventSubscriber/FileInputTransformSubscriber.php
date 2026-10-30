<?php

declare(strict_types=1);

namespace Drupal\tool\EventSubscriber;

use Drupal\Core\Session\AccountInterface;
use Drupal\tool\Event\ToolInputDefinitionNormalizeEvent;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\FileInput\Exception\FileInputException;
use Drupal\tool\FileInput\FileInputNormalizerInterface;
use Drupal\tool\Handle\EntityHandleTransformer;
use Drupal\tool\Tool\InvokerCapability;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Resolves file input strings to file entities when the invoker asks for it.
 *
 * A file input is an `entity:file` input. An invoker carrying
 * InvokerCapability::EntitiesAsHandles cannot pass the entity itself, so
 * besides a handle it may send a base64 data URI, a file entity ID, or a
 * stream wrapper URI. FileInputNormalizer resolves each of those to a file
 * entity, checking view access for the account the runner switched to, and
 * the tool's doExecute() receives a FileInterface as for any entity input.
 *
 * Values run at priority 90, after EntityHandleTransformSubscriber at 100
 * has resolved a handle, so a value that is already an entity passes
 * through. The definition runs at 110, before it: the handle subscriber
 * would otherwise turn the input into a plain string with only the handle
 * note, and this one could no longer tell it was a file input.
 *
 * Registered by ToolServiceProvider only when the file module is enabled.
 */
final class FileInputTransformSubscriber implements EventSubscriberInterface {

  /**
   * Constructs a FileInputTransformSubscriber object.
   *
   * @param \Drupal\tool\FileInput\FileInputNormalizerInterface $fileInputNormalizer
   *   The file input normalizer.
   * @param \Drupal\tool\Handle\EntityHandleTransformer $entityHandleTransformer
   *   The entity handle transformer.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user, which the runner has switched to the call's account.
   */
  public function __construct(
    private readonly FileInputNormalizerInterface $fileInputNormalizer,
    private readonly EntityHandleTransformer $entityHandleTransformer,
    private readonly AccountInterface $currentUser,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ToolInputTransformEvent::class => ['onInputTransform', 90],
      ToolInputDefinitionNormalizeEvent::class => ['onInputDefinitionNormalize', 110],
    ];
  }

  /**
   * Resolves a file input string to its file entity.
   *
   * Lists are resolved per item, the way the handle subscriber's are:
   * RecursiveToolValueTransformSubscriber re-dispatches each one.
   *
   * @param \Drupal\tool\Event\ToolInputTransformEvent $event
   *   The input transform event.
   *
   * @throws \Drupal\tool\FileInput\Exception\FileInputException
   *   When the value cannot be resolved or the account may not view the
   *   file, with the input's name on the violation path.
   */
  public function onInputTransform(ToolInputTransformEvent $event): void {
    if (!$event->getInvoker()?->has(InvokerCapability::EntitiesAsHandles)) {
      return;
    }

    $value = $event->getValue();
    if (!$this->isFileDefinition($event->getDefinition()) || !(\is_string($value) || \is_int($value))) {
      return;
    }

    try {
      $event->setValue($this->fileInputNormalizer->normalize($value, $this->currentUser));
    }
    catch (FileInputException $e) {
      throw $e->forInput($event->getInputName());
    }
  }

  /**
   * Describes file inputs as strings with the spellings they accept.
   *
   * @param \Drupal\tool\Event\ToolInputDefinitionNormalizeEvent $event
   *   The input definition normalize event.
   */
  public function onInputDefinitionNormalize(ToolInputDefinitionNormalizeEvent $event): void {
    if (!$event->getInvoker()?->has(InvokerCapability::EntitiesAsHandles)) {
      return;
    }

    $definition = $event->getDefinition();
    if (!$definition instanceof InputDefinitionInterface || !$this->isFileDefinition($definition)) {
      return;
    }

    $transformed = $this->entityHandleTransformer->transformInputDefinition($definition);
    if (!$transformed instanceof InputDefinition) {
      return;
    }
    // A data URI is not base64 as a whole, so no contentEncoding: the
    // spellings are described instead. A declared media type still says
    // what the file holds.
    $transformed->setDescription($transformed->getDescription() . ' (or pass a base64 data URI such as data:text/plain;base64,SGk=, a numeric file entity ID such as "42", or a stream wrapper URI such as public://example.txt)');
    $constraints = $definition->getConstraints();
    if (isset($constraints['MediaType'])) {
      $transformed->addConstraint('MediaType', $constraints['MediaType']);
    }
    $event->setDefinition($transformed);
  }

  /**
   * Determines whether a definition describes a file entity input.
   *
   * @param \Drupal\tool\TypedData\InputDefinitionInterface $definition
   *   The input definition.
   *
   * @return bool
   *   TRUE for an entity:file definition.
   */
  private function isFileDefinition(InputDefinitionInterface $definition): bool {
    return $definition->getDataType() === 'entity:file';
  }

}
