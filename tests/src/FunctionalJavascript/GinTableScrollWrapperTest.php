<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the overflow of the Gin table scroll wrapper.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class GinTableScrollWrapperTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['user', 'views'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->container->get('theme_installer')->install(['gin']);
    $this->config('system.theme')->set('admin', 'gin')->save();
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer users',
      'view the administration theme',
    ]));
  }

  /**
   * Tests that an open Chosen dropdown is not cut off by the wrapper.
   *
   * Chosen is not a dependency of Gin, so its markup is added to the page
   * directly.
   *
   * @see https://www.drupal.org/project/gin/issues/3501828
   */
  public function testChosenDropdownIsNotCutOff(): void {
    $this->drupalGet('/admin/people');
    $this->assertSession()->elementExists('css', '.gin-table-scroll-wrapper');

    $this->getSession()->executeScript(<<<JS
      const chosen = document.createElement('div');
      chosen.className = 'chosen-container';
      document.querySelector('.gin-table-scroll-wrapper td').append(chosen);
    JS);
    $this->assertSame('hidden', $this->getWrapperStyle('overflowY'));

    $this->getSession()->executeScript("document.querySelector('.chosen-container').classList.add('chosen-with-drop');");
    $this->assertSame('visible', $this->getWrapperStyle('overflowX'));
    $this->assertSame('visible', $this->getWrapperStyle('overflowY'));
  }

  /**
   * Returns a computed style property of the table scroll wrapper.
   *
   * @param string $property
   *   The CSS property in camel case.
   *
   * @return string
   *   The computed value.
   */
  private function getWrapperStyle(string $property): string {
    return $this->getSession()->evaluateScript("getComputedStyle(document.querySelector('.gin-table-scroll-wrapper')).$property");
  }

}
