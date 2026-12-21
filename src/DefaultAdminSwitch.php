<?php

declare(strict_types=1);

namespace Drupal\gin;

use Drupal\block\BlockInterface;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ConfigManagerInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Extension\ThemeInstallerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\user\UserDataInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Switches a site from Gin to Default Admin.
 *
 * The switch runs in passes, like hook_post_update_NAME(). Resolve this class
 * through \Drupal::classResolver() in every pass: installing and uninstalling
 * extensions rebuilds the container, which leaves the services of an older
 * instance outdated.
 *
 * The sandbox holds scalars and arrays only. It is stored between requests,
 * and objects of Gin classes cannot be restored once Gin is uninstalled.
 *
 * A distribution can force the switch from an update hook:
 * @code
 * function my_module_post_update_switch_to_default_admin(array &$sandbox) {
 *   // The class cannot be loaded unless Gin is installed.
 *   if (!\Drupal::service('theme_handler')->themeExists('gin')) {
 *     return NULL;
 *   }
 *   return \Drupal::classResolver(\Drupal\gin\DefaultAdminSwitch::class)
 *     ->run(['navigation' => TRUE, 'uninstall_claro' => TRUE], $sandbox);
 * }
 * @endcode
 *
 * @see hook_gin_default_admin_switch_preflight()
 * @see hook_gin_default_admin_switch()
 */
