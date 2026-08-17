<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\Plugin\AiFunctionCall;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\FunctionCall;
use Drupal\tool\TypedData\MapInputDefinition;
use Drupal\tool_ai_connector\ToolAiConnectorInvoker;

/**
 * Returns the refined input and output schemas for a Tool plugin.
 */
#[FunctionCall(
  id: 'tool:planning',
  function_name: 'tool_planning',
  name: 'Plan a tool call',
  description: 'Inspect a discovered tool and obtain its current input and output schemas before execution.',
  group: 'tool',
  context_definitions: [
    'tool_id' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Tool ID'),
      description: new TranslatableMarkup('The Tool plugin ID returned by tool_discovery.'),
      required: TRUE,
    ),
    'known_inputs' => new MapInputDefinition(
      label: new TranslatableMarkup('Known inputs'),
      description: new TranslatableMarkup('Inputs already selected. These may refine dependent input schemas.'),
      required: FALSE,
    ),
  ],
)]
final class ToolPlanning extends ToolFunctionCallBase {

  /**
   * {@inheritdoc}
   */
  public function execute() {
    $this->resetResponse();
    $tool_id = '';
    try {
      $tool_id = (string) $this->stringValue('tool_id', '');
      $known_inputs = $this->value('known_inputs', []);
      if (!is_array($known_inputs)) {
        throw new \InvalidArgumentException('Known inputs must be an object.');
      }
      $this->response = $this->toolApi->plan($tool_id, $known_inputs, ToolAiConnectorInvoker::ID);
    }
    catch (\Exception $exception) {
      $this->response = [
        'success' => FALSE,
        'message' => $exception->getMessage(),
        'tool_id' => $tool_id !== '' ? $tool_id : NULL,
      ] + $this->responseSkeleton();
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function responseSkeleton(): array {
    return parent::responseSkeleton() + [
      'input_schema' => NULL,
      'output_schema' => NULL,
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function getParameterSchema(): array {
    return [
      'type' => 'object',
      'properties' => [
        'tool_id' => [
          'type' => 'string',
          'description' => 'The Tool plugin ID returned by tool_discovery.',
          'minLength' => 1,
        ],
        'known_inputs' => [
          'type' => 'object',
          'description' => 'Inputs already selected, used to refine dependent schemas.',
          'additionalProperties' => TRUE,
        ],
      ],
      'required' => ['tool_id'],
      'additionalProperties' => FALSE,
    ];
  }

}
