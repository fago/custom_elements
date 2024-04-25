<?php

namespace Drupal\Tests\custom_elements\Functional;

use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementGeneratorTrait;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Assert;

/**
 * Test rendering custom elements into markup using the thunder module.
 *
 * @group custom_elements
 */
class CustomElementsRenderMarkupTest extends BrowserTestBase {

  use CustomElementGeneratorTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'custom_elements_test_paragraphs',
    'custom_elements_everywhere',
    'custom_elements_thunder',
  ];

  /**
   * {@inheritdoc}
   */
  protected $strictConfigSchema = FALSE;

  /**
   * The node to use for testing.
   *
   * @var \Drupal\node\NodeInterface
   */
  protected $node;

  /**
   * The image used for testing.
   *
   * @var \Drupal\file\FileInterface
   */
  protected $image;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->node = Node::create([
      'type' => 'article',
      'title' => 'test',
    ]);
    \Drupal::service('file_system')->copy($this->root . '/core/misc/druplicon.png', 'public://example.jpg');
    $this->image = File::create([
      'uri' => 'public://example.jpg',
    ]);
    $this->image->save();

    // Enable fields that are also enabled in Core entity view displays.
    $ce_storage = \Drupal::service('entity_type.manager')->getStorage('entity_ce_display');
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $ce_display */
    $ce_display = $ce_storage->load('node.article.default');
    $ce_display->setComponent('field_paragraphs', [
      'ce_formatter' => 'auto',
      'is_slot' => TRUE,
    ]);
    $ce_display->setComponent('field_teaser_media', [
      'ce_formatter' => 'auto',
      'is_slot' => TRUE,
    ]);
    $ce_display->save();
    $ce_display = $ce_storage->load('media.image.default');
    $ce_display->setComponent('field_image', [
      'ce_formatter' => 'auto',
      'is_slot' => TRUE,
    ]);
    $ce_display->removeComponent('thumbnail');
    $ce_display->save();
  }

  /**
   * Helper to render a custom element into markup.
   *
   * @param \Drupal\custom_elements\CustomElement $element
   *   The element.
   *
   * @return string
   *   The rendered markup.
   */
  protected function renderCustomElement(CustomElement $element) {
    $render = [
      '#theme' => 'custom_element',
      '#custom_element' => $element,
    ];
    return (string) $this->container->get('renderer')->renderPlain($render);
  }

  /**
   * Compares multiline XML fragments.
   *
   * @param string $expected_markup
   *   Expected string.
   * @param string $tested_markup
   *   String to be tested.
   * @param bool $compare_as_text
   *   Do not compare as XML (which means e.g. it's OK for attributes to be
   *   reordered, explicit closing tag == self-closing tag, ...). As of PHP8.1,
   *   some PHPunit configurations do not report the actual XML comparison
   *   error. Pass TRUE:
   *   - if the format of the XML (e.g. the way a tag is closed) matters;
   *   - if the markup isn't valid XML;
   *   - (temporarily?) if it's not clear why a test is failing.
   */
  protected function assertXmlEquals($expected_markup, $tested_markup, $compare_as_text = FALSE) {
    if ($compare_as_text) {
      Assert::assertEquals($this->trim($expected_markup), $this->trim($tested_markup));
    }
    else {
      Assert::assertXmlStringEqualsXmlString($this->trim($expected_markup), $this->trim($tested_markup));
    }
  }

  /**
   * Helper to trim strings. Removes line-endings.
   *
   * @param string $string
   *   String to trim.
   *
   * @return string
   *   Trimmed sting.
   */
  protected function trim($string) {
    // Editors strip trailing spaces, so do so for the generated markup.
    // Besides that drop new lines.
    $string = preg_replace("/ *\n */m", "", $string);
    return preg_replace("/> +</", "><", $string);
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
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphTextProcessor
   */
  public function doTestTextParagraph() {
    $paragraph = Paragraph::create([
      'type' => 'text',
      'field_title' => 'The title',
      'field_text' => [
        'value' => '<strong>Some</strong> example text',
        'format' => 'restricted_html',
      ],
    ]);

    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    $expected_markup = <<<EOF
<pg-text title="The title" type="text" view-mode="full">
  <p><strong>Some</strong> example text</p>
</pg-text>
EOF;
    $this->assertXmlEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphQuoteProcessor
   */
  public function doTestQuoteParagraph() {
    $paragraph = Paragraph::create([
      'type' => 'quote',
      'field_text' => [
        'value' => '<strong>Some</strong> example text',
        'format' => 'restricted_html',
      ],
    ]);

    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    $expected_markup = <<<EOF
<pg-quote type="quote" view-mode="full">
  <p><strong>Some</strong> example text</p>
</pg-quote>
EOF;
    $this->assertXmlEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphLinkProcessor
   */
  public function doTestLinkParagraph($expected_markup = '', $force_compare_text = FALSE) {
    $paragraph = Paragraph::create([
      'type' => 'link',
      'field_link' => [
        'uri' => 'http://example.com',
        'title' => 'Example site',
      ],
    ]);

    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    if (!$expected_markup) {
      $expected_markup = <<<EOF
  <pg-link href="http://example.com" title="Example site" type="link" view-mode="full"/>
  EOF;
    }
    $this->assertXmlEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphTwitterProcessor
   */
  public function doTestTwitterParagraph($expected_markup = '', $force_compare_text = FALSE) {
    $paragraph = Paragraph::create([
      'type' => 'twitter',
      'field_media' => [
        Media::create([
          'bundle' => 'twitter',
          'field_url' => 'https://twitter.com/the_real_fago/status/1189191210709049344',
        ]),
      ],
    ]);

    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    if (!$expected_markup) {
      $expected_markup = <<<EOF
<pg-twitter src="https://twitter.com/the_real_fago/status/1189191210709049344" type="twitter" view-mode="full"/>
EOF;
    }
    $this->assertXmlEquals($expected_markup, $markup, $force_compare_text);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphVideoProcessor
   */
  public function doTestVideoParagraph($expected_markup = '', $force_compare_text = FALSE) {
    $paragraph = Paragraph::create([
      'type' => 'video',
      'field_video' => [
        Media::create([
          'bundle' => 'video',
          'field_media_video_embed_field' => 'https://www.youtube.com/watch?v=IPR36uraNwc',
        ]),
      ],
    ]);

    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    if (!$expected_markup) {
      $expected_markup = <<<EOF
<pg-video src="https://www.youtube.com/embed/IPR36uraNwc" thumbnail-src="https://img.youtube.com/vi/IPR36uraNwc/maxresdefault.jpg" type="video" view-mode="full"/>
EOF;
    }
    $this->assertXmlEquals($expected_markup, $markup, $force_compare_text);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphImageProcessor
   */
  public function doTestImageParagraph() {
    $paragraph = Paragraph::create([
      'type' => 'image',
      'field_image' => [
        Media::create([
          'bundle' => 'image',
          'field_image' => [
            'target_id' => $this->image->id(),
          ],
          'field_copyright' => 'custom elements copyright',
          'field_description' => '<strong>Custom Elements</strong> <p>image</p> description',
          'field_source' => 'custom elements images source',
        ]),
      ],
    ]);

    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    $expected_markup = <<<EOF
<pg-image type="image" view-mode="full" src="{$this->image->uri->url}" copyright="custom elements copyright" caption="&lt;p&gt;&amp;lt;strong&amp;gt;Custom Elements&amp;lt;/strong&amp;gt; &amp;lt;p&amp;gt;image&amp;lt;/p&amp;gt; description&lt;/p&gt;"></pg-image>
EOF;
    Assert::assertEquals($this->trim($expected_markup), $this->trim($markup));
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphGalleryProcessor
   */
  public function doTestGalleryParagraph($expected_markup = '', $force_compare_text = FALSE) {
    $media_image_data = [
      'bundle' => 'image',
      'thumbnail' => [
        'target_id' => $this->image->id(),
      ],
      'field_image' => [
        'target_id' => $this->image->id(),
      ],
    ];
    $media_image_1 = Media::create($media_image_data);
    $media_image_2 = Media::create($media_image_data +
      [
        'field_copyright' => 'copyright',
        'field_description' => 'description',
        'field_source' => 'source',
      ]);
    $paragraph = Paragraph::create([
      'type' => 'gallery',
      'field_media' => [
        Media::create([
          'bundle' => 'gallery',
          'field_media_images' => [
            0 => ['entity' => $media_image_1],
            1 => ['entity' => $media_image_2],
          ],
        ]),
      ],
    ]);

    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    if (!$expected_markup) {
      $expected_json = $this->expectedGalleryParagraphJson();
      $expected_markup = <<<EOF
<pg-gallery sources="$expected_json" type="gallery" view-mode="full"/>
EOF;
    }
    $this->assertXmlEquals($expected_markup, $markup, $force_compare_text);
  }

  /**
   * Returns dynamic expected value (so other test class can use it too).
   *
   * @return string
   *   Expected value.
   */
  protected function expectedGalleryParagraphJson() {
    $image_url = $this->image->uri->url;
    return htmlspecialchars(json_encode([
      [
        'url' => $image_url,
        'thumbnail-url' => $image_url,
        'alt' => '',
      ],
      [
        'url' => $image_url,
        'thumbnail-url' => $image_url,
        'alt' => '',
        'copyright' => 'copyright',
        'description' => '<p>description</p>
',
      ],
    ]));
  }

  /**
   * @covers \Drupal\custom_elements\Processor\DefaultContentEntityProcessor
   */
  public function testNodeRendering() {
    $paragraph = Paragraph::create([
      'title' => 'Title',
      'type' => 'text',
      'field_text' => [
        'value' => 'Some example text',
      ],
    ]);
    $this->node->field_paragraphs = [
      0 => ['entity' => $paragraph],
    ];

    // Create unpublished media.
    $media = Media::create([
      'bundle' => 'image',
      'status' => FALSE,
      'field_image' => [
        'target_id' => $this->image->id(),
      ],
    ]);
    $media->save();
    $this->node->field_teaser_media = $media;
    $this->node->field_teaser_text = 'Teaser text';

    $custom_element = $this->getCustomElementGenerator()
      ->generate($this->node, 'full');
    $markup = $this->renderCustomElement($custom_element);
    // The results should not contain unpublished media.
    $expected_markup = <<<EOF
<node-article-default type="article" view-mode="full" created="{$this->node->created->value}" title="test" uid="0">
  <pg-text type="text" view-mode="full" slot="paragraphs">
    <p>Some example text</p>
  </pg-text>
</node-article-default>
EOF;
    Assert::assertEquals($this->trim($expected_markup), $this->trim($markup));

    // Test behavior with missing CE display (situation post-upgrade-from-v2).
    $ce_storage = \Drupal::service('entity_type.manager')->getStorage('entity_ce_display');
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $ce_display */
    $ce_display = $ce_storage->load('node.article.default');
    $ce_display->setStatus(FALSE);
    $ce_display->save();
    $ce_display = $ce_storage->load('media.image.default');
    $ce_display->setStatus(FALSE);
    $ce_display->save();

    $custom_element = $this->getCustomElementGenerator()
      ->generate($this->node, 'full');
    $markup = $this->renderCustomElement($custom_element);
    $expected_markup = <<<EOF
<node type="article" view-mode="full" uid="0" title="test" created="{$this->node->created->value}">
  <pg-text type="text" view-mode="full" slot="paragraphs">
    <p>Some example text</p>
  </pg-text>
</node>
EOF;
    Assert::assertEquals($this->trim($expected_markup), $this->trim($markup));

    // Create published media.
    $media2 = Media::create([
      'bundle' => 'image',
      'field_image' => [
        'target_id' => $this->image->id(),
      ],
    ]);
    $media2->save();

    $this->node->field_teaser_media->setValue($media2);
    $this->node->field_paragraphs->setValue([]);

    // First test situation post-upgrade-from-v2, then newer situation.
    $custom_element = $this->getCustomElementGenerator()
      ->generate($this->node, 'full');
    $markup = $this->renderCustomElement($custom_element);
    // The results should contain published media.
    $expected_markup = <<<EOF
<node type="article" view-mode="full" uid="0" title="test" created="{$this->node->created->value}">
  <drupal-media type="image" view-mode="full" slot="teaser-media">
    <field-image slot="image">
      <div>
        <img loading="lazy" src="{$this->image->uri->url}" width="88" height="100" />
      </div>
    </field-image>
  </drupal-media>
</node>
EOF;
    Assert::assertEquals($this->trim($expected_markup), $this->trim($markup));

    $ce_display = $ce_storage->load('node.article.default');
    $ce_display->setStatus(TRUE);
    $ce_display->save();
    $ce_display = $ce_storage->load('media.image.default');
    $ce_display->setStatus(TRUE);
    $ce_display->save();

    $custom_element = $this->getCustomElementGenerator()
      ->generate($this->node, 'full');
    $markup = $this->renderCustomElement($custom_element);
    $expected_markup = <<<EOF
<node-article-default type="article" view-mode="full" created="{$this->node->created->value}" title="test" uid="0">
  <drupal-media-image-default type="image" view-mode="full" created="{$this->node->created->value}" uid="0" slot="teaser-media">
    <field-image slot="image">
      <div>
        <img loading="lazy" src="{$this->image->uri->url}" width="88" height="100" />
      </div>
    </field-image>
  </drupal-media-image-default>
</node-article-default>
EOF;
    Assert::assertEquals($this->trim($expected_markup), $this->trim($markup));
  }

}
