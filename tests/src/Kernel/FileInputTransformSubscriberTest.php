<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel;

use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\Tests\tool\Traits\IsolatedTemporaryDirectoryTrait;
use Drupal\tool\Event\ToolInputDefinitionNormalizeEvent;
use Drupal\tool\Event\ToolInputTransformEvent;
use Drupal\tool\EventSubscriber\FileInputTransformSubscriber;
use Drupal\tool\FileInput\Exception\FileInputException;
use Drupal\tool\Tool\Invoker;
use Drupal\tool\Tool\InvokerCapability;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\TypedData\EntityInputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that entity:file inputs accept file strings from handle invokers.
 *
 * The events are dispatched through the container's dispatcher, so the
 * handle subscriber and the coercion subscribers run around this one as
 * they do for a real call.
 *
 * @group tool
 */
#[Group('tool')]
#[CoversClass(FileInputTransformSubscriber::class)]
#[RunTestsInSeparateProcesses]
class FileInputTransformSubscriberTest extends KernelTestBase {

  use IsolatedTemporaryDirectoryTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'file',
    'serialization',
    'system',
    'tool',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setUpTemporaryDirectory();
    $this->installEntitySchema('file');
    $this->installEntitySchema('user');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system']);

    // User 1 bypasses entity access; denial tests switch to another account.
    $this->setCurrentUser($this->createUser());
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->tearDownTemporaryDirectory();
    parent::tearDown();
  }

  /**
   * Tests a data URI becomes a temporary file entity.
   */
  public function testDataUriResolvesToFile(): void {
    $value = $this->dispatchInput('data:text/plain;base64,' . base64_encode('hi'));
    $this->assertInstanceOf(FileInterface::class, $value);
    $this->assertTrue($value->isTemporary());
    $this->assertSame('hi', file_get_contents($value->getFileUri()));
  }

  /**
   * Tests a file entity ID and a stream URI resolve to the file.
   */
  public function testFileIdAndUriResolveToFile(): void {
    $file = $this->createManagedFile();
    foreach ([(string) $file->id(), (int) $file->id(), $file->getFileUri()] as $input) {
      $value = $this->dispatchInput($input);
      $this->assertInstanceOf(FileInterface::class, $value);
      $this->assertSame($file->id(), $value->id());
    }
  }

  /**
   * Tests a handle still resolves, and the resolved file passes through.
   */
  public function testHandleResolvesBeforeFileStrings(): void {
    $file = $this->createManagedFile();
    $handle = $this->container->get('tool.handle_store')->store($file);
    $value = $this->dispatchInput($handle);
    $this->assertInstanceOf(FileInterface::class, $value);
    $this->assertSame($file->id(), $value->id());
  }

  /**
   * Tests values are left alone without the capability or a file input.
   */
  public function testOtherInvokersAndInputsAreLeftAlone(): void {
    $data_uri = 'data:text/plain;base64,' . base64_encode('hi');
    $this->assertSame($data_uri, $this->dispatchInput($data_uri, new Invoker('php')));
    $this->assertSame('1', $this->dispatchInput('1', definition: new EntityInputDefinition('user', 'User', 'A user.')));
  }

  /**
   * Tests a refused file is an input failure on the input's path.
   */
  public function testDeniedFileNamesTheInput(): void {
    $file = $this->createManagedFile();
    $this->setCurrentUser($this->createUser());

    try {
      $this->dispatchInput((string) $file->id());
      $this->fail('A file without view access was resolved.');
    }
    catch (FileInputException $e) {
      $this->assertSame('Access denied to file.', $e->getMessage());
      $this->assertSame(['document'], $e->getInputNames());
    }
  }

  /**
   * Tests the advertised schema is a string naming the accepted spellings.
   */
  public function testDefinitionIsAdvertisedAsString(): void {
    $definition = new EntityInputDefinition('file', 'Document', 'The document.', constraints: ['MediaType' => ['type' => 'application/pdf']]);
    $event = new ToolInputDefinitionNormalizeEvent('document', $definition, 'test_tool', new Invoker('test', InvokerCapability::EntitiesAsHandles));
    $this->container->get('event_dispatcher')->dispatch($event);

    $advertised = $event->getDefinition();
    $this->assertInstanceOf(InputDefinitionInterface::class, $advertised);
    $this->assertSame('string', $advertised->getDataType());
    $description = (string) $advertised->getDescription();
    $this->assertStringStartsWith('The document. (pass a handle from a previous tool call)', $description);
    $this->assertStringContainsString('base64 data URI', $description);
    $this->assertStringContainsString('file entity ID', $description);
    $this->assertStringContainsString('stream wrapper URI', $description);
    // The media type is the file's, not the advertised string's.
    $this->assertArrayNotHasKey('MediaType', $advertised->getConstraints());
    // The tool's own definition is not changed.
    $this->assertSame('entity:file', $definition->getDataType());
  }

  /**
   * Dispatches an input transform event and returns the resulting value.
   *
   * @param mixed $value
   *   The value the invoker sent.
   * @param \Drupal\tool\Tool\Invoker|null $invoker
   *   The invoker; defaults to one carrying EntitiesAsHandles.
   * @param \Drupal\tool\TypedData\InputDefinitionInterface|null $definition
   *   The input definition; defaults to an entity:file input.
   *
   * @return mixed
   *   The transformed value.
   */
  private function dispatchInput(mixed $value, ?Invoker $invoker = NULL, ?InputDefinitionInterface $definition = NULL): mixed {
    $event = new ToolInputTransformEvent(
      'document',
      $value,
      $this->createMock(ToolInterface::class),
      $invoker ?? new Invoker('test', InvokerCapability::EntitiesAsHandles),
      $definition ?? new EntityInputDefinition('file', 'Document', 'The document.'),
    );
    $this->container->get('event_dispatcher')->dispatch($event);
    return $event->getValue();
  }

  /**
   * Creates a managed public file owned by the current user.
   *
   * @return \Drupal\file\Entity\File
   *   The saved file entity.
   */
  private function createManagedFile(): File {
    $directory = 'public://';
    \Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    $uri = 'public://document.txt';
    file_put_contents($uri, 'document');
    $file = File::create([
      'uri' => $uri,
      'status' => 1,
      'uid' => \Drupal::currentUser()->id(),
      'filename' => 'document.txt',
    ]);
    $file->save();
    return $file;
  }

}
