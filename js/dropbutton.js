((Drupal, once) => {
  Drupal.behaviors.ginDropbutton = {
    attach: function (context) {
      once('ginDropbutton', '.dropbutton-multiple:has(.dropbutton--gin)', context).forEach(el => {
        const toggle = el.querySelector('.dropbutton__toggle');
        if (!toggle) return;

        toggle.addEventListener('click', () => {
          this.positionDropdown(el);
        });
      });
    },

    positionDropdown: function (el) {
      const secondaryAction = el.querySelector('.secondary-action');
      const dropMenu = el.querySelector('.dropbutton__items');
      if (!secondaryAction || !dropMenu) return;

      // Read the admin top bar height from the CSS custom property (0 if
      // absent).
      const topBarHeight = parseFloat(
        getComputedStyle(document.documentElement).getPropertyValue('--gin-toolbar-y-offset')
      ) || 0;
      // Read the secondary toolbar height from the CSS custom property (0 if
      // absent).
      const toolbarHeight = parseFloat(
        getComputedStyle(document.documentElement).getPropertyValue('--gin-toolbar-height')
      ) || 0;
      // Total the primary and secondary toolbar heights.
      const toolbarTotalHeight = topBarHeight + toolbarHeight;

      // Breathing room from viewport edges.
      const boundingRect = secondaryAction.getBoundingClientRect();
      const spaceBelow = window.innerHeight - boundingRect.bottom;
      const gap = 32;
      const halfVh = Math.floor(window.innerHeight / 2);
      const upperBound = el.closest('form') || document.querySelector('#block-gin-content') || document.body;
      const upperTop = Math.max(upperBound.getBoundingClientRect().top, 0);
      const effectiveSpaceAbove = Math.max(boundingRect.top - upperTop, 0);

      dropMenu.style.overflowY = 'auto';

      const maxHeightBelow = Math.max(spaceBelow - gap, 120);
      const maxHeightAbove = Math.max(Math.min(effectiveSpaceAbove, halfVh), 0) - toolbarTotalHeight;
      const openUp = spaceBelow < effectiveSpaceAbove;
      dropMenu.style.maxHeight = `${openUp ? maxHeightAbove : maxHeightBelow}px`;

      // Tell the CSS which side the menu opens on, for its position with
      // anchor positioning (#3593543) and the origin of its opening animation.
      dropMenu.classList.toggle('is-upward', openUp);

      // With CSS anchor positioning the menu is placed by CSS.
      if (CSS.supports('anchor-name', '--a')) {
        return;
      }

      dropMenu.style.position = 'absolute';
      dropMenu.style.top = openUp ? 'auto' : '100%';
      dropMenu.style.bottom = openUp ? '100%' : 'auto';
    },
  };
})(Drupal, once);
