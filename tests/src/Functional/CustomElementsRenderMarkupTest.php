<?php

namespace Drupal\Tests\custom_elements\Functional;

use Drupal\custom_elements\CustomElement;
use Drupal\custom_elements\CustomElementGeneratorTrait;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\Tests\BrowserTestBase;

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
   * Entity CE display storage.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface
   */
  protected $ceDisplayStorage;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->ceDisplayStorage = \Drupal::service('entity_type.manager')->getStorage('entity_ce_display');

    // @todo Somehow the configuration is not correctly creating during
    // module install of the thunder-submodule. Fix that at #3445132.
    \Drupal::service('custom_elements.default_config_generator')
      ->initializeConfig();

    $this->node = Node::create([
      'type' => 'article',
      'title' => 'test',
    ]);
    \Drupal::service('file_system')->copy($this->root . '/core/misc/druplicon.png', 'public://example.jpg');
    $this->image = File::create([
      'uri' => 'public://example.jpg',
    ]);
    $this->image->save();

    $ce_display = $this->ceDisplayStorage->load('node.article.default');
    $ce_display->setComponent('field_paragraphs', [
      'name' => 'paragraphs',
      'formatter' => 'auto',
      'is_slot' => TRUE,
    ]);
    $ce_display->setComponent('field_teaser_media', [
      'name' => 'teaser-media',
      'formatter' => 'auto',
      'is_slot' => TRUE,
    ]);
    $ce_display->save();

    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $ce_display */
    $ce_display = $this->ceDisplayStorage->load('paragraph.text.default');
    $ce_display
      ->setCustomElementName('pg-text')
      ->setComponent('field_text', [
        'name' => 'default',
        'formatter' => 'auto',
        'is_slot' => TRUE,
      ])
      ->setComponent('field_title', [
        'name' => 'title',
        'formatter' => 'auto',
        'is_slot' => FALSE,
      ])
      ->save();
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
   * Compares markup strings.
   *
   * @param string $expected_markup
   *   Expected string.
   * @param string $tested_markup
   *   String to be tested.
   */
  protected function assertMarkupEquals($expected_markup, $tested_markup) {
    // @see https://www.drupal.org/node/3334057
    $this->assertSame($this->trim($expected_markup), $this->trim($tested_markup));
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
<pg-text type="text" view-mode="full" title="The title">
  <p><strong>Some</strong> example text</p>
</pg-text>
EOF;
    $this->assertMarkupEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphQuoteProcessor
   */
  public function doTestQuoteParagraph() {
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $ce_display */
    $ce_display = $this->ceDisplayStorage->load('paragraph.quote.default');
    $ce_display
      ->setCustomElementName('pg-quote')
      ->setComponent('field_text', [
        'name' => 'default',
        'formatter' => 'auto',
        'is_slot' => TRUE,
      ])
      ->save();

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
    $this->assertMarkupEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphLinkProcessor
   */
  public function doTestLinkParagraph($expected_markup = '') {
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $ce_display */
    $ce_display = $this->ceDisplayStorage->load('paragraph.link.default');
    $ce_display
      ->setCustomElementName('pg-link')
      ->setComponent('field_link', [
        'name' => 'link',
        'formatter' => 'raw',
        'is_slot' => FALSE,
      ])
      ->save();

    $paragraph = Paragraph::create([
      'type' => 'link',
      'field_link' => [
        'uri' => 'http://example.com',
        'title' => 'Example site',
      ],
    ]);

    // @todo Should we support flatten-ing the array some-how, so something like
    //   <pg-link href="http://example.com" title="Example site" type="link"
    //   view-mode="full"/>
    // would be possible via config?
    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    if (!$expected_markup) {
      // Note that the field is multi-valued, so the data is correctly wrapped
      // in an array.
      $data_string = htmlspecialchars(json_encode([
        ['uri' => 'http://example.com', 'title' => 'Example site', 'options' => []],
      ]));
      $expected_markup = <<<EOF
  <pg-link type="link" view-mode="full" link="$data_string"></pg-link>
  EOF;
    }
    $this->assertMarkupEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphTwitterProcessor
   */
  public function doTestTwitterParagraph($expected_markup = '') {
    // @todo Make use of nested entity-reference configs to make this nicer.
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $ce_display */
    $ce_display = $this->ceDisplayStorage->load('paragraph.twitter.default');
    $ce_display
      ->setCustomElementName('pg-twitter')
      ->setComponent('field_media', [
        'name' => 'media',
        'formatter' => 'field:entity_reference_entity_id',
        'is_slot' => FALSE,
      ])
      ->save();

    $paragraph = Paragraph::create([
      'type' => 'twitter',
      'field_media' => [
        Media::create([
          'bundle' => 'twitter',
          'field_url' => 'https://twitter.com/the_real_fago/status/1189191210709049344',
        ]),
      ],
    ]);
    $paragraph->save();

    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    if (!$expected_markup) {
      $id = $paragraph->field_media->target_id;
      $expected_markup = <<<EOF
<pg-twitter type="twitter" view-mode="full" media="$id"></pg-twitter>
EOF;
    }
    $this->assertMarkupEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphVideoProcessor
   */
  public function doTestVideoParagraph($expected_markup = '') {
    $ce_display = $this->ceDisplayStorage->load('paragraph.video.default');
    // @todo Make this possible with config. Until that, delete to let
    // processors take over.
    // @todo Keep a copy of this to test processors taking overs also.
    $ce_display->delete();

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
<pg-video type="video" view-mode="full" src="https://www.youtube.com/embed/IPR36uraNwc" thumbnail-src="https://img.youtube.com/vi/IPR36uraNwc/maxresdefault.jpg"></pg-video>
EOF;
    }
    $this->assertMarkupEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphImageProcessor
   */
  public function doTestImageParagraph() {
    // @todo Make use of nested entity-reference configs to make this nicer.
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $ce_display */
    $ce_display = $this->ceDisplayStorage->load('paragraph.image.default');
    $ce_display
      ->setCustomElementName('pg-image')
      ->setComponent('field_image', [
        'name' => 'default',
        'formatter' => 'field:entity_reference_entity_view',
        'is_slot' => TRUE,
      ])
      ->save();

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
    $paragraph->save();

    $custom_element = $this->getCustomElementGenerator()
      ->generate($paragraph, 'full');
    $markup = $this->renderCustomElement($custom_element);
    // @todo This should have copyright and caption attributes.
    $expected_markup = <<<EOF
<pg-image type="image" view-mode="full"><div><div><img loading="lazy" src="{$this->image->uri->url}" width="88" height="100" /></div></div></pg-image>
EOF;
    $this->assertMarkupEquals($expected_markup, $markup);
  }

  /**
   * @covers \Drupal\custom_elements_thunder\Processor\ParagraphGalleryProcessor
   */
  public function doTestGalleryParagraph($expected_markup = '') {
    $ce_display = $this->ceDisplayStorage->load('paragraph.gallery.default');
    // @todo Make this possible via some plugin. Until that, delete to let
    // processors take over.
    $ce_display->delete();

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
<pg-gallery type="gallery" view-mode="full" sources="$expected_json"></pg-gallery>
EOF;
    }
    $this->assertMarkupEquals($expected_markup, $markup);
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
    $ce_display = $this->ceDisplayStorage->load('media.image.default');
    $ce_display->setComponent('field_image', [
      'name' => 'image',
      'formatter' => 'auto',
      'is_slot' => TRUE,
    ]);
    $ce_display->removeComponent('thumbnail');
    $ce_display->save();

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
<node type="article" view-mode="full" created="{$this->node->created->value}" title="test" uid="0">
  <pg-text type="text" view-mode="default" slot="paragraphs">
    <p>Some example text</p>
  </pg-text>
</node>
EOF;
    $this->assertMarkupEquals($expected_markup, $markup);

    // Test behavior with missing CE display (situation post-upgrade-from-v2).
    /** @var \Drupal\custom_elements\Entity\EntityCeDisplayInterface $ce_display */
    $ce_display = $this->ceDisplayStorage->load('node.article.default');
    $ce_display->setStatus(FALSE);
    $ce_display->save();
    $ce_display = $this->ceDisplayStorage->load('media.image.default');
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
    $this->assertMarkupEquals($expected_markup, $markup);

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
    $this->assertMarkupEquals($expected_markup, $markup);

    $ce_display = $this->ceDisplayStorage->load('node.article.default');
    $ce_display->setStatus(TRUE);
    $ce_display->save();
    $ce_display = $this->ceDisplayStorage->load('media.image.default');
    $ce_display->setStatus(TRUE);
    $ce_display->save();

    $custom_element = $this->getCustomElementGenerator()
      ->generate($this->node, 'full');
    $markup = $this->renderCustomElement($custom_element);
    // @todo This should be drupal-media. Create issue and fix.
    $expected_markup = <<<EOF
<node type="article" view-mode="full" created="{$this->node->created->value}" title="test" uid="0">
  <drupal-drupal-media type="image" view-mode="default" created="{$this->node->created->value}" uid="0" slot="teaser-media">
    <field-image slot="image">
      <div>
        <img loading="lazy" src="{$this->image->uri->url}" width="88" height="100" />
      </div>
    </field-image>
  </drupal-drupal-media>
</node>
EOF;
    $this->assertMarkupEquals($expected_markup, $markup);
  }

}
