<?php

namespace Drupal\tool\Form;

use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\TypedData\TypedDataTrait;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\ToolManager;
use Drupal\tool\Tool\ToolRunner;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterTrait;
use Drupal\tool\TypedData\EffectiveDataDefinition;

/**
 * Form for executing tool plugins.
 */
class ExecuteToolPluginForm extends ToolPluginFormBase implements ContainerInjectionInterface {
  use TypedDataTrait;
  use TypedDataAdapterTrait;

  /**
   * Constructs a ToolExplorerController object.
   *
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger service.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\tool\Tool\ToolRunner $toolRunner
   *   The tool runner, which owns the execution sequence.
   */
  public function __construct(
    protected MessengerInterface $messenger,
    protected AccountProxyInterface $currentUser,
    protected ToolRunner $toolRunner,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static(
      $container->get('messenger'),
      $container->get('current_user'),
      $container->get('tool.runner'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    // Check the declared permission before building anything for the
    // account, so an unauthorized account gets no widget tree derived from
    // refined definitions (#3583077). The runner checks it again at submit,
    // before any submitted value is processed.
    if (!$this->checkDeclaredPermission()->isAllowed()) {
      $form['access_denied'] = [
        '#markup' => $this->t('You do not have access to execute this tool.'),
      ];
      return $form;
    }
    $form['#tree'] = TRUE;
    $values = $this->plugin->getInputValues();
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      $typed_data = $this->getTypedDataManager()->create(EffectiveDataDefinition::createFrom($definition), $values[$name], $name);
      $form[$name] = [];
      $adapter = $this->getAdapterInstance(EffectiveDataDefinition::createFrom($definition), $name);
      $subform_state = SubformState::createForSubform($form[$name], $form, $form_state);
      $form[$name] = $adapter->formElement($typed_data, $form[$name], $subform_state);
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    // A denied form has no widgets and an unauthorized account's input must
    // not be processed (#3583077). The submission reports the denial once.
    if (!$this->checkDeclaredPermission()->isAllowed()) {
      return;
    }
    foreach ($this->extractSubmittedValues($form, $form_state) as $name => $value) {
      $this->plugin->setInputValue($name, $value);
    }
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      if (!isset($form[$name])) {
        continue;
      }
      try {
        $value = $this->plugin->getExecutableValue($name, TRUE);
      }
      catch (ContextException) {
        // An empty required input with no default already fails the
        // element's own #required validation; nothing more to add here.
        continue;
      }
      $violations = $this->plugin->validateInputValue($definition, $value);
      if ($violations->count() === 0) {
        continue;
      }
      // Single-control adapters (String, Text, Number, Boolean, Email,
      // Select) nest the actual input under 'value'; adapters that render
      // their own subform (Entity, List) attach errors to the wrapper.
      $element = $form[$name]['value'] ?? $form[$name];
      // FormState::setError() keeps the first message set on an element, so
      // join the violations into the single error the element can carry. The
      // messages are already escaped by their own translation.
      $messages = [];
      foreach ($violations as $violation) {
        $messages[] = (string) $violation->getMessage();
      }
      $form_state->setError($element, Markup::create(implode(' ', $messages)));
    }
  }

  /**
   * {@inheritdoc}
   *
   * The runner owns the sequence (#3583078): the declared permission for
   * the submitting account before any submitted value is processed
   * (#3583077), then inputs, validation, access() and execute(). The
   * executed instance becomes the plugin this form exposes, so a host
   * reading the plugin's result sees this submission's outcome.
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    // An unauthorized account's submission is not extracted (#3583077). The
    // runner's own gate then refuses the empty call, so the denial is
    // worded as every other invoker words it.
    $values = $this->checkDeclaredPermission()->isAllowed()
      ? $this->extractSubmittedValues($form, $form_state)
      : [];
    $invocation = $this->toolRunner->run(
      $this->plugin->getPluginId(),
      $values,
      $this->plugin->getConfiguration(),
      $this->plugin->getInvoker(),
    );
    $result = $invocation->getResult();
    $tool = $invocation->getTool();
    if ($tool !== NULL) {
      $this->plugin = $tool;
    }
    elseif (!$this->plugin->hasResult()) {
      // Denied before the tool was instantiated. Give the exposed plugin
      // the failure, so a caller reading its result directly gets one
      // instead of the exception getResult() throws before execute().
      $this->plugin->setFailureResult($result->getMessage(), $result->getFailureCategory() ?? FailureCategory::Access);
    }

    // @todo Enhance output display.
    // We cannot currently print outputs because of security concerns.
    // E.g. User has access to view entity but not all fields on the entity.
    if ($result->isSuccess()) {
      $this->messenger->addStatus($result->getMessage());
    }
    elseif (!$invocation->hasExecuted()) {
      // A refusal: the message carries the denial reason or names each
      // input that was rejected, so it stands on its own.
      $this->messenger->addError($result->getMessage());
    }
    else {
      $this->messenger->addError($this->t('Tool execution failed: @message', ['@message' => $result->getMessage()]));
    }
  }

  /**
   * Extracts the submitted values from the form, keyed by input name.
   *
   * Shared by validation and submission so both operate on the same
   * resolved values. A field that extracts to NULL is left out, so a
   * configured value or the default applies; an explicit NULL input would
   * resolve straight to the default (#3583054). Nothing is set on the
   * plugin here: validation sets what it checks, and the runner sets what
   * it executes.
   *
   * @param array $form
   *   The plugin subform.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the (parent) form.
   *
   * @return array<string, mixed>
   *   The submitted values that are not NULL, keyed by input name.
   */
  protected function extractSubmittedValues(array &$form, FormStateInterface $form_state): array {
    $values = $this->plugin->getInputValues();
    $submitted = [];
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      if (!isset($form[$name])) {
        continue;
      }
      $adapter = $this->getAdapterInstance(EffectiveDataDefinition::createFrom($definition), $name);
      $typed_data = $this->getTypedDataManager()->create(EffectiveDataDefinition::createFrom($definition), $values[$name], $name);
      $subform_state = SubformState::createForSubform($form[$name], $form, $form_state);
      $adapter->extractFormValues($typed_data, $form[$name], $subform_state);
      $value = $typed_data->getValue();
      if ($value !== NULL) {
        $submitted[$name] = $value;
      }
    }
    return $submitted;
  }

  /**
   * Checks the tool's declared permission for the current user.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   The permission verdict; allowed when the tool declares no permission.
   */
  private function checkDeclaredPermission(): AccessResultInterface {
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    $definition = $this->plugin->getPluginDefinition();
    return ToolManager::checkPermission($definition, $this->currentUser);
  }

}
