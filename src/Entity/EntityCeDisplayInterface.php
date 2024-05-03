<?php

namespace Drupal\custom_elements\Entity;

use Drupal\Core\Entity\Display\EntityDisplayInterface;

/**
 * Provides a common interface for entity view displays.
 */
interface EntityCeDisplayInterface extends EntityDisplayInterface {

  /**
   * Gets the configured custom element name.
   *
   * @return string
   *   The entity type id.
   */
  public function getCustomElementName();

  /**
   * Sets the custom element name to be displayed.
   *
   * @param string $name
   *   The custom element name to be displayed.
   *
   * @return $this
   */
  public function setCustomElementName(string $name);

  /**
   * {@inheritDoc}
   *
   * @return \Drupal\custom_elements\CustomElementsFieldFormatterInterface|null
   *   The plugin, or NULL.
   */
  public function getRenderer($field_name);

}
