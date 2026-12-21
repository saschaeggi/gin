# Gin Admin Theme

## Contents of this file

 - Introduction
 - Requirements
 - Installation
 - Configuration
 - Switching to Default Admin
 - Troubleshooting
 - Maintainers
## Introduction

A radically new UI layout paired with goodies like a Darkmode will give your
Drupal's Admin interface a facelift. The Gin theme also includes things which
are currently out of scope for Claro and/or some customisations we're
experimenting with for the future. Built on the foundation of Claro from one
of the lead designers of Claro & Drupal Design System.

Gin can be used in a headless environment, as it provides a nice [login screen](https://drupal.org/project/gin_login) which is missing in the default Drupal admin themes.

- For a full description of the module, visit the [project page](https://www.drupal.org/project/gin).
- Use the [Issue queue](https://www.drupal.org/project/issues/gin) to submit bug reports and feature suggestions, or track changes.
- Documentation can be found [here](https://www.drupal.org/docs/contributed-themes/gin-admin-theme).
## Requirements

This theme requires Drupal core >= 9.0.

**Note**: Gin works without [Gin Toolbar](https://www.drupal.org/project/gin_toolbar). Sites that use core's Navigation module don't need it and should uninstall it. Gin Toolbar is only required on sites that still use core's Toolbar module, which is [deprecated](https://www.drupal.org/node/3223395#s-toolbar) and replaced by Navigation. There it applies Gin's toolbar styling to pages rendered by a front-end theme other than Gin. Such sites must require it in their project's `composer.json`.

## Installation

Install as you would normally install a contributed Drupal theme. See [Gin documentation](https://www.drupal.org/drupalorg/docs/content/gin-admin-theme/installation-and-configuration) or visit https://www.drupal.org/node/1897420 for further information.

### Set Gin as default admin theme

 - Navigate to Admin > Appearance
 - On the same page, click "Install" under Gin
 - At the bottom of the page, switch the Administration theme to Gin

## Switching to Default Admin

From Drupal 11.5 on, core ships Default Admin, the successor of Gin. Users with
both the "administer themes" and "administer modules" permissions see a notice
on administration pages. It leads to the "Switch to Default Admin" section in
Gin's theme settings (`/admin/appearance/settings/gin`), with a pre-flight
report, the options, and a "Switch now" button.

The switch:

 - installs Default Admin,
 - copies the Gin settings, blocks and user overrides of the theme settings,
 - makes Default Admin the administration theme,
 - optionally installs Navigation, grants its permission to every role that
   may use Toolbar, and uninstalls Toolbar,
 - uninstalls Gin Toolbar, Gin and, optionally, Claro.

### How to run the switch

How to run it depends on how the site manages its configuration.

 - **Sites that do not deploy configuration**: use the "Switch now" button.
 - **Sites that deploy configuration, whose users cannot override the theme
   settings**: run the switch on a development environment, export the
   configuration, and deploy it. Running the switch on production causes
   configuration drift, and sites with read-only configuration cannot run it
   there at all.
 - **Sites that deploy configuration and let users override the theme
   settings**: the overrides are stored in the database, so a configuration
   import does not migrate them. Run the switch from a
   `hook_post_update_NAME()` in a custom module instead, so that every
   environment switches with its own user data during `drush updatedb`, which
   `drush deploy` runs before the configuration import. Run the update on a
   development environment first, export the configuration, and deploy the
   code and the configuration together.

A post-update hook in `my_module.post_update.php`:

```php
function my_module_post_update_switch_to_default_admin(array &$sandbox) {
  // The class cannot be loaded unless Gin is installed.
  if (!\Drupal::service('theme_handler')->themeExists('gin')) {
    return NULL;
  }
  return \Drupal::classResolver(\Drupal\gin\DefaultAdminSwitch::class)
    ->run(['navigation' => TRUE, 'uninstall_claro' => TRUE], $sandbox);
}
```

The options of `DefaultAdminSwitch::run()`:

 - `navigation`: installs Navigation, grants the "access navigation"
   permission to every role with "access toolbar", and uninstalls Toolbar.
   Defaults to `FALSE`. The "Switch now" button preselects it when Toolbar is
   installed.
 - `uninstall_toolbar_dependents`: with `navigation`, also uninstalls the
   modules that depend on Toolbar, so that Toolbar can be uninstalled.
   Defaults to `FALSE`, which keeps Toolbar installed while other modules
   depend on it.
 - `uninstall_claro`: uninstalls Claro, unless it is still in use as the
   default theme, the administration theme, or the base theme of another
   installed theme. Defaults to `TRUE`.

If the pre-flight report has blockers, `run()` throws an exception, so the
update fails with the blockers in its error message. Otherwise the hook
returns the next steps, which Drupal shows as the message of the update.

Use a post-update hook, not Drush's `hook_deploy_NAME()`. Deploy hooks run
after the configuration import, when Gin is uninstalled already, so the switch
never runs and the user overrides are not migrated. For the same reason, a
deployment that does not use `drush deploy` has to run `drush updatedb`
before `drush config:import`.

### After the switch

The switch reports the next steps for the site, among them:

 - Export the configuration and deploy it to every environment.
 - If Gin showed sticky action buttons, add
   `$settings['core_admin_theme_use_sticky_action_buttons'] = 'always';` to
   settings.php to keep them.
 - Move the overrides of `$config['gin.settings']` in settings.php to
   `$config['default_admin.settings']`.
 - Move the rules of `public://gin-custom.css` into a library of a custom
   module or theme, because Default Admin loads no custom CSS file.
 - Implement the Default Admin counterparts of the Gin hooks, see below.
 - Run `composer remove drupal/gin`, only after every environment runs the
   new configuration. Removing the code earlier breaks every environment that
   still has Gin installed.

### For developers

Default Admin invokes its own hooks instead of Gin's. The pre-flight report
lists the modules that implement a Gin hook without its counterpart. Modules
that support both themes implement both hooks.

| Gin hook                                | Default Admin hook                                  |
|-----------------------------------------|-----------------------------------------------------|
| `hook_gin_content_form_routes()`        | `hook_default_admin_content_form_routes()`          |
| `hook_gin_content_form_routes_alter()`  | `hook_default_admin_content_form_routes_alter()`    |
| `hook_gin_ignore_sticky_form_actions()` | `hook_default_admin_content_form_ignore_form_ids()` |

Modules that build on Gin can take part in the switch with
`hook_gin_default_admin_switch_preflight()`, which reports blockers and
warnings, and `hook_gin_default_admin_switch()`, which migrates the module and
returns the modules to uninstall and the next steps. See `gin.api.php`.

## Troubleshooting

- Setup Gin locally that you can compile CSS & JS files.\
`nvm use && npm i`

- Run dev env with watcher and debug output (development process)\
`npm run dev`

- Compile assets\
`npm run build`

## Maintainers

Current maintainers:
- Sascha Eggenberger ([@saschaeggi](https://www.drupal.org/u/saschaeggi))
