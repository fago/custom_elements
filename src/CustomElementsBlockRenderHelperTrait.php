<?php

namespace Drupal\custom_elements;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\Element;

/**
 * Helper trait for CE elements content rendering.
 */
trait CustomElementsBlockRenderHelperTrait {

  /**
   * Converts a single block render array to a custom element.
   *
   * @param array $block_build
   *   The block render array.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cache_metadata
   *   Optional object to attach cache metadata to when the block is
   *   empty (cache-only). Pass this to ensure cache metadata from empty
   *   blocks is not lost.
   *
   * @return \Drupal\custom_elements\CustomElement|null
   *   The custom element, or NULL if the block is empty and cache metadata
   *   was attached to the provided cache metadata object.
   */
  public function convertBlockRenderArray(array $block_build, ?RefinableCacheableDependencyInterface $cache_metadata = NULL): ?CustomElement {
    // Handle empty cache-only entries.
    if (isset($block_build['#cache']) && count($block_build) == 1) {
      if ($cache_metadata) {
        $cache_metadata->addCacheableDependency(BubbleableMetadata::createFromRenderArray($block_build));
      }
      return NULL;
    }

    // Check if content has a custom element.
    if (isset($block_build['content']['#custom_element'])) {
      $block_element = $block_build['content']['#custom_element'];
    }
    else {
      // Wrap block in drupal-markup.
      $block_element = CustomElement::create('drupal-markup');
      $block_element->setSlotFromRenderArray('default', $block_build);
    }

    // Add cache metadata if present.
    if (isset($block_build['#cache'])) {
      $block_element->addCacheableDependency(BubbleableMetadata::createFromRenderArray($block_build));
    }

    return $block_element;
  }

  /**
   * Converts the render array of multiple blocks into custom elements.
   *
   * @param array $build
   *   The render array.
   * @param \Drupal\custom_elements\CustomElement $parent_element
   *   The parent custom element to which content will be added.
   *
   * @return \Drupal\custom_elements\CustomElement[]
   *   The list of generated custom elements.
   */
  public function getElementsFromBlockContentRenderArray(array $build, CustomElement $parent_element) {
    $elements = [];

    foreach (Element::children($build, TRUE) as $key) {
      $block_element = $this->convertBlockRenderArray($build[$key], $parent_element);
      if ($block_element) {
        $elements[] = $block_element;
      }
    }
    return $elements;
  }

}
