<?php

declare(strict_types=1);

namespace Drupal\tool_utilities\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the date/time formatter tool.
 */
#[Tool(
  id: 'date_time_formatter',
  label: new TranslatableMarkup('Format Date/Time'),
  description: new TranslatableMarkup('Format and manipulate date and time values.'),
  operation: ToolOperation::Read,
  input_definitions: [
    'input_value' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Input Value"),
      description: new TranslatableMarkup("The date/time input. Can be a timestamp, an ISO8601 date, or a relative expression like '+1 day'."),
      required: TRUE
    ),
    'input_format' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Input Format"),
      description: new TranslatableMarkup("Optional format of the input date if it’s a formatted string (e.g., Y-m-d H:i:s)."),
      required: FALSE
    ),
    'output_format' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Output Format"),
      description: new TranslatableMarkup("The PHP date format string or Drupal-compatible format identifier."),
      required: FALSE,
      default_value: 'Y-m-d H:i:s'
    ),
    'timezone' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Timezone"),
      description: new TranslatableMarkup("The timezone to apply for output formatting."),
      required: FALSE
    ),
    'locale' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Locale"),
      description: new TranslatableMarkup("Optional locale override for language-aware formatting."),
      required: FALSE
    ),
    'relative' => new InputDefinition(
      data_type: 'boolean',
      label: new TranslatableMarkup("Relative"),
      description: new TranslatableMarkup("If true, output relative time in English ('3 hours ago', 'in 2 days') instead of absolute date."),
      required: FALSE,
      default_value: FALSE
    ),
  ],
  output_definitions: [
    'formatted_date' => new ContextDefinition(
      'string',
      new TranslatableMarkup("Formatted Date"),
      TRUE,
      FALSE,
      new TranslatableMarkup("The formatted date string.")
    ),
  ],
)]
class DateTimeFormatter extends ToolBase {

  /**
   * The date formatter service.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) : static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->dateFormatter = $container->get('date.formatter');
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $input_value = $values['input_value'];
    $input_format = $values['input_format'] ?? NULL;
    $output_format = $values['output_format'] ?? 'Y-m-d H:i:s';
    $timezone = $values['timezone'] ?? NULL;
    $locale = $values['locale'] ?? NULL;
    $relative = $values['relative'] ?? FALSE;

    try {
      $timestamp = $this->parseInput($input_value, $input_format, $timezone);
    }
    catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Failed to parse date input: @message', ['@message' => $e->getMessage()]));
    }

    if ($relative) {
      $options = [];
      if ($locale) {
        $options['langcode'] = $locale;
      }
      $formatted = $this->dateFormatter->formatTimeDiffSince($timestamp, $options);
    }
    else {
      // Check if output_format is a date format entity.
      $type = 'custom';
      $format_string = $output_format;

      // Check if the output format matches a
      // configured date format (e.g., 'short', 'medium').
      // If it exists, use that format configuration instead of a custom string.
      if ($this->entityTypeManager->hasDefinition('date_format')) {
        $storage = $this->entityTypeManager->getStorage('date_format');
        if ($storage->load($output_format)) {
          $type = $output_format;
          // Ignored when type is not custom.
          $format_string = '';
        }
      }

      $formatted = $this->dateFormatter->format($timestamp, $type, $format_string, $timezone, $locale);
    }

    return ExecutableResult::success(
      $this->t('Date formatted successfully.'),
      ['formatted_date' => $formatted]
    );
  }

  /**
   * Helper to parse input into timestamp.
   *
   * @param int|string $value
   *   Value to parse, can be a timestamp, date string, or relative expression.
   * @param string|null $format
   *   Formate of the input date if it’s a
   *   formatted string (e.g., Y-m-d H:i:s). Optional.
   * @param string|null $timezone
   *   Timezone to apply when parsing the date string. Optional.
   *
   * @return int
   *   Parsed timestamp.
   *
   * @throws \Exception
   */
  protected function parseInput(int|string $value, ?string $format, ?string $timezone): int {
    // If value is numeric, assume timestamp.
    if (is_numeric($value)) {
      return (int) $value;
    }

    // Prepare timezone object for DateTime creation if provided.
    $tz_object = NULL;
    if ($timezone) {
      try {
        $tz_object = new \DateTimeZone($timezone);
      }
      catch (\Exception) {
        throw new \RuntimeException("Invalid timezone: " . $timezone);
      }
    }

    // If format provided, try createFromFormat.
    if ($format) {
      $date = \DateTime::createFromFormat($format, (string) $value, $tz_object);
      if ($date === FALSE) {
        $errors = \DateTime::getLastErrors();
        $msg = implode(', ', $errors['errors'] ?? []);
        throw new \RuntimeException("Invalid date format: " . $msg);
      }
      return $date->getTimestamp();
    }

    // Default parsing.
    try {
      // Note: DateTime constructor's second arg is timezone object.
      $date = new \DateTime((string) $value, $tz_object);
    }
    catch (\Exception) {
      throw new \RuntimeException("Could not parse date string: " . $value);
    }

    return $date->getTimestamp();
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    $result = AccessResult::allowed();
    return $return_as_object ? $result : $result->isAllowed();
  }

}
