<?php

/**
 * @file
 * Hooks for gin theme.
 */

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Register routes to apply Gin’s content edit form layout.
 *
 * Leverage this hook to achieve a consistent user interface layout on
 * administrative edit forms, similar to the node edit forms. Any module
 * providing a custom entity type or form mode may wish to implement this
 * hook for their form routes. Please note that not every content entity
 * form route should enable the Gin edit form layout, for example the
 * delete entity form does not need it.
 *
 * @return array
 *   An array of route names.
 *
 * @see GinContentFormHelper->isContentForm()
 * @see hook_gin_content_form_routes_alter()
 */
function hook_gin_content_form_routes() {
  return [
    // Layout a custom node form.
    'entity.node.my_custom_form',

    // Layout a custom entity type edit form.
    'entity.my_type.edit_form',
  ];
}

/**
 * Alter the registered routes to enable or disable Gin’s edit form layout.
 *
 * @param array $routes
 *   The list of routes.
 *
 * @see GinContentFormHelper->isContentForm()
 * @see hook_gin_content_form_routes()
 */
function hook_gin_content_form_routes_alter(array &$routes) {
  // Example: disable Gin edit form layout customizations for an entity type.
  $routes = array_diff($routes, ['entity.my_type.edit_form']);
}

/**
 * Register form ids to opt-out of Gin’s sticky action buttons.
 *
 * Leverage this hook to opt-out of Gin's sticky action buttons.
 * Opting out will keep the action buttons within the form.
 *
 * @return array
 *   An array of form ids to ignore.
 *
 * @see GinContentFormHelper->stickyActionButtons()
 */
function hook_gin_ignore_sticky_form_actions() {
  return [
    // My custom form.
    'my_custom_form',
  ];
}

/**
 * Reports what blocks the switch to Default Admin and what to be aware of.
 *
 * Gin invokes this hook for the pre-flight report in its theme settings and
 * before the first pass of \Drupal\gin\DefaultAdminSwitch::run(). The switch
 * does not start while a blocker is reported.
 *
 * @param array $options
 *   The switch options, see \Drupal\gin\DefaultAdminSwitch::run().
 *
 * @return array
 *   An array with these keys, each a list of translatable markup:
 *   - blockers: Reasons that prevent the switch.
 *   - warnings: Things the site owner should know before the switch.
 *
 * @see hook_gin_default_admin_switch()
 */
function hook_gin_default_admin_switch_preflight(array $options): array {
  $result = ['blockers' => [], 'warnings' => []];
  if (\Drupal::config('my_module.settings')->get('gin_only_feature')) {
    $result['warnings'][] = t('My module drops its Gin specific feature.');
  }
  return $result;
}

/**
 * Migrates a Gin companion module to Default Admin.
 *
 * Gin invokes this hook during the switch to Default Admin, once Default
 * Admin is the administration theme and before any extension is uninstalled.
 * Migrate what the module needs here. Implementations never uninstall their
 * own module: Gin uninstalls the returned modules, together with Gin Toolbar,
 * before it uninstalls Gin.
 *
 * @param array $options
 *   The switch options, see \Drupal\gin\DefaultAdminSwitch::run().
 *
 * @return array
 *   An array with these keys:
 *   - uninstall: Machine names of the modules to uninstall.
 *   - next_steps: A list of translatable markup with what the site owner has
 *     to do afterwards, for example the "composer remove" command for the
 *     module.
 *
 * @see hook_gin_default_admin_switch_preflight()
 */
function hook_gin_default_admin_switch(array $options): array {
  \Drupal::configFactory()->getEditable('my_module.settings')
    ->set('admin_theme', 'default_admin')
    ->save();
  return [
    'uninstall' => ['my_gin_module'],
    'next_steps' => [
      t('Run <code>composer remove drupal/my_gin_module</code> once every environment runs the new configuration.'),
    ],
  ];
}

/**
 * @} End of "addtogroup hooks".
 */
