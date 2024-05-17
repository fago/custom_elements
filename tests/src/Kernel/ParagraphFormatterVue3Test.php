<?php

namespace Drupal\Tests\custom_elements\Kernel;

/**
 * Test rendering custom elements using paragraph bundles' in Vue3 style.
 *
 * @group custom_elements
 */
class ParagraphFormatterVue3Test extends ParagraphFormatterTest {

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
   * {@inheritdoc}
   */
  public function testLinkParagraph($vue3_style = FALSE) {
    parent::testLinkParagraph(TRUE);
  }

}
