<?php

declare(strict_types=1);

namespace Drupal\tool\Form;

use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Plugin\PluginFormFactoryInterface;
use Drupal\tool\Entity\Tool;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Tool form.
 */
final class ToolForm extends EntityForm {

  /**
   * @param \Drupal\Core\Plugin\PluginFormFactoryInterface $pluginFormFactory
   * The plugin form factory service.
   */
  public function __construct(
    protected PluginFormFactoryInterface $pluginFormFactory) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('plugin_form.factory'),
    );
  }
  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {

    $form = parent::form($form, $form_state);

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#maxlength' => 255,
      '#default_value' => $this->entity->label(),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $this->entity->id(),
      '#machine_name' => [
        'exists' => [Tool::class, 'load'],
      ],
      '#disabled' => !$this->entity->isNew(),
    ];

    $form['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      '#default_value' => $this->entity->status(),
    ];

    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Description'),
      '#required' => TRUE,
      '#default_value' => $this->entity->description,
    ];

    // Load all tool plugins.
    $tool_manager = \Drupal::service('plugin.manager.tool');

    $options = [];
    foreach ($tool_manager->getDefinitions() as $tool) {
      $options[$tool['id']] = $tool['label'] . ' (' . $tool['id'] . ')';
    }

    $base_tool = $this->entity->getBaseToolId();
    $wrapper_id = 'base-tool-settings-wrapper';

    if ($this->entity->isNew()) {
      $form['base_tool'] = [
        '#type' => 'select',
        '#title' => $this->t('Tool'),
        '#options' => $options,
        '#default_value' => $base_tool,
        '#required' => TRUE,
        '#description' => $this->t('Select the tool to be preconfigured.'),
        '#empty_value' => '',
        '#empty_option' => $this->t('- Select a tool -'),
        '#ajax' => [
          'callback' => [static::class, 'setBaseToolAjax'],
          'wrapper' => $wrapper_id,
          'trigger_as' =>
            ['name' => 'base_tool_save'],
        ],
      ];

      $form['base_tool_save'] = [
        '#type' => 'submit',
        '#value' => $this->t('Update tool'),
        '#name' => 'base_tool_save',
        '#submit' => ['::setBaseTool'],
        '#limit_validation_errors' => [['base_tool']],
        '#attributes' => [
          'class' => ['js-hide'],
        ],
        '#ajax' => [
          'callback' => [static::class, 'setBaseToolAjax'],
          'wrapper' => $wrapper_id,
          'effect' => 'fade',
        ],
      ];
    }
    else {
      $form['base_tool'] = [
        '#type' => 'value',
        '#value' => $base_tool,
      ];
    }

    if ($base_tool) {
      $form['settings'] = $this->getPluginForm();
      $form['settings'] += $form['settings']['#plugin_form']->buildConfigurationForm($form['settings'], SubformState::createForSubform($form['settings'], $form, $form_state));
    }
    $form['settings']['#type'] = 'container';
    $form['settings']['#attributes']['id'] = $wrapper_id;
    return $form;
  }

  public function getPluginForm() {
    $element = [
      '#type' => 'container',
      '#tree' => TRUE,
    ];
    $element['#plugin_form'] = $this->pluginFormFactory->createInstance($this->entity->getPluginInstance(), 'define');
    $element['#plugin_form']->setPlugin($this->entity->getPluginInstance());
    $element['#plugin_form']->setConfiguration($this->entity->settings);
    return $element;
  }
  /**
   * Ajax callback for updating the base tool settings.
   */
  public static function setBaseToolAjax(array $form, FormStateInterface $form_state): array {
    return $form['settings'];
  }
  /**
   * Set the base tool for the preconfigured tool.
   */
  public function setBaseTool(array &$form, FormStateInterface $form_state): void {
    $form_state->setRebuild();
    $base_tool = $form_state->getValue('base_tool');
    if ($base_tool) {
      $this->entity->setBaseToolId($base_tool);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    // todo fix conflicts with entity data type widget.
//    parent::validateForm($form, $form_state);
//    if (!empty($form['settings']['#plugin_form'])) {
//      $form['settings']['#plugin_form']->validateConfigurationForm($form['settings'], SubformState::createForSubform($form['settings'], $form, $form_state));
//    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    parent::submitForm($form, $form_state); // TODO: Change the autogenerated stub
    if (!empty($form['settings']['#plugin_form'])) {
      $form['settings']['#plugin_form']->submitConfigurationForm($form['settings'], SubformState::createForSubform($form['settings'], $form, $form_state));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $message_args = ['%label' => $this->entity->label()];
    $this->messenger()->addStatus(
      match($result) {
        \SAVED_NEW => $this->t('Created new example %label.', $message_args),
        \SAVED_UPDATED => $this->t('Updated example %label.', $message_args),
      }
    );
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));
    return $result;
  }

}
