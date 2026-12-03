<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel;

use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\tool\Traits\IsolatedTemporaryDirectoryTrait;
use Drupal\tool\Exception\InputException;
use Drupal\tool\FileInput\Exception\FileInputException;
use Drupal\tool\FileInput\FileInputNormalizer;
use Drupal\tool\FileInput\FileInputNormalizerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests FileInputNormalizer.
 *
 * @group tool
 */
#[Group('tool')]
#[CoversClass(FileInputNormalizer::class)]
#[RunTestsInSeparateProcesses]
class FileInputNormalizerTest extends KernelTestBase {

  use IsolatedTemporaryDirectoryTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'file',
    // Provides the dummy-remote:// wrapper, which has no local path.
    'file_test',
    'system',
    'tool',
    'user',
  ];

  /**
   * The file input normalizer under test.
   *
   * @var \Drupal\tool\FileInput\FileInputNormalizerInterface
   */
  protected $normalizer;

  /**
   * An authenticated account for access checks.
   *
   * @var \Drupal\Core\Session\AccountInterface
   */
  protected $account;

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

    $this->normalizer = $this->container->get('tool.file_input_normalizer');

    // Create an authenticated user with UID > 0 so access checks pass.
    /** @var \Drupal\user\Entity\User $user */
    $user = \Drupal::entityTypeManager()->getStorage('user')->create([
      'name' => 'test_user',
      'status' => 1,
    ]);
    $user->save();
    $this->account = $user;
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->tearDownTemporaryDirectory();
    parent::tearDown();
  }

  /**
   * Creates a managed public file entity for use in tests.
   *
   * @param string $filename
   *   The filename to create.
   * @param string $contents
   *   The file contents.
   *
   * @return \Drupal\file\Entity\File
   *   The saved file entity.
   */
  protected function createManagedFile(string $filename = 'test.txt', string $contents = 'test'): File {
    // Ensure the public:// directory exists.
    $publicDir = 'public://';
    \Drupal::service('file_system')->prepareDirectory($publicDir, FileSystemInterface::CREATE_DIRECTORY);
    $uri = 'public://' . $filename;
    file_put_contents(\Drupal::service('file_system')->realpath('public://') . '/' . $filename, $contents);

    $file = File::create([
      'uri' => $uri,
      'status' => 1,
      'uid' => $this->account->id(),
      'filename' => $filename,
    ]);
    $file->save();
    return $file;
  }

  /**
   * Tests the service can be injected by its interface.
   */
  public function testServiceIsAliasedByInterface(): void {
    $this->assertSame($this->normalizer, $this->container->get(FileInputNormalizerInterface::class));
  }

  /**
   * Tests normalizing by numeric file entity ID (integer).
   */
  public function testNormalizeByFileId(): void {
    $file = $this->createManagedFile('by_id.txt');
    $result = $this->normalizer->normalize($file->id(), $this->account);
    $this->assertSame($file->id(), $result->id());
  }

  /**
   * Tests normalizing by a numeric string file entity ID.
   */
  public function testNormalizeByNumericStringFileId(): void {
    $file = $this->createManagedFile('by_string_id.txt');
    $result = $this->normalizer->normalize((string) $file->id(), $this->account);
    $this->assertSame($file->id(), $result->id());
  }

  /**
   * Tests that numeric strings other than digits do not select a file.
   *
   * An integer cast would turn "1.5" into file 1 and "1e0" into file 1.
   */
  public function testNormalizeRejectsLossyFileIds(): void {
    $file = $this->createManagedFile('lossy_id.txt');
    $this->assertSame('1', (string) $file->id());
    foreach (['1.5', '1e0', '+1', '0x1'] as $input) {
      try {
        $this->normalizer->normalize($input, $this->account);
        $this->fail("'$input' selected a file.");
      }
      catch (FileInputException $e) {
        $this->assertStringStartsWith('File input must be', $e->getMessage());
      }
    }
  }

  /**
   * Tests normalizing by a public stream wrapper URI.
   */
  public function testNormalizeByUri(): void {
    $file = $this->createManagedFile('by_uri.txt');
    $result = $this->normalizer->normalize($file->getFileUri(), $this->account);
    $this->assertSame($file->id(), $result->id());
  }

  /**
   * Tests normalizing a base64 data URI with a known MIME type.
   */
  public function testNormalizeByBase64DataUri(): void {
    $content = 'Hello, Tool API!';
    $dataUri = 'data:text/plain;base64,' . base64_encode($content);
    $result = $this->normalizer->normalize($dataUri, $this->account);
    $this->assertNotNull($result->id());
    $this->assertEquals('text/plain', $result->getMimeType());
    $this->assertTrue($result->isTemporary());
    // Written to this test's own directory, which tearDown() removes.
    $this->assertStringStartsWith(realpath($this->temporaryDirectory) . '/', \Drupal::service('file_system')->realpath($result->getFileUri()));
  }

  /**
   * Tests that a base64 data URI without an explicit MIME type is accepted.
   */
  public function testNormalizeByBase64DataUriNoMime(): void {
    $dataUri = 'data:;base64,' . base64_encode('raw content');
    $result = $this->normalizer->normalize($dataUri, $this->account);
    $this->assertNotNull($result->id());
    $this->assertEquals('application/octet-stream', $result->getMimeType());
  }

  /**
   * Tests that RFC 2397 parameters before the base64 marker are accepted.
   */
  public function testNormalizeByBase64DataUriWithParameters(): void {
    $dataUri = 'data:text/plain;charset=utf-8;base64,' . base64_encode('hi');
    $result = $this->normalizer->normalize($dataUri, $this->account);
    $this->assertSame('text/plain', $result->getMimeType());
    $this->assertStringEndsWith('.txt', $result->getFileUri());
    $this->assertSame('hi', file_get_contents($result->getFileUri()));
  }

  /**
   * Tests that a media type without the type/subtype shape is not stored.
   */
  public function testNormalizeByBase64DataUriJunkMediaType(): void {
    $dataUri = 'data:<b>x</b>;base64,' . base64_encode('hi');
    $result = $this->normalizer->normalize($dataUri, $this->account);
    $this->assertSame('application/octet-stream', $result->getMimeType());
    $this->assertStringEndsWith('.bin', $result->getFileUri());
  }

  /**
   * Tests that a base64 data URI with an image MIME type is accepted.
   */
  public function testNormalizeByBase64DataUriImage(): void {
    // Minimal 1x1 white PNG.
    $png = base64_decode(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
    );
    $dataUri = 'data:image/png;base64,' . base64_encode($png);
    $result = $this->normalizer->normalize($dataUri, $this->account);
    $this->assertEquals('image/png', $result->getMimeType());
  }

  /**
   * Tests that an oversized base64 payload is rejected before decoding.
   */
  public function testNormalizeByBase64DataUriOverSizeLimit(): void {
    $normalizer = new FileInputNormalizer(
      $this->container->get('entity_type.manager'),
      $this->container->get('file.repository'),
      $this->container->get('stream_wrapper_manager'),
      $this->container->get('file_system'),
      $this->container->get('logger.channel.tool'),
      $this->container->get('file.mime_type.guesser'),
      16,
    );
    $dataUri = 'data:text/plain;base64,' . base64_encode(str_repeat('x', 17));
    $this->expectException(FileInputException::class);
    $this->expectExceptionMessage('maximum size');
    $normalizer->normalize($dataUri, $this->account);
  }

  /**
   * Tests that identical content from two accounts stays isolated.
   *
   * The temporary destination is keyed by account and content: keying by
   * content alone would let a second account adopt and re-own the first
   * account's temporary file entity.
   */
  public function testBase64DataUriDestinationsArePerAccount(): void {
    /** @var \Drupal\user\Entity\User $other */
    $other = \Drupal::entityTypeManager()->getStorage('user')->create([
      'name' => 'second_user',
      'status' => 1,
    ]);
    $other->save();

    $dataUri = 'data:text/plain;base64,' . base64_encode('shared content');
    $first = $this->normalizer->normalize($dataUri, $this->account);
    $second = $this->normalizer->normalize($dataUri, $other);

    $this->assertNotSame($first->getFileUri(), $second->getFileUri());
    $this->assertNotSame($first->id(), $second->id());
    $this->assertSame($this->account->id(), $first->getOwnerId());
    $this->assertSame($other->id(), $second->getOwnerId());
  }

  /**
   * Tests browser-executable MIME types are neutralized, extension and type.
   *
   * Deliberate: an svg or html extension becomes a stored XSS vector the
   * moment a consuming tool publishes the file to a web-served directory,
   * and Drupal serves private and temporary files with the stored type as
   * the Content-Type. The second call for the same content reuses the file
   * entity, so the stored type is checked on both paths.
   */
  public function testBase64DataUriExecutableTypesGetBinExtension(): void {
    $inputs = [
      'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>'),
      'data:text/html;base64,' . base64_encode('<script>alert(1)</script>'),
      'data:application/xml;base64,' . base64_encode('<html xmlns="http://www.w3.org/1999/xhtml"><script>alert(1)</script></html>'),
      'data:text/xml;base64,' . base64_encode('<html xmlns="http://www.w3.org/1999/xhtml"><script>alert(2)</script></html>'),
    ];
    foreach ([...$inputs, ...$inputs] as $dataUri) {
      $result = $this->normalizer->normalize($dataUri, $this->account);
      $this->assertStringEndsWith('.bin', $result->getFileUri());
      $this->assertSame('application/octet-stream', $result->getMimeType());
    }
  }

  /**
   * Tests that a malformed base64 data URI throws FileInputException.
   */
  public function testNormalizeByBase64DataUriMalformed(): void {
    $this->expectException(FileInputException::class);
    // Missing the ";base64," separator.
    $this->normalizer->normalize('data:text/plain,not-base64-format', $this->account);
  }

  /**
   * Tests that an invalid base64 payload throws FileInputException.
   */
  public function testNormalizeByBase64DataUriInvalidPayload(): void {
    $this->expectException(FileInputException::class);
    // "!!!" is not valid base64.
    $this->normalizer->normalize('data:text/plain;base64,!!!invalid!!!', $this->account);
  }

  /**
   * Tests that a non-existent file ID throws FileInputException.
   */
  public function testNormalizeFileNotFound(): void {
    // An input failure, so the runner reports it to the caller as one.
    $this->expectException(InputException::class);
    $this->expectExceptionMessage('File not found for the given file ID.');
    $this->normalizer->normalize(99999, $this->account);
  }

  /**
   * Tests that an invalid (zero or negative) file ID throws FileInputException.
   */
  public function testNormalizeInvalidFileId(): void {
    $this->expectException(FileInputException::class);
    $this->normalizer->normalize(0, $this->account);
  }

  /**
   * Tests that an empty string input throws FileInputException.
   */
  public function testNormalizeInvalidInput(): void {
    $this->expectException(FileInputException::class);
    $this->normalizer->normalize('', $this->account);
  }

  /**
   * Tests that null input throws FileInputException.
   */
  public function testNormalizeNullInput(): void {
    $this->expectException(FileInputException::class);
    $this->normalizer->normalize(NULL, $this->account);
  }

  /**
   * Tests a file on a stream wrapper without a local path is found.
   *
   * The dummy-remote wrapper stores files like public:// but its realpath()
   * is FALSE, as on remote storage such as s3fs.
   */
  public function testNormalizeUriWithoutLocalPath(): void {
    $uri = 'dummy-remote://remote.txt';
    $this->assertFalse(\Drupal::service('file_system')->realpath($uri));
    file_put_contents($uri, 'remote');
    $file = File::create([
      'uri' => $uri,
      'status' => 1,
      'uid' => $this->account->id(),
      'filename' => 'remote.txt',
    ]);
    $file->save();

    $result = $this->normalizer->normalize($uri, $this->account);
    $this->assertSame($file->id(), $result->id());
  }

  /**
   * Tests that a URI with no file on disk throws FileInputException.
   */
  public function testNormalizeUriFileNotOnDisk(): void {
    $this->expectException(FileInputException::class);
    $this->normalizer->normalize('public://nonexistent_file_xyz.txt', $this->account);
  }

  /**
   * Tests a file the account may not view is refused by ID, URI and entity.
   *
   * The setUp() account is user 1, which bypasses entity access, so the
   * denial needs a second account. Without "access content" it cannot view
   * a public file.
   */
  public function testNormalizeDeniesFileWithoutViewAccess(): void {
    $file = $this->createManagedFile('denied.txt');
    /** @var \Drupal\user\Entity\User $other */
    $other = \Drupal::entityTypeManager()->getStorage('user')->create([
      'name' => 'no_access_user',
      'status' => 1,
    ]);
    $other->save();
    $this->assertFalse($file->access('view', $other));

    foreach ([$file->id(), $file->getFileUri(), $file] as $input) {
      try {
        $this->normalizer->normalize($input, $other);
        $this->fail('A file without view access was returned.');
      }
      catch (FileInputException $e) {
        $this->assertSame('Access denied to file.', $e->getMessage());
      }
    }
  }

  /**
   * Tests a file on disk with no file entity is refused like a missing one.
   *
   * Access is checked on the entity, so without one it cannot be verified.
   * A reason of its own would tell a caller the file exists, which lets it
   * probe private:// for file names.
   */
  public function testNormalizeDeniesUriWithoutFileEntity(): void {
    $directory = 'public://';
    \Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    $uri = 'public://unmanaged.txt';
    file_put_contents($uri, 'unmanaged');
    $this->assertTrue(is_file($uri));

    $reasons = [];
    foreach ([$uri, 'public://missing.txt'] as $input) {
      try {
        $this->normalizer->normalize($input, $this->account);
        $this->fail("'$input' was resolved.");
      }
      catch (FileInputException $e) {
        $reasons[] = $e->getMessage();
      }
    }
    $this->assertSame(['File not found at the given URI.', 'File not found at the given URI.'], $reasons);
  }

  /**
   * Tests a remote URL is refused rather than fetched.
   */
  public function testNormalizeRejectsRemoteUrl(): void {
    $this->expectException(FileInputException::class);
    // The reason asks for a string ID, which is what the schema advertises.
    $this->expectExceptionMessage('File input must be a numeric file entity ID such as "42",');
    $this->normalizer->normalize('https://example.com/file.pdf', $this->account);
  }

  /**
   * Tests that a FileInterface passed directly is returned after access check.
   */
  public function testNormalizeFileEntityDirectly(): void {
    $file = $this->createManagedFile('direct_entity.txt');
    $result = $this->normalizer->normalize($file, $this->account);
    $this->assertSame($file->id(), $result->id());
  }

}
