<?php

declare(strict_types=1);

namespace Drupal\Tests\tool\Kernel\Tool;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\tool_explorer\Form\ToolExecuteForm;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the items of a list input get the widget of their declared type.
 *
 * The effective definition rebuilds a list with untyped items, so every
 * item got no widget and the list reached the tool empty (#3583122).
 *
 * @group tool
 */
#[Group('tool')]
#[RunTestsInSeparateProcesses]
final class ListItemWidgetTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'serialization',
    'tool',
    'tool_explorer',
    'tool_test',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    // The first account gets uid 1, which passes every access check.
    $this->setCurrentUser($this->createUser());
  }

  /**
   * Tests list items get an optional widget of their declared type.
   *
   * The list widget always offers an empty slot, so an item must not be
   * required even though the declared item is.
   */
  public function testItemsGetWidgets(): void {
    $form = $this->container->get('form_builder')
      ->getForm(ToolExecuteForm::class, 'list_input_tool');

    $this->assertSame('textfield', $form['tags']['items'][0]['value']['#type']);
    $this->assertFalse($form['tags']['items'][0]['value']['#required']);
  }

  /**
   * Tests the items of a list inside a map get a widget too.
   */
  public function testItemsInsideMapGetWidgets(): void {
    $form = $this->container->get('form_builder')
      ->getForm(ToolExecuteForm::class, 'list_input_tool');

    $this->assertSame('textfield', $form['settings']['value']['labels']['items'][0]['value']['#type']);
  }

  /**
   * Tests submitted items reach the tool, and an empty slot is skipped.
   */
  public function testSubmitPassesItems(): void {
    $form_state = new FormState();
    $form_state->set(['list_adapter_items_count', 'tags'], 3);
    $form_state->setValues([
      'tags' => [
        'items' => [
          ['value' => 'red'],
          ['value' => 'blue'],
          ['value' => ''],
        ],
      ],
    ]);
    $this->container->get('form_builder')
      ->submitForm(ToolExecuteForm::class, $form_state, 'list_input_tool');

    $this->assertSame([], $form_state->getErrors());
    $tool = $form_state->get('tool_plugin');
    $this->assertTrue($tool->getResult()->isSuccess(), (string) $tool->getResult()->getMessage());
    $this->assertSame(['red', 'blue'], $tool->getOutputValue('tags'));
  }

}
