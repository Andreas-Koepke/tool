<?php

namespace Drupal\tool\Form;

use Drupal\Core\Plugin\PluginFormBase;
use Drupal\Core\StringTranslation\StringTranslationTrait;

abstract class ToolPluginFormBase extends PluginFormBase {
  use StringTranslationTrait;

  protected array $configuration = [];
}
