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

/**
 * Fill in the empty synopsis of the classroom topic pages.
 *
 * Search results show the synopsis. Without one they showed an image caption,
 * a heading or a note to editors. A synopsis an editor has written is kept.
 */
function saho_classroom_deploy_topic_synopses(): string {
  $synopses = [
    150257 => 'Overview of the French Revolution for Grade 10 History: liberty, equality, fraternity and individual freedom in the late 18th century.',
    150258 => 'Key terms for the French Revolution, explained for Grade 10 History, Topic 3.',
    150259 => 'What were the causes of the French Revolution? Grade 10 History essay questions with worked answers and past exam papers.',
    150260 => 'Source-based questions on the French Revolution for Grade 10 History, with sources on Robespierre, Versailles and the Rights of Man.',
    150310 => 'Overview for Grade 10 History: Ming China, the Songhai empire, Mughal India and Europe before European expansion.',
    150311 => 'Key terms for the world around 1600, explained for Grade 10 History, Topic 1.',
    150455 => 'How and why Europe colonised large parts of the world, and what it meant for the colonised. Overview for Grade 10 History, Topic 2.',
    150457 => 'Key terms for European expansion and conquest, explained for Grade 10 History, Topic 2.',
    150458 => 'Grade 10 History essay on the impact of the slave trade and colonisation on indigenous societies at the Cape, with past exam papers.',
    150459 => 'Source-based questions on European expansion and conquest for Grade 10 History, Topic 2, with past exam papers.',
    150514 => 'Source-based questions on the Mfecane and southern Africa after 1750, from the Grade 10 History exemplar paper.',
    150636 => "Shaka Zulu's legacy: Grade 10 History essay questions and answers on southern Africa after 1750, with sources.",
    150576 => 'Key terms for the South African War and Union, explained for Grade 10 History, Topic 6.',
    150577 => 'The impact of the 1913 Land Act: Grade 10 History essay questions and answers, with past exam papers.',
    150578 => 'Source-based questions and answers on the 1913 Land Act for Grade 10 History, Topic 6, with past exam papers.',
    150631 => 'Gold on the Witwatersrand, mining, migrant labour and the South African War. Overview for Grade 10 History, Topic 6.',
    150760 => 'What is communism, and how did it come to Russia? Overview of Russia from 1900 to 1940 for Grade 11 History, Topic 1.',
    150761 => 'Key terms for communism in Russia, from Bolshevik to capitalism, explained for Grade 11 History, Topic 1.',
    150763 => 'To what extent did Stalin transform Russia into a superpower by 1939? Grade 11 History essay question with a worked answer.',
    150764 => 'Source-based questions on communism in Russia for Grade 11 History, with tips on how to answer them.',
    150865 => 'Overview of capitalism in the USA from 1900 to 1940 for Grade 11 History, Topic 2.',
    150882 => 'Key terms for capitalism in the USA, such as the American Dream, explained for Grade 11 History, Topic 2.',
    150883 => "Did Roosevelt's New Deal succeed against the Great Depression? Grade 11 History essay question with a worked answer.",
    150884 => 'Source-based questions on the Great Depression and capitalism in the USA for Grade 11 History, Topic 2.',
    150989 => 'How ideas of race and eugenics were used in the late 19th and 20th centuries. Overview for Grade 11 History, Topic 3.',
    150994 => 'Key terms for ideas of race and Nazi Germany, explained for Grade 11 History, Topic 3.',
    150995 => 'Grade 11 History essays on ideas of race: government policy towards Aboriginal Australians, and Nazi Germany, with worked answers.',
    150996 => 'Source-based questions on Nazi Germany, the Nuremberg laws and the Holocaust for Grade 11 History, Topic 3.',
    124422 => 'Timeline of nationalism in South Africa from 1902, for Grade 11 History, Topic 4.',
    151091 => 'Overview of nationalism in South Africa, Africa and the Middle East for Grade 11 History, Topic 4.',
    151092 => 'Key terms for nationalism, explained for Grade 11 History, Topic 4.',
    151094 => 'How did the loss of rights in the early 1900s lead to African nationalism? Grade 11 History essay question with a worked answer.',
    151095 => 'Source-based questions on Afrikaner nationalism and the Six-Day War for Grade 11 History, Topic 4.',
  ];
  $filled = 0;
  foreach (\Drupal::entityTypeManager()->getStorage('node')->loadMultiple(array_keys($synopses)) as $nid => $node) {
    if (!$node->hasField('field_synopsis') || !$node->get('field_synopsis')->isEmpty()) {
      continue;
    }
    $node->set('field_synopsis', ['value' => $synopses[$nid], 'format' => 'plain_text']);
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Added a synopsis for search results.');
    $node->setRevisionCreationTime(\Drupal::time()->getRequestTime());
    $node->save();
    $filled++;
  }
  return sprintf('Filled in the synopsis of %d classroom pages.', $filled);
}
