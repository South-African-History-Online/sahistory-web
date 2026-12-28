<?php

declare(strict_types=1);

namespace Drupal\saho_api_guard\EventSubscriber;

use Drupal\Core\Session\AccountProxyInterface;
use Drupal\jsonapi\ResourceType\ResourceType;
use Drupal\jsonapi\Routing\Routes;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Refuses JSON:API requests from strangers, and requests for personal data.
 *
 * Only the import accounts use JSON:API, so visitors get no access at all.
 *
 * Disabling the resource types instead is not enough: Drupal then no longer
 * validates filters that go through a reference to them.
 */
final class JsonApiPrivateDataGuard implements EventSubscriberInterface {

  /**
   * Entity types that are never served.
   */
  private const PRIVATE_TYPES = [
    'comment',
    'payfast_donations',
    'user',
    'user_role',
    'webform',
    'webform_submission',
  ];

  /**
   * Fields that refer to an account.
   */
  private const ACCOUNT_FIELDS = ['uid', 'revision_uid', 'revision_user'];

  public function __construct(private readonly AccountProxyInterface $currentUser) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After the router (32), which recognizes JSON:API in every language.
    return [KernelEvents::REQUEST => [['onRequest', 30]]];
  }

  /**
   * Stops anonymous requests and requests for personal data.
   */
  public function onRequest(RequestEvent $event): void {
    $request = $event->getRequest();
    if (!$request->attributes->get(Routes::JSON_API_ROUTE_FLAG_KEY) || $this->currentUser->hasPermission('administer users')) {
      return;
    }
    if ($this->currentUser->isAnonymous()) {
      throw new AccessDeniedHttpException('Sign in to use this service.');
    }
    $type = $request->attributes->get(Routes::RESOURCE_TYPE_KEY);
    if ($type instanceof ResourceType && in_array($type->getEntityTypeId(), self::PRIVATE_TYPES, TRUE)) {
      throw new NotFoundHttpException();
    }
    if (in_array($request->attributes->get('related'), self::ACCOUNT_FIELDS, TRUE)) {
      throw new NotFoundHttpException();
    }
    $query = $request->query->all();
    foreach (['filter', 'sort', 'include'] as $parameter) {
      foreach ($this->fieldPaths($query[$parameter] ?? []) as $path) {
        if ($this->reachesAccount($path)) {
          throw new BadRequestHttpException('Fields of accounts are not available.');
        }
      }
    }
  }

  /**
   * Collects every text in a parameter that can name a field.
   *
   * @return string[]
   *   The keys, and the values of "path" keys and of plain text parameters.
   */
  private function fieldPaths(mixed $parameter): array {
    if (!is_array($parameter)) {
      return preg_split('/[\s,]+/', (string) $parameter);
    }
    $paths = [];
    foreach ($parameter as $key => $value) {
      $paths[] = (string) $key;
      if (is_array($value)) {
        array_push($paths, ...$this->fieldPaths($value));
      }
      elseif ($key === 'path') {
        $paths[] = (string) $value;
      }
    }
    return $paths;
  }

  /**
   * Tells whether a field path goes through an account, or names its entity.
   */
  private function reachesAccount(string $path): bool {
    $path = strtolower(trim($path, " -\t"));
    return (bool) preg_match('/(^|\.)(' . implode('|', self::ACCOUNT_FIELDS) . ')(\.|$)|(^|\.)entity([.:]|$)/', $path);
  }

}
