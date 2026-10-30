<?php

declare(strict_types=1);

namespace Drupal\tool;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\tool\DependencyInjection\ToolMethodPass;
use Drupal\tool\EventSubscriber\FileInputTransformSubscriber;
use Drupal\tool\FileInput\FileInputNormalizer;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers the #[ToolMethod] compiler pass and file input services.
 */
final class ToolServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   *
   * Adds the compiler pass and, when the file module is enabled, registers
   * the file input normalizer and the subscriber that resolves entity:file
   * inputs through it. This keeps tool usable without file; a tool that
   * declares an entity:file input owns that module dependency.
   */
  public function register(ContainerBuilder $container): void {
    $container->addCompilerPass(new ToolMethodPass());
    $modules = $container->getParameter('container.modules');
    if (isset($modules['file'])) {
      $container->register('file_input.normalizer', FileInputNormalizer::class)
        ->setArguments([
          new Reference('entity_type.manager'),
          new Reference('file.repository'),
          new Reference('stream_wrapper_manager'),
          new Reference('file_system'),
          new Reference('logger.channel.tool'),
          '%tool.file_input.max_bytes%',
        ]);
      $container->register('tool.file_input_transform_subscriber', FileInputTransformSubscriber::class)
        ->setArguments([
          new Reference('file_input.normalizer'),
          new Reference('tool.entity_handle_transformer'),
          new Reference('current_user'),
        ])
        ->addTag('event_subscriber');
    }
  }

}
