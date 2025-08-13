<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\CacheableDependencyTrait;
use Drupal\Core\Field\FieldTypePluginManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\Plugin\PluginWithFormsTrait;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedOutputsTrait;
use Drupal\tool\ExecutableResult;
use Drupal\tool\TypedInputs;
use Drupal\tool\TypedInputsTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base class for tool plugins.
 */
abstract class ToolBase extends PluginBase implements ToolInterface {
  use PluginWithFormsTrait;
  use TypedInputsTrait;
  use TypedOutputsTrait;
  use CacheableDependencyTrait;

  protected ?ExecutableResult $result;

  public function __construct(
    array $configuration,
          $plugin_id,
          $plugin_definition,
    protected TypedInputs $typedInputs
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->typedInputs->setInputDefinitions($this->getPluginDefinition()['input_definitions'] ?? []);
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static($configuration, $plugin_id, $plugin_definition,
      $container->get('typed.inputs')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function execute() {
    $args = $this->getExecutableValues();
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

  abstract protected function doExecute(array $values): ExecutableResult;

  /**
   * {@inheritdoc}
   */
  public function access(?AccountInterface $account = NULL, $return_as_object = FALSE) {
    return $this->checkAccess($this->getExecutableValues(), $account, $return_as_object);
  }

  protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    $result = AccessResult::forbidden();
    return $return_as_object ? $result : $result->isForbidden();
  }

  /**
   * {@inheritdoc}
   */
  public function getResultMessage() : TranslatableMarkup {
    if ($this->result === NULL) {
      throw new \BadMethodCallException('The action message cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result->getMessage();
  }

  /**
   * {@inheritdoc}
   */
  public function getResultStatus() : bool {
    if ($this->result === NULL) {
      throw new \BadMethodCallException('The action status cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result->isSuccess();
  }

  public function getResult() : ExecutableResult {
    if ($this->result === NULL) {
      throw new \BadMethodCallException('The action result cannot be retrieved until the action ::execute() method has been called.');
    }
    return $this->result;
  }

}
