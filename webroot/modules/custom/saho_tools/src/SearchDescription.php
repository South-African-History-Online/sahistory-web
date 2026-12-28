<?php

namespace Drupal\saho_tools;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Unicode;

/**
 * Finds text worth showing under a search result.
 */
final class SearchDescription {

  /**
   * Listing pages, which have no text of their own to use.
   */
  public const PAGES = [
    '/caps-documents' => 'The CAPS curriculum documents for South African schools, by phase and grade, ready to download from South African History Online.',
    '/classroom' => 'History lessons for South African classrooms, by grade and CAPS topic: overviews, essay questions, source-based questions, glossaries and presentations.',
    '/this-day-in-history' => 'What happened on this day in South African and African history: events, births and deaths for every day of the year.',
  ];

  /**
   * Skips an opening image caption or short heading.
   *
   * A short line with a number stays: in a timeline it is the date.
   *
   * @param string $html
   *   The body of a page.
   *
   * @return string|null
   *   The text after it, or NULL when the body already starts well.
   */
  public static function skipOpening(string $html): ?string {
    $blocks = preg_split('#</(?:p|h[1-6]|div|figure|figcaption|li|td)>#i', $html);
    $blocks = array_map(static fn (string $block): string => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', Html::decodeEntities(strip_tags(str_replace('<', ' <', $block))))), $blocks);
    $blocks = array_values(array_filter($blocks, static fn (string $block): bool => $block !== ''));

    $skip = 0;
    foreach (array_slice($blocks, 0, 3) as $index => $block) {
      if (mb_strlen($block) <= 300 && preg_match('/image\s*source\W*$/i', $block)) {
        $skip = $index + 1;
      }
    }
    while (isset($blocks[$skip]) && mb_strlen($blocks[$skip]) < 25 && !preg_match('/\d/', $blocks[$skip])) {
      $skip++;
    }

    $text = implode(' ', array_slice($blocks, $skip));
    return $skip && $text !== '' ? Unicode::truncate($text, 300, TRUE, TRUE) : NULL;
  }

}
