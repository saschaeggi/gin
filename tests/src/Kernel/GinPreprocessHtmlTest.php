<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\Kernel;

use Drupal\Core\Template\Attribute;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests Gin's html preprocess functions.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class GinPreprocessHtmlTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('theme_installer')->install(['gin']);
    $this->config('system.theme')->set('default', 'gin')->set('admin', 'gin')->save();
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme('gin')
    );
  }

  /**
   * Tests the entity browser modal with an Attribute object.
   *
   * Entity browser is not installed, so the preprocess function is called
   * directly.
   */
  public function testEntityBrowserModalWithAttributeObject(): void {
    $variables = [
      'attributes' => new Attribute(['class' => ['foo', 'gin--classic-toolbar']]),
      'page' => [],
    ];

    gin_preprocess_html__entity_browser__modal($variables);

    $this->assertTrue($variables['attributes']->hasClass('foo'));
    $this->assertFalse($variables['attributes']->hasClass('gin--classic-toolbar'));
  }

}
