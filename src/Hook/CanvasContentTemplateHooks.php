<?php

declare(strict_types=1);

namespace Drupal\custom_elements\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\custom_elements\Entity\EntityCeDisplay;
use Drupal\custom_elements\Entity\EntityCeDisplayInterface;

/**
 * Keeps the EntityCeDisplay custom element name in sync with canvas templates.
 *
 * When a ContentTemplate becomes active for a given entity_type/bundle/
 * view_mode, the corresponding EntityCeDisplay tag is prefixed with `canvas-`
 * so the frontend dispatches to a canvas-aware component. The prefix is
 * removed when the template is disabled or deleted.
 *
 * Only CE displays whose name matches the auto-derived default are touched;
 * editor-customized names are left unchanged.
 *
 * Canvas is an optional dependency — these hooks only fire when the
 * `content_template` entity type exists (i.e. canvas is installed).
 */
final class CanvasContentTemplateHooks {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  #[Hook('content_template_insert')]
  public function insert(ConfigEntityInterface $entity): void {
    if ($entity->status()) {
      $this->applyCanvasPrefix($entity);
    }
  }

  /**
   * {@inheritdoc}
   */
  #[Hook('content_template_update')]
  public function update(ConfigEntityInterface $entity): void {
    $was = $entity->original?->status() ?? FALSE;
    $is = $entity->status();
    if ($is) {
      // Always ensure the prefix is applied while the template is active.
      // applyCanvasPrefix() is idempotent, so saves only happen when needed.
      // This also handles pre-existing active templates on first resave, e.g.
      // after a code deployment adds this feature.
      $this->applyCanvasPrefix($entity);
    }
    elseif ($was && !$is) {
      $this->removeCanvasPrefix($entity);
    }
  }

  /**
   * {@inheritdoc}
   */
  #[Hook('content_template_delete')]
  public function delete(ConfigEntityInterface $entity): void {
    $this->removeCanvasPrefix($entity);
  }

  /**
   * Applies the `canvas-` prefix to the matching EntityCeDisplay.
   *
   * Creates the CE display if it does not exist yet so that the first render
   * already uses the correct canvas-prefixed tag.
   */
  private function applyCanvasPrefix(ConfigEntityInterface $entity): void {
    $default_name = $this->getDefaultName($entity);
    $canvas_name = 'canvas-' . $default_name;

    $ce_display = $this->loadCeDisplay($entity);
    if ($ce_display === NULL) {
      // CE display has never been rendered/saved yet. Create it now with the
      // canvas-prefixed name so the first render uses the correct tag.
      $this->entityTypeManager->getStorage('entity_ce_display')->create([
        'targetEntityType' => $entity->get('content_entity_type_id'),
        'bundle' => $entity->get('content_entity_type_bundle'),
        'mode' => $entity->get('content_entity_type_view_mode'),
        'customElementName' => $canvas_name,
        'status' => TRUE,
      ])->save();
      return;
    }

    if ($ce_display->getCustomElementName() === $default_name) {
      $ce_display->setCustomElementName($canvas_name);
      $ce_display->save();
    }
    else {
      // Name is already canvas-prefixed or custom. Saving is not needed, but
      // the CE display tag must still be invalidated so any page-cache entries
      // built before this template activation are dropped.
      Cache::invalidateTags($ce_display->getCacheTagsToInvalidate());
    }
  }

  /**
   * Restores the default (non-canvas-prefixed) name on the EntityCeDisplay.
   */
  private function removeCanvasPrefix(ConfigEntityInterface $entity): void {
    $ce_display = $this->loadCeDisplay($entity);
    if ($ce_display === NULL) {
      return;
    }

    $default_name = $this->getDefaultName($entity);
    if ($ce_display->getCustomElementName() === 'canvas-' . $default_name) {
      $ce_display->setCustomElementName($default_name);
      $ce_display->save();
    }
  }

  /**
   * Loads the EntityCeDisplay for the entity type/bundle/view_mode.
   */
  private function loadCeDisplay(ConfigEntityInterface $entity): ?EntityCeDisplayInterface {
    $id = $entity->get('content_entity_type_id')
      . '.' . $entity->get('content_entity_type_bundle')
      . '.' . $entity->get('content_entity_type_view_mode');
    $display = $this->entityTypeManager->getStorage('entity_ce_display')->load($id);
    return $display instanceof EntityCeDisplayInterface ? $display : NULL;
  }

  /**
   * Computes the auto-derived default CE display tag name for a ContentTemplate.
   *
   * @param \Drupal\Core\Entity\ConfigEntityInterface $entity
   *   A ContentTemplate config entity.
   */
  private function getDefaultName(ConfigEntityInterface $entity): string {
    return EntityCeDisplay::getDefaultCustomElementName(
      (string) $entity->get('content_entity_type_id'),
      (string) $entity->get('content_entity_type_bundle'),
      (string) $entity->get('content_entity_type_view_mode'),
      $this->entityTypeManager
    );
  }

}
