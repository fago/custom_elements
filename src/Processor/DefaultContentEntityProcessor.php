<?php

namespace Drupal\custom_elements\Processor;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\RendererInterface;
use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementGeneratorTrait;
use Drupal\custom_elements\CustomElementsLayoutBuilderEntityViewDisplay;
use Drupal\custom_elements\CustomElementsProcessorFieldUtilsTrait;
use Drupal\custom_elements\Entity\EntityCeDisplayInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Default processor for content entities.
 */
class DefaultContentEntityProcessor implements CustomElementProcessorInterface {

  use CustomElementGeneratorTrait;
  use CustomElementsProcessorFieldUtilsTrait;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * The renderer.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * The logger.
   *
   * @var \Drupal\Core\Logger\LoggerChannelFactoryInterface
   */
  protected $logger;

  /**
   * DefaultContentEntityProcessor constructor.
   *
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger
   *   The logger.
   */
  public function __construct(RequestStack $request_stack, RendererInterface $renderer, LoggerChannelFactoryInterface $logger) {
    $this->requestStack = $request_stack;
    $this->renderer = $renderer;
    $this->logger = $logger;
  }

  /**
   * Sets the entity type.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   *
   * @return $this
   */
  public function setEntityTypeManager(EntityTypeManagerInterface $entityTypeManager) {
    $this->entityTypeManager = $entityTypeManager;
    return $this;
  }

  /**
   * Gets the entity type manager.
   *
   * @return \Drupal\Core\Entity\EntityTypeManagerInterface
   *   The entity type manager.
   */
  public function getEntityTypeManager() {
    if (empty($this->entityTypeManager)) {
      // @phpstan-ignore-next-line
      $this->entityTypeManager = \Drupal::entityTypeManager();
    }
    return $this->entityTypeManager;
  }

  /**
   * {@inheritdoc}
   */
  public function supports($data, $viewMode) {
    return $data instanceof ContentEntityInterface;
  }

  /**
   * {@inheritdoc}
   */
  public function addtoElement($data, CustomElement $element, $viewMode) {
    assert($data instanceof ContentEntityInterface);
    $entity = $data;

    // Process all fields enabled in the view mode by default.
    $displays = EntityViewDisplay::collectRenderDisplays([$entity], $viewMode);
    $display = reset($displays);

    // If for given $viewMode exists appropriate entity_ce_display then render
    // it accordingly to that config.
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $entity_ce_display */
    $entity_ce_display = $this->getEntityTypeManager()->getStorage('entity_ce_display')->load($display->id());
    // Fallback to default view mode.
    // @todo Little unsure if it's the best place for fallback logic.
    if (empty($entity_ce_display) || !$entity_ce_display->status()) {
      $default_id = $entity->getEntityTypeId() . '.' . $entity->bundle() . '.' . 'default';
      $entity_ce_display = $this->getEntityTypeManager()->getStorage('entity_ce_display')->load($default_id);
    }

    // Render it from layout builder config if enabled.
    // @todo Solve it in issue #3426888.
    if ($display->getThirdPartySetting('layout_builder', 'enabled')) {
      // Skip processing of the fields and let the layout builder render it all.
      $this->addLayoutBuilderContent($entity, $element, $display);
    }
    elseif (!empty($entity_ce_display)) {
      $this->buildConfiguredCustomElement($entity, $element, $entity_ce_display);
    }
    else {
      $this->logger->get('custom_elements')->error('Default CE config is not available.');
    }

  }

