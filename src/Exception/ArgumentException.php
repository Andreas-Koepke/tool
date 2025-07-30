<?php

namespace Drupal\tool\Exception;

use Drupal\Component\Plugin\Exception\ExceptionInterface;

/**
 * An exception class to be thrown for context plugin exceptions.
 */
class ArgumentException extends \Exception implements ExceptionInterface {}
