<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Exception\InputException;
use Drupal\tool\FailureCategory;
use Drupal\tool\Handle\HandleExceptionInterface;
use Drupal\tool\ToolMessages;
use Drupal\user\UserInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Runs one tool call through the invoker contract.
 *
 * Owns the sequence every invoker is asked to follow: the declared
 * permission before any caller value is processed, inputs, validation,
 * access(), execute(). A single identity governs every transform, refiner,
 * query access check, and attribution for the whole call.
 *
 * Security model: with no account the call runs as the current user, which
 * is what every request-driven invoker passes (the AI connector, the MCP
 * bridge, the execute form); only the CLI selects an account, by explicit
 * --uid. An explicit account is a delegation performed with core's account
 * switcher and restored in a finally on every path, including an uncaught
 * throwable. It is not a privilege escalation: any code able to call this
 * service can call the account switcher directly, so the runner verifies
 * the tool's declared permission against the target account and the caller
 * stays responsible for only passing an account it is entitled to act as.
 */
final class ToolRunner {

  /**
   * Constructs a ToolRunner.
   *
   * @param \Drupal\tool\Tool\ToolManager $toolManager
   *   The tool plugin manager, which resolves definitions and instances.
   * @param \Drupal\Core\Session\AccountSwitcherInterface $accountSwitcher
   *   The account switcher, used to run as an explicit account.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   */
  public function __construct(
    private readonly ToolManager $toolManager,
    private readonly AccountSwitcherInterface $accountSwitcher,
    private readonly AccountInterface $currentUser,
  ) {
  }

