<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Cache\CacheableDependencyTrait;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\Core\Plugin\PluginWithFormsTrait;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedData\InputDefinitionInterface;
use Drupal\tool\TypedInputsInterface;
use Drupal\tool\TypedOutputsTrait;
use Drupal\tool\ExecutableResult;

use Drupal\tool\TypedInputsTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base class for tool plugins.
 */
abstract class ToolBase extends PluginBase implements ToolInterface {

  use PluginWithFormsTrait;
  use TypedInputsTrait {
    prepareExecutableValue as traitPrepareExecutableValue;
  }
  use TypedOutputsTrait;

  /**
   * The result of the tool execution.
   *
   * @var \Drupal\tool\ExecutableResult|null
   */
  protected ?ExecutableResult $result;


  /**
   * {@inheritdoc}
   */
  public function execute(): self {
    try {
      $args = $this->getExecutableValues();
    }
    catch (\InvalidArgumentException $e) {
      $this->result = ExecutableResult::failure(new TranslatableMarkup('Tool execution failed due to invalid input: @message', ['@message' => $e->getMessage()]));
      return $this;
    }
    $this->result = $this->doExecute($args);
    // If result is successful, we need to check for provided context values.
    if ($this->result->isSuccess()) {
      // If the action provides context values, we need to set the values.
      if ($provided_definitions = $this->getOutputDefinitions()) {
        $this->outputs = [];
        foreach ($this->result->getContextValues() as $context_name => $value) {
          if (isset($provided_definitions[$context_name])) {
            $this->setOutputValue($context_name, $value);
          }
        }
      }
    }
    return $this;
  }

  /**
   * Executes the tool with the provided values.
   *
   * This method is called by the `execute()` method and should contain the
   * logic for executing the tool. It should return an ExecutableResult object.
   *
   * @param array $values
   *   The values to execute the tool with.
   *
   * @return \Drupal\tool\ExecutableResult
   *   The result of the tool execution.
   */
  abstract protected function doExecute(array $values): ExecutableResult;

  /**
   * {@inheritdoc}
   */
  public function access(?AccountInterface $account = NULL, $return_as_object = FALSE): bool|\Drupal\Core\Access\AccessResultInterface {
    return $this->checkAccess($this->getExecutableValues(), $account, $return_as_object);
  }

  /**
   * Checks access for the tool.
   *
   * This method is used to determine if the current user has access to execute
   * the tool with the provided values. By default, it returns forbidden access.
   *
   * @param array $values
   *   The values to check access against.
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The account to check access for. Defaults to NULL, which means the current user.
   * @param bool $return_as_object
   *   Whether to return the result as an AccessResult object or a boolean.
   *
   * @return bool|\Drupal\Core\Access\AccessResultInterface
   *   Returns an AccessResult object or a boolean indicating access status.
   */
  abstract protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|\Drupal\Core\Access\AccessResultInterface;

  /**
   * {@inheritdoc}
   */
  public function getResultMessage(): TranslatableMarkup {
    if ($this->result === NULL) {
      throw new \BadMethodCallException('The action message cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result->getMessage();
  }

  /**
   * {@inheritdoc}
   */
  public function getResultStatus(): bool {
    if ($this->result === NULL) {
      throw new \BadMethodCallException('The action status cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result->isSuccess();
  }

  /**
   * {@inheritdoc}
   */
  public function getResult(): ExecutableResult {
    if ($this->result === NULL) {
      throw new \BadMethodCallException('The action result cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormClass($operation) {
    if ($this->getPluginDefinition()->getForm($operation)) {
      return $this->getPluginDefinition()->getForm($operation);
    }
    elseif ($operation === 'configure' && $this instanceof PluginFormInterface) {
      return static::class;
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts() {
    // TODO: Implement getCacheContexts() method.
  }

  /** {@inheritdoc}
   *
   *  todo move to unified solution.
   */
  public function prepareExecutableValue(string $name, InputDefinitionInterface $definition, mixed $value, $source): mixed {
    $value = $this->traitPrepareExecutableValue($name, $definition, $value, $source);
    // Handle artifact conversion.
    $value = static::handleArtifactConversion($value);
    return $value;
  }

  /**
   * A short term solution to handle artifact conversion for tool inputs.
   *
   * todo move to unified solution.
   *
   * @param $value
   */
  public static function handleArtifactConversion($value) {
    if (is_string($value) && str_starts_with($value, '{{') && str_ends_with($value, '}}')) {
      if (preg_match('/{{(.*?)}}/', $value, $matches)) {
        $artifact_id = trim($matches[1]);

        $tempstore = \Drupal::service('tempstore.private')
          ->get('ai_tool_artifacts');
        // Load the artifact from the temp store.
        $value = $tempstore->get('artifact__' . $artifact_id);
      }
    }
    return $value;
  }
}
