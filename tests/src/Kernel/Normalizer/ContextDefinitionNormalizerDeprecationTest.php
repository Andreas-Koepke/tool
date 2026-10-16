<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Normalizer;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Normalizer\ContextDefinitionNormalizer;
use Drupal\tool\Normalizer\InputOutputDefinitionNormalizer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Tests the deprecated name of the input and output definition normalizer.
 *
 * Normalizers are private services, so the old service ID is only reachable
 * where a service definition injects it by ID; the test registers such a
 * consumer and reads the alias before the container is compiled.
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class ContextDefinitionNormalizerDeprecationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['serialization', 'system', 'tool', 'user'];

  /**
   * The deprecation the old service ID declares, read before compilation.
   */
  private string $aliasDeprecation = '';

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $this->aliasDeprecation = $container->getAlias('tool.normalizer.context_definition')->getDeprecation('tool.normalizer.context_definition')['message'];
    // A consumer that still injects the normalizer under its old ID.
    $container->register('tool_test.legacy_normalizer_consumer', \ArrayObject::class)
      ->addArgument([new Reference('tool.normalizer.context_definition')])
      ->setPublic(TRUE);
  }

  /**
   * Tests the old class name still resolves and says where to go.
   *
   * @group legacy
   */
  #[IgnoreDeprecations]
  public function testClassNameIsDeprecated(): void {
    $this->expectDeprecation('\Drupal\tool\Normalizer\ContextDefinitionNormalizer is deprecated in tool:1.0.0-beta12 and is removed from tool:1.0.0-rc1. Use \Drupal\tool\Normalizer\InputOutputDefinitionNormalizer instead. See https://www.drupal.org/project/tool/issues/3583075');
    $normalizer = new ContextDefinitionNormalizer($this->container->get('event_dispatcher'));
    $this->assertInstanceOf(InputOutputDefinitionNormalizer::class, $normalizer);
  }

  /**
   * Tests the old service ID is a deprecated alias of the renamed service.
   *
   * Compiling the container reports the consumer's reference to the alias as
   * a deprecation, which is the signal a site gets.
   *
   * @group legacy
   */
  #[IgnoreDeprecations]
  public function testServiceIdIsDeprecated(): void {
    $this->assertSame(
      'The "tool.normalizer.context_definition" service is deprecated in tool:1.0.0-beta12 and is removed from tool:1.0.0-rc1. Use tool.normalizer.input_output_definition instead. See https://www.drupal.org/project/tool/issues/3583075',
      $this->aliasDeprecation,
    );
    // Injection by the old ID delivers the renamed normalizer.
    $this->assertInstanceOf(InputOutputDefinitionNormalizer::class, $this->container->get('tool_test.legacy_normalizer_consumer')[0]);
  }

}
