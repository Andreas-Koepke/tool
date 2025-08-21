<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\search_api\IndexInterface;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\TypedInputs;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the RAG search tool.
 */
#[Tool(
  id: 'rag_search',
  label: new TranslatableMarkup('RAG Search'),
  description: new TranslatableMarkup('Search a RAG/Vector index for content and return results.'),
  input_definitions: [
    'index' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Index"),
      description: new TranslatableMarkup("The search index id to search in."),
      constraints: [
        "PluginExists" => [
          "manager" => "entity_type.manager",
          "interface" =>  IndexInterface::class
        ],
      ],
    ),
    'search_string' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Search String"),
      description: new TranslatableMarkup("The search string to search for.")
    ),
    'amount' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup("Amount"),
      required: FALSE,
      description: new TranslatableMarkup("The amount of results to find."),
      default_value: 10
    ),
    'min_score' => new InputDefinition(
      data_type: 'float',
      label: new TranslatableMarkup("Minimal Score"),
      required: FALSE,
      description: new TranslatableMarkup("The minimal score threshold to pass."),
      default_value: 0.5
    ),
  ],
  output_definitions: [
    'results' => new ContextDefinition(
      data_type: 'map',
      label: new TranslatableMarkup("Search Results"),
      description: new TranslatableMarkup("The search results from the index.")
    ),
  ],
)]
class RagSearch extends ToolBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
          $plugin_id,
          $plugin_definition,
    TypedInputs $typed_inputs,
    protected EntityTypeManagerInterface $entityTypeManager
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $typed_inputs);
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static($configuration, $plugin_id, $plugin_definition,
      $container->get('typed.inputs'),
      $container->get('entity_type.manager')
    );
  }

  protected function doExecute(array $values): ExecutableResult {
    ['index' => $index, 'search_string' => $search_string, 'amount' => $amount, 'min_score' => $min_score] = $values;
    try {
      /** @var \Drupal\search_api\Entity\Index $search_index */
      $search_index = $this->entityTypeManager->getStorage('search_api_index')->load($index);

      if (!$search_index) {
        return ExecutableResult::failure($this->t('The index @index was not found.', [
          '@index' => $index
        ]));
      }

      $query = $search_index->query([
        'limit' => $amount,
      ]);
      $query->keys($search_string);
      $results = $query->execute();

      $end_results = [];
      $result_count = 1;

      foreach ($results->getResultItems() as $result) {
        if ($min_score > $result->getScore()) {
          continue;
        }

        $end_results[] = [
          'position' => $result_count,
          'score' => $result->getScore(),
          'content' => $result->getExtraData('content'),
          'id' => $result->getId(),
        ];
        $result_count++;
      }

      if (count($end_results)) {
        return ExecutableResult::success($this->t('Found @count results for "@query" in index @index', [
          '@count' => count($end_results),
          '@query' => $search_string,
          '@index' => $index
        ]), ['results' => $end_results]);
      }
      else {
        return ExecutableResult::success($this->t('No results found for "@query" in index @index', [
          '@query' => $search_string,
          '@index' => $index
        ]), ['results' => []]);
      }

    } catch (\Exception $e) {
      return ExecutableResult::failure($this->t('Error searching index: @message', [
        '@message' => $e->getMessage()
      ]));
    }
  }

  protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : AccessResult::allowed()->isAllowed();
  }

}
