/**
 * @file
 * Responsive navigation tabs.
 *
 * Override of Claro's nav-tabs.js. The tabs are collapsed when their natural
 * width does not fit the wrapper, rechecked whenever the wrapper width
 * changes (window resize, Gin sidebar toggle).
 *
 * @see https://git.drupalcode.org/project/gin/-/work_items/3598611
 */
(($, Drupal) => {
  function init(tab) {
    const $tab = $(tab);
    const $target = $tab.find('[data-drupal-nav-tabs-target]');
    const $active = $target.find('.js-active-tab');
    const mql = window.matchMedia('(min-width: 48em)');
    let lastWidth = null;

    const openMenu = () => {
      $target.toggleClass('is-open');
      const isOpen = $target.hasClass('is-open');

      $target.find('button').attr('aria-expanded', isOpen);

      $tab.find('.hamburger-icon').toggle(!isOpen).attr('aria-hidden', isOpen);
      $tab.find('.close-icon').toggle(isOpen).attr('aria-hidden', !isOpen);
    };

    const toggleOrder = (reset) => {
      const current = $active.index();
      const original = $active.data('original-order');

      // Do not change order if already first or if already reset.
      if (original === 0 || reset === (current === original)) {
        return;
      }

      const siblings = {
        first: '[data-original-order="0"]',
        previous: `[data-original-order="${original - 1}"]`,
      };

      const $first = $target.find(siblings.first);
      const $previous = $target.find(siblings.previous);

      if (reset && current !== original) {
        $active.insertAfter($previous);
      } else if (!reset && current === original) {
        $active.insertBefore($first);
      }
    };

    // Measure with unwrapped labels, as horizontal tabs otherwise shrink and
    // wrap their labels to fit the wrapper.
    const fitsHorizontally = () => {
      const target = $target[0];
      const wasHorizontal = $tab.hasClass('is-horizontal');
      $tab.addClass('is-horizontal');
      target.style.whiteSpace = 'nowrap';
      const fits = target.scrollWidth <= target.clientWidth;
      target.style.whiteSpace = '';
      $tab.toggleClass('is-horizontal', wasHorizontal);

      return fits;
    };

    const toggleCollapsed = () => {
      if (mql.matches) {
        const isHorizontal = fitsHorizontally();
        $tab.toggleClass('is-horizontal', isHorizontal);
        $tab.find('button').attr('aria-expanded', null);
        toggleOrder(isHorizontal);
      } else {
        toggleOrder(false);
        $tab.find('button').attr('aria-expanded', 'false');
      }
    };

    $tab.addClass('position-container is-horizontal-enabled');

    $target.find('.js-tab').each((index, element) => {
      const $item = $(element);
      $item.attr('data-original-order', $item.index());
    });

    $tab.on('click.tabs', '[data-drupal-nav-tabs-trigger]', openMenu);
    mql.addEventListener('change', toggleCollapsed);
    toggleCollapsed();

    // Only width changes matter; collapsing changes the height. Defer to the
    // next frame to avoid resizing the observed element inside the callback.
    new ResizeObserver(([entry]) => {
      const width = entry.contentRect.width;
      if (width === lastWidth) {
        return;
      }
      lastWidth = width;
      requestAnimationFrame(toggleCollapsed);
    }).observe(tab);

    // Labels change width once web fonts are loaded.
    document.fonts.ready.then(toggleCollapsed);
  }
  /**
   * Initialize the tabs JS.
   */
  Drupal.behaviors.navTabs = {
    attach(context) {
      once(
        'nav-tabs',
        '[data-drupal-nav-tabs].is-collapsible',
        context,
      ).forEach(init);
    },
  };
})(jQuery, Drupal);
