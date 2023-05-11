<?php

namespace Drupal\custom_elements\Processor;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\custom_elements\CustomElement;
use Drupal\file\Plugin\Field\FieldType\FileItem;

/**
 * Renders file references (including images) into single slots.
 */
class FileReferenceFieldItemListProcessor implements CustomElementProcessorInterface {

  /**
   * {@inheritdoc}
   */
  public function supports($data, $viewMode) {
    return $data instanceof FieldItemListInterface && $data->first() instanceof FileItem;
  }

  /**
   * {@inheritdoc}
   */
  public function addtoElement($data, CustomElement $element, $viewMode) {
    assert($data instanceof FieldItemListInterface);
    $field_item_list = $data;

    // @todo Using of $field_item->view() with $viewMode causes infinite loop
    //   when custom_elements_ui activated for view mode.
    //   It calls entity build again and again with this display mode.
    //   FieldItemBase->view() -> EntityViewBuilder->viewFieldItem() ->
    //   -> EntityViewBuilder->viewField() -> EntityViewDisplay->build()
    //   @see EntityViewBuilder::getSingleFieldDisplay()
    //   As workaround I get display options first and use it instead of
    //   $viewMode. It should give the same result.
    //   But the problem is that we shouldn't rely on $viewMode configuration.
    $display = EntityViewDisplay::collectRenderDisplay($field_item_list->getEntity(), $viewMode);
    $display_options = $display->getComponent($field_item_list->getFieldDefinition()->getName()) ?? [];
    $field_item_list_build = $field_item_list->view($display_options);

    $nested_element = CustomElement::createFromRenderArray($field_item_list_build)
      ->setTagPrefix('field')
      ->setTag($field_item_list->getFieldDefinition()->getType());

    $element->setSlotFromCustomElement($field_item_list->getName(), $nested_element);
  }

}