  /**
   * Runs one tool call.
   *
   * @param string $tool_id
   *   The tool plugin ID.
   * @param array $values
   *   The caller's input values, keyed by input name.
   * @param array $configuration
   *   The plugin configuration, as createInstance() takes it.
   * @param string|\Drupal\tool\Tool\Invoker|null $invoker
   *   The invoker, as createInstance() takes it.
   * @param \Drupal\Core\Session\AccountInterface|null $account
   *   The account to run as, or NULL for the current user.
   *
   * @return \Drupal\tool\Tool\ToolInvocation
   *   The invocation: result, formatted result, resolved inputs.
   */
  public function run(
    string $tool_id,
    array $values = [],
    array $configuration = [],
    string|Invoker|null $invoker = NULL,
    ?AccountInterface $account = NULL,
  ): ToolInvocation {
    // 1. The gate runs before the plugin exists - a parameterized ask, no
    //    switching needed to answer it.
    /** @var \Drupal\tool\Tool\ToolDefinition $definition */
    $definition = $this->toolManager->getDefinition($tool_id);
    $permission_access = ToolManager::checkPermission($definition, $account ?? $this->currentUser);
    if (!$permission_access->isAllowed()) {
      return ToolInvocation::forFailure(ExecutableResult::failure(
        static::denialMessage($tool_id, $permission_access),
        NULL,
        FailureCategory::Access,
      ));
    }

    // A run-as target must be an active account. "Blocked" is an
    // authentication state that core's account switcher does not police: it
    // operates on AccountInterface, which cannot express it. The runner is
    // the shared entry point for every invoker, so it enforces the status
    // here before switching. Anonymous is exempt and must be excluded
    // explicitly: the anonymous user entity carries status 0, so a loaded
    // uid-0 account is a UserInterface that reports blocked even though
    // anonymous is a valid run-as identity. uid 1 and the caller's authority
    // to act as the target stay the caller's own.
    if ($account instanceof UserInterface && !$account->isAnonymous() && $account->isBlocked()) {
      return ToolInvocation::forFailure(ExecutableResult::failure(
        new TranslatableMarkup('Access denied for tool @tool. The account is blocked.', ['@tool' => $tool_id]),
        NULL,
        FailureCategory::Access,
      ));
    }

    // 2. One call, one identity: an explicit account means run-as. From here
    //    down, the account and the current user are the same thing for every
    //    transform, refiner, query access check, and attribution.
    $switched = FALSE;
    if ($account !== NULL && $account->id() !== $this->currentUser->id()) {
      $this->accountSwitcher->switchTo($account);
      $switched = TRUE;
    }

    $tool = NULL;
    try {
      // Attach points: an at-most-once claim on a call id, and the audit
      // record of the call opening, belong here.
      $tool = $this->toolManager->createInstance($tool_id, $configuration, $invoker ?? Invoker::from('php'));

      // Attach point: destructive confirmation belongs here, when the
      // invoker supports elicitation - $definition->isDestructive()
      // finally has one place to be enforced.
      foreach ($values as $name => $value) {
        // Transforms and refiners run here, under the one identity.
        $tool->setInputValue($name, $value);
      }

      $violations = $tool->validateInputs();
      if ($violations->count() > 0) {
        // The shared formatter renders each violation to plain text, so the
        // placeholder escapes it exactly once (#3583082).
        $tool->setFailureResult(
          new TranslatableMarkup("Invalid input:\n@violations", ['@violations' => ToolMessages::violationList($violations)]),
          FailureCategory::Input,
          $violations,
        );
        return ToolInvocation::forTool($tool);
      }

      $access = $tool->access(return_as_object: TRUE);
      if (!$access->isAllowed()) {
        $tool->setFailureResult(static::denialMessage($tool_id, $access), FailureCategory::Access);
        return ToolInvocation::forTool($tool);
      }

      $tool->execute();
      // Materialize output transforms at execute time, not render time, the
      // way the ai connector already does: handles downcast now, so later
      // calls in a batch can resolve them regardless of when output is read.
      $tool->getFormattedResult();
      return ToolInvocation::forTool($tool);
    }
    catch (InputException $e) {
      // A value that cannot be stored at all, before validation gets to name
      // it. An InputException carries an already-rendered message
      // (TypedInputsTrait stringifies a TranslatableMarkup), so decode it to
      // plain text once here; passing it through @message re-escapes it, and
      // the single decode at the consumer boundary would otherwise leave an
      // entity such as &#039; (#3583082). ToolBase::execute() already catches
      // and categorizes everything past this point.
      assert($tool !== NULL);
      $message = PlainTextOutput::renderFromHtml($e->getMessage());
      // When the exception names its inputs, the result carries one
      // violation per input with the name on its property path - the same
      // shape the validation path produces - so a caller reads which input
      // failed as data (#3583085).
      $violations = new ConstraintViolationList();
      foreach ($e->getInputs() as $input) {
        $violations->add(new ConstraintViolation(new TranslatableMarkup('@message', ['@message' => $message]), '', [], NULL, $input, NULL));
      }
      $tool->setFailureResult(
        $violations->count() > 0
          ? new TranslatableMarkup("Invalid input:\n@violations", ['@violations' => ToolMessages::violationList($violations)])
          : new TranslatableMarkup('Invalid input: @message', ['@message' => $message]),
        FailureCategory::Input,
        $violations->count() > 0 ? $violations : NULL,
      );
      return ToolInvocation::forTool($tool);
    }
    catch (HandleExceptionInterface $e) {
      // A malformed, missing, or wrong-type entity handle. Handle exceptions
      // carry plain text, so @message escapes it exactly once, which the
      // boundary decodes back.
      assert($tool !== NULL);
      $tool->setFailureResult(
        new TranslatableMarkup('Invalid input: @message', ['@message' => $e->getMessage()]),
        FailureCategory::Input,
      );
      return ToolInvocation::forTool($tool);
    }
    finally {
      if ($switched) {
        $this->accountSwitcher->switchBack();
      }
      // [attach point: audit - call closed, outcome attached]
    }
  }

  /**
   * Builds the denial message for either access stage.
   *
   * The reason is rendered by the shared formatter, so the placeholder
   * escapes plain text exactly once (#3583082); a result with no reason
   * gets its own shape instead of a dangling separator.
   */
  private static function denialMessage(string $tool_id, AccessResultInterface $access): TranslatableMarkup {
    $has_reason = $access instanceof AccessResultReasonInterface && (string) $access->getReason() !== '';
    if (!$has_reason) {
      return new TranslatableMarkup('Access denied for tool @tool.', ['@tool' => $tool_id]);
    }
    return new TranslatableMarkup('Access denied for tool @tool. @reason', [
      '@tool' => $tool_id,
      '@reason' => ToolMessages::denialReason($access),
    ]);
  }

}
