<?php

declare(strict_types=1);

namespace Drupal\saho_timeline_dates\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsChecksumInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\node\NodeInterface;

/**
 * Puts back titles and fields that the move from Drupal 7 lost (#765).
 *
 * Only empty fields are filled, and only titles that are still cut off are
 * changed. Every write is a new revision that names the run, which undo()
 * looks for.
 */
final class EventRestorer {

  private const CHUNK = 100;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TimeInterface $time,
    private readonly CacheTagsChecksumInterface $cacheTags,
  ) {}

  /**
   * Restores titles and fields.
   *
   * @param array<int, array{was: string, title: string, fields: array<string, array>, caption_image?: int, type?: string}> $rows
   *   The title now, the full title and the field values keyed by node ID. The
   *   type is the content type, 'event' when left out. A file or picture is
   *   given by its uri when its ID is not known.
   * @param string $batch_id
   *   Name of this run, for undo().
   * @param bool $dry_run
   *   Whether to only count.
   * @param int $limit
   *   Most events to change in this run, 0 for all.
   *
   * @return array<string, int>
   *   Number of events per outcome, and of values per field.
   */
  public function restore(array $rows, string $batch_id, bool $dry_run = TRUE, int $limit = 0): array {
    $stats = ['restored' => 0, 'nothing_to_do' => 0, 'title_changed_since' => 0, 'other_type' => 0, 'title' => 0];
    foreach (array_chunk($rows, self::CHUNK, TRUE) as $chunk) {
      $nodes = $this->loadChunk(array_keys($chunk));
      foreach ($chunk as $nid => $row) {
        if ($limit > 0 && $stats['restored'] >= $limit) {
          break 2;
        }
        $node = $nodes[$nid] ?? NULL;
        if (!$node instanceof NodeInterface || $node->bundle() !== ($row['type'] ?? 'event')) {
          $stats['other_type']++;
          continue;
        }
        $title = $this->normalize((string) $node->label());
        $values = array_filter(
          $row['fields'],
          static fn (string $field): bool => $node->hasField($field) && $node->get($field)->isEmpty(),
          ARRAY_FILTER_USE_KEY,
        );
        foreach ($values as $field => $items) {
          if (isset($items[0]['uri'])) {
            $values[$field] = $this->files($items, $dry_run);
            $missing = count($items) - count($values[$field]);
            if ($missing > 0) {
              $stats['file_missing'] = ($stats['file_missing'] ?? 0) + $missing;
            }
          }
        }
        $values = array_filter($values);
        // A caption belongs to its picture, which an editor may have replaced.
        if (isset($values['field_node_image_caption'])) {
          $image = $values['field_event_image'][0]['target_id'] ?? $node->get('field_event_image')->target_id;
          if ((int) $image !== $row['caption_image']) {
            unset($values['field_node_image_caption']);
          }
        }
        // An event with a new title or text may be about something else now.
        if ($title !== $this->normalize($row['title'])) {
          if ($title !== $this->normalize($row['was'])) {
            $stats['title_changed_since']++;
            continue;
          }
          if (!isset($row['fields']['body']) || isset($values['body'])) {
            $values['title'] = $row['title'];
          }
        }
        if ($values === []) {
          $stats['nothing_to_do']++;
          continue;
        }
        $stats['restored']++;
        foreach (array_keys($values) as $field) {
          $stats[$field] = ($stats[$field] ?? 0) + 1;
        }
        if (!$dry_run) {
          $this->write($node, $values, $this->message($batch_id));
        }
      }
    }
    return $stats;
  }

  /**
   * Takes back one run, except for events that an editor changed since.
   *
   * @return array<string, int>
   *   Number of events per outcome.
   */
  public function undo(string $batch_id, bool $dry_run = TRUE): array {
    $stats = ['undone' => 0, 'changed_since' => 0];
    /** @var \Drupal\node\NodeStorageInterface $storage */
    $storage = $this->entityTypeManager->getStorage('node');
    $revisions = $storage->getQuery()
      ->allRevisions()
      ->accessCheck(FALSE)
      ->condition('revision_log', $this->message($batch_id))
      ->execute();
    foreach (array_chunk($revisions, self::CHUNK, TRUE) as $chunk) {
      $nodes = $this->loadChunk(array_values($chunk));
      foreach ($chunk as $vid => $nid) {
        $node = $nodes[$nid];
        $restored = $storage->loadRevision($vid);
        $before_id = $storage->getQuery()
          ->allRevisions()
          ->accessCheck(FALSE)
          ->condition('nid', $nid)
          ->condition('vid', $vid, '<')
          ->sort('vid', 'DESC')
          ->range(0, 1)
          ->execute();
        $before = $before_id ? $storage->loadRevision(key($before_id)) : NULL;
        if (!$before instanceof NodeInterface || !$restored instanceof NodeInterface) {
          $stats['changed_since']++;
          continue;
        }
        $values = [];
        // An edit without a new revision overwrites the restored one, but moves
        // the changed time, which restore() keeps.
        if ($restored->getChangedTime() === $before->getChangedTime()) {
          foreach (['title', 'body', ...array_keys($node->getFieldDefinitions())] as $field) {
            if (($field === 'title' || $field === 'body' || str_starts_with($field, 'field_'))
              && !$restored->get($field)->equals($before->get($field))) {
              $values[$field] = $before->get($field)->getValue();
            }
          }
        }
        $untouched = array_filter(
          array_keys($values),
          static fn (string $field): bool => $node->get($field)->equals($restored->get($field)),
        );
        if ($values === [] || count($untouched) !== count($values)) {
          $stats['changed_since']++;
          continue;
        }
        $stats['undone']++;
        if (!$dry_run) {
          $this->write($node, $values, "Took back the restored title and fields ($batch_id).");
        }
      }
    }
    return $stats;
  }

  /**
   * The revision message by which undo() finds the events of a run.
   */
  private function message(string $batch_id): string {
    // Runs from before the prefixes must keep their exact message.
    return match (strstr($batch_id, '-', TRUE)) {
      'wording' => "Corrected old wording in the title ($batch_id).",
      'pages' => "Restored lost parts of the page from the previous site ($batch_id).",
      default => "Restored lost parts of the event from the previous site ($batch_id).",
    };
  }

  /**
   * Finds the files of a field by their place on disk.
   *
   * The move lost the records of some files that are still on the server, so a
   * missing record is made again.
   *
   * @return array[]
   *   The field values, without files that are not on the server.
   */
  private function files(array $items, bool $dry_run): array {
    $storage = $this->entityTypeManager->getStorage('file');
    $values = [];
    foreach ($items as $item) {
      $uri = $item['uri'];
      if (!str_starts_with($uri, 'public://') || !is_file($uri)) {
        continue;
      }
      $file = current($storage->loadByProperties(['uri' => $uri]));
      if (!$file && !$dry_run) {
        $file = $storage->create(['uri' => $uri, 'uid' => 1, 'status' => 1]);
        $file->save();
      }
      unset($item['uri']);
      $values[] = ['target_id' => $file ? $file->id() : 0] + $item;
    }
    return $values;
  }

  /**
   * Makes titles comparable that differ only in spaces.
   */
  private function normalize(string $title): string {
    return trim((string) preg_replace('/\s+/u', ' ', $title));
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
   * Saves a new revision, keeping the "last updated" time.
   */
  private function write(NodeInterface $node, array $values, string $message): void {
    foreach ($values as $field => $value) {
      $node->set($field, $value);
    }
    $node->setNewRevision();
    $node->setRevisionLogMessage($message);
    $node->setRevisionCreationTime($this->time->getCurrentTime());
    // The site account. Otherwise the last editor or the owner of the page
    // would get the credit for this revision.
    $node->setRevisionUserId(1);
    // Keeps the changed time.
    $node->setSyncing(TRUE);
    // Core announces a change of the event lists once per process. Visitors
    // rebuild those lists while this runs, so announce it for every event.
    $this->cacheTags->reset();
    $node->save();
  }

}
