<?php

declare(strict_types=1);

namespace Drupal\saho_timeline_dates\Drush\Commands;

use Drupal\saho_timeline_dates\Service\EventRestorer;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush commands that restore event titles and fields lost in the move.
 */
final class EventRestoreCommands extends DrushCommands {

  public function __construct(
    protected readonly EventRestorer $restorer,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('saho_timeline_dates.event_restorer'));
  }

  /**
   * Restore cut-off titles and the texts and fields lost in the move (#765).
   */
  #[CLI\Command(name: 'saho-events:restore')]
  #[CLI\Argument(name: 'file', description: 'Full path of the restore list (one JSON object per line).')]
  #[CLI\Option(name: 'dry-run', description: 'Report without writing (default). Use --no-dry-run to write.')]
  #[CLI\Option(name: 'limit', description: 'Most events to change this run (0 = all). Run again to continue.')]
  #[CLI\Option(name: 'wording', description: 'The list corrects wording in titles. Only changes the message of the revisions.')]
  public function restore(string $file, array $options = ['dry-run' => TRUE, 'limit' => 0, 'wording' => FALSE]): void {
    if (!is_readable($file)) {
      throw new \InvalidArgumentException("Cannot read $file.");
    }
    $rows = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
      $row = json_decode($line, TRUE, 512, JSON_THROW_ON_ERROR);
      $rows[$row['nid']] = $row;
    }
    $kind = array_column($rows, 'type') === [] ? 'events' : 'pages';
    $batch_id = ($options['wording'] ? 'wording' : $kind) . '-' . date('Ymd-His');
    $stats = $this->restorer->restore($rows, $batch_id, (bool) $options['dry-run'], (int) $options['limit']);
    $this->io()->section($options['dry-run'] ? 'DRY RUN - nothing written' : "RESTORED (batch $batch_id)");
    $this->io()->table(['Stat', 'Count'], array_map(NULL, array_keys($stats), array_values($stats)));
    if (!$options['dry-run'] && $stats['restored'] > 0) {
      $this->io()->text("Undo with: drush saho-events:undo $batch_id --no-dry-run");
    }
  }

  /**
   * Undo one restore run. Events that an editor changed since are kept.
   */
  #[CLI\Command(name: 'saho-events:undo')]
  #[CLI\Argument(name: 'batch_id', description: 'The batch printed by :restore.')]
  #[CLI\Option(name: 'dry-run', description: 'Report without writing (default). Use --no-dry-run to write.')]
  public function undo(string $batch_id, array $options = ['dry-run' => TRUE]): void {
    $stats = $this->restorer->undo($batch_id, (bool) $options['dry-run']);
    $this->io()->table(['Stat', 'Count'], array_map(NULL, array_keys($stats), array_values($stats)));
  }

}
