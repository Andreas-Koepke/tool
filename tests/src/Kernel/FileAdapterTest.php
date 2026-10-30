<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel;

use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\KernelTests\KernelTestBase;
use Drupal\tool\Plugin\tool\TypedData\Adapter\FileAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the FileAdapter typed data adapter plugin.
 *
 * @group tool
 */
#[Group('tool')]
#[CoversClass(FileAdapter::class)]
#[RunTestsInSeparateProcesses]
class FileAdapterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'file',
    'system',
    'tool',
    'user',
  ];

  /**
   * Creates a FileAdapter instance via the plugin manager.
   *
   * @return \Drupal\tool\Plugin\tool\TypedData\Adapter\FileAdapter
   *   The plugin instance.
   */
  protected function createAdapter(): FileAdapter {
    /** @var \Drupal\tool\TypedData\Adapter\TypedDataAdapterManager $manager */
    $manager = $this->container->get('plugin.manager.tool.typed_data_adapter');
    return $manager->createInstance('file');
  }

  /**
   * Tests isApplicable() returns true for a 'file' data type definition.
   */
  public function testIsApplicableForFileDataType(): void {
    $definition = DataDefinition::create('file');
    $this->assertTrue(FileAdapter::isApplicable($definition));
  }

  /**
   * Tests isApplicable() returns false for a 'string' data type definition.
   */
  public function testIsApplicableForStringDataType(): void {
    $definition = DataDefinition::create('string');
    $this->assertFalse(FileAdapter::isApplicable($definition));
  }

  /**
   * Tests isApplicable() returns false for an 'integer' data type definition.
   */
  public function testIsApplicableForIntegerDataType(): void {
    $definition = DataDefinition::create('integer');
    $this->assertFalse(FileAdapter::isApplicable($definition));
  }

  /**
   * Tests formElement() returns an array with a textfield element.
   */
  public function testFormElementRendersTextfield(): void {
    $adapter = $this->createAdapter();

    $definition = DataDefinition::create('file')
      ->setLabel('Test file')
      ->setRequired(FALSE)
      ->setReadOnly(FALSE);
    $typed_data = \Drupal::typedDataManager()->create($definition);

    $form_state = $this->createMock(SubformStateInterface::class);
    $result = $adapter->formElement($typed_data, [], $form_state);

    $this->assertArrayHasKey('value', $result);
    $this->assertEquals('textfield', $result['value']['#type']);
  }

  /**
   * Tests extractFormValues() keeps a file entity ID a string.
   */
  public function testExtractFormValuesNumeric(): void {
    $adapter = $this->createAdapter();

    $definition = DataDefinition::create('file');
    $typed_data = \Drupal::typedDataManager()->create($definition);

    $form_state = new FormState();
    $form_state->setValue('value', ' 42.5 ');

    $form = [];
    $adapter->extractFormValues($typed_data, $form, $form_state);
    $this->assertSame('42.5', $typed_data->getValue());
  }

  /**
   * Tests extractFormValues() keeps a non-numeric URI string as-is.
   */
  public function testExtractFormValuesString(): void {
    $adapter = $this->createAdapter();

    $definition = DataDefinition::create('file');
    $typed_data = \Drupal::typedDataManager()->create($definition);

    $form_state = new FormState();
    $form_state->setValue('value', 'public://foo.txt');

    $form = [];
    $adapter->extractFormValues($typed_data, $form, $form_state);
    $this->assertSame('public://foo.txt', $typed_data->getValue());
  }

  /**
   * Tests extractFormValues() sets null when form value is empty string.
   */
  public function testExtractFormValuesEmpty(): void {
    $adapter = $this->createAdapter();

    $definition = DataDefinition::create('file');
    $typed_data = \Drupal::typedDataManager()->create($definition);

    $form_state = new FormState();
    $form_state->setValue('value', '');

    $form = [];
    $adapter->extractFormValues($typed_data, $form, $form_state);
    $this->assertNull($typed_data->getValue());
  }

  /**
   * Tests extractFormValues() sets null when form value is null.
   */
  public function testExtractFormValuesNull(): void {
    $adapter = $this->createAdapter();

    $definition = DataDefinition::create('file');
    $typed_data = \Drupal::typedDataManager()->create($definition);

    $form_state = new FormState();
    $form_state->setValue('value', NULL);

    $form = [];
    $adapter->extractFormValues($typed_data, $form, $form_state);
    $this->assertNull($typed_data->getValue());
  }

}
