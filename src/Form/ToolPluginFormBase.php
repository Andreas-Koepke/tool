<?php

namespace Drupal\tool\Form;

use Drupal\Core\Plugin\PluginFormBase;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Base class for tool plugin forms.
 */
abstract class ToolPluginFormBase extends PluginFormBase {
  use StringTranslationTrait;

  /**
   * The plugin configuration.
   *
   * @var array
   */
  protected array $configuration = [];

}
