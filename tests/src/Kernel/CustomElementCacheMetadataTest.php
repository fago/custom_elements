<?php

namespace Drupal\Tests\custom_elements\Kernel;

use Drupal\Core\Cache\Cache;
use Drupal\custom_elements\CustomElement;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests cache metadata propagation in CustomElement.
 *
 * @group custom_elements
 */
class CustomElementCacheMetadataTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'custom_elements',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['custom_elements']);
  }

  /**
   * Tests that cache metadata from child elements is propagated via slots.
   *
   * When setSlotFromRenderArray() renders a build array, child elements may
   * bubble up cache metadata (e.g., max-age: 0). This metadata must be
   * captured on the CustomElement.
   */
  public function testSlotFromRenderArrayPropagatesCacheMetadata() {
    $build = [
      '#type' => 'container',
      'child' => [
        '#markup' => 'test',
        '#cache' => [
          'max-age' => 0,
          'tags' => ['test_tag'],
          'contexts' => ['user'],
        ],
      ],
    ];

    $element = CustomElement::create('test-element');
    $element->setSlotFromRenderArray('default', $build);

    $this->assertEquals(0, $element->getCacheMaxAge());
    $this->assertContains('test_tag', $element->getCacheTags());
    $this->assertContains('user', $element->getCacheContexts());
  }

  /**
   * Tests that cache metadata is propagated via createFromRenderArray().
   *
   * When no #custom_element is set, createFromRenderArray() falls back to
   * setSlotFromRenderArray() which must propagate child cache metadata.
   */
  public function testCreateFromRenderArrayPropagatesCacheMetadata() {
    $build = [
      '#type' => 'container',
      'child' => [
        '#markup' => 'test',
        '#cache' => [
          'max-age' => 0,
        ],
      ],
    ];

    $element = CustomElement::createFromRenderArray($build);

    $this->assertEquals(0, $element->getCacheMaxAge());
  }

  /**
   * Tests that permanent cache max-age is kept when no restrictions exist.
   */
  public function testSlotFromRenderArrayKeepsPermanentMaxAge() {
    $build = [
      '#type' => 'container',
      'child' => [
        '#markup' => 'test content',
      ],
    ];

    $element = CustomElement::create('test-element');
    $element->setSlotFromRenderArray('default', $build);

    $this->assertEquals(Cache::PERMANENT, $element->getCacheMaxAge());
  }

}
