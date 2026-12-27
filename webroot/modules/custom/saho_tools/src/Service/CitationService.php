<?php

namespace Drupal\saho_tools\Service;

use Drupal\Component\Utility\Html;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\saho_refs\DisplayRefService;
use Drupal\saho_tools\Schema\SchemaDates;

/**
 * Service for generating citations.
 *
 * @category SAHO
 * @package Drupal\saho_tools\Service
 * @author South African History Online
 * @license GPL-2.0-or-later
 * @link https://sahistory.org.za
 */
class CitationService {
  use StringTranslationTrait;

  /**
   * MLA month abbreviations (May, June and July stay unabbreviated).
   */
  protected const MLA_MONTHS = [
    'January' => 'Jan.', 'February' => 'Feb.', 'March' => 'Mar.',
    'April' => 'Apr.', 'May' => 'May', 'June' => 'June', 'July' => 'July',
    'August' => 'Aug.', 'September' => 'Sept.', 'October' => 'Oct.',
    'November' => 'Nov.', 'December' => 'Dec.',
  ];

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The date formatter.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected $dateFormatter;

  /**
   * The file URL generator.
   *
   * @var \Drupal\Core\File\FileUrlGeneratorInterface
   */
  protected $fileUrlGenerator;

  /**
   * The optional display reference service (saho_refs).
   *
   * @var \Drupal\saho_refs\DisplayRefService|null
   */
  protected $displayRef;

  /**
   * Constructs a CitationService object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date_formatter
   *   The date formatter.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $file_url_generator
   *   The file URL generator.
   * @param \Drupal\saho_refs\DisplayRefService|null $display_ref
   *   The display reference service, or NULL when saho_refs is not installed.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    DateFormatterInterface $date_formatter,
    FileUrlGeneratorInterface $file_url_generator,
    ?DisplayRefService $display_ref = NULL,
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->dateFormatter = $date_formatter;
    $this->fileUrlGenerator = $file_url_generator;
    $this->displayRef = $display_ref;
  }

  /**
   * Generates citations for a node in different formats.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to generate citations for.
   *
   * @return array
   *   An array of citations in different formats.
   */
  public function generateCitations(NodeInterface $node) {
    // Extract node data.
    $data = $this->extractNodeData($node);

    $creators = $this->readNames($node, ['field_original_creator', 'field_author']);
    if ($creators) {
      return $this->generateArchivedWorkCitations($data, $creators, $this->originalDate($node));
    }

    // Generate citations in different formats.
    return [
      'harvard' => $this->generateHarvardCitation($data),
      'apa' => $this->generateApaCitation($data),
      'oxford' => $this->generateOxfordCitation($data),
      'mla' => $this->generateMlaCitation($data),
      'chicago' => $this->generateChicagoCitation($data),
      'bibtex' => $this->generateBibtexCitation($data),
      'ris' => $this->generateRisCitation($data),
    ];
  }

  /**
   * Reads names from the first of the given fields that has any.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param string[] $field_names
   *   The fields, in order of preference.
   *
   * @return string[]
   *   The names, or an empty array when nobody is recorded.
   */
  protected function readNames(NodeInterface $node, array $field_names): array {
    foreach ($field_names as $field_name) {
      if (!$node->hasField($field_name)) {
        continue;
      }
      $names = array_column($node->get($field_name)->getValue(), 'value');
      $names = array_map(fn($name) => trim(preg_replace('/\s+/u', ' ', strip_tags($name))), $names);
      $names = array_values(array_filter($names, 'strlen'));
      if ($names) {
        return $names;
      }
    }
    return [];
  }

  /**
   * Finds the first publication date of the work.
   *
   * @return string|null
   *   'Y-m-d', 'Y-m' or 'Y', or NULL when unknown.
   */
  protected function originalDate(NodeInterface $node): ?string {
    foreach (['field_archive_publication_date', 'field_publication_date_archive'] as $field_name) {
      if ($node->hasField($field_name) && !$node->get($field_name)->isEmpty()) {
        $date = SchemaDates::normalize((string) $node->get($field_name)->getValue()[0]['value']);
        if ($date !== NULL) {
          return $date;
        }
      }
    }
    return NULL;
  }

