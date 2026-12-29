<?php

declare(strict_types=1);

namespace Drupal\saho_dashboard\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;

/**
 * Finds published events that miss a date, text, image or references.
 */
final class MissingInformation {

  /**
   * SQL that is true when an event misses something, keyed by what it misses.
   *
   * CHAR(59) is a semicolon, which the database layer refuses in a query.
   */
  private const CHECKS = [
    'date' => "NOT EXISTS (SELECT 1 FROM {node__field_event_date} d WHERE d.entity_id = n.nid AND d.deleted = 0)",
    'text' => "NOT EXISTS (SELECT 1 FROM {node__body} b WHERE b.entity_id = n.nid AND b.deleted = 0 AND TRIM(REPLACE(REPLACE(REPLACE(b.body_value, '<p>', ''), '</p>', ''), CONCAT('&nbsp', CHAR(59)), '')) <> '')",
    'image' => "NOT EXISTS (SELECT 1 FROM {node__field_event_image} i WHERE i.entity_id = n.nid AND i.deleted = 0) AND NOT EXISTS (SELECT 1 FROM {node__field_tdih_image} t WHERE t.entity_id = n.nid AND t.deleted = 0)",
    'references' => "NOT EXISTS (SELECT 1 FROM {node__field_ref_str} r WHERE r.entity_id = n.nid AND r.deleted = 0 AND r.field_ref_str_value <> '')",
  ];

  public function __construct(private readonly Connection $database) {}

  /**
   * Selects the events that miss all of the given things.
   *
   * @param string[] $missing
   *   Any of date, text, image and references.
   * @param string $title
   *   Part of the title, or an empty string.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface
   *   Rows with nid, title, changed, views, and no_date, no_text, no_image and
   *   no_references as 0 or 1.
   */
  public function query(array $missing, string $title = ''): SelectInterface {
    $query = $this->database->select('node_field_data', 'n')
      ->fields('n', ['nid', 'title', 'changed'])
      ->condition('n.type', 'event')
      ->condition('n.status', 1)
      ->condition('n.default_langcode', 1);
    $query->leftJoin('saho_node_counter', 'c', 'c.nid = n.nid');
    $query->addExpression('COALESCE(c.totalcount, 0)', 'views');
    foreach (self::CHECKS as $name => $sql) {
      $query->addExpression("CASE WHEN $sql THEN 1 ELSE 0 END", "no_$name");
      if (in_array($name, $missing, TRUE)) {
        $query->where($sql);
      }
    }
    if ($title !== '') {
      $query->condition('n.title', '%' . $this->database->escapeLike($title) . '%', 'LIKE');
    }
    return $query;
  }

  /**
   * Counts the events that miss one thing.
   */
  public function count(string $missing): int {
    return (int) $this->query([$missing])->countQuery()->execute()->fetchField();
  }

}
