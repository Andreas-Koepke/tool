<?php

namespace Drupal\tool\Form;

use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\TypedDataTrait;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\ToolManager;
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
   */
  public function __construct(
    protected MessengerInterface $messenger,
    protected AccountProxyInterface $currentUser,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static(
      $container->get('messenger'),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    // Check the declared permission before building anything for the
    // account, so an unauthorized account gets no widget tree derived from
    // refined definitions (#3583077). access() at submit still gates
    // execution.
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
    $this->extractInputValues($form, $form_state);
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      if (!isset($form[$name])) {
        continue;
      }
      try {
        $value = $this->plugin->getExecutableValue($name, TRUE);
      }
      catch (ContextException) {
        // An empty required input with no default already fails the
        // element's own #required validation. An input without a widget has
        // no such check and would throw on submit, so report it here
        // (#3583117).
        if (!$this->hasErrorWithin($form[$name], $form_state)) {
          $element = $form[$name]['value'] ?? $form[$name];
          $form_state->setError($element, $this->t('@name field is required.', ['@name' => $definition->getLabel()]));
        }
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
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    // The build-time check ran for the account that saw the form; this one
    // guards the submission itself, before any submitted value is extracted
    // or transformed (#3583077).
    if (!$this->checkDeclaredPermission()->isAllowed()) {
      $this->reportAccessDenied($this->t('You do not have access to execute this tool.'));
      return;
    }

    $this->extractInputValues($form, $form_state);

    $access = $this->plugin->access(NULL, TRUE);
    if (!$access->isAllowed()) {
      $reason = $access instanceof AccessResultReasonInterface ? $access->getReason() : NULL;
      $this->reportAccessDenied($reason
        ? $this->t('You do not have access to execute this tool: @reason', ['@reason' => $reason])
        : $this->t('You do not have access to execute this tool.'));
      return;
    }

    $this->plugin->execute();
    // @todo Enhance output display.
    // We cannot currently print outputs because of security concerns.
    // E.g. User has access to view entity but not all fields on the entity.
    $result = $this->plugin->getResult();
    if ($result->isSuccess()) {
      $this->messenger->addStatus($result->getMessage());
    }
    else {
      $this->messenger->addError($this->t('Tool execution failed: @message', ['@message' => $result->getMessage()]));
    }
  }

  /**
   * Extracts submitted values from the form into the plugin's inputs.
   *
   * Shared by validation and submission so both operate on the same
   * resolved input values. A field that extracts to NULL sets no input, so
   * a configured value or the default applies; an explicit NULL input would
   * resolve straight to the default (#3583054). An input set before the form
   * keeps its value.
   *
   * @param array $form
   *   The plugin subform.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the (parent) form.
   */
  protected function extractInputValues(array &$form, FormStateInterface $form_state): void {
    $values = $this->plugin->getInputValues();
    foreach ($this->plugin->getInputDefinitions() as $name => $definition) {
      $adapter = $this->getAdapterInstance(EffectiveDataDefinition::createFrom($definition), $name);
      $typed_data = $this->getTypedDataManager()->create(EffectiveDataDefinition::createFrom($definition), $values[$name], $name);
      $subform_state = SubformState::createForSubform($form[$name], $form, $form_state);
      $adapter->extractFormValues($typed_data, $form[$name], $subform_state);
      $value = $typed_data->getValue();
      if ($value !== NULL) {
        $this->plugin->setInputValue($name, $value);
      }
    }
  }

  /**
   * Reports an access denial through the plugin result and the messenger.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $message
   *   The denial message.
   */
  protected function reportAccessDenied(TranslatableMarkup $message): void {
    // The plugin never executed, so give it a failure result: callers
    // that read the result directly get a failure instead of the
    // BadMethodCallException getResult() throws before execute() runs.
    if (!$this->plugin->hasResult()) {
      $this->plugin->setFailureResult($message, FailureCategory::Access);
    }
    $this->messenger->addError($message);
  }

  /**
   * Checks whether an error is set on an element or any element inside it.
   *
   * @param array $element
   *   The form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return bool
   *   TRUE when the element or one of its children has an error.
   */
  private function hasErrorWithin(array $element, FormStateInterface $form_state): bool {
    $name = implode('][', $element['#parents']);
    foreach (array_keys($form_state->getErrors()) as $error_name) {
      // A numeric input name comes back as an integer key.
      $error_name = (string) $error_name;
      if ($error_name === $name || str_starts_with($error_name, $name . '][')) {
        return TRUE;
      }
    }
    return FALSE;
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