  /**
   * Cites a work by someone else, with SAHO as the archive that holds it.
   *
   * @param array $data
   *   The node data for citation generation.
   * @param string[] $creators
   *   The original creators.
   * @param string|null $date
   *   The first publication date as 'Y-m-d', 'Y-m' or 'Y'.
   *
   * @return array
   *   The same formats as generateCitations().
   */
  protected function generateArchivedWorkCitations(array $data, array $creators, ?string $date): array {
    $site = $data['site_name'];
    $url = $data['url'];
    $title = trim($data['title']);
    $html_title = Html::escape($title);
    $title_stop = preg_match('/[.?!]$/', $title) ? '' : '.';
    $names = count($creators) > 1
      ? implode(', ', array_slice($creators, 0, -1)) . ' and ' . end($creators)
      : $creators[0];
    $names = Html::escape($names);
    // A name such as "Smith, J." already ends the sentence.
    $names_stop = rtrim($names, '.') . '.';

    [$year, $month, $day] = array_pad(explode('-', (string) $date), 3, NULL);
    $month_name = $month ? date('F', mktime(0, 0, 0, (int) $month, 1)) : '';
    $day = (int) $day ?: '';
    $day_month = trim($day . ' ' . $month_name);
    $month_day = trim($month_name . ' ' . $day);
    $year = $year ?: 'n.d.';
    $day_month_year = trim($day_month . ' ' . $year);
    $accessed = (new DrupalDateTime($data['accessed_date']))->format('j F Y');

    $date_stop = rtrim($month_day . ($day ? ', ' : ' ') . $year, '.') . '.';
    $citations = [
      'harvard' => sprintf("%s (%s) '%s'%s. Archived by <em>%s</em>. Available at: %s (Accessed: %s).",
        $names, $year, $html_title, $day_month ? ', ' . $day_month : '', $site, $url, $accessed),
      'apa' => sprintf('%s (%s). <em>%s</em>%s Archived by %s. Retrieved from %s',
        $names_stop, $year . ($month_day ? ', ' . $month_day : ''), $html_title, $title_stop, $site, $url),
      'oxford' => sprintf("%s, '%s', %s, archived by <em>%s</em> [website], %s, (accessed %s).",
        $names, $html_title, $day_month_year, $site, $url, $accessed),
      'mla' => sprintf('%s "%s" %s <em>%s</em>, %s. Accessed %s.',
        $names_stop, $html_title . $title_stop, $date ? strtr($day_month_year, self::MLA_MONTHS) . '.' : '', $site, $url, strtr($accessed, self::MLA_MONTHS)),
      'chicago' => sprintf('%s "%s" %s Archived by %s. %s.',
        $names_stop, $html_title . $title_stop, trim($date_stop), $site, $url),
    ];
    $citations = array_map(fn($citation) => str_replace('  ', ' ', $citation), $citations);

    $bibtex = [
      'author = {' . implode(' and ', array_map(fn($name) => '{' . $this->escapeBibtex($name) . '}', $creators)) . '}',
      'title = {{' . $this->escapeBibtex($title) . '}}',
      $date ? 'year = {' . $year . '}' : NULL,
      $date ? 'date = {' . $date . '}' : NULL,
      'url = {' . $url . '}',
      'urldate = {' . date('Y-m-d') . '}',
      'note = {Archived by ' . $site . '}',
    ];
    $citations['bibtex'] = '@online{' . $this->generateCiteKey($title, $date ? $year : '') . ",\n  "
      . implode(",\n  ", array_filter($bibtex)) . "\n}";

    $ris = ['TY  - ELEC'];
    foreach ($creators as $creator) {
      $ris[] = 'AU  - ' . $creator;
    }
    $ris[] = 'TI  - ' . $title;
    if ($date) {
      $ris[] = 'PY  - ' . $year;
      $ris[] = 'DA  - ' . str_replace('-', '/', $date);
    }
    array_push($ris, 'UR  - ' . $url, 'Y2  - ' . date('Y/m/d'), 'DP  - ' . $site, 'ER  - ');
    $citations['ris'] = implode("\n", $ris) . "\n";

    return $citations;
  }

  /**
   * Extracts relevant data from a node for citation generation.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to extract data from.
   *
   * @return array
   *   An array of node data for citation generation.
   */
  public function extractNodeData(NodeInterface $node) {
    // Get the node title.
    $title = $node->getTitle();

    // Get the node URL - the permanent /ref/ address when available
    // (R3 #476): aliases change, references do not.
    $url = $node->toUrl()->setAbsolute()->toString();
    if ($this->displayRef) {
      $ref = $this->displayRef->getRef($node);
      if ($ref) {
        $url = Url::fromUserInput('/ref/' . $ref, ['absolute' => TRUE])->toString();
      }
    }

    // Get the node creation date.
    $created = $node->getCreatedTime();
    $created_date = DrupalDateTime::createFromTimestamp($created);
    $created_year = $created_date->format('Y');
    $created_formatted = $created_date->format('F j, Y');

    // A named author of a SAHO article, or SAHO itself. Not for places: there
    // the field mostly holds the person who entered the data.
    $author = $node->bundle() === 'place' ? NULL : $this->readNames($node, ['field_article_author'])[0] ?? NULL;

    // Get the current date for "accessed on" part of citations.
    $current_date = new DrupalDateTime();
    $accessed_date = $current_date->format('F j, Y');

    // Get image information if available.
    $image_info = $this->extractImageData($node);

    // Get content type specific information.
    $content_type_info = $this->getContentTypeSpecificInfo($node);

    // Return the extracted data.
    return [
      'title' => $title,
      'url' => $url,
      'created_year' => $created_year,
      'created_formatted' => $created_formatted,
      'author' => $author,
      'accessed_date' => $accessed_date,
      'site_name' => 'South African History Online',
      'image_info' => $image_info,
      'content_type_info' => $content_type_info,
    ];
  }

