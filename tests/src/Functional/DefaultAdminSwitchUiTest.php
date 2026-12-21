<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\Functional;

use Drupal\gin\DefaultAdminSwitch;
use Drupal\Tests\BrowserTestBase;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the notice and the switch to Default Admin in the user interface.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class DefaultAdminSwitchUiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'toolbar',
    'gin_default_admin_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * A user who may switch to Default Admin.
   */
  protected UserInterface $adminUser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    if (version_compare(\Drupal::VERSION, DefaultAdminSwitch::MINIMUM_CORE_VERSION, '<')) {
      $this->markTestSkipped('Default Admin is stable from Drupal 11.5.0 on.');
    }
    $this->container->get('theme_installer')->install(['gin']);
    $this->config('system.theme')->set('admin', 'gin')->save();
    $this->adminUser = $this->drupalCreateUser([
      'access administration pages',
      'view the administration theme',
      'administer themes',
      'administer modules',
      'access toolbar',
    ]);
  }

  /**
   * Tests who sees the notice, and dismissing and re-enabling it.
   */
  public function testNotice(): void {
    $notice = '#gin-default-admin-notice-title';
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'view the administration theme',
      'administer themes',
    ]));
    $this->drupalGet('admin/appearance');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', $notice);
    // The switch section needs "administer modules" too.
    $this->drupalGet('admin/appearance/settings/gin');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', '#gin-default-admin');
    $this->assertSession()->fieldNotExists('gin_default_admin[show_notice]');
    $this->assertSession()->buttonNotExists('Switch now');

    $this->drupalLogin($this->adminUser);
    $this->drupalGet('admin/appearance');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', $notice);
    $this->drupalGet('admin/appearance/settings/gin');
    $this->assertSession()->elementNotExists('css', $notice);
    $this->assertSession()->elementExists('css', '#gin-default-admin');
    // Gin Toolbar is not installed, Toolbar is.
    $this->assertSession()->pageTextContains('makes it the administration theme, and uninstalls Gin.');
    $this->assertSession()->checkboxChecked('gin_default_admin[navigation]');

    $this->config('system.theme')->set('admin', 'claro')->save();
    $this->drupalGet('admin/appearance');
    $this->assertSession()->elementNotExists('css', $notice);
    $this->config('system.theme')->set('admin', 'gin')->save();

    // A destination query must not win over the redirect.
    $this->drupalGet('admin/appearance', ['query' => ['destination' => '/admin/modules']]);
    $this->submitForm([], 'Switch to Default Admin');
    $this->assertSession()->addressEquals('admin/appearance/settings/gin#gin-default-admin');
    // Neither on an error page, which Drupal renders in a sub-request. This
    // user may not access any page below admin/config.
    $this->drupalGet('admin/config', ['query' => ['destination' => '/admin/modules']]);
    $this->assertSession()->statusCodeEquals(403);
    $this->submitForm([], 'Switch to Default Admin');
    $this->assertSession()->addressEquals('admin/appearance/settings/gin#gin-default-admin');

    $this->drupalGet('admin/appearance');
    $this->submitForm([], "Don't show again");
    $this->assertSession()->statusMessageContains('The notice about Default Admin is hidden.', 'status');
    $this->assertSession()->elementNotExists('css', $notice);
    $this->drupalGet('admin/appearance');
    $this->assertSession()->elementNotExists('css', $notice);

    $this->drupalGet('admin/appearance/settings/gin');
    $this->assertSession()->checkboxNotChecked('gin_default_admin[show_notice]');
    $this->submitForm(['gin_default_admin[show_notice]' => TRUE], 'Save configuration');
    $this->assertSession()->statusMessageContains('The configuration options have been saved.', 'status');
    $this->assertNull($this->config('gin.settings')->get('gin_default_admin'));
    $this->drupalGet('admin/appearance');
    $this->assertSession()->elementExists('css', $notice);
  }

  /**
   * Tests the switch without Navigation.
   */
  public function testSwitch(): void {
    $this->drupalLogin($this->adminUser);
    $this->drupalGet('admin/appearance/settings/gin');
    $this->assertSession()->pageTextContains('Gin Default Admin test warning.');
    $this->submitForm(['gin_default_admin[navigation]' => FALSE], 'Switch now');

    $this->assertSession()->addressEquals('admin/appearance');
    $this->assertSession()->statusMessageContains('Default Admin replaced Gin.', 'status');
    $this->assertSession()->statusMessageContains('Remove the Gin Default Admin test companion.', 'status');
    $this->assertSession()->elementNotExists('css', '#gin-default-admin-notice-title');
    $this->assertSame('default_admin', $this->config('system.theme')->get('admin'));
    $extensions = $this->config('core.extension');
    $this->assertNull($extensions->get('theme.gin'));
    $this->assertNull($extensions->get('theme.claro'));
    $this->assertNotNull($extensions->get('module.toolbar'));
    $this->assertNull($extensions->get('module.navigation'));
  }

  /**
   * Tests the switch with Navigation.
   *
   * All passes run in one batch request, as on a fast server. The progress
   * page of that request renders with the services of the container the
   * request started with, before Navigation was installed.
   */
  public function testSwitchWithNavigation(): void {
    $role = $this->adminUser->getRoles(TRUE)[0];
    \Drupal::state()->set('gin_default_admin_test.single_request', TRUE);
    $this->drupalLogin($this->adminUser);
    $this->drupalGet('admin/appearance/settings/gin');
    $this->submitForm(['gin_default_admin[navigation]' => TRUE], 'Switch now');

    $this->assertSession()->addressEquals('admin/appearance');
    $this->assertSession()->statusMessageContains('Default Admin replaced Gin.', 'status');
    $extensions = $this->config('core.extension');
    $this->assertNull($extensions->get('theme.gin'));
    $this->assertNotNull($extensions->get('module.navigation'));
    $this->assertNull($extensions->get('module.toolbar'));
    $this->assertContains('access navigation', $this->config('user.role.' . $role)->get('permissions'));
  }

}