final class DefaultAdminSwitch implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * The first core version with a stable Default Admin theme.
   */
  public const MINIMUM_CORE_VERSION = '11.5.0';

  /**
   * The state key that stores whether the notice was dismissed.
   */
  public const NOTICE_DISMISSED_STATE = 'gin.default_admin_notice_dismissed';

  /**
   * The cache tag of the notice.
   */
  public const NOTICE_CACHE_TAG = 'gin_default_admin_notice';

  /**
   * The documentation of the switch.
   */
  public const DOCUMENTATION_URL = 'https://git.drupalcode.org/project/gin/-/blob/5.0.x/README.md#switching-to-default-admin';

  /**
   * The number of users whose data is migrated in one pass.
   */
  protected const USER_DATA_BATCH_SIZE = 50;

  /**
   * The steps of the switch, one per pass.
   *
   * The user data step takes as many passes as it needs.
   */
  protected const STEPS = [
    'installTheme',
    'copySettings',
    'migrateBlocks',
    'setAdminTheme',
    'migrateUserData',
    'installNavigation',
    'grantNavigationAccess',
    'invokeCompanions',
    'uninstallCompanions',
    'uninstallToolbar',
    'uninstallThemes',
  ];

  /**
   * Gin settings that Default Admin knows, keyed by their Gin name.
   */
  protected const SETTINGS_MAP = [
    'preset_accent_color' => 'preset_accent_color',
    'accent_color' => 'accent_color',
    'preset_focus_color' => 'preset_focus_color',
    'focus_color' => 'focus_color',
    'enable_darkmode' => 'enable_dark_mode',
    'high_contrast_mode' => 'high_contrast_mode',
    'layout_density' => 'layout_density',
    'show_description_toggle' => 'show_description_toggle',
    'show_user_theme_settings' => 'show_user_theme_settings',
    'logo' => 'logo',
    'favicon' => 'favicon',
    'features' => 'features',
    'third_party_settings.shortcut' => 'third_party_settings.shortcut',
  ];

  /**
   * Focus color presets that Default Admin renamed.
   *
   * @see default_admin_post_update_rename_focus_color_presets()
   */
  protected const FOCUS_COLOR_MAP = [
    'gin' => 'default',
    'claro' => 'legacy_green',
  ];

  /**
   * The settings that users can override in Default Admin.
   */
  protected const USER_SETTINGS = [
    'enable_dark_mode',
    'preset_accent_color',
    'accent_color',
    'preset_focus_color',
    'focus_color',
    'high_contrast_mode',
    'layout_density',
    'show_description_toggle',
  ];

  /**
   * Gin's default blocks, without their "gin_" prefix.
   */
  protected const DEFAULT_BLOCKS = [
    'breadcrumbs',
    'content',
    'help',
    'local_actions',
    'messages',
    'page_title',
    'primary_local_tasks',
    'secondary_local_tasks',
  ];

  /**
   * Gin hooks and their Default Admin counterparts.
   */
  protected const HOOK_MAP = [
    'gin_content_form_routes' => 'default_admin_content_form_routes',
    'gin_content_form_routes_alter' => 'default_admin_content_form_routes_alter',
    'gin_ignore_sticky_form_actions' => 'default_admin_content_form_ignore_form_ids',
  ];

  /**
   * Constructs the switch.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected ConfigManagerInterface $configManager,
    protected StateInterface $state,
    protected ThemeHandlerInterface $themeHandler,
    protected ThemeInstallerInterface $themeInstaller,
    protected ThemeExtensionList $themeExtensionList,
    protected ModuleHandlerInterface $moduleHandler,
    protected ModuleInstallerInterface $moduleInstaller,
    protected ModuleExtensionList $moduleExtensionList,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected Connection $database,
    protected UserDataInterface $userData,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.manager'),
      $container->get('state'),
      $container->get('theme_handler'),
      $container->get('theme_installer'),
      $container->get('extension.list.theme'),
      $container->get('module_handler'),
      $container->get('module_installer'),
      $container->get('extension.list.module'),
      $container->get('entity_type.manager'),
      $container->get('database'),
      $container->get('user.data'),
    );
  }

  /**
   * Checks whether this core version ships a stable Default Admin theme.
   *
   * @return bool
   *   TRUE from Drupal 11.5.0 on.
   */
  public static function isSupported(): bool {
    return version_compare(\Drupal::VERSION, self::MINIMUM_CORE_VERSION, '>=');
  }

  /**
   * Reports what blocks the switch and what to be aware of.
   *
   * @param array $options
   *   The switch options, see ::run().
   *
   * @return array
   *   An array with the keys "blockers" and "warnings", each a list of
   *   markup, including what companion modules report.
   */
  public function preflight(array $options = []): array {
    $options = $this->normalizeOptions($options);
    $blockers = [];
    $warnings = [];

    if (!self::isSupported()) {
      $blockers[] = $this->t('Default Admin requires Drupal @version or later.', ['@version' => self::MINIMUM_CORE_VERSION]);
    }
    $theme_config = $this->configFactory->get('system.theme');
    if ($theme_config->get('default') === 'gin') {
      $blockers[] = $this->t('Gin is the default theme. Choose another default theme first, because the default theme cannot be uninstalled.');
    }
    if ($sub_themes = $this->getGinSubThemes()) {
      $blockers[] = $this->t('These installed themes use Gin as their base theme: %themes. Sub-themes of Gin are not supported, uninstall them or change their base theme first.', ['%themes' => implode(', ', $sub_themes)]);
    }
    if (!in_array($theme_config->get('admin'), ['gin', 'default_admin'], TRUE)) {
      $blockers[] = $this->t('The administration theme is neither Gin nor Default Admin.');
    }

    $warnings[] = $this->usersCanOverrideSettings()
      ? $this->t('Users can override the Gin settings. Their overrides are stored in the database and are only migrated on the environment where the switch runs; a configuration import does not migrate them. Sites that deploy configuration should therefore run the switch from a post-update hook on every environment. See <a href=":url">Switching to Default Admin</a>.', [':url' => self::DOCUMENTATION_URL])
      : $this->t('Sites that deploy configuration should run the switch on a development environment, then export and deploy the configuration. On production it causes configuration drift, and sites with read-only configuration cannot run it there at all. See <a href=":url">Switching to Default Admin</a>.', [':url' => self::DOCUMENTATION_URL]);
    if ($overrides = $this->getSettingsOverrides()) {
      $warnings[] = $this->t('settings.php overrides these Gin settings, move them to <code>@config</code>: @overrides.', [
        '@config' => "\$config['default_admin.settings']",
        '@overrides' => implode('; ', $overrides),
      ]);
    }
    if ($implementations = $this->getGinHookImplementations()) {
      $warnings[] = $this->ginHooksMessage($implementations);
    }
    if (file_exists('public://gin-custom.css')) {
      $warnings[] = $this->customCssMessage();
    }
    if ($config_entities = $this->getAffectedConfigEntities($options)) {
      $warnings[] = $this->t('Uninstalling the themes deletes or changes this configuration: %config.', ['%config' => implode(', ', $config_entities)]);
    }
    $gin_path = $this->themeExtensionList->getPath('gin') . '/';
    $gin_settings = $this->configFactory->getEditable('gin.settings');
    if (str_contains((string) $gin_settings->get('logo.path'), $gin_path)) {
      $warnings[] = $this->t('The logo path points into the Gin directory: %path. Move the file and update the path, because it goes away with the code of Gin.', ['%path' => $gin_settings->get('logo.path')]);
    }
    if (str_contains((string) $gin_settings->get('favicon.path'), $gin_path)) {
      $warnings[] = $this->t('The favicon path points into the Gin directory: %path. Move the file and update the path, because it goes away with the code of Gin.', ['%path' => $gin_settings->get('favicon.path')]);
    }
    if ($options['uninstall_claro'] && ($reason = $this->getClaroKeepReason())) {
      $warnings[] = $reason;
    }
    if ($options['navigation'] && ($dependents = $this->getToolbarDependents())) {
      $warnings[] = $options['uninstall_toolbar_dependents']
        ? $this->t('These modules depend on Toolbar and are uninstalled with it: %modules.', ['%modules' => implode(', ', $dependents)])
        : $this->t('Toolbar stays installed, because these modules depend on it: %modules.', ['%modules' => implode(', ', $dependents)]);
    }
    if ($dependents = $this->getDependents(['gin_toolbar'])) {
      $warnings[] = $this->t('These modules depend on Gin Toolbar and are uninstalled with it: %modules.', ['%modules' => implode(', ', $dependents)]);
    }

    $hook_result = $this->moduleHandler->invokeAll('gin_default_admin_switch_preflight', [$options]);
    return [
      'blockers' => array_merge($blockers, $hook_result['blockers'] ?? []),
      'warnings' => array_merge($warnings, $hook_result['warnings'] ?? []),
    ];
  }

  /**
   * Runs one pass of the switch.
   *
   * Call it until $sandbox['#finished'] is 1, with a new instance from the
   * class resolver in every pass. Each pass checks the current state first,
   * so a run that failed can be started again with an empty sandbox.
   *
   * @param array $options
   *   The switch options:
   *   - navigation: Install Navigation and uninstall Toolbar. Defaults to
   *     FALSE.
   *   - uninstall_toolbar_dependents: Uninstall the modules that depend on
   *     Toolbar, so that Toolbar can be uninstalled. Defaults to FALSE.
   *   - uninstall_claro: Uninstall Claro unless it is still in use. Defaults
   *     to TRUE.
   * @param array $sandbox
   *   The sandbox, as passed to hook_post_update_NAME(). Empty for the first
   *   pass.
   *
   * @return \Drupal\Component\Render\MarkupInterface|null
   *   The next steps for the site owner after the last pass, NULL before.
   *
   * @throws \RuntimeException
   *   When the pre-flight check reports blockers before the first pass.
   */
  public function run(array $options, array &$sandbox): ?MarkupInterface {
    $options = $this->normalizeOptions($options);
    if (!isset($sandbox['gin_default_admin'])) {
      $blockers = $this->preflight($options)['blockers'];
      if ($blockers) {
        throw new \RuntimeException('The switch to Default Admin is blocked: ' . implode(' ', array_map(
          static fn (MarkupInterface|string $blocker): string => PlainTextOutput::renderFromHtml((string) $blocker),
          $blockers,
        )));
      }
      $sandbox['gin_default_admin'] = ['step' => 0, 'progress' => 0];
    }
    $data = &$sandbox['gin_default_admin'];

    $step = self::STEPS[$data['step']];
    if ($step === 'uninstallThemes') {
      $message = $this->uninstallThemes($options, $data);
      $sandbox['#finished'] = 1;
      return $message;
    }

    if ($this->{$step}($options, $data)) {
      $data['step']++;
      $data['progress'] = 0;
    }
    $sandbox['#finished'] = ($data['step'] + $data['progress']) / count(self::STEPS);
    return NULL;
  }

  /**
   * Returns the default options for the switch form.
   *
   * The form preselects the switch to Navigation whenever Toolbar is
   * installed, because Toolbar is deprecated. The default of ::run() stays
   * FALSE.
   *
   * @return array
   *   The options, see ::run().
   */
  public function getDefaultOptions(): array {
    $claro_kept = $this->getClaroKeepReason() !== NULL;
    return [
      'navigation' => $this->moduleHandler->moduleExists('toolbar'),
      'uninstall_toolbar_dependents' => FALSE,
      'uninstall_claro' => !$claro_kept,
    ];
  }

  /**
   * Returns the installed modules that depend on Toolbar.
   *
   * @return string[]
   *   Module names, keyed by machine name. Gin Toolbar is not included,
   *   because the switch uninstalls it anyway.
   */
  public function getToolbarDependents(): array {
    if (!$this->moduleHandler->moduleExists('toolbar')) {
      return [];
    }
    return array_diff_key($this->getDependents(['toolbar']), ['gin_toolbar' => TRUE]);
  }

  /**
   * Explains why Claro cannot be uninstalled.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|null
   *   The reason, or NULL if Claro can be uninstalled together with Gin.
   */
  public function getClaroKeepReason(): ?TranslatableMarkup {
    $themes = $this->themeHandler->listInfo();
    if (!isset($themes['claro'])) {
      return NULL;
    }
    $theme_config = $this->configFactory->get('system.theme');
    if ($theme_config->get('default') === 'claro') {
      return $this->t('Claro stays installed, because it is the default theme.');
    }
    if ($theme_config->get('admin') === 'claro') {
      return $this->t('Claro stays installed, because it is the administration theme.');
    }
    foreach ($themes as $name => $theme) {
      if ($name !== 'gin' && isset($theme->base_themes['claro'])) {
        return $this->t('Claro stays installed, because the theme %theme uses it as its base theme.', ['%theme' => $theme->info['name'] ?? $name]);
      }
    }
    return NULL;
  }

  /**
   * Installs Default Admin.
   *
   * Its default blocks come from its optional configuration, so the block
   * module copies no blocks from the default theme.
   */
  protected function installTheme(array $options, array &$data): bool {
    if (!$this->themeHandler->themeExists('default_admin')) {
      $this->themeInstaller->install(['default_admin']);
    }
    return TRUE;
  }

  /**
   * Copies the Gin theme settings, without settings.php overrides.
   */
  protected function copySettings(array $options, array &$data): bool {
    $gin = $this->configFactory->getEditable('gin.settings');
    $default_admin = $this->configFactory->getEditable('default_admin.settings');
    foreach (array_keys(self::SETTINGS_MAP) as $name) {
      $value = $gin->get($name);
      // The schema of this setting comes with the shortcut module.
      if ($name === 'third_party_settings.shortcut' && !$this->moduleHandler->moduleExists('shortcut')) {
        continue;
      }
      if ($value !== NULL) {
        [$key, $value] = $this->mapSetting($name, $value);
        $default_admin->set($key, $value);
      }
    }
    $default_admin->save();
    return TRUE;
  }

  /**
   * Migrates the Gin blocks.
   *
   * Gin's default blocks are copied onto their Default Admin counterparts.
   * Every other block is duplicated, unless Default Admin has the same block
   * in the same region already.
   */
  protected function migrateBlocks(array $options, array &$data): bool {
    if (!$this->moduleHandler->moduleExists('block')) {
      return TRUE;
    }
    $storage = $this->entityTypeManager->getStorage('block');
    /** @var \Drupal\block\BlockInterface[] $admin_blocks */
    $admin_blocks = $storage->loadByProperties(['theme' => 'default_admin']);
    /** @var \Drupal\block\BlockInterface $block */
    foreach ($storage->loadByProperties(['theme' => 'gin']) as $id => $block) {
      $name = str_starts_with($id, 'gin_') ? substr($id, 4) : $id;
      $target_id = 'default_admin_' . $name;
      $visibility = $block->getVisibility();
      foreach ($visibility as $condition_id => $condition) {
        if (($condition['id'] ?? $condition_id) === 'current_theme' && ($condition['theme'] ?? NULL) === 'gin') {
          $visibility[$condition_id]['theme'] = 'default_admin';
        }
      }

      // Only Gin's own default blocks are copied onto their counterparts. A
      // block named like one of them, but without the "gin_" prefix, is not.
      $is_default = str_starts_with($id, 'gin_') && in_array($name, self::DEFAULT_BLOCKS, TRUE);
      $target = $admin_blocks[$target_id] ?? NULL;
      if ($target && $is_default && $target->getPluginId() === $block->getPluginId()) {
        $target->setRegion($block->getRegion());
        $target->setWeight($block->getWeight());
        $target->setStatus($block->status());
        $target->set('settings', $block->get('settings'));
        $target->set('visibility', $visibility);
        $target->save();
        continue;
      }
      if ($this->hasEquivalentBlock($block, $visibility, $admin_blocks)) {
        continue;
      }

      $unique_id = $target_id;
      for ($suffix = 2; $storage->load($unique_id); $suffix++) {
        $unique_id = $target_id . '_' . $suffix;
      }
      $duplicate = $block->createDuplicateBlock($unique_id, 'default_admin');
      $duplicate->set('visibility', $visibility);
      $duplicate->save();
      $admin_blocks[$unique_id] = $duplicate;
    }
    return TRUE;
  }

  /**
   * Makes Default Admin the administration theme.
   */
  protected function setAdminTheme(array $options, array &$data): bool {
    $config = $this->configFactory->getEditable('system.theme');
    if ($config->get('admin') !== 'default_admin') {
      $config->set('admin', 'default_admin')->save();
    }
    return TRUE;
  }

  /**
   * Migrates the user data of a chunk of users.
   *
   * Users who have Default Admin settings already keep them. The Gin rows are
   * deleted in either case, because core deletes user data when a module is
   * uninstalled, but not when a theme is.
   */
  protected function migrateUserData(array $options, array &$data): bool {
    $query = $this->database->select('users_data', 'ud')
      ->fields('ud', ['uid'])
      ->condition('module', 'gin')
      ->distinct();
    if (!isset($data['users_total'])) {
      $data['users_total'] = (int) $query->countQuery()->execute()->fetchField();
      $data['users_done'] = 0;
    }
    $uids = $query->orderBy('uid')
      ->range(0, self::USER_DATA_BATCH_SIZE)
      ->execute()
      ->fetchCol();
    foreach ($uids as $uid) {
      $this->migrateUser((int) $uid);
      $data['users_done']++;
    }
    $data['progress'] = $data['users_total'] ? min($data['users_done'] / $data['users_total'], 0.99) : 0;
    return count($uids) < self::USER_DATA_BATCH_SIZE;
  }

  /**
   * Migrates the Gin user data of one user.
   *
   * @param int $uid
   *   The user ID.
   */
  protected function migrateUser(int $uid): void {
    $gin = $this->userData->get('gin', $uid);
    if (!$this->userData->get('default_admin', $uid)) {
      // GinSettings::get() prefers the "settings" array over legacy rows.
      $source = (is_array($gin['settings'] ?? NULL) ? $gin['settings'] : [])
        + array_diff_key($gin, ['settings' => TRUE, 'enable_user_settings' => TRUE]);
      $mapped = [];
      foreach ($source as $name => $value) {
        if (isset(self::SETTINGS_MAP[$name])) {
          [$key, $value] = $this->mapSetting($name, $value);
          $mapped[$key] = $value;
        }
      }
      $settings = [];
      foreach (self::USER_SETTINGS as $key) {
        if (array_key_exists($key, $mapped)) {
          $settings[$key] = $mapped[$key];
        }
      }
      if (isset($gin['enable_user_settings'])) {
        $this->userData->set('default_admin', $uid, 'enable_user_settings', $gin['enable_user_settings']);
      }
      if ($settings) {
        $this->userData->set('default_admin', $uid, 'settings', $settings);
      }
    }
    $this->userData->delete('gin', $uid);
  }

  /**
   * Installs Navigation, if chosen.
   */
  protected function installNavigation(array $options, array &$data): bool {
    if ($options['navigation'] && !$this->moduleHandler->moduleExists('navigation')) {
      $this->moduleInstaller->install(['navigation']);
    }
    return TRUE;
  }

  /**
   * Grants "access navigation" to every role with "access toolbar".
   */
  protected function grantNavigationAccess(array $options, array &$data): bool {
    if (!$options['navigation'] || !$this->moduleHandler->moduleExists('navigation') || !$this->moduleHandler->moduleExists('toolbar')) {
      return TRUE;
    }
    /** @var \Drupal\user\RoleInterface $role */
    foreach ($this->entityTypeManager->getStorage('user_role')->loadMultiple() as $role) {
      if (!$role->isAdmin() && $role->hasPermission('access toolbar') && !$role->hasPermission('access navigation')) {
        $role->grantPermission('access navigation')->save();
      }
    }
    return TRUE;
  }

  /**
   * Invokes hook_gin_default_admin_switch().
   */
  protected function invokeCompanions(array $options, array &$data): bool {
    $result = $this->moduleHandler->invokeAll('gin_default_admin_switch', [$options]);
    $data['uninstall'] = array_values(array_unique(array_map('strval', $result['uninstall'] ?? [])));
    $data['next_steps'] = [];
    foreach ($result['next_steps'] ?? [] as $step) {
      $data['next_steps'][] = $step instanceof MarkupInterface ? (string) $step : Html::escape((string) $step);
    }
    return TRUE;
  }

  /**
   * Uninstalls Gin Toolbar and the modules returned by companion modules.
   *
   * Modules that depend on them are uninstalled too.
   */
  protected function uninstallCompanions(array $options, array &$data): bool {
    $modules = array_values(array_filter(
      array_unique(array_merge(['gin_toolbar'], $data['uninstall'] ?? [])),
      fn (string $module): bool => $this->moduleHandler->moduleExists($module),
    ));
    if ($modules) {
      $data['companion_dependents'] = array_values($this->getDependents($modules));
      $this->moduleInstaller->uninstall($modules);
    }
    return TRUE;
  }

  /**
   * Uninstalls Toolbar, if chosen and possible.
   */
  protected function uninstallToolbar(array $options, array &$data): bool {
    if (!$options['navigation'] || !$this->moduleHandler->moduleExists('navigation') || !$this->moduleHandler->moduleExists('toolbar')) {
      return TRUE;
    }
    $dependents = $this->getToolbarDependents();
    if ($dependents && !$options['uninstall_toolbar_dependents']) {
      $data['toolbar_kept'] = array_values($dependents);
      return TRUE;
    }
    $this->moduleInstaller->uninstall(array_merge(['toolbar'], array_keys($dependents)), FALSE);
    return TRUE;
  }

  /**
   * Runs the last pass: uninstalls Gin and Claro.
   *
   * Once Gin is uninstalled, the kernel no longer registers its namespace, so
   * the next steps are assembled first, and nothing after the uninstall loads
   * a Gin class.
   */
  protected function uninstallThemes(array $options, array &$data): MarkupInterface {
    $message = $this->buildNextSteps($options, $data);
    $this->state->delete(self::NOTICE_DISMISSED_STATE);
    $themes = [];
    if ($this->themeHandler->themeExists('gin')) {
      $themes[] = 'gin';
    }
    if ($options['uninstall_claro'] && $this->themeHandler->themeExists('claro') && !$this->getClaroKeepReason()) {
      $themes[] = 'claro';
    }
    if ($themes) {
      $this->themeInstaller->uninstall($themes);
    }
    return $message;
  }

  /**
   * Builds the next steps for the site owner.
   */
  protected function buildNextSteps(array $options, array $data): MarkupInterface {
    $items = [
      $this->t('Export the configuration and deploy it to every environment.'),
    ];
    if ($this->usersCanOverrideSettings()) {
      $items[] = $this->t('User overrides of the theme settings were migrated on this environment only. Environments that only import the configuration lose them, unless the switch runs there from a post-update hook. See <a href=":url">Switching to Default Admin</a>.', [':url' => self::DOCUMENTATION_URL]);
    }
    if ($this->configFactory->getEditable('gin.settings')->get('sticky_action_buttons')) {
      $items[] = $this->t('Gin showed sticky action buttons. To keep them, add <code>@setting</code> to settings.php. The other values are <code>never</code> and <code>content_forms</code>.', [
        '@setting' => "\$settings['core_admin_theme_use_sticky_action_buttons'] = 'always';",
      ]);
    }
    if ($overrides = $this->getSettingsOverrides()) {
      $items[] = $this->t('Move the overrides of <code>@gin_config</code> in settings.php to <code>@config</code>: @overrides.', [
        '@gin_config' => "\$config['gin.settings']",
        '@config' => "\$config['default_admin.settings']",
        '@overrides' => implode('; ', $overrides),
      ]);
    }
    if (file_exists('public://gin-custom.css')) {
      $items[] = $this->customCssMessage();
    }
    if ($implementations = $this->getGinHookImplementations()) {
      $items[] = $this->ginHooksMessage($implementations);
    }
    if (!empty($data['toolbar_kept'])) {
      $items[] = $this->t('Toolbar is still installed, because these modules depend on it: %modules. Uninstall them and Toolbar once Navigation replaces them.', ['%modules' => implode(', ', $data['toolbar_kept'])]);
    }
    if ($options['uninstall_claro'] && ($reason = $this->getClaroKeepReason())) {
      $items[] = $reason;
    }
    if (!empty($data['companion_dependents'])) {
      $items[] = $this->t('These modules were uninstalled too, because they depend on a module that the switch uninstalled: %modules.', ['%modules' => implode(', ', $data['companion_dependents'])]);
    }
    $items[] = $this->t('Only after every environment runs the new configuration, run <code>composer remove drupal/gin</code>, together with drupal/gin_toolbar if your composer.json requires it. Removing the code earlier breaks every environment that still has Gin or Gin Toolbar installed.');

    $intro = $this->t('Default Admin replaced Gin. Next steps:');
    $output = "<p>$intro</p>\n<ol>\n";
    foreach ($items as $item) {
      $output .= '<li>' . $item . "</li>\n";
    }
    foreach ($data['next_steps'] ?? [] as $item) {
      $output .= '<li>' . $item . "</li>\n";
    }
    $output .= '</ol>';
    return Markup::create($output);
  }

  /**
   * Explains what to do with public://gin-custom.css.
   */
  protected function customCssMessage(): TranslatableMarkup {
    return $this->t('Default Admin loads no custom CSS file, so public://gin-custom.css stops working with Gin. Move its rules into a library of a custom module or theme. Default Admin uses neither <code>--gin-*</code> custom properties nor <code>gin-*</code> classes.');
  }

  /**
   * Explains what to do with modules that implement Gin hooks only.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup[] $implementations
   *   The descriptions from ::getGinHookImplementations().
   */
  protected function ginHooksMessage(array $implementations): TranslatableMarkup {
    return $this->t('These modules implement Gin hooks without their Default Admin counterparts: @implementations. Update contributed modules to a release that supports Default Admin, and add the counterparts to custom modules.', ['@implementations' => implode('; ', $implementations)]);
  }

  /**
   * Checks whether users can override the Gin settings.
   *
   * Their overrides are user data, which a configuration import does not
   * migrate. Default Admin only applies them with the same setting, which the
   * switch copies.
   */
  protected function usersCanOverrideSettings(): bool {
    return (bool) $this->configFactory->get('gin.settings')->get('show_user_theme_settings');
  }

  /**
   * Fills in the default options.
   */
  protected function normalizeOptions(array $options): array {
    return [
      'navigation' => (bool) ($options['navigation'] ?? FALSE),
      'uninstall_toolbar_dependents' => (bool) ($options['uninstall_toolbar_dependents'] ?? FALSE),
      'uninstall_claro' => (bool) ($options['uninstall_claro'] ?? TRUE),
    ];
  }

  /**
   * Maps a Gin setting to Default Admin.
   *
   * @param string $name
   *   The Gin setting name.
   * @param mixed $value
   *   The Gin value.
   *
   * @return array
   *   The Default Admin name and value.
   */
  protected function mapSetting(string $name, mixed $value): array {
    if ($name === 'enable_darkmode') {
      $value = (string) (is_bool($value) ? (int) $value : $value);
    }
    elseif ($name === 'preset_focus_color' && is_string($value)) {
      $value = self::FOCUS_COLOR_MAP[$value] ?? $value;
    }
    return [self::SETTINGS_MAP[$name] ?? $name, $value];
  }

  /**
   * Checks whether Default Admin has an equivalent block already.
   *
   * @param \Drupal\block\BlockInterface $block
   *   The Gin block.
   * @param array $visibility
   *   The visibility of the block, migrated to Default Admin.
   * @param \Drupal\block\BlockInterface[] $admin_blocks
   *   The Default Admin blocks.
   */
  protected function hasEquivalentBlock(BlockInterface $block, array $visibility, array $admin_blocks): bool {
    foreach ($admin_blocks as $admin_block) {
      if ($admin_block->getPluginId() === $block->getPluginId()
        && $admin_block->getRegion() === $block->getRegion()
        && $admin_block->get('settings') == $block->get('settings')
        && $admin_block->getVisibility() == $visibility) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Returns the installed themes that use Gin as base theme.
   *
   * @return string[]
   *   Theme machine names.
   */
  protected function getGinSubThemes(): array {
    $themes = $this->themeHandler->listInfo();
    return array_keys(array_intersect_key($themes['gin']->sub_themes ?? [], $themes));
  }

  /**
   * Returns the installed modules that depend on the given modules.
   *
   * @param string[] $modules
   *   Module machine names. They are not part of the result.
   *
   * @return string[]
   *   Module names, keyed by machine name.
   */
  protected function getDependents(array $modules): array {
    $list = $this->moduleExtensionList->getList();
    $dependents = [];
    foreach ($modules as $module) {
      if (!$this->moduleHandler->moduleExists($module)) {
        continue;
      }
      foreach (array_keys($list[$module]->required_by ?? []) as $dependent) {
        if (!in_array($dependent, $modules, TRUE) && $this->moduleHandler->moduleExists($dependent)) {
          $dependents[$dependent] = $this->moduleExtensionList->getName($dependent);
        }
      }
    }
    return $dependents;
  }

  /**
   * Lists the Gin settings that settings.php overrides.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   *   Descriptions of the overrides and their Default Admin keys.
   */
  protected function getSettingsOverrides(): array {
    $config = $this->configFactory->get('gin.settings');
    if (!$config->hasOverrides()) {
      return [];
    }
    $keys = array_unique(array_merge(array_keys($config->getRawData()), array_keys(self::SETTINGS_MAP)));
    $overrides = [];
    foreach ($keys as $key) {
      if (in_array($key, ['_core', 'third_party_settings'], TRUE) || !$config->hasOverrides($key)) {
        continue;
      }
      $overrides[] = isset(self::SETTINGS_MAP[$key])
        ? $this->t('@key becomes @new_key', ['@key' => $key, '@new_key' => self::SETTINGS_MAP[$key]])
        : $this->t('@key has no counterpart', ['@key' => $key]);
    }
    return $overrides;
  }

  /**
   * Lists the Gin hook implementations without a Default Admin counterpart.
   *
   * A module that implements the Default Admin hook as well, as a release of
   * a contributed module that supports both themes does, is not listed.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   *   Descriptions of the implementations and their missing counterparts.
   */
  protected function getGinHookImplementations(): array {
    $implementations = [];
    foreach (self::HOOK_MAP as $hook => $replacement) {
      $this->moduleHandler->invokeAllWith($hook, function (callable $callable, string $module) use (&$implementations, $hook, $replacement): void {
        if ($this->moduleHandler->hasImplementations($replacement, $module)) {
          return;
        }
        $implementations[] = $this->t('@module: hook_@hook() without hook_@replacement()', [
          '@module' => $module,
          '@hook' => $hook,
          '@replacement' => $replacement,
        ]);
      });
    }
    return $implementations;
  }

  /**
   * Lists configuration that uninstalling the themes deletes or changes.
   *
   * The blocks of the uninstalled themes are expected and not listed.
   *
   * @return string[]
   *   Configuration names.
   */
  protected function getAffectedConfigEntities(array $options): array {
    $themes = ['gin'];
    if ($options['uninstall_claro'] && $this->themeHandler->themeExists('claro') && !$this->getClaroKeepReason()) {
      $themes[] = 'claro';
    }
    $changes = $this->configManager->getConfigEntitiesToChangeOnDependencyRemoval('theme', $themes);
    $names = [];
    foreach (['update', 'delete'] as $type) {
      /** @var \Drupal\Core\Config\Entity\ConfigEntityInterface $entity */
      foreach ($changes[$type] as $entity) {
        if ($entity->getEntityTypeId() === 'block' && in_array($entity->get('theme'), $themes, TRUE)) {
          continue;
        }
        $names[] = $entity->getConfigDependencyName();
      }
    }
    return $names;
  }

}
