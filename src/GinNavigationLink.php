<?php

namespace Drupal\gin;

use Drupal\Core\Menu\MenuLinkBase;
use Drupal\Core\Url;

/**
 * A non-persistent menu link for Gin's generated navigation items.
 *
 * The "Create" and "Content" navigation menus are not built from a menu tree,
 * but they are rendered through 'menu_region__middle', which uses 'menu' as
 * its base hook. Every hook_preprocess_menu() implementation therefore runs on
 * them and may expect each item to carry an 'original_link' implementing
 * \Drupal\Core\Menu\MenuLinkInterface, as core's menu tree items do.
 *
 * This class provides that link object so that the generated items match the
 * structure of core menu items.
 */
class GinNavigationLink extends MenuLinkBase {

  /**
   * Creates a link for a generated navigation item.
   *
   * @param string $id
   *   The plugin ID. Should not contain a colon, which is reserved for derived
   *   plugins such as menu_link_content.
   * @param string $menu_name
   *   The name of the navigation menu the item belongs to.
   * @param string|\Stringable $title
   *   The link title.
   * @param \Drupal\Core\Url|string|null $url
   *   The item URL. Strings are treated as already-generated paths. Empty
   *   values produce a '<nolink>' link.
   *
   * @return static
   *   The menu link.
   */
  public static function createFromItem(string $id, string $menu_name, string|\Stringable $title, Url|string|null $url): static {
    $definition = [
      'id' => $id,
      'title' => $title,
      'description' => '',
      'menu_name' => $menu_name,
      'provider' => 'gin',
      'parent' => '',
      'weight' => 0,
      'enabled' => TRUE,
      'expanded' => FALSE,
      'options' => [],
      'metadata' => [],
      'route_name' => '<nolink>',
      'route_parameters' => [],
      'url' => '',
      'form_class' => NULL,
      'class' => static::class,
    ];

    if ($url instanceof Url) {
      if ($url->isRouted()) {
        $definition['route_name'] = $url->getRouteName();
        $definition['route_parameters'] = $url->getRouteParameters();
      }
      else {
        $definition['route_name'] = '';
        $definition['url'] = $url->toUriString();
      }
    }
    elseif (is_string($url) && $url !== '') {
      // Generated paths include the base path; 'base:' URIs must not.
      $base_path = base_path();
      if (str_starts_with($url, $base_path)) {
        $url = substr($url, strlen($base_path));
      }
      $definition['route_name'] = '';
      $definition['url'] = 'base:' . ltrim($url, '/');
    }

    return new static([], $id, $definition);
  }

  /**
   * {@inheritdoc}
   */
  public function getTitle() {
    return (string) $this->pluginDefinition['title'];
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return (string) $this->pluginDefinition['description'];
  }

  /**
   * {@inheritdoc}
   */
  public function updateLink(array $new_definition_values, $persist) {
    // Generated navigation links cannot be persisted.
    $this->pluginDefinition = $new_definition_values + $this->pluginDefinition;
    return $this->pluginDefinition;
  }

}
