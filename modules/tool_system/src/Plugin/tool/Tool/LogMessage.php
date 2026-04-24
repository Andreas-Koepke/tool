<?php

declare(strict_types=1);

namespace Drupal\tool_system\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\MapInputDefinition;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the log message tool.
 */
#[Tool(
  id: 'log_message',
  label: new TranslatableMarkup('Log message'),
  description: new TranslatableMarkup('Log a message to the Tool API logging channel.'),
  operation: ToolOperation::Trigger,
  input_definitions: [
    'message' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Message'),
      description: new TranslatableMarkup('The message to log.'),
    ),
    'level' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Log level'),
      description: new TranslatableMarkup('The log level.'),
      default_value: 'info',
      constraints: [
        'Choice' => [
          'choices' => ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'],
          'message' => new TranslatableMarkup('The log level must be one of: emergency, alert, critical, error, warning, notice, info, debug.'),
        ],
      ],
    ),
    'context' => new MapInputDefinition(
      label: new TranslatableMarkup('Context'),
      description: new TranslatableMarkup('Additional context data to include with the log message.'),
      required: FALSE,
      property_definitions: [
        'link' => new InputDefinition(
          data_type: 'string',
          label: new TranslatableMarkup('Link'),
          description: new TranslatableMarkup('An optional link associated with the log entry.'),
          required: FALSE,
        ),
      ],
    ),
  ],
  output_definitions: [
    'logged' => new ContextDefinition(
      data_type: 'boolean',
      label: new TranslatableMarkup('Logged'),
      description: new TranslatableMarkup('Whether the message was successfully logged.'),
    ),
  ],
)]
final class LogMessage extends ToolBase {

  /**
   * The Tool API logger channel.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected LoggerInterface $logger;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->logger = $container->get('logger.factory')->get('tool');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    [
      'message' => $message,
      'level' => $level,
      'context' => $context,
    ] = $values + [
      'level' => 'info',
      'context' => [],
    ];

    $context = array_filter($context ?? [], static fn($value): bool => $value !== NULL && $value !== '');
    $this->logger->log($level, $message, $context);

    return ExecutableResult::success($this->t('Successfully logged @level message to the Tool API channel.', [
      '@level' => $level,
    ]), ['logged' => TRUE]);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $access = AccessResult::allowedIfHasPermission($account, 'use log_message tool');
    return $return_as_object ? $access : $access->isAllowed();
  }

}
