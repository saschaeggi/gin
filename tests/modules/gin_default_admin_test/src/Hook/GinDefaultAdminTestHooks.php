<?php

declare(strict_types=1);

namespace Drupal\gin_default_admin_test\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Implements the Gin hooks for the switch to Default Admin.
 */
class GinDefaultAdminTestHooks {

  public function __construct(
    protected readonly StateInterface $state,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly ThemeHandlerInterface $themeHandler,
  ) {}

  /**
   * Implements hook_gin_default_admin_switch_preflight().
   */
  #[Hook('gin_default_admin_switch_preflight')]
  public function preflight(array $options): array {
    $result = [
      'blockers' => [],
      'warnings' => [new TranslatableMarkup('Gin Default Admin test warning.')],
    ];
    if ($this->state->get('gin_default_admin_test.blocker')) {
      $result['blockers'][] = new TranslatableMarkup('Gin Default Admin test blocker.');
    }
    return $result;
  }

  /**
   * Implements hook_gin_default_admin_switch().
   */
  #[Hook('gin_default_admin_switch')]
  public function switch(array $options): array {
    $this->state->set('gin_default_admin_test.switch', [
      'admin_theme' => $this->configFactory->get('system.theme')->get('admin'),
      'gin_installed' => $this->themeHandler->themeExists('gin'),
      'options' => $options,
    ]);
    return [
      'uninstall' => ['gin_default_admin_test_companion'],
      'next_steps' => [new TranslatableMarkup('Remove the Gin Default Admin test companion.')],
    ];
  }

  /**
   * Implements hook_gin_ignore_sticky_form_actions().
   */
  #[Hook('gin_ignore_sticky_form_actions')]
  public function ginIgnoreStickyFormActions(): array {
    return ['gin_default_admin_test_form'];
  }

  /**
   * Implements hook_default_admin_content_form_ignore_form_ids().
   */
  #[Hook('default_admin_content_form_ignore_form_ids')]
  public function defaultAdminContentFormIgnoreFormIds(): array {
    return ['gin_default_admin_test_form'];
  }

  /**
   * Implements hook_batch_alter().
   *
   * On request, runs all passes of the switch in one batch request, as a fast
   * server does.
   */
  #[Hook('batch_alter')]
  public function batchAlter(array &$batch): void {
    if (!$this->state->get('gin_default_admin_test.single_request')) {
      return;
    }
    foreach ($batch['sets'] as &$set) {
      foreach ($set['operations'] as &$operation) {
        if ($operation[0] === '_gin_default_admin_switch_batch_operation') {
          $operation[0] = [static::class, 'runAllPasses'];
        }
      }
    }
  }

  /**
   * Batch operation: runs all passes of the switch to Default Admin.
   *
   * @param array $options
   *   The switch options.
   * @param array $sandbox
   *   The sandbox after the first pass.
   * @param array $context
   *   The batch context.
   */
  public static function runAllPasses(array $options, array $sandbox, array &$context): void {
    do {
      _gin_default_admin_switch_batch_operation($options, $sandbox, $context);
    } while ($context['finished'] < 1);
  }

  /**
   * Implements hook_modules_uninstalled().
   */
  #[Hook('modules_uninstalled')]
  public function modulesUninstalled(array $modules): void {
    $this->record('module', $modules);
  }

  /**
   * Implements hook_themes_uninstalled().
   */
  #[Hook('themes_uninstalled')]
  public function themesUninstalled(array $themes): void {
    $this->record('theme', $themes);
  }

  /**
   * Records the order in which extensions are uninstalled.
   *
   * @param string $type
   *   The extension type.
   * @param string[] $names
   *   The extension names.
   */
  protected function record(string $type, array $names): void {
    $uninstalled = $this->state->get('gin_default_admin_test.uninstalled', []);
    foreach ($names as $name) {
      $uninstalled[] = $type . ':' . $name;
    }
    $this->state->set('gin_default_admin_test.uninstalled', $uninstalled);
  }

}
