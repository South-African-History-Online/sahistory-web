<?php

declare(strict_types=1);

namespace Drupal\saho_timeline_dates\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsChecksumInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\node\NodeInterface;

/**
 * Puts back the event dates that the move from Drupal 7 left behind (#765).
 *
 * Unlike DateWriter, which stores guesses in separate fields, this fills
 * field_event_date itself: these are the dates editors once entered.
 * Only empty dates are filled, and every write is logged for undo().
 */
final class DateRestorer {

  private const CHUNK = 100;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly CacheTagsChecksumInterface $cacheTags,
  ) {}

  /**
   * Fills the empty dates of events.
   *
   * @param array<int, string> $dates
   *   Dates (YYYY-MM-DD) keyed by node ID.
   * @param string $batch_id
   *   Name of this run, for undo().
   * @param bool $dry_run
   *   Whether to only count.
   * @param int $limit
   *   Most dates to fill in this run, 0 for all.
   *
   * @return array<string, int>
   *   Number of events per outcome.
   */
  public function restore(array $dates, string $batch_id, bool $dry_run = TRUE, int $limit = 0): array {
    $stats = ['restored' => 0, 'has_date' => 0, 'not_an_event' => 0, 'invalid_date' => 0];
    foreach (array_chunk($dates, self::CHUNK, TRUE) as $chunk) {
      $nodes = $this->loadChunk(array_keys($chunk));
      foreach ($chunk as $nid => $date) {
        if ($limit > 0 && $stats['restored'] >= $limit) {
          break 2;
        }
        $node = $nodes[$nid] ?? NULL;
        if (!$node instanceof NodeInterface || $node->bundle() !== 'event') {
          $stats['not_an_event']++;
        }
        elseif (!$node->get('field_event_date')->isEmpty()) {
          $stats['has_date']++;
        }
        elseif (!$this->isDate($date)) {
          $stats['invalid_date']++;
        }
        else {
          $stats['restored']++;
          if (!$dry_run) {
            $this->write($node, $date, 'Restored the date of the event from the previous site.');
            $this->log($node, $date, $batch_id);
          }
        }
      }
    }
    return $stats;
  }

  /**
   * Empties the dates that one run filled, unless an editor changed them.
   *
   * @return array<string, int>
   *   Number of events per outcome.
   */
  public function undo(string $batch_id, bool $dry_run = TRUE): array {
    $stats = ['undone' => 0, 'changed_since' => 0, 'missing' => 0];
    $dates = $this->database->select('saho_timeline_dates_log', 'l')
      ->fields('l', ['nid', 'extracted_date'])
      ->condition('status', 'restored')
      ->condition('batch_id', $batch_id)
      ->execute()->fetchAllKeyed();
    foreach (array_chunk($dates, self::CHUNK, TRUE) as $chunk) {
      $nodes = $this->loadChunk(array_keys($chunk));
      foreach ($chunk as $nid => $date) {
        $node = $nodes[$nid] ?? NULL;
        if (!$node instanceof NodeInterface) {
          $stats['missing']++;
        }
        elseif ($node->get('field_event_date')->value !== $date) {
          $stats['changed_since']++;
        }
        else {
          $stats['undone']++;
          if (!$dry_run) {
            $this->write($node, NULL, 'Removed the restored date of the event.');
            $this->database->update('saho_timeline_dates_log')
              ->fields(['status' => 'rolled_back', 'changed' => $this->time->getCurrentTime()])
              ->condition('nid', $nid)
              ->condition('status', 'restored')
              ->condition('batch_id', $batch_id)
              ->execute();
          }
        }
      }
    }
    return $stats;
  }

  /**
   * Loads nodes without keeping earlier ones in memory.
   *
   * @return \Drupal\node\NodeInterface[]
   *   Nodes keyed by ID.
   */
  private function loadChunk(array $nids): array {
    $storage = $this->entityTypeManager->getStorage('node');
    $storage->resetCache();
    return $storage->loadMultiple($nids);
  }

  /**
   * Saves the date as a new revision, keeping the "last updated" time.
   */
  private function write(NodeInterface $node, ?string $date, string $message): void {
    $node->set('field_event_date', $date);
    $node->setNewRevision();
    $node->setRevisionLogMessage($message);
    $node->setRevisionCreationTime($this->time->getCurrentTime());
    // The site account. Otherwise the last editor or the owner of the page
    // would get the credit for this revision.
    $node->setRevisionUserId(1);
    // Keeps the changed time.
    $node->setSyncing(TRUE);
    // The search index does not contain the date.
    // @phpstan-ignore-next-line
    $node->search_api_skip_tracking = TRUE;
    // Core announces a change of the event lists once per process. Visitors
    // rebuild those lists while this runs, so announce it for every event.
    $this->cacheTags->reset();
    $node->save();
  }

  /**
   * Records a restored date.
   */
  private function log(NodeInterface $node, string $date, string $batch_id): void {
    $now = $this->time->getCurrentTime();
    $this->database->insert('saho_timeline_dates_log')->fields([
      'nid' => $node->id(),
      'extracted_date' => $date,
      'precision' => 'day',
      'confidence' => 1,
      'method' => 'd7_field',
      'status' => 'restored',
      'batch_id' => $batch_id,
      'created' => $now,
      'changed' => $now,
    ])->execute();
  }

  /**
   * Tells whether a text is a real date.
   */
  private function isDate(string $date): bool {
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
  }

}
