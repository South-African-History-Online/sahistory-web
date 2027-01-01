<?php

namespace Drupal\saho_payfast;

use Drupal\Core\Url;
use Drupal\commerce\Response\NeedsRedirectException;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_payfast\Plugin\Commerce\PaymentGateway\OffsiteRedirect;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The PayFast gateway with checked notifications and memberships.
 */
class PayfastGateway extends OffsiteRedirect {

  /**
   * {@inheritdoc}
   */
  public function onReturn(OrderInterface $order, Request $request) {
    // The buyer is often back before the notification.
    if ($order->getState()->getId() === 'draft') {
      throw new NeedsRedirectException(Url::fromRoute('saho_payfast.confirming', [
        'commerce_order' => $order->id(),
      ])->toString());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function onNotify(Request $request): Response {
    $data = $request->request->all();
    $api = \Drupal::service('saho_payfast.api');
    $logger = \Drupal::logger('saho_payfast');
    if (array_filter($data, 'is_array') || !$api->isSigned($data)) {
      $logger->warning('A PayFast notification without a valid signature was refused.');
      return new Response('', Response::HTTP_BAD_REQUEST);
    }
    try {
      if (!$api->isConfirmed($data)) {
        $logger->warning('A notification that PayFast does not know was refused.');
        return new Response('', Response::HTTP_BAD_REQUEST);
      }
    }
    catch (GuzzleException $e) {
      $logger->error('PayFast could not confirm a notification: @message', ['@message' => $e->getMessage()]);
      return new Response('', Response::HTTP_SERVICE_UNAVAILABLE);
    }

    // PayFast repeats a notification that gets no answer in time.
    $lock = \Drupal::lock();
    $name = 'saho_payfast:' . ($data['m_payment_id'] ?? '');
    if (!$lock->acquire($name, 60)) {
      return new Response('', Response::HTTP_SERVICE_UNAVAILABLE);
    }
    try {
      \Drupal::service('saho_payfast.memberships')->process($data, $this->parentEntity);
    }
    finally {
      $lock->release($name);
    }
    return new Response();
  }

}
