<?php

namespace Drupal\saho_payfast\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\saho_commerce\Checkout\Membership;
use Drupal\saho_payfast\MembershipAccess;
use Drupal\saho_payfast\MembershipList;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * A recurring membership that PayFast collects.
 */
#[ContentEntityType(
  id: 'saho_membership',
  label: new TranslatableMarkup('Membership'),
  label_collection: new TranslatableMarkup('Memberships'),
  entity_keys: ['id' => 'id', 'uuid' => 'uuid', 'owner' => 'uid'],
  handlers: [
    'access' => MembershipAccess::class,
    'list_builder' => MembershipList::class,
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: ['collection' => '/admin/commerce/memberships'],
  admin_permission: 'administer commerce_order',
  base_table: 'saho_membership',
)]
class ChampionMembership extends ContentEntityBase implements EntityChangedInterface, EntityOwnerInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * PayFast collects the payments.
   */
  public const ACTIVE = 'active';

  /**
   * A payment did not arrive. The membership runs on for the days of grace.
   */
  public const MISSED = 'missed';

  /**
   * No more payments. The membership runs until the paid period ends.
   */
  public const CANCELLED = 'cancelled';

  /**
   * The membership is over.
   */
  public const ENDED = 'ended';

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type) + static::ownerBaseFieldDefinitions($entity_type);
    $fields['order_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('First order'))
      ->setSetting('target_type', 'commerce_order');
    $fields['kind'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Paid monthly or yearly'));
    $fields['token'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('PayFast token'))
      ->addConstraint('UniqueField');
    $fields['status'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Status'))
      ->setDefaultValue(self::ACTIVE);
    $fields['paid_until'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('Paid until'));
    $fields['payments'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Number of payments received'))
      ->setDefaultValue(1);
    $fields['reminded'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Reminded of a missed payment'))
      ->setDefaultValue(FALSE);
    $fields['keep_role'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Was a Champion before'))
      ->setDescription(new TranslatableMarkup('The role then stays when the membership ends.'))
      ->setDefaultValue(FALSE);
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));
    return $fields;
  }

  /**
   * The name of the membership, such as "SAHO Champion - Monthly Support".
   */
  public function label() {
    return $this->line()?->label() ?? new TranslatableMarkup('Champion membership');
  }

  /**
   * The line of the first order that holds the membership.
   */
  public function line(): ?object {
    /** @var \Drupal\commerce_order\Entity\OrderInterface|null $order */
    $order = $this->get('order_id')->entity;
    foreach ($order?->getItems() ?? [] as $item) {
      if (Membership::isMembership($item)) {
        return $item;
      }
    }
    return NULL;
  }

  /**
   * The state of the membership.
   */
  public function status(): string {
    return $this->get('status')->value;
  }

}
