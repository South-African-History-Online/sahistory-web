<?php

namespace Drupal\champion_access\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Site\Settings;
use Drupal\saho_commerce\Form\SupportForm;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Serves /champion.
 *
 * The shop shows the support chooser. The theme saho_shop ignores it and
 * prints page--path--champion.html.twig. Any other site sends the visitor to
 * the shop.
 */
class ChampionPageController extends ControllerBase {

  /**
   * Returns the champion membership page.
   */
  public function page(Request $request): array|RedirectResponse {
    if (!$this->moduleHandler()->moduleExists('commerce')) {
      $shop = getenv('IS_DDEV_PROJECT') === 'true' ? 'https://shop.ddev.site' : 'https://shop.sahistory.org.za';
      return new TrustedRedirectResponse(Settings::get('saho_champion_url', $shop . '/champion'), 302);
    }
    // On a deploy, the shop runs this code before the module is installed.
    if (!$this->moduleHandler()->moduleExists('saho_commerce')) {
      return ['#markup' => '', '#cache' => ['max-age' => 0]];
    }
    if (($request->query->all()['give'] ?? NULL) === 'once') {
      return $this->redirect('saho_donate.form');
    }
    return [
      '#theme' => 'saho_support_page',
      '#form' => $this->formBuilder()->getForm(SupportForm::class),
      '#cache' => [
        'contexts' => ['url.path', 'url.query_args:give', 'user.roles'],
        'max-age' => 3600,
      ],
    ];
  }

}