  /**
   * Extracts image data from a node for citation generation.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to extract image data from.
   *
   * @return array
   *   An array of image data for citation generation.
   */
  protected function extractImageData(NodeInterface $node) {
    $image_info = [
      'has_image' => FALSE,
      'image_title' => '',
      'image_alt' => '',
      'image_url' => '',
      'photographer' => '',
      'copyright' => '',
    ];

    // Check for common image field names.
    $image_field_names = [
      'field_image',
      'field_article_image',
      'field_bio_pic',
      'field_place_image',
      'field_event_image',
      'field_tdih_image',
      'field_archive_image',
    ];

    foreach ($image_field_names as $field_name) {
      if ($node->hasField($field_name) && !$node->get($field_name)->isEmpty()) {
        $image_field = $node->get($field_name);
        $image_info['has_image'] = TRUE;

        // Get image entity if it's a reference.
        if ($image_field->entity) {
          $image_entity = $image_field->entity;

          // Handle Media entity.
          if ($image_entity->getEntityTypeId() === 'media') {
            // Check entity has the hasField method (ContentEntityInterface)
            if (
                  method_exists($image_entity, 'hasField')
                  && $image_entity->hasField('field_media_image')
                  && method_exists($image_entity, 'get')
                  && !$image_entity->get('field_media_image')->isEmpty()
              ) {
              $file_entity = $image_entity->get('field_media_image')->entity;
              if ($file_entity) {
                // Check entity has the createFileUrl method (FileInterface)
                if (method_exists($file_entity, 'createFileUrl')) {
                  $image_info['image_url'] = $file_entity->createFileUrl(FALSE);
                }

                // Get alt and title if available.
                if (method_exists($image_entity, 'hasField') && $image_entity->hasField('field_media_image')) {
                  $image_info['image_alt'] = $image_entity->get('field_media_image')->alt ?? '';
                  $image_info['image_title'] = $image_entity->get('field_media_image')->title ?? '';
                }
              }
            }
          }
          // Handle File entity directly.
          elseif ($image_entity->getEntityTypeId() === 'file') {
            // Check if the entity has the createFileUrl method (FileInterface)
            if (method_exists($image_entity, 'createFileUrl')) {
              $image_info['image_url'] = $image_entity->createFileUrl(FALSE);
            }
            // Fallback to using file URL if createFileUrl is not available.
            elseif (method_exists($image_entity, 'getFileUri')) {
              $image_info['image_url'] = $this->fileUrlGenerator->generateAbsoluteString($image_entity->getFileUri());
            }

            // Get alt and title if available on the field.
            $image_info['image_alt'] = $image_field->alt ?? '';
            $image_info['image_title'] = $image_field->title ?? '';
          }
        }

        // Check for photographer or copyright information.
        if ($node->hasField('field_image_originator') && !$node->get('field_image_originator')->isEmpty()) {
          $image_info['photographer'] = $node->get('field_image_originator')->value;
        }

        if ($node->hasField('field_copyright') && !$node->get('field_copyright')->isEmpty()) {
          $image_info['copyright'] = $node->get('field_copyright')->value;
        }

        // We found an image, no need to check other fields.
        break;
      }
    }

    return $image_info;
  }

