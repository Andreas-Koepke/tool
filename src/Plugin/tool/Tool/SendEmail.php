<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\Tool;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ArgumentDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolBase;

/**
 * Plugin implementation of the send email tool.
 */
#[Tool(
  id: 'send_email',
  label: new TranslatableMarkup('Send Email'),
  description: new TranslatableMarkup('Send an email with specified recipient, subject and body.'),
  argument_definitions: [
    'recipient' => new ArgumentDefinition(
      data_type: 'email',
      label: new TranslatableMarkup("Recipient"),
      description: new TranslatableMarkup("The email address of the recipient.")
    ),
    'subject' => new ArgumentDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Subject"),
      description: new TranslatableMarkup("The subject of the message.")
    ),
    'message' => new ArgumentDefinition(
      data_type: 'text',
      label: new TranslatableMarkup("Message"),
      description: new TranslatableMarkup("The message that should be sent.")
    ),
    'token_data' => new ArgumentDefinition(
      data_type: 'entity', // todo: Create a token data type?
      label: new TranslatableMarkup("Token Data"),
      required: FALSE,
      multiple: TRUE,
      description: new TranslatableMarkup("The associative array of data for token replacements, avoid using 'recipient', 'subject' and 'message' as keys as they are already used."),
    ),
  ],
)]
final class SendEmail extends ToolBase {

  protected function doExecute($subject, $message, $token_data = []) {
    // Implementation for sending email would go here
    // This could use Drupal's mail system or a third-party service
  }



}