  /**
   * Add content of layout builder to the element.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity.
   * @param \Drupal\custom_elements\CustomElement $custom_element
   *   The custom element.
   * @param \Drupal\custom_elements\CustomElementsLayoutBuilderEntityViewDisplay $display
   *   The view display of the current view mode.
   */
  protected function addLayoutBuilderContent(EntityInterface $entity, CustomElement $custom_element, CustomElementsLayoutBuilderEntityViewDisplay $display) {
    $section_elements = [];
    $build = $display->buildLayoutSections($entity);

    // Loop over sections and convert render array back to custom elements
    // if blocks render into custom elements.
    foreach (Element::children($build, TRUE) as $key) {
      $section_element = CustomElement::create('layout-section');
      $section_build = $build[$key];
      /** @var \Drupal\Core\Layout\LayoutDefinition $layout */
      $layout = $section_build['#layout'];
      $section_element->setAttribute('layout', $layout->id());
      foreach ($layout->getRegions() as $region_name => $region) {
        if (!empty($section_build[$region_name])) {
          $elements = $this->getElementsFromBlockContentRenderArray($section_build[$region_name], $section_element);
          $section_element->addSlotFromNestedElements($region_name, $elements);
        }
      }
      $section_element->setAttribute('settings', $section_build['#settings']);
      $section_elements[] = $section_element;
    }

    $custom_element->setSlotFromNestedElements('sections', $section_elements);
    $custom_element->addCacheableDependency(BubbleableMetadata::createFromRenderArray($build));
  }

  /**
   * Builds custom element from configuration.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity.
   * @param \Drupal\custom_elements\CustomElement $custom_element
   *   The custom element.
   * @param \Drupal\custom_elements\Entity\EntityCeDisplayInterface $display
   *   Entity custom element display entity.
   */
  protected function buildConfiguredCustomElement(EntityInterface $entity, CustomElement $custom_element, EntityCeDisplayInterface $display) {
    // Set custom element name if configured.
    $custom_element->setTag($display->getCustomElementName());
    foreach ($display->getComponents() as $field_name => $field_component) {
      if ($this->fieldIsAccessible($entity, $field_name, $custom_element)) {
        $field_items = $entity->get($field_name);
        switch ($field_component['type']) {
          case 'auto':
            $this->getCustomElementGenerator()->process($field_items, $custom_element, $display->getMode());
            break;

          case 'raw':
            $this->processRaw($field_items, $custom_element, $field_component['is_slot'], $field_component['name']);

          default:
            // Render the field using the selected view mode.
            if ($field_component['is_slot']) {
              $build = $field_items->view($display->getMode());
              $custom_element->setSlotFromRenderArray($field_component['name'], $build);
            }
            else {
              $values = $field_items->getValue();
              if (count($values) === 1) {
                $values = reset($values);
              }
              $custom_element->setAttribute($field_component['name'], $values);
            }
            break;
        }
      }
    }
  }

  /**
   * Converts the block content render array into custom elements.
   *
   * @param array $build
   *   The render array.
   * @param \Drupal\custom_elements\CustomElement $parent_element
   *   The parent custom element to which content will be added.
   *
   * @return \Drupal\custom_elements\CustomElement[]
   *   The list of generated custom elements.
   */
  protected function getElementsFromBlockContentRenderArray(array $build, CustomElement $parent_element) {
    $elements = [];

    foreach (Element::children($build, TRUE) as $key) {
      if (isset($build[$key]['#cache'])) {
        $parent_element->addCacheableDependency(BubbleableMetadata::createFromRenderArray($build[$key]));
      }
      // Handle empty cache-only entries.
      if (isset($build[$key]['#cache']) && count($build[$key]) == 1) {
        continue;
      }

      if (isset($build[$key]['content']['#custom_element'])) {
        $block_element = $build[$key]['content']['#custom_element'];
      }
      else {
        // Un-clear render item, just forward through in a drupal-block tag.
        $block_element = CustomElement::create('drupal-markup');
        $block_element->setSlotFromRenderArray('default', $build[$key]);
      }
      $elements[] = $block_element;
    }
    return $elements;
  }

  /**
   * Fetch raw field items data and adds to the custom element.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $field_items
   *   Field item list object.
   * @param \Drupal\custom_elements\CustomElement $custom_element
   *   The custom element to which to add it.
   * @param bool $is_slot
   *   Whether it should be rendered as slot.
   * @param string $element_name
   *   Configured element name.
   */
  protected function processRaw(FieldItemListInterface $field_items, CustomElement $custom_element, bool $is_slot, string $element_name) {
    $property = $field_items->getFieldDefinition()->getFieldStorageDefinition()->getMainPropertyName();
    $values = array_column($field_items->getValue(), $property);
    if (count($values) === 1) {
      $values = reset($values);
    }
    if ($is_slot) {
      $custom_element->addSlot($element_name, $values);
    }
    else {
      $custom_element->setAttribute($element_name, $values);
    }
  }

}
