<?php

declare(strict_types=1);

namespace Drupal\saho_commerce\Form;

use CommerceGuys\Intl\Formatter\CurrencyFormatterInterface;
use Drupal\commerce_cart\CartManagerInterface;
use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce_order\Resolver\ChainOrderTypeResolverInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\commerce_store\CurrentStoreInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use Drupal\saho_commerce\Checkout\Gift;
use Drupal\saho_donate\Form\DonateForm;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lets a visitor choose how to give, how much, and how to pay.
 *
 * Membership prices come from the products, and only from there: a membership
 * whose product is missing, unpublished or without a price is not offered.
 */
class SupportForm extends FormBase {

  /**
   * SKU of each membership.
   */
  public const MEMBERSHIPS = [
    'monthly' => 'CHAMPION-MONTHLY',
    'champion' => 'CHAMPION-ANNUAL',
    'patron' => 'CHAMPION-PATRON',
  ];

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected CurrencyFormatterInterface $currencyFormatter,
    protected CartManagerInterface $cartManager,
    protected CartProviderInterface $cartProvider,
    protected ChainOrderTypeResolverInterface $orderTypeResolver,
    protected CurrentStoreInterface $currentStore,
    protected ModuleExtensionList $moduleList,
    protected Gift $gift,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('commerce_price.currency_formatter'),
      $container->get('commerce_cart.cart_manager'),
      $container->get('commerce_cart.cart_provider'),
      $container->get('commerce_order.chain_order_type_resolver'),
      $container->get('commerce_store.current_store'),
      $container->get('extension.list.module'),
      $container->get('saho_commerce.gift'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'saho_support_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $give = 'monthly', string $tier = 'champion'): array {
    $memberships = $this->memberships();
    $prices = array_map(fn(ProductVariationInterface $variation): string => $this->currencyFormatter->format($variation->getPrice()->getNumber(), $variation->getPrice()->getCurrencyCode()), $memberships);
    $yearly = array_diff_key($memberships, ['monthly' => TRUE]);
    uasort($yearly, static fn(ProductVariationInterface $a, ProductVariationInterface $b): int => $a->getPrice()->compareTo($b->getPrice()));

    $rows = ['give' => [], 'tier' => []];
    if (isset($prices['monthly'])) {
      $rows['give']['monthly'] = [
        'title' => $this->t('Every month'),
        'note' => $this->t('Champion. Cancel at any time.'),
        'price' => $prices['monthly'],
        'say' => $prices['monthly'],
      ];
    }
    if ($yearly) {
      $lowest = $prices[array_key_first($yearly)];
      $rows['give']['yearly'] = [
        'title' => $this->t('Every year'),
        'note' => $this->t('Champion or Patron Circle.'),
        'price' => count($yearly) > 1 ? $this->t('From @price', ['@price' => $lowest]) : $lowest,
      ];
    }
    $rows['give']['once'] = [
      'title' => $this->t('Once'),
      'note' => $this->t('Any amount.'),
      'price' => $this->t('From @price', ['@price' => 'R' . DonateForm::MINIMUM]),
    ];
    $names = [
      'champion' => [$this->t('Champion'), $this->t('Includes the book Lives of Courage.')],
      'patron' => [$this->t('Patron Circle'), $this->t('Includes a signed photographic publication.')],
    ];
    foreach (array_keys($yearly) as $key) {
      $rows['tier'][$key] = [
        'title' => $names[$key][0],
        'note' => $names[$key][1],
        'price' => $this->t('@price a year', ['@price' => $prices[$key]]),
        'say' => $prices[$key],
      ];
    }
    $rows['pay'] = [
      'payfast' => [
        'title' => $this->t('PayFast'),
        'note' => $this->t('For rand payments from a South African card or bank.'),
        'say' => 'PayFast',
      ],
      'paypal' => [
        'title' => $this->t('PayPal'),
        'note' => $this->t('For supporters abroad, in US dollars.'),
        'say' => 'PayPal',
      ],
      'snapscan' => [
        'title' => $this->t('Snapscan'),
        'note' => $this->t('For South Africans who pay by phone. Done in seconds.'),
        'say' => 'Snapscan',
      ],
    ];

    $asked = $this->getRequest()->query->all()['give'] ?? NULL;
    foreach ([$asked, $give, array_key_first($rows['give'])] as $start) {
      if (is_string($start) && isset($rows['give'][$start])) {
        break;
      }
    }

    $form['give'] = $this->radios($this->t('How do you want to give?'), $rows['give'], $start);
    if ($rows['tier']) {
      $form['tier'] = $this->radios($this->t('Yearly amount'), $rows['tier'], isset($rows['tier'][$tier]) ? $tier : array_key_first($rows['tier']));
    }
    $amounts = [];
    foreach (Gift::AMOUNTS as $amount) {
      $amounts[$amount] = ['title' => 'R' . $amount, 'say' => 'R' . $amount];
    }
    $form['amount'] = $this->radios($this->t('Amount, in rand'), $amounts, 100);
    $form['other'] = [
      '#type' => 'number',
      '#title' => $this->t('Another amount'),
      '#min' => DonateForm::MINIMUM,
      '#max' => DonateForm::MAXIMUM,
      '#step' => 1,
      '#theme_wrappers' => [],
      // Checked in validateForm(), and only for a single gift.
      '#element_validate' => [],
    ];
    $form['pay'] = $this->radios($this->t('How do you want to pay?'), $rows['pay'], 'payfast');
    $form['actions'] = [
      '#type' => 'actions',
      'submit' => ['#type' => 'submit', '#value' => $this->t('Continue')],
    ];

    // The script turns this off: without it, a hidden field could block the form.
    $form['#attributes']['novalidate'] = 'novalidate';
    $form['#rows'] = $this->rowProps($rows);
    $form['#paypal_url'] = Settings::get('saho_paypal_url', DonateForm::PAYPAL_URL);
    $form['#snapscan_url'] = Settings::get('saho_snapscan_url', DonateForm::SNAPSCAN_URL);
    $form['#snapscan_qr'] = base_path() . $this->moduleList->getPath('saho_donate') . '/images/snapscan-code.png';

    $cache = (new CacheableMetadata())
      ->addCacheTags(['commerce_product_variation_list', 'commerce_product_list'])
      ->addCacheContexts(['url.query_args:give']);
    foreach ($memberships as $variation) {
      $cache->addCacheableDependency($variation);
    }
    $cache->applyTo($form);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $other = (string) $form_state->getValue('other');
    $range = ['min_range' => DonateForm::MINIMUM, 'max_range' => DonateForm::MAXIMUM];
    if ($form_state->getValue('give') === 'once' && $form_state->getValue('pay') !== 'paypal' && $other !== '' && filter_var($other, FILTER_VALIDATE_INT, ['options' => $range]) === FALSE) {
      $form_state->setErrorByName('other', $this->t('Enter a whole amount of R@min or more.', ['@min' => DonateForm::MINIMUM]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $give = $form_state->getValue('give');
    if ($give === 'once') {
      $amount = (int) ($form_state->getValue('other') ?: $form_state->getValue('amount'));
      // Snapscan counts in cents. PayPal takes no rand and ignores an amount.
      $snapscan = Url::fromUri($form['#snapscan_url'], ['query' => ['amount' => $amount * 100]])->toString();
      // The buttons for these are links, but the Enter key still sends the form.
      $elsewhere = ['paypal' => $form['#paypal_url'], 'snapscan' => $snapscan][$form_state->getValue('pay')] ?? NULL;
      if ($elsewhere) {
        $form_state->setResponse(new TrustedRedirectResponse($elsewhere));
        return;
      }
      $cart = $this->gift->add($amount);
      $form_state->setRedirect('commerce_checkout.form', ['commerce_order' => $cart->id()]);
      return;
    }

    $membership = $this->memberships()[$give === 'yearly' ? $form_state->getValue('tier') : 'monthly'] ?? NULL;
    if (!$membership) {
      $this->messenger()->addError($this->t('This membership is not available at the moment.'));
      return;
    }
    $line = $this->cartManager->createOrderItem($membership);
    $order_type = $this->orderTypeResolver->resolve($line);
    $store = $this->currentStore->getStore();
    $cart = $this->cartProvider->getCart($order_type, $store) ?? $this->cartProvider->createCart($order_type, $store);
    // One membership at a time: a new choice replaces the earlier one.
    foreach ($cart->getItems() as $item) {
      $entity = $item->getPurchasedEntity();
      if ($entity instanceof ProductVariationInterface && in_array($entity->getSku(), self::MEMBERSHIPS, TRUE)) {
        $this->cartManager->removeOrderItem($cart, $item, FALSE);
      }
    }
    $this->cartManager->addOrderItem($cart, $line);
    // The checkout shows the membership, so nobody needs to hear of the basket.
    $this->messenger()->deleteByType('status');
    $form_state->setRedirect('commerce_checkout.form', ['commerce_order' => $cart->id()]);
  }

  /**
   * Loads the memberships that can be bought now.
   *
   * @return \Drupal\commerce_product\Entity\ProductVariationInterface[]
   *   Variations, keyed like self::MEMBERSHIPS.
   */
  protected function memberships(): array {
    $keys = array_flip(self::MEMBERSHIPS);
    $found = [];
    /** @var \Drupal\commerce_product\Entity\ProductVariationInterface[] $variations */
    $variations = $this->entityTypeManager->getStorage('commerce_product_variation')
      ->loadByProperties(['sku' => array_values(self::MEMBERSHIPS), 'status' => 1]);
    foreach ($variations as $variation) {
      if ($variation->getPrice()?->isPositive() && $variation->getProduct()?->isPublished()) {
        $found[$keys[$variation->getSku()]] = $variation;
      }
    }
    return $found;
  }

  /**
   * Builds radio buttons without wrappers: the template places them in rows.
   */
  protected function radios(\Stringable|string $title, array $rows, string|int $default): array {
    $element = [
      '#type' => 'radios',
      '#title' => $title,
      '#options' => array_map(static fn(array $row): \Stringable|string => $row['title'], $rows),
      '#default_value' => $default,
    ];
    foreach ($rows as $key => $row) {
      $element[$key] = [
        '#theme_wrappers' => [],
        '#attributes' => isset($row['say']) ? ['data-say' => $row['say']] : [],
      ];
    }
    return $element;
  }

  /**
   * Turns the rows into properties for the option row component.
   */
  protected function rowProps(array $rows): array {
    return array_map(static fn(array $group): array => array_map(
      static fn(array $row): array => array_map('strval', array_diff_key($row, ['say' => TRUE])),
      $group,
    ), $rows);
  }

}
