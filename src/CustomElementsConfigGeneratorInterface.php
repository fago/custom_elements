<?php

namespace Drupal\custom_elements;

/**
 * Custom Elements default config auto generator.
 */
interface CustomElementsConfigGeneratorInterface {

  /**
   * Creates default CE display for a certain entity type and bundle.
   *
   * @param string $entity_type_id
   *   Entity type ID.
   * @param string $bundle
   *   Bundle name.
   */
  public function createBundleDefaultConfig(string $entity_type_id, string $bundle): void;

  /**
   * Auto-generates default CE display config per entity type.
   *
   * It only includes content entities.
   *
   * Content entities usually have at least one default bundle
   * if a bundle is missing, the content entity type is excluded.
   */
  public function initializeConfig(): void;

}
