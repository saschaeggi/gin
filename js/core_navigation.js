/* eslint-disable func-names, no-mutable-exports, comma-dangle, strict */

((Drupal, once) => {
  Drupal.behaviors.ginCoreNavigation = {
    attach: (context) => {
      Drupal.ginCoreNavigation.initKeyboardShortcut(context);
      Drupal.ginCoreNavigation.initStickyOffset(context);
    },
  };

  Drupal.ginCoreNavigation = {
    // Sticky elements, CKEditor's toolbar among them, sit below the top bar
    // at --gin-sticky-offset, which is the top bar's usual height. The top bar
    // grows when its actions wrap or a form adds a taller one, and they then
    // slide under it: follow its real height instead.
    initStickyOffset: function (context) {
      once('ginTopBarStickyOffset', '.gin--navigation-top-bar', context).forEach(bar => {
        const root = document.documentElement;
        const update = () => {
          root.style.removeProperty('--gin-sticky-offset');
          const offset = parseFloat(getComputedStyle(root).getPropertyValue('--gin-sticky-offset')) || 0;
          const height = Math.ceil(bar.getBoundingClientRect().height);
          // Only where Gin offsets sticky elements at all (not on small screens).
          if (offset > 0 && height > offset) {
            root.style.setProperty('--gin-sticky-offset', `${height}px`);
          }
        };
        new ResizeObserver(update).observe(bar);
        update();
      });
    },

    initKeyboardShortcut: function (context) {
      once('ginToolbarKeyboardShortcut', '.admin-toolbar__expand-button', context).forEach(() => {
        // Show toolbar navigation with shortcut:
        // OPTION + T (Mac) / ALT + T (Windows)
        document.addEventListener('keydown', e => {
          if (e.altKey === true && e.code === 'KeyT') {
            this.toggleToolbar();
          }
        });
      });

      once('ginToolbarClickHandler', '.top-bar__burger, .admin-toolbar__expand-button', context).forEach(button => {
        button.addEventListener('click', () => {
          if (window.innerWidth < 1280 && button.getAttribute('aria-expanded', 'false')) {
            Drupal.ginSidebar?.collapseSidebar();
          }
        });
      });
    },

    toggleToolbar() {
      let toolbarTrigger = document.querySelector('.admin-toolbar__expand-button');

      // Core navigation.
      if (toolbarTrigger) {
        toolbarTrigger.click();
        return;
      }
    },

    collapseToolbar: function () {
      document.querySelectorAll('.top-bar__burger, .admin-toolbar__expand-button').forEach(button => {
        button.setAttribute('aria-expanded', 'false');
      });
      document.documentElement.setAttribute('data-admin-toolbar', 'collapsed');
      Drupal.displace(true);
    },

  };

})(Drupal, once);
