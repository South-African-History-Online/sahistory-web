<?php

/**
 * @file
 * Deploy hooks for saho_linkfix (run by drush deploy:hook after cim).
 */

/**
 * Redirect popular missing pages from the weekly link-rot report (#623).
 */
function saho_linkfix_deploy_redirect_popular_missing_pages(): string {
  $targets = [
    'about' => '/about-us',
    'article/1946-african-mine-workers-strike' => '/article/african-mine-workers-strike-1946',
    'article/bantu' => '/article/defining-term-bantu',
    'article/khoikhoi' => '/article/khoisan',
    'article/south-african-student-organisation-leaders"' => '/article/south-african-student-organisation-leaders',
    'archive/i-am-prepared-die-nelson-mandelas-statement-dock-opening-defence-case-rivonia-trial-pretoria' => '/archive/i-am-prepared-die-nelson-mandelas-statement-dock-opening-defence-case-rivonia-trial',
    'feed' => '/rss.xml',
    'history-classroom' => '/classroom',
    'pages/places/villages/gauteng/pretoria.php' => '/place/pretoria-now-known-tshwane',
    'people/organisations/south-african-student-organisation-saso' => '/article/south-african-student-organisation-saso',
    'place/lilliesleaf-farm' => '/place/liliesleaf-farm-rivonia-johannesburg',
  ];
  $specs = [];
  foreach ($targets as $source => $target) {
    $specs[] = ['source_path' => $source, 'uri' => 'internal:' . $target];
  }
  $result = \Drupal::service('saho_linkfix.redirect_writer')->apply($specs, ['dry_run' => FALSE]);
  return sprintf('Created %d redirects, %d already existed.', $result['stats']['created'], $result['stats']['skipped_existing']);
}

/**
 * Redirect the old Black Consciousness addresses people still type (#748).
 */
function saho_linkfix_deploy_redirect_black_consciousness(): string {
  $specs = [];
  foreach (['', '/biko/history', '/index.htm'] as $suffix) {
    $specs[] = [
      'source_path' => 'pages/governance-projects/black-consciousness' . $suffix,
      'uri' => 'internal:/article/black-consciousness-movement-bcm',
    ];
  }
  $result = \Drupal::service('saho_linkfix.redirect_writer')->apply($specs, ['dry_run' => FALSE]);
  return sprintf('Created %d redirects, %d already existed.', $result['stats']['created'], $result['stats']['skipped_existing']);
}
