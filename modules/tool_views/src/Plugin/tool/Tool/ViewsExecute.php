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
use Drupal\views\ViewExecutable;
use Drupal\views\Plugin\views\display\DisplayPluginBase;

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
      label: new TranslatableMarkup('Results'),
      description: new TranslatableMarkup('The results returned by the View execution.')
    ),
  ],
)]
class ViewsExecute extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $view_name = $values['view_name'] ?? '';
    $display_id = $values['display_id'] ?? 'default';
    $arguments = $values['arguments'] ?? [];

    // Load the view using the Views service.
    /** @var \Drupal\views\ViewExecutable|null $view */
    $view = Views::getView($view_name);
    if (!$view) {
      $this->result = ExecutableResult::failure(new TranslatableMarkup('View %name not found.', ['%name' => $view_name]));
      return $this->result;
    }
    if (!$view->setDisplay($display_id)) {
      $this->result = ExecutableResult::failure(new TranslatableMarkup('Display %display not found on view %name.', ['%display' => $display_id, '%name' => $view_name]));
      return $this->result;
    }
    // Set arguments if provided.
    if (!empty($arguments) && is_array($arguments)) {
      $view->setArguments($arguments);
    }
    // Execute the view.
    $view->execute();
    // Get the results (convert to associative array for output schema).
    $results = $view->result ?? [];
    $results_array = [];
    foreach ($results as $i => $row) {
      $results_array['row_' . $i] = (array) $row;
    }
    // Ensure results is never empty, to avoid JSON serialization as a list.
    if (empty($results_array)) {
      $results_array = ['empty' => []];
    }
    dpm($results_array, 'View Results');
    return ExecutableResult::success(
      new TranslatableMarkup('View %name executed successfully.', ['%name' => $view_name]),
      ['results' => $results_array]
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
      \Drupal::logger('tool_views')->warning('Access denied: View not found: @view', ['@view' => $view_name]);
      $result = AccessResult::forbidden('View not found');
      return $return_as_object ? $result : $result->isAllowed();
    }
    if (!$view->setDisplay($display_id)) {
      \Drupal::logger('tool_views')->warning('Access denied: Display not found: @display on view @view', ['@display' => $display_id, '@view' => $view_name]);
      $result = AccessResult::forbidden('Display not found');
      return $return_as_object ? $result : $result->isAllowed();
    }
    // Use the display plugin's access check.
    $access = $view->display_handler->access($account);
    if (!$access instanceof AccessResultInterface) {
      // Normalize: treat TRUE as allowed, FALSE as forbidden.
      $access = $access ? AccessResult::allowed() : AccessResult::forbidden('Non-standard access result');
    }
    return $return_as_object ? $access : $access->isAllowed();
  }
}
