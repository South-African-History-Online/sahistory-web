<?php

namespace Drupal\saho_commerce\Plugin\Mail;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Mail\Attribute\Mail;
use Drupal\Core\Mail\Plugin\Mail\PhpMail;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Utility\Error;

/**
 * Sends emails in the style of the shop, with a plain text version.
 */
#[Mail(
  id: 'saho_shop_mail',
  label: new TranslatableMarkup('SAHO Shop'),
  description: new TranslatableMarkup('Sends emails in the style of the shop, with a plain text version.'),
)]
class ShopMail extends PhpMail {

  /**
   * {@inheritdoc}
   */
  public function format(array $message) {
    $plain = parent::format($message);
    try {
      $html = $this->html($message);
    }
    catch (\Throwable $e) {
      // The receipt is sent while a payment is stored. It must not stop that.
      Error::logException(\Drupal::logger('saho_commerce'), $e);
      $plain['headers']['Content-Type'] = 'text/plain; charset=UTF-8; format=flowed; delsp=yes';
      return $plain;
    }

    $boundary = 'saho-' . bin2hex(random_bytes(12));
    $message['headers']['Content-Type'] = "multipart/alternative; boundary=$boundary";
    $message['headers']['Content-Transfer-Encoding'] = '7bit';
    $message['body'] = '';
    foreach (['plain' => $plain['body'], 'html' => $html] as $type => $content) {
      $content = quoted_printable_encode(preg_replace('/\r?\n/', "\r\n", $content));
      $message['body'] .= "--$boundary\r\nContent-Type: text/$type; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n$content\r\n";
    }
    $message['body'] .= "--$boundary--\r\n";
    return $message;
  }

  /**
   * Puts the text in the frame of the shop.
   */
  protected function html(array $message): string {
    $filters = \Drupal::service('plugin.manager.filter');
    $links = $filters->createInstance('filter_url', ['settings' => ['filter_url_length' => 60]]);
    $paragraphs = $filters->createInstance('filter_autop');
    $body = '';
    foreach ($message['body'] as $part) {
      $part = $part instanceof MarkupInterface ? (string) $part : Html::escape($part);
      $part = $links->process($part, $message['langcode'])->getProcessedText();
      $body .= preg_match('/<(p|div|table|h\d)\b/', $part) ? $part : $paragraphs->process($part, $message['langcode'])->getProcessedText();
    }
    $build = [
      '#theme' => 'saho_shop_mail',
      '#subject' => $message['subject'],
      // Escaped above, or made by the render system.
      '#body' => Markup::create(str_replace('<a href', '<a style="color:#990000;" href', $body)),
    ];
    return (string) \Drupal::service('renderer')->renderInIsolation($build);
  }

}
