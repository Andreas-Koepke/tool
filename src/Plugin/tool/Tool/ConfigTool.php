<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\Tool;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Entity\Tool as ToolEntity;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\ExecutableResult;

/**
 * Plugin implementation of the tool.
 */
#[Tool(
  id: 'config_tool',
  label: new TranslatableMarkup('Tool'),
  description: new TranslatableMarkup('Tools defined in configuration'),
  deriver: 'Drupal\tool\Plugin\tool\Tool\Deriver\ConfigToolDeriver',
)]
class ConfigTool extends ToolBase {

  protected ?ToolEntity $entity = NULL;

  protected function doExecute(array $values): ExecutableResult {
    $entity =  $this->getConfigEntity();
    $plugin = $entity->getPluginInstance();
    foreach ($values as $name => $value) {
      $plugin->setContextValue($name, $value);
    }
    $plugin->execute();
    return $plugin->getResult();
  }

  protected function getConfigEntity() {
    if (!$this->entity) {
      $this->entity = ToolEntity::load($this->getDerivativeId());
    }
    return $this->entity;
  }
}
