(Drupal => {
  Drupal.behaviors.ginSticky = {
    attach: () => {
      once("ginSticky", ".region-sticky-watcher").forEach((() => {
        const observer = new IntersectionObserver((_ref => {
          let [e] = _ref;
          const regionSticky = document.querySelector(".region-sticky");
          regionSticky.classList.toggle("region-sticky--is-sticky", e.intersectionRatio < 1), 
          regionSticky.toggleAttribute("data-offset-top", e.intersectionRatio < 1), Drupal.displace(!0);
        }), {
          threshold: [ 1 ]
        }), element = document.querySelector(".region-sticky-watcher");
        element && observer.observe(element);
      })), once("ginSecondaryToolbarDisplace", ".gin-secondary-toolbar").forEach((secondaryToolbar => {
        secondaryToolbar.setAttribute("data-offset-top", ""), Drupal.displace(!0);
        let frame = null;
        window.addEventListener("scroll", (() => {
          frame || (frame = requestAnimationFrame((() => {
            frame = null;
            const previousTop = Drupal.displace.offsets.top;
            Drupal.displace(!1).top !== previousTop && Drupal.displace(!0);
          })));
        }), {
          passive: !0
        });
      }));
    }
  };
})(Drupal);