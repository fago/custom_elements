<?php

namespace Drupal\Tests\custom_elements\Functional;

use Drupal\custom_elements\CustomElement;
use Drupal\paragraphs\Entity\Paragraph;

/**
 * Test rendering custom elements into Vue3 markup.
 *
 * @group custom_elements
 */
class CustomElementsRenderMarkupVue3Test extends CustomElementsRenderMarkupTest {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $config = $this->config('custom_elements.settings');
    $config->set('markup_style', 'vue-3');
    $config->save();
  }

  /**
   * Tests paragraphs.
   */
  public function testParagraphs() {
    // We test all paragraph types from a single test method so the setup()
    // routine is only run once for all of them - saves time.
    $this->doTestTextParagraph();
    $this->doTestQuoteParagraph();
    $this->doTestLinkParagraph();
    $this->doTestTwitterParagraph();
    $this->doTestVideoParagraph();
    $this->doTestImageParagraph();
    $this->doTestGalleryParagraph();
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphLinkProcessor
   */
  public function doTestLinkParagraph($expected_markup = '') {
    $data_string = htmlspecialchars(json_encode([
      ['uri' => 'http://example.com', 'title' => 'Example site', 'options' => []],
    ]));
    $expected_markup = <<<EOF
<pg-link type="link" view-mode="full" :link="$data_string"></pg-link>
EOF;
    parent::doTestLinkParagraph($expected_markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphGalleryProcessor
   */
  public function doTestGalleryParagraph($expected_markup = '') {
    $expected_json = $this->expectedGalleryParagraphJson();
    // Parent's output difference: "sources" vs ":sources". (Not the end tag.)
    $expected_markup = <<<EOF
<pg-gallery type="gallery" view-mode="full" :sources="$expected_json"></pg-gallery>
EOF;
    parent::doTestGalleryParagraph($expected_markup);
  }

  /**
   * Test nested elements rendering.
   */
  public function testNestedElementsRendering() {
    $listing_element = CustomElement::create('test-list');
    $paragraphs[] = Paragraph::create([
      'title' => 'First Paragraph',
      'type' => 'text',
      'field_text' => [
        'value' => 'Some example text for first paragraph',
      ],
    ]);
    $paragraphs[] = Paragraph::create([
      'title' => 'Second Paragraph',
      'type' => 'text',
      'field_text' => [
        'value' => 'Some another example text',
      ],
    ]);
    $nested_elements = [];
    foreach ($paragraphs as $key => $paragraph) {
      $nested_elements[$key] = $this->getCustomElementGenerator()->generate($paragraph, 'full');
    }
    $listing_element->setSlotFromNestedElements('paragraphs', $nested_elements);
    $markup = $this->renderCustomElement($listing_element);

    $expected_markup = <<<EOF
<test-list>
  <template #paragraphs>
    <pg-text type="text" view-mode="full"><p>Some example text for first paragraph</p></pg-text>
    <pg-text type="text" view-mode="full"><p>Some another example text</p></pg-text>
  </template>
</test-list>
EOF;
    $this->assertMarkupEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements\Processor\DefaultContentEntityProcessor
   */
  public function testNodeRendering() {
    // Test rendering with new vue-3 style.
    // Unlike in the parent method, the node does not (yet?) get a media field
    // value.
    $paragraph = Paragraph::create([
      'title' => 'Title',
      'type' => 'text',
      'field_text' => [
        'value' => 'Some example text',
      ],
    ]);
    $this->node->field_paragraphs = [
      $paragraph,
    ];

    $custom_element = $this->getCustomElementGenerator()
      ->generate($this->node, 'full');
    $markup = $this->renderCustomElement($custom_element);
    $expected_markup = <<<EOF
<node type="article" view-mode="full" created="{$this->node->created->value}" title="test" uid="0">
  <template #paragraphs>
    <pg-text type="text" view-mode="default">
      <p>Some example text</p>
    </pg-text>
  </template>
</node>
EOF;
    $this->assertMarkupEquals($expected_markup, $markup);

    // Test behavior with missing CE display (situation post-upgrade-from-v2).
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $ce_display */
    $ce_display = $this->ceDisplayStorage->load('node.article.default');
    $ce_display->setStatus(FALSE);
    $ce_display->save();

    $custom_element = $this->getCustomElementGenerator()
      ->generate($this->node, 'full');
    $markup = $this->renderCustomElement($custom_element);
    $expected_markup = <<<EOF
<node type="article" view-mode="full" uid="0" title="test" created="{$this->node->created->value}">
  <template #paragraphs>
    <pg-text type="text" view-mode="full">
      <p>Some example text</p>
    </pg-text>
  </template>
</node>
EOF;
    $this->assertMarkupEquals($expected_markup, $markup);
  }

}
