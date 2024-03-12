<?php

namespace Drupal\custom_elements;

use Drupal\Core\Entity\ContentEntityTypeInterface;

/**
 * Custom Elements default config auto generator.
 */
interface CustomElementsConfigGeneratorInterface {

  /**
   * Auto-generate default CE display for a certain entity type.
   *
   * @param \Drupal\Core\Entity\ContentEntityTypeInterface $entity_type
   *   Content entity type.
   */
  public function createDefaultConfig(ContentEntityTypeInterface $entity_type): void;

  /**
   * Auto-generate default CE display config per entity type.
   *
   * It only includes content entities.
   *
   * Content entities usually have at least one default bundle
   * if a bundle is missing, the content entity type is excluded.
   */
  public function initializeConfig(): void;

}
