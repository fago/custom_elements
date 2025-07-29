<?php

namespace Drupal\custom_elements\RenderConverter;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\Element;
use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementsBlockRenderHelperTrait;

/**
 * Service for converting Experience Builder render arrays to custom elements.
 */
class ExperienceBuilderRenderConverter {

  use CustomElementsBlockRenderHelperTrait;

  /**
   * Converts an XB field render array to a custom elements tree.
   *
   * @param array $render_array
   *   The render array from an XB field.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cache_metadata
   *   Optional object to collect cache metadata. Pass this to ensure cache
   *   metadata from empty blocks is not lost.
   *
   * @return \Drupal\custom_elements\CustomElement|null
   *   The generated custom element or NULL if nothing to render.
   */
  public function convertRenderArray(array $render_array, ?RefinableCacheableDependencyInterface $cache_metadata = NULL): ?CustomElement {
    // Check access first if present.
    if (isset($render_array['#access']) && $render_array['#access'] instanceof AccessResultInterface) {
      if ($cache_metadata) {
        $cache_metadata->addCacheableDependency($render_array['#access']);
      }
      if (!$render_array['#access']->isAllowed()) {
        return NULL;
      }
    }

    // Process the render array based on its type.
    switch ($render_array['#type'] ?? '') {
      case 'component':
        return $this->convertComponent($render_array, $cache_metadata);

      case 'component_container':
        return $this->convertComponentContainer($render_array, $cache_metadata);

      default:
        if ($this->isBlockRenderArray($render_array)) {
          return $this->convertBlockRenderArray($render_array, $cache_metadata);
        }

        // Process render arrays with children (drilling down).
        return $this->processGeneralRenderArray($render_array, $cache_metadata);
    }
  }

  /**
   * Converts a component render array to custom element.
   *
   * @param array $render_array
   *   The component render array.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cache_metadata
   *   Optional object to collect cache metadata.
   *
   * @return \Drupal\custom_elements\CustomElement
   *   The custom element.
   */
  protected function convertComponent(array $render_array, ?RefinableCacheableDependencyInterface $cache_metadata = NULL): CustomElement {
    // Get the custom element tag for this component.
    $tag = $this->getCustomElementTag($render_array);
    $element = CustomElement::create($tag);

    // Add component props as attributes.
    if (isset($render_array['#props']) && is_array($render_array['#props'])) {
      foreach ($render_array['#props'] as $key => $value) {
        // Skip XB internal props.
        if (str_starts_with($key, 'xb_')) {
          continue;
        }
        // Pass through all props, including non-scalar ones.
        $element->setAttribute($key, $value);
      }
    }

    // Process slots. Each slot has its own render array that we process.
    if (isset($render_array['#slots']) && is_array($render_array['#slots'])) {
      foreach ($render_array['#slots'] as $slot_name => $slot_content) {
        if (is_array($slot_content)) {
          $slot_element = $this->convertRenderArray($slot_content, $element);
          $element->setSlotFromCustomElement($slot_name, $slot_element);
        }
      }
    }
    return $element;
  }

  /**
   * Converts a component container render array to custom element.
   *
   * @param array $render_array
   *   The component container render array.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cache_metadata
   *   Optional object to collect cache metadata.
   *
   * @return \Drupal\custom_elements\CustomElement|null
   *   The custom element or NULL.
   */
  protected function convertComponentContainer(array $render_array, ?RefinableCacheableDependencyInterface $cache_metadata = NULL): ?CustomElement {
    // If there's a #component key, this is actually a component wrapped in a
    // container.
    if (isset($render_array['#component']) && is_array($render_array['#component'])) {
      // Delegate to the main conversion method which handles all types.
      return $this->convertRenderArray($render_array['#component'], $cache_metadata);
    }

    // If there's no #component key, return NULL.
    return NULL;
  }

  /**
   * Gets the custom element tag name for a component render array.
   *
   * @param array $render_array
   *   The component render array.
   *
   * @return string
   *   The custom element tag name.
   */
  protected function getCustomElementTag(array $render_array): string {
    $tag = $render_array['#component'] ?? ($render_array['#component_id'] ?? '');
    // Convert to valid custom element tag format.
    $tag = str_replace([':', '.', '_'], '-', $tag);
    return strtolower($tag);
  }

  /**
   * Checks if a render array represents a block.
   *
   * @param array $render_array
   *   The render array to check.
   *
   * @return bool
   *   TRUE if this is a block render array.
   */
  protected function isBlockRenderArray(array $render_array): bool {
    $theme = $render_array['#theme'] ?? '';
    return $theme === 'block' || strpos($theme, 'block_') === 0;
  }

  /**
   * Processes a general render array while handling children.
   *
   * @param array $render_array
   *   The render array to process.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface|null $cache_metadata
   *   Optional object to collect cache metadata.
   *
   * @return \Drupal\custom_elements\CustomElement
   *   The converted custom element.
   */
  protected function processGeneralRenderArray(array $render_array, ?RefinableCacheableDependencyInterface $cache_metadata = NULL): CustomElement {
    $children = Element::children($render_array);

    // When there is a special type for which we have no mapping, fallback to
    // rendering it and wrapping the result in drupal-markup.
    if (isset($render_array['#type']) || isset($render_array['#theme']) || empty($children)) {
      return CustomElement::createFromRenderArray($render_array);
    }

    // Add cache metadata if present.
    if (isset($render_array['#cache']) && $cache_metadata) {
      $cache_metadata->addCacheableDependency(BubbleableMetadata::createFromRenderArray($render_array));
    }

    // Single child with no other properties - simply drill down.
    if (count($children) === 1) {
      $first_child = reset($children);

      if (isset($render_array[$first_child]) && is_array($render_array[$first_child])) {
        return $this->convertRenderArray($render_array[$first_child], $cache_metadata);
      }
    }

    $elements = [];
    foreach ($children as $child_key) {
      if (isset($render_array[$child_key]) && is_array($render_array[$child_key])) {
        $child_element = $this->convertRenderArray($render_array[$child_key], $cache_metadata);
        if ($child_element) {
          $elements[$child_key] = $child_element;
        }
      }
    }
    // For multiple children create a renderless-container that cleanly wraps
    // children in a single element without creating any wrapping JSON
    // structure.
    if ($elements) {
      $parent_element = CustomElement::create('renderless-container');
      $parent_element->setSlotFromNestedElements('default', $elements);
    }
    return $parent_element;
  }

}
