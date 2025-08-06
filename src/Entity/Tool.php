<?php

declare(strict_types=1);

namespace Drupal\tool\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Form\ToolForm;
use Drupal\tool\Entity\ToolInterface;
use Drupal\tool\ToolListBuilder;

/**
 * Defines the tool entity type.
 */
#[ConfigEntityType(
  id: 'tool',
  label: new TranslatableMarkup('Tool'),
  label_collection: new TranslatableMarkup('Tools'),
  label_singular: new TranslatableMarkup('tool'),
  label_plural: new TranslatableMarkup('tools'),
  config_prefix: 'tool',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'uuid' => 'uuid',
  ],
  handlers: [
    'list_builder' => ToolListBuilder::class,
    'form' => [
      'add' => ToolForm::class,
      'edit' => ToolForm::class,
      'delete' => EntityDeleteForm::class,
    ],
  ],
  links: [
    'collection' => '/admin/structure/tool',
    'add-form' => '/admin/structure/tool/add',
    'edit-form' => '/admin/structure/tool/{tool}',
    'delete-form' => '/admin/structure/tool/{tool}/delete',
  ],
  admin_permission: 'administer tool',
  label_count: [
    'singular' => '@count tool',
    'plural' => '@count tools',
  ],
  config_export: [
    'id',
    'label',
    'description',
    'base_tool',
    'settings',
  ],
)]
final class Tool extends ConfigEntityBase implements ToolInterface {


  /**
   * The example ID.
   */
  protected string $id;

  /**
   * The example label.
   */
  protected string $label;

  /**
   * The example description.
   */
  protected string $description = '';

  /**
   * The settings for the preconfigured tool.
   *
   * This is an associative array where keys are setting names and values are
   * the corresponding setting values.
   */
  protected array $settings = [];

  /**
   * The plugin instance.
   */
  protected ?object $pluginInstance = NULL;

  /**
   * The tool ID this preconfigured tool is based on.
   */
  protected string $base_tool;
  public function __construct(array $values, $entity_type) {
    if (empty($values['description'])) {
      $values['description'] = '';
    }
    if (empty($values['settings'])) {
      $values['settings'] = [];
    }

    parent::__construct($values, $entity_type);
  }
  /**
   * Gets the tool ID.
   *
   * @return string
   *   The tool ID.
   */
  public function getBaseToolId(): string {
    return isset($this->base_tool) ? $this->base_tool : '';
  }

  public function setBaseToolId(string $base_tool): self {
    $this->base_tool = $base_tool;
    if ($this->getPluginInstance()->getPluginId() !== $base_tool) {
      $this->pluginInstance = NULL; // Reset the plugin instance if the ID changes.
    }
    return $this;
  }

  public function getPluginInstance(): ?object {
    $base_tool_id = $this->getBaseToolId();
    if ($base_tool_id && !$this->pluginInstance) {
      $tool_manager = \Drupal::service('plugin.manager.tool');
      $this->pluginInstance = $tool_manager->createInstance($base_tool_id);
    }
    return $this->pluginInstance;
  }

  public function getSettings() {
    return $this->settings;
  }

  public function getSetting(string $name) {
    return $this->settings[$name] ?? NULL;
  }

  public function getDescription() {
    return $this->description;
  }

  public function setDescription($description): self {
    $this->description = $description;
    return $this;
  }

}
