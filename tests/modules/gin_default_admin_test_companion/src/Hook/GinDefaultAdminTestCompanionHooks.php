<?php

declare(strict_types=1);

namespace Drupal\gin_default_admin_test_companion\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Implements a Gin hook without its Default Admin counterpart.
 */
class GinDefaultAdminTestCompanionHooks {

  /**
   * Implements hook_gin_ignore_sticky_form_actions().
   */
  #[Hook('gin_ignore_sticky_form_actions')]
  public function ginIgnoreStickyFormActions(): array {
    return ['gin_default_admin_test_companion_form'];
  }

}