  /**
   * Gets content type specific information for citation generation.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to get content type specific information from.
   *
   * @return array
   *   An array of content type specific information.
   */
  protected function getContentTypeSpecificInfo(NodeInterface $node) {
    $info = [];
    $node_type = $node->getType();

    switch ($node_type) {
      case 'biography':
        if ($node->hasField('field_firstname') && !$node->get('field_firstname')->isEmpty()) {
          $info['first_name'] = $node->get('field_firstname')->value;
        }
        if ($node->hasField('field_lastnamebio') && !$node->get('field_lastnamebio')->isEmpty()) {
          $info['last_name'] = $node->get('field_lastnamebio')->value;
        }
        if ($node->hasField('field_dob') && !$node->get('field_dob')->isEmpty()) {
          $info['birth_date'] = $node->get('field_dob')->value;
        }
        if ($node->hasField('field_dod') && !$node->get('field_dod')->isEmpty()) {
          $info['death_date'] = $node->get('field_dod')->value;
        }
        break;

      case 'event':
        if ($node->hasField('field_event_date')
            && !$node->get('field_event_date')->isEmpty()) {
          $info['event_date'] = $node->get('field_event_date')->value;
        }
        break;

      case 'place':
        if ($node->hasField('field_geolocation') && !$node->get('field_geolocation')->isEmpty()) {
          $geolocation = $node->get('field_geolocation')->first();
          // Use getValue() to get the field item values as an array.
          if (method_exists($geolocation, 'getValue')) {
            $geo_values = $geolocation->getValue();
            $info['latitude'] = $geo_values['lat'] ?? NULL;
            $info['longitude'] = $geo_values['lng'] ?? NULL;
          }
        }
        break;

      case 'article':
        // Additional article-specific fields.
        if ($node->hasField('field_article_type') && !$node->get('field_article_type')->isEmpty()) {
          $info['article_type'] = $node->get('field_article_type')->value;
        }
        break;
    }

    // Add node type to the info array.
    $info['node_type'] = $node_type;

    return $info;
  }

  /**
   * Generates a Harvard style citation.
   *
   * @param array $data
   *   The node data for citation generation.
   *
   * @return string
   *   The Harvard style citation.
   */
  protected function generateHarvardCitation(array $data) {
    // Extract the creation date components.
    $created_date = new DrupalDateTime($data['created_formatted']);
    $created_day = $created_date->format('j');
    $created_month = $created_date->format('F');
    $created_year = $created_date->format('Y');

    // Extract the access date components.
    $access_date = new DrupalDateTime($data['accessed_date']);
    $access_day = $access_date->format('j');
    $access_month = $access_date->format('F');
    $access_year = $access_date->format('Y');

    // Harvard format for website: Author (Year) 'Article Title', Website Name,
    // Day Month. Available at: URL (Accessed: Day Month Year).
    $citation = sprintf(
          '%s (%s) \'%s\', <em>%s</em>, %s %s. Available at: %s (Accessed: %s %s %s).',
          $data['author'] ? Html::escape($data['author']) : '<em>' . $data['site_name'] . '</em>',
          $created_year,
          Html::escape($data['title']),
          $data['site_name'],
          $created_day,
          $created_month,
          $data['url'],
          $access_day,
          $access_month,
          $access_year
      );

    return $citation;
  }

  /**
   * Generates an APA style citation.
   *
   * @param array $data
   *   The node data for citation generation.
   *
   * @return string
   *   The APA style citation.
   */
  protected function generateApaCitation(array $data) {
    // Extract the creation date components.
    $created_date = new DrupalDateTime($data['created_formatted']);
    $created_day = $created_date->format('j');
    $created_month = $created_date->format('F');
    $created_year = $created_date->format('Y');

    // APA format for website: Author. (Year, Month Day). Title (in italics).
    // Website name. URL.
    $citation = sprintf(
          '%s. (%s, %s %s). <em>%s</em>. %s. %s',
          rtrim(Html::escape($data['author'] ?? $data['site_name']), '.'),
          $created_year,
          $created_month,
          $created_day,
          Html::escape($data['title']),
          $data['site_name'],
          $data['url']
      );

    return $citation;
  }

  /**
   * Generates an Oxford style citation.
   *
   * @param array $data
   *   The node data for citation generation.
   *
   * @return string
   *   The Oxford style citation.
   */
  protected function generateOxfordCitation(array $data) {
    // Extract the access date components.
    $access_date = new DrupalDateTime($data['accessed_date']);
    $access_day = $access_date->format('j');
    $access_month = $access_date->format('F');
    $access_year = $access_date->format('Y');

    // Oxford format for website: Website name, Page Title [website],
    // URL, (accessed Day Month Year).
    $citation = sprintf(
          '%s, %s [website], %s%s, (accessed %s %s %s).',
          $data['author'] ? Html::escape($data['author']) : '<em>' . $data['site_name'] . '</em>',
          Html::escape($data['title']),
          $data['author'] ? '<em>' . $data['site_name'] . '</em>, ' : '',
          $data['url'],
          $access_day,
          $access_month,
          $access_year
      );

    return $citation;
  }

