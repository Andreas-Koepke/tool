<?php

declare(strict_types=1);

namespace Drupal\tool_content_translation\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\content_translation\ContentTranslationManagerInterface;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;

use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the entity translation get tool.
 */
#[Tool(
  id: 'entity_translation_get',
  label: new TranslatableMarkup('Entity Translation Get'),
  description: new TranslatableMarkup('Load or create a translated version of an entity for a specific language.'),
  input_definitions: [
    'entity' => new InputDefinition(
      data_type: 'entity',
      label: new TranslatableMarkup("Entity"),
      required: TRUE,
      description: new TranslatableMarkup("The entity to get the translation for."),
    ),
    'langcode' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Language Code"),
      required: TRUE,
      description: new TranslatableMarkup("The language code for the translation (e.g., 'es', 'fr', 'de')."),
    ),
  ],
  output_definitions: [
    'translated_entity' => new ContextDefinition(
      data_type: 'entity',
      label: new TranslatableMarkup("Translated Entity"),
      description: new TranslatableMarkup("The entity in the requested language.")
    ),
  ],
)]
class EntityTranslationGet extends ToolBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs an EntityTranslationGet object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   * @param \Drupal\content_translation\ContentTranslationManagerInterface $contentTranslationManager
   *   The content translation manager.
   */
  public function __construct(
    array $configuration,
          $plugin_id,
          $plugin_definition,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected LanguageManagerInterface $languageManager,
    protected ContentTranslationManagerInterface $contentTranslationManager
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
      $container->get('language_manager'),
      $container->get('content_translation.manager')
    );
  }

  /**
   * Executes the entity translation tool.
   *
   * @param array $values
   *   The input values containing 'entity' and 'langcode'.
   *
   * @return ExecutableResult
   */
  protected function doExecute(array $values): ExecutableResult {
    ['entity' => $entity, 'langcode' => $langcode] = $values;

    // Validate that the entity is a content entity.
    if (!($entity instanceof ContentEntityInterface)) {
      return ExecutableResult::failure($this->t('The provided entity must be a content entity.'));
    }

    // Validate that the language code exists.
    $language = $this->languageManager->getLanguage($langcode);
    if (!$language) {
      return ExecutableResult::failure($this->t('Invalid language code "@langcode".', ['@langcode' => $langcode]));
    }

    // Check if the entity type supports translation.
    if (!$this->contentTranslationManager->isEnabled($entity->getEntityTypeId(), $entity->bundle())) {
      return ExecutableResult::failure($this->t('Translation is not enabled for @type @bundle entities.', [
        '@type' => $entity->getEntityTypeId(),
        '@bundle' => $entity->bundle(),
      ]));
    }

    try {
      // Check if translation already exists.
      if ($entity->hasTranslation($langcode)) {
        $translated_entity = $entity->getTranslation($langcode);
        return ExecutableResult::success($this->t('Successfully loaded existing @langcode translation of @type entity @id.', [
          '@langcode' => $langcode,
          '@type' => $entity->getEntityTypeId(),
          '@id' => $entity->id(),
        ]), ['translated_entity' => $translated_entity]);
      }

      // Create a new translation.
      $translated_entity = $entity->addTranslation($langcode, $entity->toArray());

      // Save the entity to persist the new translation.
      $translated_entity->save();

      return ExecutableResult::success($this->t('Successfully created and loaded new @langcode translation of @type entity @id.', [
        '@langcode' => $langcode,
        '@type' => $entity->getEntityTypeId(),
        '@id' => $entity->id(),
      ]), ['translated_entity' => $translated_entity]);

    } catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error processing translation for @type entity @id: @message', [
        '@type' => $entity->getEntityTypeId(),
        '@id' => $entity->id(),
        '@message' => $e->getMessage(),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface {
    $account = $account ?? \Drupal::currentUser();

    $entity = $values['entity'] ?? NULL;
    $langcode = $values['langcode'] ?? NULL;

    if (!$entity || !($entity instanceof ContentEntityInterface) || !$langcode) {
      return $return_as_object ? AccessResult::forbidden() : FALSE;
    }

    // Check if user can view the entity.
    $view_access = $entity->access('view', $account, TRUE);
    if (!$view_access->isAllowed()) {
      return $return_as_object ? $view_access : FALSE;
    }

    // Check if user can update the entity (needed for creating translations).
    $update_access = $entity->access('update', $account, TRUE);
    if (!$update_access->isAllowed()) {
      return $return_as_object ? $update_access : FALSE;
    }

    // Check translation permissions.
    $entity_type_id = $entity->getEntityTypeId();
    $translation_permission = "translate $entity_type_id entities";

    if ($account->hasPermission($translation_permission) || $account->hasPermission('administer content translation')) {
      return $return_as_object ? AccessResult::allowed() : TRUE;
    }

    return $return_as_object ? AccessResult::forbidden() : FALSE;
  }

}
