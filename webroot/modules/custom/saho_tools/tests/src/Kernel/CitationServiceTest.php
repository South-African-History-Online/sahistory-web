<?php

declare(strict_types=1);

namespace Drupal\Tests\saho_tools\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Citations name the original creator, and SAHO for its own content.
 *
 * @group saho_tools
 */
final class CitationServiceTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'datetime',
    'saho_refs',
    'saho_tools',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['field', 'filter', 'node']);
    NodeType::create(['type' => 'archive', 'name' => 'Archive'])->save();
    NodeType::create(['type' => 'place', 'name' => 'Place'])->save();
    foreach ([
      'field_original_creator' => ['string', -1, []],
      'field_author' => ['string', 1, []],
      'field_archive_publication_date' => ['datetime', 1, ['datetime_type' => 'date']],
      'field_publication_date_archive' => ['string', 1, []],
      'field_article_author' => ['string_long', 1, []],
    ] as $name => [$type, $cardinality, $settings]) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
        'cardinality' => $cardinality,
        'settings' => $settings,
      ])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'archive'])->save();
    }
    FieldConfig::create(['field_name' => 'field_article_author', 'entity_type' => 'node', 'bundle' => 'place'])->save();
  }

  /**
   * Returns the citations, with URL and today's date made predictable.
   */
  private function cite(array $values): array {
    $node = Node::create($values + [
      'type' => 'archive',
      'title' => 'Test record',
      'created' => strtotime('2016-02-22 12:00:00'),
    ]);
    $node->save();
    $service = $this->container->get('saho_tools.citation_service');
    $url = $service->extractNodeData($node)['url'];
    return str_replace(
      [$url, date('j F Y'), date('Y-m-d'), date('Y/m/d')],
      ['URL', 'TODAY', 'TODAY', 'TODAY'],
      $service->generateCitations($node),
    );
  }

  /**
   * Records without a creator keep citing SAHO, unchanged.
   */
  public function testOwnContentIsUnchanged(): void {
    $citations = $this->cite(['field_archive_publication_date' => '1990-06-01']);
    unset($citations['mla']);
    $this->assertSame([
      'harvard' => "<em>South African History Online</em> (2016) 'Test record', <em>South African History Online</em>, 22 February. Available at: URL (Accessed: TODAY).",
      'apa' => 'South African History Online. (2016, February 22). <em>Test record</em>. South African History Online. URL',
      'oxford' => '<em>South African History Online</em>, Test record [website], URL, (accessed TODAY).',
      'chicago' => 'South African History Online. "Test record." South African History Online. February 22, 2016. URL.',
      'bibtex' => "@online{testrecord2016,\n  author = {{South African History Online}},\n  title = {{Test record}},\n  year = {2016},\n  url = {URL},\n  urldate = {TODAY},\n  publisher = {{South African History Online}}\n}",
      'ris' => "TY  - ELEC\nAU  - South African History Online\nTI  - Test record\nPY  - 2016\nDA  - 2016/02/22\nUR  - URL\nY2  - TODAY\nPB  - South African History Online\nER  - \n",
    ], $citations);
  }

  /**
   * A named creator is the author, and SAHO the archive.
   */
  public function testOriginalCreator(): void {
    $citations = $this->cite([
      'field_original_creator' => ['Naidoo & Co.', 'Pat Horn'],
      'field_author' => 'Ignored',
      'field_archive_publication_date' => '1990-01-01',
    ]);
    $accessed = strstr($citations['mla'], 'Accessed');
    $this->assertSame([
      'harvard' => "Naidoo &amp; Co. and Pat Horn (1990) 'Test record', 1 January. Archived by <em>South African History Online</em>. Available at: URL (Accessed: TODAY).",
      'apa' => 'Naidoo &amp; Co. and Pat Horn. (1990, January 1). <em>Test record</em>. Archived by South African History Online. Retrieved from URL',
      'oxford' => "Naidoo &amp; Co. and Pat Horn, 'Test record', 1 January 1990, archived by <em>South African History Online</em> [website], URL, (accessed TODAY).",
      'mla' => 'Naidoo &amp; Co. and Pat Horn. "Test record." 1 Jan. 1990. <em>South African History Online</em>, URL. ' . $accessed,
      'chicago' => 'Naidoo &amp; Co. and Pat Horn. "Test record." January 1, 1990. Archived by South African History Online. URL.',
      'bibtex' => "@online{testrecord1990,\n  author = {{Naidoo \\& Co.} and {Pat Horn}},\n  title = {{Test record}},\n  year = {1990},\n  date = {1990-01-01},\n  url = {URL},\n  urldate = {TODAY},\n  note = {Archived by South African History Online}\n}",
      'ris' => "TY  - ELEC\nAU  - Naidoo & Co.\nAU  - Pat Horn\nTI  - Test record\nPY  - 1990\nDA  - 1990/01/01\nUR  - URL\nY2  - TODAY\nDP  - South African History Online\nER  - \n",
    ], $citations);
  }

  /**
   * The older author field, with its line breaks and partial dates.
   */
  public function testAuthorFieldAndPartialDates(): void {
    $citations = $this->cite([
      'field_author' => "\nJean Leger J.\n",
      'field_publication_date_archive' => "\n1990-06-00\n",
      'title' => 'Who decides?',
    ]);
    $this->assertStringStartsWith("Jean Leger J. (1990) 'Who decides?', June. Archived", $citations['harvard']);
    $this->assertStringStartsWith('Jean Leger J. (1990, June). <em>Who decides?</em> Archived by', $citations['apa']);
    $this->assertStringContainsString('"Who decides?" June 1990. Archived', $citations['chicago']);
    $this->assertStringContainsString("DA  - 1990/06\n", $citations['ris']);

    $citations = $this->cite(['field_author' => 'Kgolane Phala', 'field_publication_date_archive' => '2009']);
    $this->assertStringStartsWith("Kgolane Phala (2009) 'Test record'. Archived", $citations['harvard']);
    $this->assertStringContainsString("'Test record', 2009, archived", $citations['oxford']);
  }

  /**
   * A named author of a SAHO article is the author, SAHO the publisher.
   */
  public function testArticleAuthor(): void {
    $citations = $this->cite(['field_article_author' => "Beth le Roux & Co.\r\n"]);
    $mla_accessed = strstr($citations['mla'], 'Accessed');
    $this->assertSame([
      'harvard' => "Beth le Roux &amp; Co. (2016) 'Test record', <em>South African History Online</em>, 22 February. Available at: URL (Accessed: TODAY).",
      'apa' => 'Beth le Roux &amp; Co. (2016, February 22). <em>Test record</em>. South African History Online. URL',
      'oxford' => 'Beth le Roux &amp; Co., Test record [website], <em>South African History Online</em>, URL, (accessed TODAY).',
      'mla' => 'Beth le Roux &amp; Co. "Test record." <em>South African History Online</em>, 22 Feb. 2016, URL. ' . $mla_accessed,
      'chicago' => 'Beth le Roux &amp; Co. "Test record." South African History Online. February 22, 2016. URL.',
    ], array_slice($citations, 0, 5));
    $this->assertStringContainsString('author = {{Beth le Roux \& Co.}}', $citations['bibtex']);
    $this->assertStringContainsString('publisher = {{South African History Online}}', $citations['bibtex']);
    $this->assertStringContainsString("AU  - Beth le Roux & Co.\n", $citations['ris']);

    $citations = $this->cite(['type' => 'place', 'field_article_author' => 'Data Entry']);
    $this->assertStringNotContainsString('Data Entry', implode(' ', $citations));
  }

  /**
   * An unknown date is never replaced by the upload date.
   */
  public function testUnknownDate(): void {
    $citations = $this->cite(['field_author' => 'Kumi Naidoo', 'field_publication_date_archive' => 'circa 1980']);
    $this->assertStringStartsWith('Kumi Naidoo. (n.d.). <em>', $citations['apa']);
    $this->assertStringContainsString('"Test record." n.d. Archived by', $citations['chicago']);
    $this->assertStringStartsWith('Kumi Naidoo. "Test record." <em>', $citations['mla']);
    $this->assertStringNotContainsString('2016', implode(' ', $citations));
    $this->assertStringNotContainsString('year =', $citations['bibtex']);
  }

  /**
   * Creator names and titles are escaped where the browser prints HTML.
   */
  public function testEscaping(): void {
    $citations = $this->cite(['field_author' => 'A "B" & {C}_1', 'title' => '<img src=x onerror=alert(1)>']);
    foreach (['harvard', 'apa', 'oxford', 'mla', 'chicago'] as $style) {
      $this->assertStringNotContainsString('<img', $citations[$style]);
      $this->assertStringContainsString('A &quot;B&quot; &amp; {C}_1', $citations[$style]);
    }
    $this->assertStringContainsString('{A "B" \& \{C\}\_1}', $citations['bibtex']);
  }

}
