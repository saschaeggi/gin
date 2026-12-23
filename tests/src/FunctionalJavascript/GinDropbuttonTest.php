<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the open and close animation of the Gin dropbutton.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class GinDropbuttonTest extends WebDriverTestBase {

  /**
   * The dropbutton panel that holds the secondary actions.
   */
  private const PANEL = '.dropbutton-wrapper .dropbutton__items';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['user'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   *
   * The transitions are what this test is about.
   */
  protected $disableCssAnimations = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->container->get('theme_installer')->install(['gin']);
    $this->config('system.theme')->set('admin', 'gin')->save();
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer permissions',
      'view the administration theme',
    ]));
  }

  /**
   * Tests that the dropbutton panel fades in and closes at once.
   *
   * @see https://git.drupalcode.org/project/gin/-/work_items/3598600
   */
  public function testDropbuttonAnimation(): void {
    // Each role has the "Edit" and "Edit permissions" operations.
    $this->drupalGet('/admin/people/roles');
    $assert_session = $this->assertSession();
    $wrapper = $assert_session->elementExists('css', '.dropbutton-wrapper');
    $toggle = $assert_session->elementExists('css', '.dropbutton__toggle', $wrapper);

    // A closed panel is hidden and has no transition, so it does not fade on
    // page load and hides at once when it closes.
    $this->assertSame('0', $this->getPanelStyle('opacity'));
    $this->assertSame('hidden', $this->getPanelStyle('visibility'));
    $this->assertSame('0s', $this->getPanelStyle('transitionDuration'));

    // When open, the panel is visible at once and fades and scales in.
    $toggle->click();
    $this->assertTrue($wrapper->hasClass('open'));
    $this->assertSame('visible', $this->getPanelStyle('visibility'));
    $this->assertSame('opacity, transform', $this->getPanelStyle('transitionProperty'));
    $this->assertSame('0.3s, 0.3s', $this->getPanelStyle('transitionDuration'));
    // Wait for the transform: near the end of the transition the opacity
    // already reads 1 while the scale is still running.
    $this->assertJsCondition($this->panelStyleIs('transform', 'none'));
    $this->assertSame('1', $this->getPanelStyle('opacity'));

    // The items in the open panel can take focus.
    $this->assertTrue($this->focusPanelItem());

    // Close the panel again. It hides without waiting for a fade, so it is
    // not cut off by the table and none of its items can take focus.
    $toggle->click();
    $this->assertFalse($wrapper->hasClass('open'));
    $this->assertSame('hidden', $this->getPanelStyle('visibility'));
    $this->assertSame('0', $this->getPanelStyle('opacity'));
    $this->assertFalse($this->focusPanelItem());
  }

  /**
   * Tries to focus the first link in the dropbutton panel.
   *
   * @return bool
   *   TRUE if the link took focus.
   */
  private function focusPanelItem(): bool {
    return $this->getSession()->evaluateScript("(() => { const link = document.querySelector('" . self::PANEL . " a'); document.activeElement?.blur(); link.focus(); return document.activeElement === link; })()");
  }

  /**
   * Returns a computed style property of the dropbutton panel.
   *
   * @param string $property
   *   The CSS property in camel case.
   *
   * @return string
   *   The computed value.
   */
  private function getPanelStyle(string $property): string {
    return $this->getSession()->evaluateScript("getComputedStyle(document.querySelector('" . self::PANEL . "')).$property");
  }

  /**
   * Returns a JavaScript condition for a computed style of the panel.
   *
   * @param string $property
   *   The CSS property in camel case.
   * @param string $value
   *   The expected computed value.
   *
   * @return string
   *   The JavaScript condition.
   */
  private function panelStyleIs(string $property, string $value): string {
    return "getComputedStyle(document.querySelector('" . self::PANEL . "')).$property === '$value'";
  }

}
