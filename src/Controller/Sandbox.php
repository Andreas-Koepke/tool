<?php

declare(strict_types=1);

namespace Drupal\tool\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\SubformState;
use Drupal\tool\Tool\ToolManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Returns responses for Tool routes.
 */
final class Sandbox extends ControllerBase {

  /**
   * The controller constructor.
   */
  public function __construct(
    private readonly  ToolManager $toolPluginManager,
    protected readonly ClassResolverInterface $classResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('plugin.manager.tool'),
      $container->get('class_resolver'),
    );
  }

  /**
   * Builds the response.
   */
  public function __invoke() {
    $build = [];

    $tools = $this->toolPluginManager->getDefinitions();

//
//    $send_email_tool = \Drupal::service('plugin.manager.tool')->createInstance('config_tool:override_send_email', ['subject' => 'Config subject']);
////    $send_email_tool->setContextValue('subject', 'Context Subject');
//    $send_email_tool->setContextValue('message', 'Context Body');
//    $send_email_tool->execute();

    foreach($tools as $id => $tool) {
      $pluginInstance = $this->toolPluginManager->createInstance($id);
      $build['tool'][$id] = [
        '#type' => 'details',
        '#title' => $this->t('@tool (@id)', ['@tool' => $tool['label'], '@id' => $id]),
        '#open' => TRUE,
      ];
      // Create a 2 column table to show description, required, multiple, etc.
      $build['tool'][$id]['description'] = [
        '#type' => 'text',
        '#markup' => $tool['description'],
      ];


      $build['tool'][$id]['argument_definitions'] = [
        '#type' => 'details',
        '#title' => 'Argument Definitions',
        '#open' => TRUE,
      ];

      foreach  ($tool['argument_definitions'] as $key => $argument_definition) {
        $build['tool'][$id]['argument_definitions'][$key] = [
          '#type' => 'details',
          '#title' => $this->t('@label (@id)', ['@label' => $argument_definition->getLabel(), '@id' => $key]),
          '#open' => TRUE,
        ];
        $build['tool'][$id]['argument_definitions'][$key]['table'] = [
          '#type' => 'table',
          '#rows' => [
            ['Key: ', $key],
            ['Label: ', $argument_definition->getLabel()],
            ['Type: ', $argument_definition->getDataType()],
            ['Description: ', $argument_definition->getDescription()],
            ['Required: ', $argument_definition->isRequired()],
            ['Multiple: ', $argument_definition->isMultiple()],
            ['Locked: ', $argument_definition->isLocked()],
            ['Default: ', $argument_definition->getDefaultValue()],
          ]
        ];
      }
      $build['tool'][$id]['context_definitions'] = [
        '#type' => 'details',
        '#title' => 'Context Definitions',
        '#open' => TRUE,
      ];

      foreach  ($tool['context_definitions'] as $key => $context_definition) {
        $build['tool'][$id]['context_definitions'][$key] = [
          '#type' => 'details',
          '#title' => $this->t('@label (@id)', ['@label' => $context_definition->getLabel(), '@id' => $key]),
          '#open' => TRUE,
        ];
        $build['tool'][$id]['context_definitions'][$key]['table'] = [
          '#type' => 'table',
          '#rows' => [
            ['Key: ', $key],
            ['Label: ', $context_definition->getLabel()],
            ['Type: ', $context_definition->getDataType()],
            ['Description: ', $context_definition->getDescription()],
            ['Required: ', $context_definition->isRequired()],
            ['Multiple: ', $context_definition->isMultiple()],
            ['Default: ', $argument_definition->getDefaultValue()],
          ]
        ];
      }


      $build['tool'][$id]['config_schema'] = [
        '#type' => 'details',
        '#title' => 'Config Schema',
        '#open' => TRUE,
      ];
//      $build['tool'][$id]['config_schema']['content'] = [
//        '#type' => 'markup',
//        '#markup' => '<pre>'. print_r($pluginInstance->getConfigurationSchema(), TRUE) . '</pre>',
//      ];
      $build['tool'][$id]['form'] = [
        '#type' => 'details',
        '#title' => 'Form',
        '#open' => TRUE,
      ];
//      $build['tool'][$id]['execute_form']['form'] = [];
//      $subform_state = SubformState::createForSubform($build['tool'][$id]['execute_form']['form'], $build['tool'][$id]['execute_form'], new FormState());
//
//      $execute_form = [
//        '#type' => 'details',
//        '#title' => 'Execute Form',
//        '#open' => FALSE,
//      ];
//      $class_name = $pluginInstance->getFormClass('execute');
//      $execute_form['form']['#plugin_form'] = $this->classResolver->getInstanceFromDefinition($class_name);
//      $execute_form['form']['#plugin_form']->setPlugin($pluginInstance);
//      $execute_form['form'] += $execute_form['form']['#plugin_form']->buildConfigurationForm($execute_form['form'], $subform_state);
//      $build['tool'][$id]['execute_form'] = $execute_form;
//
//      $configure_form = [
//        '#type' => 'details',
//        '#title' => 'Configure Form',
//        '#open' => FALSE,
//      ];
//      $class_name = $pluginInstance->getFormClass('configure');
//      $configure_form['form']['#plugin_form'] = $this->classResolver->getInstanceFromDefinition($class_name);
//      $configure_form['form']['#plugin_form']->setPlugin($pluginInstance);
//      $configure_form['form'] += $configure_form['form']['#plugin_form']->buildConfigurationForm($configure_form['form'], $subform_state);
//      $build['tool'][$id]['configure_form'] = $configure_form;
//
//      $define_form = [
//        '#type' => 'details',
//        '#title' => 'Define Form',
//        '#open' => TRUE,
//      ];
//      $class_name = $pluginInstance->getFormClass('define');
//      $define_form['form']['#plugin_form'] = $this->classResolver->getInstanceFromDefinition($class_name);
//      $define_form['form']['#plugin_form']->setPlugin($pluginInstance);
//      $define_form['form'] += $define_form['form']['#plugin_form']->buildConfigurationForm($define_form['form'], $subform_state);
//      $build['tool'][$id]['define_form'] = $define_form;



      $build['tool'][$id]['form']['display'] = [];

      $subform_state = SubformState::createForSubform($build['tool'][$id]['form']['display'], $build['tool'][$id]['form'], new FormState());
      $build['tool'][$id]['form']['display'] = $pluginInstance->buildConfigurationForm( $build['tool'][$id]['form']['display'], $subform_state);

    }

//    return new JsonResponse($tools);

//    $build['content'] = [
//      '#type' => 'item',
//      '#markup' => $this->t('It works!'),
//    ];
//
    return $build;
  }

}
