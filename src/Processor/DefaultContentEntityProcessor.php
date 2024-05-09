<?php

namespace Drupal\custom_elements\Processor;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementGenerator;
use Drupal\custom_elements\CustomElementGeneratorTrait;
use Drupal\custom_elements\CustomElementsBlockRenderHelperTrait;
use Drupal\custom_elements\CustomElementsProcessorFieldUtilsTrait;

/**
 * Default processor for content entities.
 */
class DefaultContentEntityProcessor implements CustomElementProcessorWithKeyInterface {

  use CustomElementGeneratorTrait;
  use CustomElementsBlockRenderHelperTrait;
  use CustomElementsProcessorFieldUtilsTrait;

  /**
   * DefaultContentEntityProcessor constructor.
   *
   * @param \Drupal\custom_elements\CustomElementGenerator $custom_elements_generator
   *   The custom elements generator.
   */
  public function __construct(CustomElementGenerator $custom_elements_generator) {
    $this->setCustomElementGenerat($custom_elements_generator);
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
  public function addtoElement($data, CustomElement $element, $viewMode, $key = '') {
    assert($data instanceof ContentEntityInterface);
    $entity = $data;

    $displays = EntityViewDisplay::collectRenderDisplays([$entity], $viewMode);
    $display = reset($displays);
    foreach ($display->getComponents() as $field_name => $options) {
      if ($this->fieldIsAccessible($entity, $field_name, $element)) {
        $this->getCustomElementGenerator()
          ->process($entity->get($field_name), $element, $viewMode, $key);
      }
    }
  }

}
