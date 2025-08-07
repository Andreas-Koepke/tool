<?php

namespace Drupal\tool\Form;

use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\TypedData\TypedDataTrait;
use Drupal\tool\InputDefinitionModifier\InputDefinitionModifierManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class DefineToolPluginForm extends ToolPluginFormBase implements ContainerInjectionInterface, ConfigurableInterface {

  use TypedDataTrait;
  use DependencySerializationTrait;

  /**
   * The TypedDataSchemaWidget manager.
   *
   * @return \Drupal\tool\TypedData\SchemaWidget\TypedDataSchemaWidgetPluginManager
   *   The TypedDataSchemaWidget manager.
   */
  public function __construct(
    protected InputDefinitionModifierManagerInterface $inputDefinitionModifierManager,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('plugin.manager.input_definition_modifier'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $complete_form_state = $form_state instanceof SubformStateInterface ? $form_state->getCompleteFormState() : $form_state;
    $values = NestedArray::mergeDeep($this->getConfiguration(), $complete_form_state->getValue('configuration', []));
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      $form[$name] = [
        '#type' => 'details',
        '#title' => $definition->getLabel(),
        '#open' => TRUE,
        '#description' => $definition->getDescription(),
        '#tree' => TRUE,
      ];
      $definitions = $this->inputDefinitionModifierManager->getDefinitions();
      $options = [];
      foreach($definitions as $modifier_definition) {
        $options[$modifier_definition['id']] = $modifier_definition['label'];
      }
      $wrapper_id = "input_definition_modifier_{$name}";
      $modifer_id = NestedArray::getValue($values, [$name, 'modifier', 'plugin_id']);

      $form[$name]['modifier'] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Modify context definition'),
      ];

      $form[$name]['modifier']['plugin_id'] = [
        '#type' => 'select',
        '#title' => $this->t('Modifier'),
        '#options' => $options,
        '#default_value' => $modifer_id,
        '#empty_option' => $this->t('- Select -'),
        '#empty_value' => '',
        '#required' => TRUE,
        '#ajax' => [
          'callback' => [static::class, 'setModifierAjax'],
          'wrapper' => $wrapper_id,
          'trigger_as' => [
            'name' => "modifier_submit__{$name}",
          ],
        ],
      ];

      $form[$name]['modifier']['submit'] = [
        '#type' => 'submit',
        '#value' => $this->t('Apply Modifier'),
        '#name' => "modifier_submit__{$name}",
        '#submit' => [[static::class, 'setModifier']],
        '#ajax' => [
          'callback' => [static::class, 'setModifierAjax'],
          'wrapper' => $wrapper_id,
        ],
        '#attributes' => [
          'class' => ['js-hide'],
        ],
        '#limit_validation_errors' => [
          [$name, 'modifier', 'plugin_id'],
        ],
      ];

      $form[$name]['modifier']['configuration'] = [
        '#type' => 'container',
        '#attributes' => ['id' => $wrapper_id],
      ];

      // Load modifier settings if a modifier is selected.
      // If the form is being rebuilt, we need to check if the modifier select has a value.
      if ($modifer_id) {
        // @var \Drupal\tool\InputDefinitionModifier\InputDefinitionModifierInterface $modifier_plugin
        $modifier_plugin = $this->inputDefinitionModifierManager->createInstance($modifer_id, [], $this->plugin, $name);
        $settings = NestedArray::getValue($values, [$name, 'modifier', 'configuration']) ?? [];
        $modifier_plugin->setConfiguration($settings);
        $subform_state = SubformState::createForSubform($form[$name]['modifier']['configuration'], $form, $form_state);
        $form[$name]['modifier']['configuration'] += $modifier_plugin->buildConfigurationForm($form[$name]['modifier']['configuration'], $subform_state);
      }
    }
    return $form;
  }

  /**
   * Ajax callback to set the modifier.
   *
   * This method is called when the modifier select element is changed.
   *
   * @param array $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   The modified form element for the modifier settings.
   */
  public static function setModifier(array &$form, FormStateInterface $form_state) {
    $form_state->setRebuild();
  }

  /**
   * Ajax callback to get the modifier settings.
   *
   * This method is called when the modifier submit button is clicked.
   *
   * @param array $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *
   * @return array
   *   The modified form element for the modifier settings.
   */
  public static function setModifierAjax(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    // Remove last 2 items from #array_parents array.
    $parents = array_slice($triggering_element['#array_parents'],0, -2);
    $parents[] = 'modifier';
    $parents[] = 'configuration';
    return NestedArray::getValue($form, $parents);
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      if (isset($form[$name]['modifier']['plugin_id']['#value']) && !empty($form[$name]['modifier']['plugin_id']['#value']) && isset($form[$name]['modifier']['configuration'])) {
        $modifier_plugin = $this->inputDefinitionModifierManager->createInstance($form[$name]['modifier']['plugin_id']['#value'], [], $this->plugin, $name);
        $subform_state = SubformState::createForSubform($form[$name]['modifier']['configuration'], $form, $form_state);
        $modifier_plugin->validateConfigurationForm($form[$name]['modifier']['configuration'], $subform_state);
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      if (isset($form[$name]['modifier']['plugin_id']['#value']) && !empty($form[$name]['modifier']['plugin_id']['#value']) && isset($form[$name]['modifier']['configuration'])) {
        $modifier_plugin = $this->inputDefinitionModifierManager->createInstance($form[$name]['modifier']['plugin_id']['#value'], [], $this->plugin, $name);
        $subform_state = SubformState::createForSubform($form[$name]['modifier']['configuration'], $form, $form_state);
        $modifier_plugin->submitConfigurationForm($form[$name]['modifier']['configuration'], $subform_state);
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getConfiguration() {
    return $this->configuration + $this->defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function setConfiguration(array $configuration) {
    $this->configuration = $configuration;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [];
  }

}
