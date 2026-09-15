<?php

declare(strict_types=1);

namespace Drupal\tool\FileInput;

use Drupal\Core\Session\AccountInterface;
use Drupal\file\FileInterface;

/**
 * Normalizes and validates file inputs for tools.
 *
 * Accepts local and inline file representations only: file entity IDs,
 * Drupal stream wrapper URIs, and base64 data URIs. Tool API core never
 * performs network fetches — retrieving a remote URL is a tool of its own
 * (see the Tool Belt download tool), where scheme and host restrictions
 * can be enforced.
 */
interface FileInputNormalizerInterface {

  /**
   * Normalizes file input to a File entity with access checked.
   *
   * @param int|string|\Drupal\file\FileInterface $input
   *   File entity ID (int), stream wrapper URI (string, e.g. public://…),
   *   base64 data URI (string, RFC 2397), or File entity.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account to check access for.
   *
   * @return \Drupal\file\FileInterface
   *   The file entity. Access has been verified for the given account.
   *
   * @throws \Drupal\tool\FileInput\Exception\FileInputException
   *   When the input is invalid, file is not found, or access is denied.
   */
  public function normalize(mixed $input, AccountInterface $account): FileInterface;

}
