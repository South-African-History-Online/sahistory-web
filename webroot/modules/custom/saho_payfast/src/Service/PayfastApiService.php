<?php

namespace Drupal\saho_payfast\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Serialization\Json;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;

/**
 * Talks to PayFast with the account of the payment gateway.
 */
class PayfastApiService {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ClientInterface $httpClient,
    protected TimeInterface $time,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Signs the fields of a payment, in their own order.
   */
  public function sign(array $data): string {
    $passphrase = trim((string) ($this->configuration()['passphrase'] ?? ''));
    return md5($this->query($data) . ($passphrase === '' ? '' : '&passphrase=' . urlencode($passphrase)));
  }

  /**
   * Tells whether a notification is signed for our account.
   */
  public function isSigned(array $data): bool {
    $signature = (string) ($data['signature'] ?? '');
    unset($data['signature']);
    return hash_equals($this->sign($data), $signature)
      && ($data['merchant_id'] ?? '') === (string) ($this->configuration()['merchant_id'] ?? '');
  }

  /**
   * Asks PayFast whether it sent a notification.
   *
   * @throws \GuzzleHttp\Exception\GuzzleException
   *   When PayFast does not answer. It then has to send the notification again.
   */
  public function isConfirmed(array $data): bool {
    unset($data['signature']);
    $host = $this->isTest() ? 'sandbox' : 'www';
    $response = $this->httpClient->request('POST', "https://$host.payfast.co.za/eng/query/validate", [
      'body' => $this->query($data),
      'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
      'timeout' => 15,
    ]);
    return str_starts_with(trim((string) $response->getBody()), 'VALID');
  }

  /**
   * Stops the payments of a subscription.
   */
  public function cancelSubscription(string $token): bool {
    return $this->call('PUT', $token, 'cancel') !== NULL;
  }

  /**
   * Fetches the state of a subscription, or NULL when PayFast has no answer.
   */
  public function fetchSubscription(string $token): ?array {
    $subscription = $this->call('GET', $token, 'fetch')['data']['response'] ?? NULL;
    return is_array($subscription) ? $subscription : NULL;
  }

  /**
   * Calls the subscription API.
   */
  protected function call(string $method, string $token, string $action): ?array {
    if (!preg_match('/^[a-zA-Z0-9-]+$/', $token)) {
      return NULL;
    }
    $configuration = $this->configuration();
    $headers = [
      'merchant-id' => (string) ($configuration['merchant_id'] ?? ''),
      'passphrase' => trim((string) ($configuration['passphrase'] ?? '')),
      'timestamp' => (new \DateTime('@' . $this->time->getCurrentTime()))->setTimezone(new \DateTimeZone('Africa/Johannesburg'))->format('Y-m-d\TH:i:s'),
      'version' => 'v1',
    ];
    // The signature needs the fields in alphabetical order, as they are here.
    $signature = md5(http_build_query($headers));
    unset($headers['passphrase']);
    try {
      $response = $this->httpClient->request($method, "https://api.payfast.co.za/subscriptions/$token/$action", [
        'headers' => $headers + ['signature' => $signature],
        'query' => $this->isTest() ? ['testing' => 'true'] : [],
        'timeout' => 15,
      ]);
      $answer = Json::decode((string) $response->getBody());
      if (($answer['code'] ?? 0) == 200) {
        return $answer;
      }
      $error = 'status ' . ($answer['status'] ?? 'unknown');
    }
    catch (GuzzleException $e) {
      $error = 'code ' . $e->getCode();
    }
    $this->logger->error('PayFast did not accept "@action" for a subscription: @error.', [
      '@action' => $action,
      '@error' => $error,
    ]);
    return NULL;
  }

  /**
   * Writes fields the way PayFast signs them.
   */
  protected function query(array $data): string {
    return implode('&', array_map(
      static fn($key, $value): string => $key . '=' . urlencode((string) $value),
      array_keys($data),
      $data,
    ));
  }

  /**
   * Whether the gateway uses the sandbox.
   */
  protected function isTest(): bool {
    return ($this->configuration()['mode'] ?? '') === 'test';
  }

  /**
   * The settings of the gateway, with the overrides of settings.php.
   */
  protected function configuration(): array {
    /** @var \Drupal\commerce_payment\Entity\PaymentGatewayInterface|null $gateway */
    $gateway = $this->entityTypeManager->getStorage('commerce_payment_gateway')->load('payfast');
    return $gateway ? $gateway->getPluginConfiguration() : [];
  }

}
