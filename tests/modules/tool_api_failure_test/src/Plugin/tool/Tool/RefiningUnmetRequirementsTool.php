<?php

declare(strict_types=1);

namespace Drupal\tool_api_failure_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Exception\RequirementsException;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedData\InputDefinitionRefinerInterface;

/**
 * A tool that refines an input definition and has unmet requirements.
 *
 * Refinement succeeds; only the separate requirements check fails. This
 * separates the two failure sources ToolApi::plan() handles in one catch.
 */
#[Tool(
  id: 'refining_unmet_requirements_tool',
  label: new TranslatableMarkup('Refining Unmet Requirements Tool'),
  description: new TranslatableMarkup('A test tool that refines inputs but is not configured.'),
  operation: ToolOperation::Transform,
  input_definitions: [
    'entity_type' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Entity type'),
      description: new TranslatableMarkup('The entity type driving refinement.'),
      required: FALSE,
      constraints: ['Choice' => ['choices' => ['node', 'user']]],
    ),
    'bundle' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Bundle'),
      description: new TranslatableMarkup('The bundle, refined per entity type.'),
      required: FALSE,
    ),
  ],
  input_definition_refiners: [
    'bundle' => ['entity_type'],
  ],
)]
final class RefiningUnmetRequirementsTool extends ToolBase implements InputDefinitionRefinerInterface {

  /**
   * Bundles per entity type used by the refiner.
   */
  public const BUNDLES = [
    'node' => ['article', 'page'],
    'user' => ['user'],
  ];

  /**
   * {@inheritdoc}
   */
  public function checkRequirements(): void {
    throw new RequirementsException('Test API key is not configured.');
  }

  /**
   * {@inheritdoc}
   */
  public function refineInputDefinition(string $name, InputDefinitionInterface $definition, array $values): InputDefinitionInterface {
    if ($name === 'bundle' && isset(self::BUNDLES[$values['entity_type'] ?? ''])) {
      $definition->addConstraint('Choice', [
        'choices' => self::BUNDLES[$values['entity_type']],
      ]);
    }
    return $definition;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Executed.'));
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
