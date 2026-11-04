<?php

declare(strict_types=1);

namespace Drupal\tool_views\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\views\Views;
use Drupal\Core\Render\RendererInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the Views execute tool.
 */
#[Tool(
  id: 'views_execute',
  label: new TranslatableMarkup('Views Execute'),
  description: new TranslatableMarkup('Execute a View and return the results.'),
  operation: ToolOperation::Trigger,
  input_definitions: [
    'view_name' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('View Name'),
      description: new TranslatableMarkup('The machine name of the View to execute.')
    ),
    'display_id' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Display ID'),
      description: new TranslatableMarkup('The display ID of the View to execute.'),
      default_value: 'default',
    ),
    'arguments' => new InputDefinition(
      data_type: 'map',
      label: new TranslatableMarkup('Arguments'),
      description: new TranslatableMarkup('An array of arguments to pass to the View.'),
      required: FALSE,
      default_value: [],
    ),
  ],
  output_definitions: [
    'results' => new ContextDefinition(
      data_type: 'map',
      label: new TranslatableMarkup('Rendered Output'),
      description: new TranslatableMarkup('The rendered output of the View execution (HTML, JSON, etc.).')
    ),
  ],
)]
class ViewsExecute extends ToolBase {
  /**
   * The renderer service.
   */
  protected RendererInterface $renderer;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->renderer = $container->get('renderer');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $view_name = $values['view_name'] ?? '';
    $display_id = $values['display_id'] ?? 'default';
    $arguments = $values['arguments'] ?? [];

    /** @var \Drupal\views\ViewExecutable|null $view */
    $view = Views::getView($view_name);
    if (!$view) {
      return ExecutableResult::failure(new TranslatableMarkup('View %name not found.', ['%name' => $view_name]));
    }
    if (!$view->setDisplay($display_id)) {
      return ExecutableResult::failure(new TranslatableMarkup('Display %display not found on view %name.', [
        '%display' => $display_id,
        '%name' => $view_name,
      ]));
    }
    // Set arguments if provided.
    if (!empty($arguments) && is_array($arguments)) {
      $view->setArguments($arguments);
    }

    // Execute and render the view.
    $view->execute();
    $rendered_output = $view->render();

    // If the output is a render array, render it to a string.
    if (is_array($rendered_output)) {
      $rendered_output = $this->renderer->renderRoot($rendered_output);
    }

    // Ensure output is always a non-empty string.
    $output_string = (string) $rendered_output;
    if ($output_string === '') {
      $output_string = '[No output returned by view]';
    }

    return ExecutableResult::success(
      new TranslatableMarkup('View %name executed successfully.', ['%name' => $view_name]),
      ['results' => ['output' => $output_string]]
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $view_name = $values['view_name'] ?? '';
    $display_id = $values['display_id'] ?? 'default';
    $view = Views::getView($view_name);
    if (!$view) {
      $result = AccessResult::forbidden('View not found');
      return $return_as_object ? $result : $result->isAllowed();
    }
    if (!$view->setDisplay($display_id)) {
      $result = AccessResult::forbidden('Display not found');
      return $return_as_object ? $result : $result->isAllowed();
    }
    // Use the display plugin's access check.
    $access = $view->display_handler->access($account);
    if (!$access instanceof AccessResultInterface) {
      $access = $access ? AccessResult::allowed() : AccessResult::forbidden('Non-standard access result');
    }
    return $return_as_object ? $access : $access->isAllowed();
  }

}
