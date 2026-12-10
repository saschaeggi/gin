/* eslint-disable no-bitwise, no-nested-ternary, no-mutable-exports, comma-dangle, strict */

'use strict';

((Drupal) => {
  Drupal.behaviors.ginSticky = {
    attach: () => {
      once('ginSticky', '.region-sticky-watcher').forEach(() => {
        // Watch sticky header
        const observer = new IntersectionObserver(
          ([e]) => {
            const regionSticky = document.querySelector('.region-sticky');
            regionSticky.classList.toggle('region-sticky--is-sticky', e.intersectionRatio < 1);
            regionSticky.toggleAttribute('data-offset-top', e.intersectionRatio < 1);
            Drupal.displace(true);
          },
          { threshold: [1] }
        );
        const element = document.querySelector('.region-sticky-watcher');
        if (element) {
          observer.observe(element);
        }
      });

      // Drupal.displace() measures the bottom edge of every [data-offset-top]
      // element, so the secondary toolbar only counts while it is in view.
      // Re-measure on scroll and broadcast only when the offset changes.
      // @see https://www.drupal.org/project/gin/issues/3573229
      once('ginSecondaryToolbarDisplace', '.gin-secondary-toolbar').forEach((secondaryToolbar) => {
        secondaryToolbar.setAttribute('data-offset-top', '');
        Drupal.displace(true);

        let frame = null;
        window.addEventListener('scroll', () => {
          if (frame) {
            return;
          }
          frame = requestAnimationFrame(() => {
            frame = null;
            const previousTop = Drupal.displace.offsets.top;
            if (Drupal.displace(false).top !== previousTop) {
              Drupal.displace(true);
            }
          });
        }, { passive: true });
      });
    }
  };
})(Drupal);
