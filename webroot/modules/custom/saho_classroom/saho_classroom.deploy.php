<?php

/**
 * @file
 * Deploy hooks for saho_classroom, run by `drush deploy` on every environment.
 */

declare(strict_types=1);

/**
 * Reproducibly sync presentation decks from module JSON into nodes.
 *
 * Runs on every deploy so committed slide-schema decks build/update their
 * presentation nodes identically on local, staging and production. Idempotent:
 * matches nodes by a deterministic UUID and preserves editorial publish state.
 */
function saho_classroom_deploy_sync_decks(array &$sandbox): string {
  $terms = \Drupal::service('saho_classroom.term_seeder')->seed();
  $decks = \Drupal::service('saho_classroom.deck_sync')->syncAll();
  return sprintf(
    'Classroom: terms %d created / %d present; decks %d created, %d updated, %d skipped.',
    $terms['created'],
    $terms['existing'],
    $decks['created'],
    $decks['updated'],
    $decks['skipped'],
  );
}

/**
 * Retag the legacy corpus onto the CAPS model (fresh-install-safe).
 *
 * The retag lives as a post_update for existing environments, but installing
 * saho_classroom via config import (fresh prod) marks every MODULE_post_update_*
 * as already-run, so it would be skipped there. Deploy hooks are not name-matched
 * by that install step, so this wrapper guarantees the (idempotent, additive-only)
 * retag runs on the first `drush deploy` of any environment.
 */
function saho_classroom_deploy_retag_legacy_corpus(array &$sandbox): string {
  \Drupal::moduleHandler()->loadInclude('saho_classroom', 'php', 'saho_classroom.post_update');
  return saho_classroom_post_update_retag_legacy_corpus($sandbox);
}

/**
 * Create 301s for the retired classroom views (fresh-install-safe).
 *
 * Same rationale as saho_classroom_deploy_retag_legacy_corpus(): guarantees the
 * idempotent redirect creation runs on fresh installs where the matching
 * post_update is auto-marked complete by config import.
 */
function saho_classroom_deploy_redirect_retired_views(array &$sandbox): string {
  \Drupal::moduleHandler()->loadInclude('saho_classroom', 'php', 'saho_classroom.post_update');
  return saho_classroom_post_update_redirect_retired_views($sandbox);
}

/**
 * Backfill field_caps_topic from same-topic siblings on legacy articles.
 *
 * The retag migration tagged most "History Grade N - Topic M ..." companion
 * articles with their CAPS topic, but missed some (e.g. the Grade 11 Topic 4
 * Contextual Overview) - and without the topic term the teacher CTA cannot
 * pair the article with its presentation deck and falls back to the generic
 * presentations browse page. Siblings share the "History Grade N - Topic M"
 * title prefix, so an untagged article inherits the topic its tagged siblings
 * agree on. Idempotent and additive-only: never overwrites an existing value,
 * skips prefixes whose tagged siblings disagree.
 */
function saho_classroom_deploy_backfill_sibling_caps_topics(array &$sandbox): string {
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $nids = $storage->getQuery()
    ->accessCheck(FALSE)
    ->condition('type', 'article')
    ->condition('title', 'History Grade %', 'LIKE')
    ->execute();
  if (!$nids) {
    return 'No legacy grade-topic articles found.';
  }

  // Group by the "History Grade N - Topic M" prefix and collect each group's
  // agreed topic term from the already-tagged members.
  $groups = [];
  foreach ($storage->loadMultiple($nids) as $node) {
    if (!preg_match('/^(History Grade \d+ - Topic \d+)\b/', (string) $node->label(), $m)) {
      continue;
    }
    $groups[$m[1]][] = $node;
  }

  $filled = 0;
  $conflicts = [];
  foreach ($groups as $prefix => $nodes) {
    $topics = [];
    foreach ($nodes as $node) {
      if ($node->hasField('field_caps_topic') && !$node->get('field_caps_topic')->isEmpty()) {
        $topics[(int) $node->get('field_caps_topic')->target_id] = TRUE;
      }
    }
    if (count($topics) !== 1) {
      if (count($topics) > 1) {
        $conflicts[] = $prefix;
      }
      continue;
    }
    $topic_id = array_key_first($topics);
    foreach ($nodes as $node) {
      if ($node->hasField('field_caps_topic') && $node->get('field_caps_topic')->isEmpty()) {
        $node->set('field_caps_topic', $topic_id);
        $node->setNewRevision(FALSE);
        $node->setSyncing(TRUE);
        $node->save();
        $filled++;
      }
    }
  }

  $message = sprintf('Backfilled field_caps_topic on %d legacy grade-topic articles.', $filled);
  if ($conflicts) {
    $message .= ' Skipped conflicting prefixes: ' . implode('; ', $conflicts) . '.';
  }
  return $message;
}

/**
 * Add the topic name to classroom titles that only gave a topic number.
 *
 * Learners search for "French Revolution grade 10", not only for "Topic 3".
 * Titles that no longer look like "Grade N - Topic M Something" are left
 * alone, and pathauto keeps the existing address.
 */
function saho_classroom_deploy_name_topics_in_titles(): string {
  $topics = [
    'History Grade 10 - Topic 1: The world around 1600' => [
      150310 => 'Overview',
      150311 => 'Glossary',
    ],
    'History Grade 10 - Topic 2: European expansion and conquest' => [
      150455 => 'Overview',
      150457 => 'Glossary',
      150458 => 'Essay questions',
      150459 => 'Source-based questions',
    ],
    'History Grade 10 - Topic 3: The French Revolution' => [
      150257 => 'Overview',
      150258 => 'Glossary',
      150259 => 'Essay questions',
      150260 => 'Source-based questions',
    ],
    'History Grade 10 - Topic 4: Southern Africa after 1750' => [
      150514 => 'Source-based questions',
      150636 => 'Essay questions and answers',
    ],
    'History Grade 10 - Topic 6: South African War and Union' => [
      150576 => 'Glossary',
      150577 => 'Essay questions and answers',
      150578 => 'Source-based questions and answers',
      150631 => 'Overview',
    ],
    'History Grade 11 - Topic 1: Communism in Russia' => [
      150760 => 'Overview',
      150761 => 'Glossary',
      150763 => 'Essay questions',
      150764 => 'Source-based questions',
    ],
    'History Grade 11 - Topic 2: Capitalism in the USA' => [
      150865 => 'Overview',
      150882 => 'Glossary',
      150883 => 'Essay questions',
      150884 => 'Source-based questions',
    ],
    'History Grade 11 - Topic 3: Ideas of race' => [
      150989 => 'Overview',
      150994 => 'Glossary',
      150995 => 'Essay questions',
      150996 => 'Source-based questions',
    ],
    'History Grade 11 - Topic 4: Nationalism' => [
      124422 => 'Timeline',
      151091 => 'Overview',
      151092 => 'Glossary',
      151094 => 'Essay questions',
      151095 => 'Source-based questions',
    ],
  ];
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $changed = 0;
  foreach ($topics as $topic => $pages) {
    foreach ($storage->loadMultiple(array_keys($pages)) as $nid => $node) {
      if (!preg_match('/^(History )?Grade \d+ (- )?Topic \d+ [^:]+$/u', (string) $node->label())) {
        continue;
      }
      $node->setTitle($topic . ' - ' . $pages[$nid]);
      $node->setNewRevision(TRUE);
      $node->setRevisionLogMessage('Added the topic name to the title.');
      $node->setRevisionCreationTime(\Drupal::time()->getRequestTime());
      $node->save();
      $changed++;
    }
  }
  return sprintf('Named the topic in %d classroom titles.', $changed);
}
