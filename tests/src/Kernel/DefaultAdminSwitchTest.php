<?php

declare(strict_types=1);

namespace Drupal\Tests\gin\Kernel;

use Drupal\block\Entity\Block;
use Drupal\Component\Render\MarkupInterface;
use Drupal\gin\DefaultAdminSwitch;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the switch from Gin to Default Admin.
 *
 * @group gin
 */
#[RunTestsInSeparateProcesses]
final class DefaultAdminSwitchTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'block',
    'gin_default_admin_test',
    'gin_default_admin_test_companion',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    if (version_compare(\Drupal::VERSION, DefaultAdminSwitch::MINIMUM_CORE_VERSION, '<')) {
      $this->markTestSkipped('Default Admin is stable from Drupal 11.5.0 on.');
    }
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system']);
    $this->container->get('theme_installer')->install(['stark', 'gin']);
    $this->config('system.theme')
      ->set('default', 'stark')
      ->set('admin', 'gin')
      ->save();
  }

  /**
   * Tests a complete switch, run in passes like an update hook runs it.
   */
  public function testRun(): void {
    $gin_toolbar = $this->container->get('extension.list.module')->exists('gin_toolbar');
    if ($gin_toolbar) {
      $this->container->get('module_installer')->install(['gin_toolbar']);
    }
    $this->container->get('state')->set('gin.default_admin_notice_dismissed', TRUE);

    // Theme settings, one of them overridden in settings.php.
    $this->config('gin.settings')
      ->set('enable_darkmode', '1')
      ->set('preset_accent_color', 'teal')
      ->set('preset_focus_color', 'claro')
      ->set('high_contrast_mode', TRUE)
      ->set('layout_density', 'small')
      ->set('show_user_theme_settings', TRUE)
      ->set('sticky_action_buttons', TRUE)
      ->set('classic_toolbar', 'horizontal')
      ->set('secondary_toolbar_frontend', FALSE)
      ->save();
    $GLOBALS['config']['gin.settings']['preset_accent_color'] = 'red';
    $this->container->get('config.factory')->reset('gin.settings');

    // Blocks: a changed default block, a custom block with a current_theme
    // condition, and a custom block whose new ID is taken already.
    $breadcrumbs = Block::load('gin_breadcrumbs');
    $breadcrumbs->setRegion('header')->setWeight(7)->disable()->save();
    Block::create([
      'id' => 'gin_branding',
      'theme' => 'gin',
      'region' => 'header',
      'plugin' => 'system_branding_block',
      'visibility' => [
        'current_theme' => [
          'id' => 'current_theme',
          'theme' => 'gin',
          'negate' => FALSE,
        ],
      ],
    ])->save();
    Block::create([
      'id' => 'gin_powered',
      'theme' => 'gin',
      'region' => 'content',
      'plugin' => 'system_powered_by_block',
    ])->save();
    // Named like a default block, but without the "gin_" prefix.
    Block::create([
      'id' => 'messages',
      'theme' => 'gin',
      'region' => 'header',
      'plugin' => 'system_messages_block',
    ])->save();
    $this->container->get('theme_installer')->install(['default_admin']);
    Block::create([
      'id' => 'default_admin_powered',
      'theme' => 'default_admin',
      'region' => 'header',
      'plugin' => 'system_powered_by_block',
    ])->save();

    // User data: new-style settings, legacy single rows, and a user who has
    // Default Admin settings already.
    $user_data = $this->container->get('user.data');
    $user_data->set('gin', 2, 'enable_user_settings', TRUE);
    $user_data->set('gin', 2, 'settings', [
      'enable_darkmode' => '1',
      'preset_accent_color' => 'green',
      'preset_focus_color' => 'gin',
      'classic_toolbar' => 'horizontal',
      'sticky_action_buttons' => TRUE,
      'layout_density' => 'medium',
    ]);
    $user_data->set('gin', 3, 'enable_user_settings', TRUE);
    $user_data->set('gin', 3, 'enable_darkmode', 'auto');
    $user_data->set('gin', 3, 'preset_accent_color', 'red');
    $user_data->set('gin', 4, 'enable_user_settings', TRUE);
    $user_data->set('gin', 4, 'settings', ['enable_darkmode' => '1']);
    $user_data->set('default_admin', 4, 'enable_user_settings', 0);

    // Custom CSS is not copied, the site owner is told what to do.
    file_put_contents('public://gin-custom.css', 'body { color: red; }');
    $warnings = $this->toStrings($this->resolveSwitch()->preflight()['warnings']);
    $this->assertNotEmpty(array_filter($warnings, static fn (string $warning): bool => str_contains($warning, 'Default Admin loads no custom CSS file')));

    [$message, $passes] = $this->runSwitch(['uninstall_claro' => TRUE]);
    $this->assertGreaterThan(1, $passes);
    $this->assertFileDoesNotExist('public://admin-custom.css');
    $this->assertStringContainsString('Default Admin loads no custom CSS file', (string) $message);

    // Themes.
    $theme_handler = $this->container->get('theme_handler');
    $this->assertFalse($theme_handler->themeExists('gin'));
    $this->assertFalse($theme_handler->themeExists('claro'));
    $this->assertSame('default_admin', $this->config('system.theme')->get('admin'));
    $this->assertNull($this->container->get('state')->get('gin.default_admin_notice_dismissed'));

    // Settings.
    $settings = $this->config('default_admin.settings');
    $this->assertSame('1', $settings->get('enable_dark_mode'));
    $this->assertSame('teal', $settings->get('preset_accent_color'));
    $this->assertSame('legacy_green', $settings->get('preset_focus_color'));
    $this->assertTrue($settings->get('high_contrast_mode'));
    $this->assertSame('small', $settings->get('layout_density'));
    $this->assertTrue($settings->get('show_user_theme_settings'));
    $this->assertNull($settings->get('enable_darkmode'));
    $this->assertNull($settings->get('sticky_action_buttons'));
    $this->assertNull($settings->get('classic_toolbar'));
    $this->assertNull($settings->get('secondary_toolbar_frontend'));

    // Blocks.
    $breadcrumbs = Block::load('default_admin_breadcrumbs');
    $this->assertSame('header', $breadcrumbs->getRegion());
    $this->assertSame(7, $breadcrumbs->getWeight());
    $this->assertFalse($breadcrumbs->status());
    $this->assertSame('system_breadcrumb_block', $breadcrumbs->getPluginId());
    $branding = Block::load('default_admin_branding');
    $this->assertSame('default_admin', $branding->getTheme());
    $this->assertSame('header', $branding->getRegion());
    $this->assertSame('default_admin', $branding->getVisibility()['current_theme']['theme']);
    $powered = Block::load('default_admin_powered_2');
    $this->assertSame('content', $powered->getRegion());
    $this->assertSame('header', Block::load('default_admin_powered')->getRegion());
    $this->assertSame('highlighted', Block::load('default_admin_messages')->getRegion());
    $this->assertSame('header', Block::load('default_admin_messages_2')->getRegion());
    $this->assertNull(Block::load('gin_breadcrumbs'));

    // User data.
    $this->assertSame([], $user_data->get('gin'));
    $this->assertTrue((bool) $user_data->get('default_admin', 2, 'enable_user_settings'));
    $this->assertSame([
      'enable_dark_mode' => '1',
      'preset_accent_color' => 'green',
      'preset_focus_color' => 'default',
      'layout_density' => 'medium',
    ], $user_data->get('default_admin', 2, 'settings'));
    $this->assertSame([
      'enable_dark_mode' => 'auto',
      'preset_accent_color' => 'red',
    ], $user_data->get('default_admin', 3, 'settings'));
    $this->assertEquals(['enable_user_settings' => 0], $user_data->get('default_admin', 4));

    // Companion hooks and uninstall order.
    $state = $this->container->get('state');
    $switch = $state->get('gin_default_admin_test.switch');
    $this->assertSame('default_admin', $switch['admin_theme']);
    $this->assertTrue($switch['gin_installed']);
    $this->assertFalse($this->container->get('module_handler')->moduleExists('gin_default_admin_test_companion'));
    $uninstalled = $state->get('gin_default_admin_test.uninstalled');
    $gin = array_search('theme:gin', $uninstalled, TRUE);
    $this->assertIsInt($gin);
    $this->assertLessThan($gin, array_search('module:gin_default_admin_test_companion', $uninstalled, TRUE));
    $this->assertGreaterThan($gin, array_search('theme:claro', $uninstalled, TRUE));
    if ($gin_toolbar) {
      $this->assertLessThan($gin, array_search('module:gin_toolbar', $uninstalled, TRUE));
    }

    // Next steps.
    $this->assertStringContainsString('Remove the Gin Default Admin test companion.', (string) $message);
    $this->assertStringContainsString("core_admin_theme_use_sticky_action_buttons", (string) $message);
    $this->assertStringContainsString('composer remove drupal/gin', (string) $message);
    // Users could override the settings.
    $this->assertStringContainsString('User overrides of the theme settings were migrated on this environment only.', (string) $message);
    $this->assertStringContainsString(DefaultAdminSwitch::DOCUMENTATION_URL, (string) $message);
  }

  /**
   * Tests that a run that stopped halfway can be started again.
   */
  public function testRepeatedRun(): void {
    Block::create([
      'id' => 'gin_powered',
      'theme' => 'gin',
      'region' => 'content',
      'plugin' => 'system_powered_by_block',
    ])->save();
    $user_data = $this->container->get('user.data');
    $user_data->set('gin', 2, 'enable_user_settings', TRUE);
    $user_data->set('gin', 2, 'settings', ['enable_darkmode' => '1']);

    // Stop once Default Admin is the administration theme.
    $sandbox = [];
    do {
      $this->assertNull($this->resolveSwitch()->run([], $sandbox));
    } while ($this->config('system.theme')->get('admin') !== 'default_admin');
    $user_data->set('default_admin', 2, 'settings', ['enable_dark_mode' => '0']);

    [$message] = $this->runSwitch([]);
    $this->assertFalse($this->container->get('theme_handler')->themeExists('gin'));
    // Users could not override the settings, so their data does not matter.
    $this->assertStringNotContainsString('User overrides of the theme settings', (string) $message);
    $this->assertNotNull(Block::load('default_admin_powered'));
    $this->assertNull(Block::load('default_admin_powered_2'));
    $this->assertSame(['enable_dark_mode' => '0'], $user_data->get('default_admin', 2, 'settings'));
  }

  /**
   * Tests that user data is migrated in chunks.
   */
  public function testUserDataChunks(): void {
    $batch_size = (new \ReflectionClassConstant(DefaultAdminSwitch::class, 'USER_DATA_BATCH_SIZE'))->getValue();
    $user_data = $this->container->get('user.data');
    $uids = range(2, $batch_size + 11);
    foreach ($uids as $uid) {
      $user_data->set('gin', $uid, 'settings', ['layout_density' => 'small']);
    }

    $sandbox = [];
    $finished = [];
    $remaining = [];
    do {
      $this->resolveSwitch()->run([], $sandbox);
      $finished[] = $sandbox['#finished'];
      $remaining[] = count($user_data->get('gin'));
    } while ($sandbox['#finished'] < 1 && count($finished) < 100);

    $this->assertSame(1, $sandbox['#finished']);
    // One pass migrated a full chunk and left the rest for the next one.
    $this->assertContains(count($uids) - $batch_size, $remaining);
    for ($i = 1; $i < count($finished); $i++) {
      $this->assertGreaterThan($finished[$i - 1], $finished[$i]);
    }
    $this->assertSame([], $user_data->get('gin'));
    foreach ($uids as $uid) {
      $this->assertSame(['layout_density' => 'small'], $user_data->get('default_admin', $uid, 'settings'));
    }
  }

  /**
   * Tests the switch to Navigation while modules depend on Toolbar.
   *
   * @param bool $uninstall_dependents
   *   Whether to uninstall the modules that depend on Toolbar.
   */
  #[DataProvider('providerToolbarDependents')]
  public function testToolbarDependents(bool $uninstall_dependents): void {
    $this->container->get('module_installer')->install(['gin_default_admin_test_toolbar']);
    Role::create(['id' => 'editor', 'label' => 'Editor'])->grantPermission('access toolbar')->save();
    $options = [
      'navigation' => TRUE,
      'uninstall_toolbar_dependents' => $uninstall_dependents,
    ];
    $this->assertSame(['gin_default_admin_test_toolbar' => 'Gin Default Admin switch test Toolbar dependent'], $this->resolveSwitch()->getToolbarDependents());

    [$message] = $this->runSwitch($options);
    $module_handler = $this->container->get('module_handler');
    $this->assertTrue($module_handler->moduleExists('navigation'));
    $this->assertContains('access navigation', Role::load('editor')->getPermissions());
    $this->assertSame(!$uninstall_dependents, $module_handler->moduleExists('toolbar'));
    $this->assertSame(!$uninstall_dependents, $module_handler->moduleExists('gin_default_admin_test_toolbar'));
    $this->assertSame(!$uninstall_dependents, str_contains((string) $message, 'Toolbar is still installed'));
  }

  /**
   * Data provider for ::testToolbarDependents().
   */
  public static function providerToolbarDependents(): array {
    return [
      'dependents kept' => [FALSE],
      'dependents uninstalled' => [TRUE],
    ];
  }

  /**
   * Tests the conditions that block the switch.
   */
  public function testBlockers(): void {
    $switch = $this->resolveSwitch();
    $this->assertSame([], $switch->preflight()['blockers']);
    $this->assertContains('Gin Default Admin test warning.', $this->toStrings($switch->preflight()['warnings']));

    $this->container->get('state')->set('gin_default_admin_test.blocker', TRUE);
    $this->assertSame(['Gin Default Admin test blocker.'], $this->toStrings($this->resolveSwitch()->preflight()['blockers']));
    $this->container->get('state')->delete('gin_default_admin_test.blocker');

    $this->config('system.theme')->set('default', 'gin')->save();
    $this->assertCount(1, $this->resolveSwitch()->preflight()['blockers']);
    $this->config('system.theme')->set('default', 'stark')->save();

    $this->config('system.theme')->set('admin', 'claro')->save();
    $this->assertCount(1, $this->resolveSwitch()->preflight()['blockers']);
    $this->config('system.theme')->set('admin', 'gin')->save();

    $this->container->get('theme_installer')->install(['gin_default_admin_test_subtheme']);
    $blockers = $this->toStrings($this->resolveSwitch()->preflight()['blockers']);
    $this->assertCount(1, $blockers);
    $this->assertStringContainsString('gin_default_admin_test_subtheme', $blockers[0]);

    $sandbox = [];
    try {
      $this->resolveSwitch()->run([], $sandbox);
      $this->fail('The switch must not start while a blocker is reported.');
    }
    catch (\RuntimeException $e) {
      $this->assertStringContainsString('gin_default_admin_test_subtheme', $e->getMessage());
    }
    $this->assertTrue($this->container->get('theme_handler')->themeExists('gin'));
    $this->assertFalse($this->container->get('theme_handler')->themeExists('default_admin'));
  }

  /**
   * Tests the warnings about deployment and Gin hook implementations.
   */
  public function testPreflightWarnings(): void {
    $drift = 'On production it causes configuration drift';
    $overrides = 'Users can override the Gin settings.';

    $this->config('gin.settings')->set('show_user_theme_settings', FALSE)->save();
    $warnings = implode("\n", $this->toStrings($this->resolveSwitch()->preflight()['warnings']));
    $this->assertStringContainsString($drift, $warnings);
    $this->assertStringNotContainsString($overrides, $warnings);
    $this->assertStringContainsString(DefaultAdminSwitch::DOCUMENTATION_URL, $warnings);

    // A settings.php override counts.
    $GLOBALS['config']['gin.settings']['show_user_theme_settings'] = TRUE;
    $this->container->get('config.factory')->reset('gin.settings');
    $warnings = implode("\n", $this->toStrings($this->resolveSwitch()->preflight()['warnings']));
    $this->assertStringContainsString($overrides, $warnings);
    $this->assertStringNotContainsString($drift, $warnings);
    $this->assertStringContainsString(DefaultAdminSwitch::DOCUMENTATION_URL, $warnings);

    // Only the companion lacks the Default Admin counterpart of its Gin hook.
    $this->assertStringContainsString('gin_default_admin_test_companion: hook_gin_ignore_sticky_form_actions() without hook_default_admin_content_form_ignore_form_ids()', $warnings);
    $this->assertStringNotContainsString('gin_default_admin_test: ', $warnings);
  }

  /**
   * Tests that Claro stays when it is still in use.
   */
  public function testClaroKept(): void {
    $this->config('system.theme')->set('default', 'claro')->save();
    $warnings = $this->toStrings($this->resolveSwitch()->preflight(['uninstall_claro' => TRUE])['warnings']);
    $this->assertNotEmpty(array_filter($warnings, static fn (string $warning): bool => str_contains($warning, 'Claro stays installed')));

    $this->runSwitch(['uninstall_claro' => TRUE]);
    $this->assertFalse($this->container->get('theme_handler')->themeExists('gin'));
    $this->assertTrue($this->container->get('theme_handler')->themeExists('claro'));
  }

  /**
   * Runs the switch in passes until it is finished.
   *
   * @param array $options
   *   The switch options.
   *
   * @return array
   *   The final message and the number of passes.
   */
  protected function runSwitch(array $options): array {
    $sandbox = [];
    $passes = 0;
    do {
      $message = $this->resolveSwitch()->run($options, $sandbox);
      $passes++;
      if ($sandbox['#finished'] < 1) {
        $this->assertNull($message);
      }
    } while ($sandbox['#finished'] < 1 && $passes < 100);
    $this->assertSame(1, $sandbox['#finished']);
    $this->assertInstanceOf(MarkupInterface::class, $message);
    return [$message, $passes];
  }

  /**
   * Resolves the switch, as an update hook does in every pass.
   */
  protected function resolveSwitch(): DefaultAdminSwitch {
    return \Drupal::classResolver(DefaultAdminSwitch::class);
  }

  /**
   * Casts markup to strings.
   *
   * @param \Drupal\Component\Render\MarkupInterface[] $items
   *   The markup.
   *
   * @return string[]
   *   The strings.
   */
  protected function toStrings(array $items): array {
    return array_map('strval', $items);
  }

}
