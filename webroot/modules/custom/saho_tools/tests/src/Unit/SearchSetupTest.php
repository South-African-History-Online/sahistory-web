<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_tools\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\saho_tools\Controller\SearchSuggestController;
use Drupal\search_api_solr_autocomplete\Plugin\search_api_autocomplete\suggester\Terms;
use Drupal\Tests\UnitTestCase;

/**
 * Guards the parts of the search setup that broke without a failing test.
 *
 * @group saho_tools
 */
final class SearchSetupTest extends UnitTestCase {

  /**
   * Loading the Solr terms suggester must not be a PHP fatal.
   *
   * It was with Search API Solr 4.4.0 and Search API Autocomplete 1.13, which
   * took /search down.
   */
  public function testTermsSuggesterLoads(): void {
    $this->assertTrue(class_exists(Terms::class));
  }

  /**
   * The search pages match whole words, not every word one letter away.
   */
  public function testSearchPagesMatchWholeWords(): void {
    foreach (['saho_global_search', 'saho_archive_search'] as $id) {
      $yaml = file_get_contents(dirname(DRUPAL_ROOT) . "/config/sync/views.view.$id.yml");
      $this->assertStringContainsString('parse_mode: terms', $yaml);
      $this->assertStringNotContainsString('fuzzy_terms', $yaml);
    }
  }

  /**
   * The suggest endpoint only names fields that the index searches as text.
   */
  public function testSuggestFieldsExistInIndex(): void {
    $index = Yaml::decode(file_get_contents(dirname(DRUPAL_ROOT) . '/config/sync/search_api.index.saho_content.yml'));
    $fields = (new \ReflectionClassConstant(SearchSuggestController::class, 'FULLTEXT_FIELDS'))->getValue();

    $this->assertNotEmpty($fields);
    foreach ($fields as $field) {
      $this->assertMatchesRegularExpression('/^(text|solr_text_)/', $index['field_settings'][$field]['type'] ?? '', $field);
    }
  }

}
