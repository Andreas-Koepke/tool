<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Plugin\AiFunctionCall;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\FunctionCall;
use Drupal\tool\Tool\ToolOperation;

/**
 * Discovers Tool plugins relevant to a task.
 */
#[FunctionCall(
  id: 'tool:discovery',
  function_name: 'tool_discovery',
  name: 'Discover tools',
  description: 'Search the available Tool API tools. Use this before planning or executing a tool. Matching is plain substring matching against each tool ID, label, and description, so prefer short word stems ("transform" also matches "transformation") and retry with broader or alternative terms when a search returns no results.',
  group: 'tool',
  context_definitions: [
    'keywords' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Keywords'),
      description: new TranslatableMarkup('Space-separated terms describing the capability you need. Short word stems match best.'),
      required: TRUE,
    ),
    'match' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Match mode'),
      description: new TranslatableMarkup('Use "or" to match any keyword or "and" to match every keyword.'),
      required: FALSE,
      default_value: 'or',
    ),
    'operation' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Operation'),
      description: new TranslatableMarkup('Optional filter: explain, read, transform, trigger, or write.'),
      required: FALSE,
    ),
    'limit' => new ContextDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Limit'),
      description: new TranslatableMarkup('Maximum number of results, from 1 to 50.'),
      required: FALSE,
      default_value: 10,
    ),
  ],
)]
final class ToolDiscovery extends ToolFunctionCallBase {

  /**
   * {@inheritdoc}
   */
  public function execute() {
    $this->resetResponse();
    try {
      $this->response = $this->toolApi->discover(
        (string) $this->stringValue('keywords', ''),
        (string) $this->stringValue('match', 'or'),
        $this->stringValue('operation'),
        (int) $this->value('limit', 10),
      );
    }
    catch (\Exception $exception) {
      $this->response = [
        'success' => FALSE,
        'message' => $exception->getMessage(),
      ] + $this->responseSkeleton();
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function responseSkeleton(): array {
    return parent::responseSkeleton() + ['tools' => []];
  }

  /**
   * {@inheritdoc}
   */
  protected function getParameterSchema(): array {
    return [
      'type' => 'object',
      'properties' => [
        'keywords' => [
          'type' => 'string',
          'description' => 'Space-separated terms describing the capability you need. Matching is substring-based against tool IDs, labels, and descriptions, so short word stems match best ("transform" also matches "transformation").',
          'minLength' => 1,
        ],
        'match' => [
          'type' => 'string',
          'description' => 'Whether any or all keywords must match.',
          'enum' => ['or', 'and'],
          'default' => 'or',
        ],
        'operation' => [
          'type' => 'string',
          'description' => 'Optional operation filter.',
          'enum' => array_column(ToolOperation::cases(), 'value'),
        ],
        'limit' => [
          'type' => 'integer',
          'description' => 'Maximum number of results.',
          'minimum' => 1,
          'maximum' => 50,
          'default' => 10,
        ],
      ],
      'required' => ['keywords'],
      'additionalProperties' => FALSE,
    ];
  }

}
