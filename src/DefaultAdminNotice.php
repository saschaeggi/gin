<?php

declare(strict_types=1);

namespace Drupal\gin;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\gin\Form\DefaultAdminNoticeForm;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds the notice that recommends the switch to Default Admin.
 */
final class DefaultAdminNotice implements ContainerInjectionInterface, TrustedCallbackInterface {

  use StringTranslationTrait;

  /**
   * Constructs the notice builder.
   */
  public function __construct(
    protected AccountInterface $currentUser,
    protected ConfigFactoryInterface $configFactory,
    protected StateInterface $state,
    protected RouteMatchInterface $routeMatch,
    protected FormBuilderInterface $formBuilder,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('current_user'),
      $container->get('config.factory'),
      $container->get('state'),
      $container->get('current_route_match'),
      $container->get('form_builder'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks() {
    return ['buildForm'];
  }

  /**
   * Builds the notice.
   *
   * @return array
   *   A render array. It carries the cache metadata of the conditions even
   *   when the notice does not apply.
   */
  public function build(): array {
    $build = [
      '#cache' => [
        'contexts' => ['user.permissions', 'route'],
        'tags' => ['config:system.theme', DefaultAdminSwitch::NOTICE_CACHE_TAG],
      ],
    ];
    if (!$this->applies()) {
      return $build;
    }

    $build['notice'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['messages-list']],
      'wrapper' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['messages__wrapper']],
        'message' => [
          '#type' => 'container',
          '#attributes' => [
            'class' => ['messages-list__item', 'messages', 'messages--warning'],
            'role' => 'contentinfo',
            'aria-labelledby' => 'gin-default-admin-notice-title',
          ],
          'header' => [
            '#type' => 'container',
            '#attributes' => ['class' => ['messages__header']],
            'title' => [
              '#type' => 'html_tag',
              '#tag' => 'h2',
              '#value' => $this->t('Switch to Default Admin'),
              '#attributes' => [
                'id' => 'gin-default-admin-notice-title',
                'class' => ['messages__title'],
              ],
            ],
          ],
          'content' => [
            '#type' => 'container',
            '#attributes' => ['class' => ['messages__content']],
            'text' => [
              '#type' => 'html_tag',
              '#tag' => 'p',
              '#value' => $this->t('Default Admin, the administration theme in Drupal core, succeeds Gin. Gin supports Drupal 11 only, so this site has to switch before it can upgrade to Drupal 12.'),
            ],
            'form' => [
              '#lazy_builder' => [static::class . '::buildForm', []],
              '#create_placeholder' => TRUE,
            ],
          ],
        ],
      ],
    ];
    return $build;
  }

  /**
   * Lazy builder callback for the buttons of the notice.
   *
   * @return array
   *   The form.
   */
  public function buildForm(): array {
    return $this->formBuilder->getForm(DefaultAdminNoticeForm::class);
  }

  /**
   * Checks whether the notice applies to the current page and user.
   */
  protected function applies(): bool {
    if (!DefaultAdminSwitch::isSupported()
      || $this->configFactory->get('system.theme')->get('admin') !== 'gin'
      || !$this->currentUser->hasPermission('administer themes')
      || !$this->currentUser->hasPermission('administer modules')
      || $this->state->get(DefaultAdminSwitch::NOTICE_DISMISSED_STATE)) {
      return FALSE;
    }
    $route_name = $this->routeMatch->getRouteName();
    if ($route_name === 'system.batch_page.html') {
      return FALSE;
    }
    return $route_name !== 'system.theme_settings_theme' || $this->routeMatch->getRawParameter('theme') !== 'gin';
  }

}
