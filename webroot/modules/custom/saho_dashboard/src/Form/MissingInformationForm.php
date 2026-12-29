<?php

declare(strict_types=1);

namespace Drupal\saho_dashboard\Form;

use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Query\TableSortExtender;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\saho_dashboard\Service\MissingInformation;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists events that miss information, most viewed first.
 */
final class MissingInformationForm extends FormBase {

  /**
   * What each choice of the filter means, as names for MissingInformation.
   */
  private const FILTERS = [
    'date' => ['date'],
    'text' => ['text'],
    'image' => ['image'],
    'references' => ['references'],
    'all' => ['text', 'image', 'references'],
  ];

  public function __construct(
    private readonly MissingInformation $missingInformation,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('saho_dashboard.missing_information'),
      $container->get('entity_type.manager'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'saho_dashboard_missing_information';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $input = $this->getRequest()->query->all();
    $missing = is_string($input['missing'] ?? NULL) && isset(self::FILTERS[$input['missing']]) ? $input['missing'] : 'date';
    $title = is_string($input['title'] ?? NULL) ? trim($input['title']) : '';

    $form['#method'] = 'get';
    $form['#token'] = FALSE;
    $form['#after_build'][] = [self::class, 'removeFormKeys'];

    $form['filters'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['form--inline', 'clearfix']],
      'missing' => [
        '#type' => 'select',
        '#title' => $this->t('Missing'),
        '#options' => [
          'date' => $this->t('Date'),
          'text' => $this->t('Text'),
          'image' => $this->t('Image'),
          'references' => $this->t('References'),
          'all' => $this->t('Text, image and references'),
        ],
        '#default_value' => $missing,
      ],
      'title' => [
        '#type' => 'search',
        '#title' => $this->t('Title'),
        '#default_value' => $title,
        '#size' => 30,
      ],
      'actions' => [
        '#type' => 'actions',
        'submit' => [
          '#type' => 'submit',
          '#value' => $this->t('Filter'),
          '#name' => '',
        ],
      ],
    ];

    $header = [
      ['data' => $this->t('Event'), 'field' => 'n.title'],
      ['data' => $this->t('Missing')],
      ['data' => $this->t('Views'), 'field' => 'views', 'sort' => 'desc', 'class' => [RESPONSIVE_PRIORITY_LOW]],
      ['data' => $this->t('Updated'), 'field' => 'n.changed', 'class' => [RESPONSIVE_PRIORITY_LOW]],
      ['data' => $this->t('Operations')],
    ];
    /** @var \Drupal\Core\Database\Query\TableSortExtender $sorted */
    $sorted = $this->missingInformation->query(self::FILTERS[$missing], $title)
      ->extend(TableSortExtender::class);
    /** @var \Drupal\Core\Database\Query\PagerSelectExtender $paged */
    $paged = $sorted->orderByHeader($header)
      ->orderBy('n.nid')
      ->extend(PagerSelectExtender::class);
    $rows = $paged->limit(50)->execute()->fetchAllAssoc('nid');
    $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple(array_keys($rows));
    $labels = [
      'no_date' => $this->t('date'),
      'no_text' => $this->t('text'),
      'no_image' => $this->t('image'),
      'no_references' => $this->t('references'),
    ];

    $form['events'] = [
      '#type' => 'table',
      '#header' => $header,
      '#empty' => $this->t('No events found.'),
    ];
    foreach ($rows as $nid => $row) {
      $gaps = array_filter($labels, fn($key) => (bool) $row->$key, ARRAY_FILTER_USE_KEY);
      $form['events'][$nid] = [
        ['data' => Link::fromTextAndUrl($row->title, $nodes[$nid]->toUrl())->toRenderable()],
        ['#plain_text' => implode(', ', $gaps)],
        ['#plain_text' => number_format((int) $row->views)],
        ['#plain_text' => $this->dateFormatter->format((int) $row->changed, 'custom', 'j M Y')],
        $nodes[$nid]->access('update')
          ? Link::fromTextAndUrl($this->t('Edit'), $nodes[$nid]->toUrl('edit-form', ['query' => $this->getRedirectDestination()->getAsArray()]))->toRenderable()
          : [],
      ];
    }
    $form['pager'] = ['#type' => 'pager'];
    $form['#cache']['max-age'] = 0;

    return $form;
  }

  /**
   * Keeps the form's own keys out of the address.
   */
  public static function removeFormKeys(array $form): array {
    unset($form['form_id'], $form['form_build_id']);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

}
