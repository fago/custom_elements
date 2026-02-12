<?php

namespace Drupal\custom_elements\PreviewProvider;

/**
 * Interface for preview providers that can provide a component index URL.
 *
 * Preview providers that know about a component-index.json endpoint can
 * implement this interface to announce the URL. This allows other modules
 * (e.g. canvas_extjs) to auto-detect and register component sources.
 *
 * @see \Drupal\custom_elements\PreviewProvider\CustomElementsPreviewProviderInterface
 */
interface ComponentIndexProviderInterface {

  /**
   * Gets the component index URL for this preview provider.
   *
   * @return string|null
   *   The URL to the component-index.json file, or NULL if the base URL
   *   is not configured.
   */
  public function getComponentIndexUrl(): ?string;

}
