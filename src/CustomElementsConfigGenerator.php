<?php

declare(strict_types=1);

namespace Drupal\custom_elements;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeEvent;
use Drupal\Core\Entity\EntityTypeEvents;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Custom elements default config generator service.
 */
class CustomElementsConfigGenerator implements CustomElementsConfigGeneratorInterface, EventSubscriberInterface {

  /**
   * EntityTypeManager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * EntityTypeBundleInfo service.
   *
   * @var \Drupal\Core\Entity\EntityTypeBundleInfoInterface
   */
  protected EntityTypeBundleInfoInterface $entityTypeBundleInfo;

  /**
   * CustomElementsConfigGenerator constructor.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   EntityTypeManager service.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $bundle_info
   *   EntityTypeBundleInfo service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, EntityTypeBundleInfoInterface $bundle_info) {
    $this->entityTypeManager = $entity_type_manager;
    $this->entityTypeBundleInfo = $bundle_info;
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents():array {
    return [
      EntityTypeEvents::CREATE => 'entityTypeCreate',
    ];
  }

  /**
   * Applies config generation to entity type create.
   */
  public function entityTypeCreate(EntityTypeEvent $event):void {
    $entity_type = $event->getEntityType();
    // Just to make sure it always receives content entity type.
    if ($this->isContentEntityType($entity_type)) {
      $this->createDefaultConfig($event->getEntityType());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function createDefaultConfig(ContentEntityTypeInterface $entity_type):void {
    if ($this->isContentEntityType($entity_type) && $this->hasBundles($entity_type)) {
      $entity_type_id = $entity_type->id();
      $bundles = $this->getEntityBundles($entity_type);
      $storage = $this->entityTypeManager->getStorage('entity_ce_display');

      if (!empty($bundles)) {
        foreach ($bundles as $bundle) {
          if ($this->configExists($entity_type_id, $bundle)) {
            continue;
          }
          $id = $entity_type_id . '.' . $bundle . '.default';
          $element_name = $entity_type_id . '-' . $bundle . '-default';

          /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $config */
          $config = $storage->create([
            'id' => $id,
            'targetEntityType' => $entity_type_id,
            'bundle' => $bundle,
            'customElementName' => $element_name,
            'mode' => 'default',
            'status' => TRUE,
          ]);

          // These components must be set
          // otherwise it breaks item generation.
          $components = $config->getComponents();
          if (!empty($components)) {
            foreach ($components as $key => $component) {
              $component['name'] = $key;
              $component['is_slot'] = FALSE;
              $component['ce_formatter'] = 'auto';
              $config->setComponent($key, $component);
            }
          }

          $config->save();
        }
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function initializeConfig():void {
    $entities = $this->getContentEntityTypes();
    foreach ($entities as $entity_type) {
      $this->createDefaultConfig($entity_type);
    }
  }

  /**
   * Gets entity bundles.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   Entity type.
   *
   * @return array
   *   The selected bundles, empty array if there is no bundle at all.
   */
  protected function getEntityBundles(EntityTypeInterface $entity_type):array {
    $bundle_names = [];
    if (!$this->hasBundles($entity_type)) {
      return $bundle_names;
    }

    $bundles = $this->entityTypeBundleInfo->getBundleInfo($entity_type->id());

    foreach ($bundles as $key => $bundle) {
      $bundle_names[] = $key;
    }

    return $bundle_names;
  }

  /**
   * Checks that the config is already present.
   *
   * @param string $entity_type_id
   *   Entity type id.
   * @param string $bundle
   *   Entity bundle.
   *
   * @return bool
   *   True if config is already present, false otherwise.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   */
  protected function configExists(string $entity_type_id, string $bundle):bool {
    $id = $entity_type_id . '.' . $bundle . '.default';
    if ($this->entityTypeManager->getStorage('entity_ce_display')->load($id) !== NULL) {
      return TRUE;
    }

    return FALSE;
  }

  /**
   * Checks that given entity type is a content entity.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   Entity type.
   *
   * @return bool
   *   True if it's a content entity, false otherwise.
   */
  protected function isContentEntityType(EntityTypeInterface $entity_type):bool {
    if (!$entity_type instanceof ContentEntityTypeInterface) {
      return FALSE;
    }

    return TRUE;
  }

  /**
   * Gets all content entity types.
   *
   * @return array
   *   Collected content entities.
   */
  protected function getContentEntityTypes():array {
    $entity_types = $this->entityTypeManager->getDefinitions();

    $entities = [];
    foreach ($entity_types as $entity_type) {
      if (!$this->hasBundles($entity_type)) {
        continue;
      }

      if (!$this->isContentEntityType($entity_type)) {
        continue;
      }
      $entities[] = $entity_type;

    }

    return $entities;
  }

  /**
   * Checks that given entity type has bundles.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   Entity type.
   *
   * @return bool
   *   True if bundles are available, false otherwise.
   */
  private function hasBundles(EntityTypeInterface $entity_type): bool {
    $bundles = $this->entityTypeBundleInfo->getBundleInfo($entity_type->id());
    // The outer array is keyed by the entity type name
    // if the entity does not have bundles so no work on it
    // there is no good check for determining entity's use of bundles.
    // https://www.drupal.org/project/drupal/issues/3279574
    if (array_key_exists($entity_type->id(), $bundles)) {
      return FALSE;
    }

    return TRUE;
  }

}
