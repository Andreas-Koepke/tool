<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\Tool;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ArgumentDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolBase;

/**
 * Plugin implementation of the tool.
 */
#[Tool(
  id: 'config_tool',
  label: new TranslatableMarkup('Tool'),
  description: new TranslatableMarkup('Tools defined in configuration'),
  deriver: 'Drupal\tool\Plugin\tool\Tool\Deriver\ConfigToolDeriver',
)]
final class ConfigTool extends ToolBase {

  protected function doExecute($bar) {

  }

}
