<?php

declare(strict_types=1);

namespace Drupal\tool\FileInput;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Utility\Error;
use Drupal\file\FileInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\tool\FileInput\Exception\FileInputException;
use Symfony\Component\Mime\MimeTypeGuesserInterface;

/**
 * Normalizes and validates file inputs for tools.
 */
final class FileInputNormalizer implements FileInputNormalizerInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileRepositoryInterface $fileRepository,
    private readonly StreamWrapperManagerInterface $streamWrapperManager,
    private readonly FileSystemInterface $fileSystem,
    private readonly LoggerChannelInterface $logger,
    private readonly MimeTypeGuesserInterface $mimeTypeGuesser,
    private readonly int $maxBytes = 10485760,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function normalize(mixed $input, AccountInterface $account): FileInterface {
    if ($input instanceof FileInterface) {
      return $this->validateFileEntity($input, $account);
    }

    if (is_int($input)) {
      return $this->normalizeFileId($input, $account);
    }

    if (is_string($input)) {
      $input = trim($input);
      if ($input === '') {
        throw FileInputException::invalidInput('File input cannot be empty.');
      }
      // Digits only: is_numeric() would also accept "42.5" and "1e3", which
      // an integer cast silently turns into files 42 and 1000.
      if (ctype_digit($input)) {
        return $this->normalizeFileId((int) $input, $account);
      }
      if (str_starts_with($input, 'data:')) {
        return $this->normalizeBase64DataUri($input, $account);
      }
      $scheme = $this->streamWrapperManager->getScheme($input);
      if ($scheme && $this->streamWrapperManager->isValidScheme($scheme)) {
        return $this->normalizeUri($input, $account);
      }
    }

    // Worded like the advertised schema: an invoker sends a string, so an ID
    // is a numeric string, and asking for an integer would be refused.
    throw FileInputException::invalidInput('File input must be a numeric file entity ID such as "42", a stream wrapper URI such as public://example.txt, or a base64 data URI such as data:text/plain;base64,SGk=.');
  }

  /**
   * Validates an existing file entity and checks access.
   */
  private function validateFileEntity(FileInterface $file, AccountInterface $account): FileInterface {
    if ($file->access('view', $account)) {
      return $file;
    }
    throw FileInputException::accessDenied(
      $this->t('Access denied to file.')
    );
  }

  /**
   * Normalizes a file entity ID to a File entity with access check.
   */
  private function normalizeFileId(int $fid, AccountInterface $account): FileInterface {
    if ($fid <= 0) {
      throw FileInputException::invalidInput('File ID must be a positive integer.');
    }
    $file = $this->entityTypeManager->getStorage('file')->load($fid);
    if (!$file instanceof FileInterface) {
      throw FileInputException::notFound(
        $this->t('File not found for the given file ID.')
      );
    }
    return $this->validateFileEntity($file, $account);
  }

  /**
   * Normalizes a stream wrapper URI to a File entity with access check.
   */
  private function normalizeUri(string $uri, AccountInterface $account): FileInterface {
    $uri = $this->streamWrapperManager->normalizeUri($uri);
    if (!$this->streamWrapperManager->isValidUri($uri)) {
      throw FileInputException::invalidInput('Invalid file URI: scheme not allowed or malformed.');
    }

    // Asked through the stream wrapper: realpath() is FALSE for wrappers
    // without a local path, such as remote storage.
    $file = is_file($uri) ? $this->fileRepository->loadByUri($uri) : NULL;
    if ($file instanceof FileInterface) {
      return $this->validateFileEntity($file, $account);
    }

    // Access is checked on the file entity, so a file on disk without one is
    // refused. It gets the same reason as a missing file: a different one
    // would let a caller probe private:// for file names.
    throw FileInputException::notFound(
      $this->t('File not found at the given URI.')
    );
  }

  /**
   * Decodes a base64 data URI and saves it as a temporary file entity.
   *
   * Accepts the RFC 2397 data URI format used by AI providers to pass file
   * content inline: data:[<media type>][;<parameter>=<value>]*;base64,<data>
   * Parameters such as charset are accepted and ignored. The media type is
   * optional; a missing or malformed one becomes application/octet-stream.
   *
   * @param string $dataUri
   *   A data URI starting with "data:".
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account that will own the temporary file entity.
   *
   * @return \Drupal\file\FileInterface
   *   A temporary file entity containing the decoded content.
   *
   * @throws \Drupal\tool\FileInput\Exception\FileInputException
   *   If the data URI is malformed or the base64 payload cannot be decoded.
   */
  private function normalizeBase64DataUri(string $dataUri, AccountInterface $account): FileInterface {
    // The header runs up to the first comma; the payload follows it. RFC 2397
    // puts the base64 marker last among the header's segments.
    [$header, $encoded] = explode(',', substr($dataUri, 5), 2) + [1 => ''];
    $segments = explode(';', $header);
    if (count($segments) < 2 || strtolower(array_pop($segments)) !== 'base64' || $encoded === '') {
      throw FileInputException::invalidInput(
        'Invalid base64 data URI. Expected format: data:<media type>;base64,<data>.'
      );
    }

    $mime = $this->parseMediaType($segments[0]);

    // Reject oversized payloads before decoding: base64 decodes to at most
    // 3/4 of its encoded length, so the bound needs no decode and no
    // buffering of content that would be thrown away.
    if (strlen($encoded) * 3 / 4 > $this->maxBytes) {
      throw FileInputException::invalidInput(sprintf(
        'Base64 data URI exceeds the maximum size of %d bytes.',
        $this->maxBytes,
      ));
    }

    $decoded = base64_decode($encoded, TRUE);
    if ($decoded === FALSE) {
      throw FileInputException::invalidInput(
        $this->t('Base64 data URI contains invalid base64 payload.')
      );
    }

    // Derive a safe filename from the MIME type; falls back to "bin".
    $extension = $this->extensionFromMime($mime);
    $filename = 'file.' . $extension;
    // The destination hash includes the account: keying by content alone
    // would let a second account adopt (and re-own) the temporary file
    // entity of another user who posted the same content.
    $destination = 'temporary://tool_b64_' . substr(hash('sha256', $account->id() . ':' . $encoded), 0, 16) . '_' . $filename;

    try {
      $saved = $this->fileSystem->saveData($decoded, $destination, FileExists::Replace);
    }
    catch (\Exception $e) {
      // The filesystem error carries paths, which stay out of the reason the
      // caller reads.
      Error::logException($this->logger, $e);
      throw FileInputException::invalidInput($this->t('Could not save decoded file.'));
    }

    if ($saved === FALSE) {
      throw FileInputException::invalidInput('Could not save decoded file.');
    }

    // The stored MIME type follows the extension chosen above, not the
    // caller's claim: Drupal serves private and temporary files with it as
    // the Content-Type, so a ".bin" file must not keep "image/svg+xml".
    $stored_mime = $this->mimeTypeGuesser->guessMimeType($saved) ?? 'application/octet-stream';

    $file = $this->fileRepository->loadByUri($saved);
    if ($file instanceof FileInterface) {
      $file->setTemporary();
      $file->setOwnerId($account->id());
      $file->setMimeType($stored_mime);
      $file->save();
      return $file;
    }

    $file = $this->entityTypeManager->getStorage('file')->create([
      'uri' => $saved,
      'status' => 0,
      'uid' => $account->id(),
      'filename' => $filename,
      'filemime' => $stored_mime,
    ]);
    $file->save();
    return $file;
  }

  /**
   * Returns the media type of a data URI, or the default when it has none.
   *
   * The value only picks the file's extension; the stored MIME type follows
   * that extension. Anything that is not a bare type/subtype pair of RFC 6838
   * tokens falls back to the default.
   *
   * @param string $segment
   *   The first segment of the data URI header, before any parameter.
   *
   * @return string
   *   The lowercased media type, or "application/octet-stream".
   */
  private function parseMediaType(string $segment): string {
    $token = '[a-z0-9][a-z0-9!#$&^_.+-]{0,126}';
    if (preg_match('~^' . $token . '/' . $token . '$~i', $segment)) {
      return strtolower($segment);
    }
    return 'application/octet-stream';
  }

  /**
   * Returns a file extension for a given MIME type.
   *
   * Falls back to "bin" for unknown or missing types.
   *
   * @param string $mime
   *   A MIME type string (e.g. "image/png").
   *
   * @return string
   *   A file extension without a leading dot (e.g. "png").
   */
  private function extensionFromMime(string $mime): string {
    // Browser-executable types (html, svg, xml) are deliberately absent: they
    // fall back to "bin" so a consuming tool that later publishes the file
    // to a web-served directory does not create a stored XSS vector by
    // accident. XML counts because a browser runs the scripts in XHTML
    // served as XML. A tool that genuinely needs those extensions owns that
    // decision — and the revalidation — itself.
    $map = [
      'text/plain' => 'txt',
      'text/csv' => 'csv',
      'application/json' => 'json',
      'application/pdf' => 'pdf',
      'application/zip' => 'zip',
      'application/octet-stream' => 'bin',
      'image/jpeg' => 'jpg',
      'image/png' => 'png',
      'image/gif' => 'gif',
      'image/webp' => 'webp',
      'audio/mpeg' => 'mp3',
      'audio/wav' => 'wav',
      'video/mp4' => 'mp4',
    ];
    return $map[$mime] ?? 'bin';
  }

}
