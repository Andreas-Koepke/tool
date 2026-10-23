<?php

namespace Drupal\tool\Form;

use Drupal\Core\Plugin\PluginFormBase;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\Core\TypedData\ListDataDefinitionInterface;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\tool\TypedData\EffectiveDataDefinition;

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
   * Builds the definition a form widget is picked and filled from.
   *
   * The effective definition rebuilds a declared list with untyped items, and
   * validation reads the declared item definition instead. A widget has only
   * the definition it is given, so the declared item definitions are put
   * back here, for lists at any depth (#3583122). Each item is optional: the
   * list widget always offers one more slot, and drops it when left empty.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The declared input definition.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface
   *   The effective definition, with the declared list items.
   */
  protected static function createFormDefinition(DataDefinitionInterface $definition): DataDefinitionInterface {
    $effective = EffectiveDataDefinition::createFrom($definition);
    self::restoreListItems($definition, $effective);
    return $effective;
  }

  /**
   * Puts the declared list item definitions back on an effective definition.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $declared
   *   The declared definition.
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $effective
   *   The effective definition built from it.
   */
  private static function restoreListItems(DataDefinitionInterface $declared, DataDefinitionInterface $effective): void {
    if ($declared instanceof ListDataDefinitionInterface && $effective instanceof ListDataDefinition) {
      $item = static::createFormDefinition($declared->getItemDefinition());
      assert($item instanceof DataDefinition);
      $item->setRequired(FALSE);
      $effective->setItemDefinition($item);
    }
    elseif ($declared instanceof MapDataDefinition && $effective instanceof MapDataDefinition) {
      foreach ($declared->getPropertyDefinitions() as $name => $property) {
        self::restoreListItems($property, $effective->getPropertyDefinition($name));
      }
    }
  }

}
