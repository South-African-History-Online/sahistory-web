<?php

namespace Drupal\saho_commerce;

use CommerceGuys\Intl\Formatter\CurrencyFormatterInterface;

/**
 * Writes rand as R500, R59.95 and R1,000 on every page and in every email.
 */
class RandFormatter implements CurrencyFormatterInterface {

  public function __construct(protected CurrencyFormatterInterface $inner) {}

  /**
   * {@inheritdoc}
   */
  public function format(string $number, string $currency_code, array $options = []): string {
    if ($currency_code !== 'ZAR' || ($options['currency_display'] ?? 'symbol') !== 'symbol') {
      return $this->inner->format($number, $currency_code, $options);
    }
    $amount = str_replace('.00', '', number_format(abs((float) $number), 2));
    return ((float) $number < 0 ? '-R' : 'R') . $amount;
  }

  /**
   * {@inheritdoc}
   */
  public function parse(string $number, string $currency_code, array $options = []): string|bool {
    return $this->inner->parse($number, $currency_code, $options);
  }

}