  /**
   * Generates an MLA 9th edition citation.
   *
   * @param array $data
   *   The node data for citation generation.
   *
   * @return string
   *   The MLA style citation.
   */
  protected function generateMlaCitation(array $data) {
    $created_date = new DrupalDateTime($data['created_formatted']);
    $created = $created_date->format('j') . ' '
      . (self::MLA_MONTHS[$created_date->format('F')] ?? $created_date->format('F')) . ' '
      . $created_date->format('Y');

    $access_date = new DrupalDateTime($data['accessed_date']);
    $accessed = $access_date->format('j') . ' '
      . (self::MLA_MONTHS[$access_date->format('F')] ?? $access_date->format('F')) . ' '
      . $access_date->format('Y');

    // MLA 9 web page with a corporate author identical to the container:
    // start with the title, italicise the container, day-month-year dates.
    return sprintf(
      '%s"%s." <em>%s</em>, %s, %s. Accessed %s.',
      $data['author'] ? rtrim(Html::escape($data['author']), '.') . '. ' : '',
      Html::escape($data['title']),
      $data['site_name'],
      $created,
      $data['url'],
      $accessed
    );
  }

  /**
   * Generates a Chicago (17th edition, bibliography) citation.
   *
   * @param array $data
   *   The node data for citation generation.
   *
   * @return string
   *   The Chicago style citation.
   */
  protected function generateChicagoCitation(array $data) {
    $created_date = new DrupalDateTime($data['created_formatted']);
    $created = $created_date->format('F j, Y');

    // Chicago website citation with a corporate author: Author. "Title."
    // Site name. Month Day, Year. URL. (Access dates only appear when no
    // publication date exists, and every record carries one.)
    return sprintf(
      '%s. "%s." %s. %s. %s.',
      rtrim(Html::escape($data['author'] ?? $data['site_name']), '.'),
      Html::escape($data['title']),
      $data['site_name'],
      $created,
      $data['url']
    );
  }

  /**
   * Generates a BibTeX format citation.
   *
   * @param array $data
   *   The node data for citation generation.
   *
   * @return string
   *   The BibTeX format citation.
   */
  protected function generateBibtexCitation(array $data) {
    // Create a unique cite key based on the title and year.
    $cite_key = $this->generateCiteKey($data['title'], $data['created_year']);

    // BibTeX format for online resource.
    $bibtex = "@online{" . $cite_key . ",\n";
    $bibtex .= "  author = {{" . $this->escapeBibtex($data['author'] ?? $data['site_name']) . "}},\n";
    $bibtex .= "  title = {{" . $data['title'] . "}},\n";
    $bibtex .= "  year = {" . $data['created_year'] . "},\n";
    $bibtex .= "  url = {" . $data['url'] . "},\n";
    $bibtex .= "  urldate = {" . date('Y-m-d') . "},\n";
    $bibtex .= "  publisher = {{South African History Online}}\n";
    $bibtex .= "}";

    return $bibtex;
  }

  /**
   * Generates an RIS format citation.
   *
   * @param array $data
   *   The node data for citation generation.
   *
   * @return string
   *   The RIS format citation.
   */
  protected function generateRisCitation(array $data) {
    // RIS format for web page.
    $ris = "TY  - ELEC\n";
    $ris .= "AU  - " . ($data['author'] ?? $data['site_name']) . "\n";
    $ris .= "TI  - " . $data['title'] . "\n";
    $ris .= "PY  - " . $data['created_year'] . "\n";
    $ris .= "DA  - " . date('Y/m/d', strtotime($data['created_formatted'])) . "\n";
    $ris .= "UR  - " . $data['url'] . "\n";
    $ris .= "Y2  - " . date('Y/m/d') . "\n";
    $ris .= "PB  - South African History Online\n";
    $ris .= "ER  - \n";

    return $ris;
  }

  /**
   * Escapes the characters that have a meaning in BibTeX.
   */
  protected function escapeBibtex(string $text): string {
    return strtr($text, [
      '\\' => '\textbackslash{}',
      '{' => '\{',
      '}' => '\}',
      '&' => '\&',
      '%' => '\%',
      '#' => '\#',
      '$' => '\$',
      '_' => '\_',
    ]);
  }

  /**
   * Generates a cite key for BibTeX citations.
   *
   * @param string $title
   *   The title of the content.
   * @param string $year
   *   The year of publication.
   *
   * @return string
   *   A sanitized cite key.
   */
  protected function generateCiteKey(string $title, string $year) {
    // Remove special characters and convert to lowercase.
    $key = preg_replace('/[^a-zA-Z0-9]+/', '', strtolower($title));

    // Limit to 20 characters and append year.
    $key = substr($key, 0, 20) . $year;

    return $key;
  }

}
