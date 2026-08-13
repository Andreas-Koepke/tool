<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\EntityInputDefinition;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\InputDefinitionRefinerInterface;

/**
 * A test tool exercising the refinement narrowing contract.
 *
 * Each refined target demonstrates one branch of the contract: changing the
 * data type or the multiplicity is forbidden, while refining 'any' to a
 * concrete type and narrowing an entity type to a sub-type are permitted.
 */
#[Tool(
  id: 'refiner_contract_tool',
  label: new TranslatableMarkup('Refiner Contract Tool'),
  description: new TranslatableMarkup('Exercises the refinement narrowing contract.'),
  operation: ToolOperation::Transform,
  input_definitions: [
    'type_source' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Type source'),
      description: new TranslatableMarkup('Triggers the type-changing refinement.'),
      required: FALSE,
    ),
    'type_target' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Type target'),
      description: new TranslatableMarkup('Illegally refined to an integer.'),
      required: FALSE,
    ),
    'multiple_source' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Multiple source'),
      description: new TranslatableMarkup('Triggers the multiplicity-changing refinement.'),
      required: FALSE,
    ),
    'multiple_target' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Multiple target'),
      description: new TranslatableMarkup('Illegally refined to a multiple input.'),
      required: FALSE,
    ),
    'any_source' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Any source'),
      description: new TranslatableMarkup('Triggers the any-narrowing refinement.'),
      required: FALSE,
    ),
    'any_target' => new InputDefinition(
      data_type: 'any',
      label: new TranslatableMarkup('Any target'),
      description: new TranslatableMarkup('Legally refined from any to an integer.'),
      required: FALSE,
    ),
    'entity_source' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Entity source'),
      description: new TranslatableMarkup('Triggers the entity-narrowing refinement.'),
      required: FALSE,
    ),
    'entity_target' => new InputDefinition(
      data_type: 'entity',
      label: new TranslatableMarkup('Entity target'),
      description: new TranslatableMarkup('Legally refined from entity to entity:node.'),
      required: FALSE,
    ),
  ],
  input_definition_refiners: [
    'type_target' => ['type_source'],
    'multiple_target' => ['multiple_source'],
    'any_target' => ['any_source'],
    'entity_target' => ['entity_source'],
  ],
)]
final class RefinerContractTool extends ToolBase implements InputDefinitionRefinerInterface {

  /**
   * {@inheritdoc}
   */
  public function refineInputDefinition(string $name, InputDefinitionInterface $definition, array $values): InputDefinitionInterface {
    return match ($name) {
      'type_target' => new InputDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('Type target'),
        description: new TranslatableMarkup('Illegally refined to an integer.'),
        required: FALSE,
      ),
      'multiple_target' => new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Multiple target'),
        description: new TranslatableMarkup('Illegally refined to a multiple input.'),
        required: FALSE,
        multiple: TRUE,
      ),
      'any_target' => new InputDefinition(
        data_type: 'integer',
        label: new TranslatableMarkup('Any target'),
        description: new TranslatableMarkup('Legally refined from any to an integer.'),
        required: FALSE,
      ),
      'entity_target' => new EntityInputDefinition(
        data_type: 'node',
        label: new TranslatableMarkup('Entity target'),
        description: new TranslatableMarkup('Legally refined from entity to entity:node.'),
        required: FALSE,
      ),
      default => $definition,
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Refiner contract executed.'),
      [],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
