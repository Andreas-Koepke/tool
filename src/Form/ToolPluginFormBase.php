<?php

namespace Drupal\tool\Form;

use Drupal\Core\Plugin\PluginFormBase;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\tool\Tool\ToolInterface;

/**
 * Base class for tool plugin forms.
 */
abstract class ToolPluginFormBase extends PluginFormBase {
  use StringTranslationTrait;

  /**
   * The plugin this form is for.
   *
   * @var \Drupal\tool\Tool\ToolInterface
   */
  protected $plugin;

  /**
   * The plugin configuration.
   *
   * @var array
   */
  protected array $configuration = [];

  /**
   * Gets the plugin this form is for.
   *
   * After the execute form submits, this is the instance the runner
   * executed, which carries the result of that submission.
   *
   * @return \Drupal\tool\Tool\ToolInterface
   *   The plugin.
   */
  public function getPlugin(): ToolInterface {
    return $this->plugin;
  }

}
