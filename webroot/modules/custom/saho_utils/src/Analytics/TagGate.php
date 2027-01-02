<?php

declare(strict_types=1);

namespace Drupal\saho_utils\Analytics;

/**
 * Decides where the Google Analytics tag may load.
 *
 * Error pages and non-production hosts were counted as visits: about 530,000
 * page views on the 403 and 404 pages in 2026.
 */
final class TagGate {

  /**
   * The hosts whose visits belong in the Analytics property.
   */
  public const HOSTS = ['sahistory.org.za', 'www.sahistory.org.za'];

  /**
   * Whether the tag may load for this host and response status.
   */
  public static function allows(string $host, ?int $status): bool {
    return in_array(strtolower($host), self::HOSTS, TRUE) && !in_array($status, [403, 404], TRUE);
  }

  /**
   * Removes everything the google_analytics module attached to the page.
   */
  public static function strip(array &$attachments): void {
    $attached = &$attachments['#attached'];
    $attached['html_head'] = array_values(array_filter(
      $attached['html_head'] ?? [],
      static fn (array $item): bool => !str_starts_with((string) ($item[1] ?? ''), 'google_analytics_tracking_'),
    ));
    $attached['library'] = array_values(array_filter(
      $attached['library'] ?? [],
      static fn (string $library): bool => !str_starts_with($library, 'google_analytics/'),
    ));
    unset($attached['drupalSettings']['google_analytics']);
  }

}
