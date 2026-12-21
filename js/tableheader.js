((Drupal, once) => {
  Drupal.behaviors.ginTableHeader = {
    attach: (context) => {
      Drupal.ginTableHeader.init(context);
    },
  };

  Drupal.ginTableHeader = {
    init: function (context) {
      // Tables with new position-sticky enabled.
      once('ginTableHeaderSticky', 'table.position-sticky, table.sticky-header', context).forEach(el => {
        this.updateTableHeader(el);
        this.showTableHeaderOnInit(el);

        // Resize observer.
        const debouncedUpdate = Drupal.debounce(() => this.updateTableHeader(el), 150);
        const resizeHandler = new ResizeObserver(() => {
          debouncedUpdate();
        });
        resizeHandler.observe(el);

        document.querySelectorAll('.gin--sticky-bulk-select > input[type="checkbox"]').forEach(checkbox => {
          checkbox.addEventListener('click', (event) => {
            event.stopImmediatePropagation();
            event.checked = !event.checked;
            document.querySelector('.gin-table-scroll-wrapper table.sticky-enabled thead .select-all > input, .gin-table-scroll-wrapper table.sticky-header thead .select-all > input').click();
          });
        });
      });
    },
    // Each sticky table's own floating header clone is rendered as the
    // immediately preceding sibling of its ".gin-table-scroll-wrapper"
    // (see templates/views/views-view-table.html.twig and
    // templates/dataset/table.html.twig). Resolve it from the table being
    // processed instead of querying the document, so pages with more than
    // one sticky table each get their own header instead of all of them
    // fighting over whichever one `document.querySelector()` happens to
    // return first.
    getTableHeader: function (el) {
      const wrapper = el.closest('.gin-table-scroll-wrapper');
      const tableHeader = wrapper && wrapper.previousElementSibling;
      return tableHeader && tableHeader.classList.contains('gin--sticky-table-header') ? tableHeader : null;
    },
    showTableHeaderOnInit: function (el) {
      const tableHeader = this.getTableHeader(el);
      if (!tableHeader) { return; }

      tableHeader.hidden = false;
      tableHeader.style.display = 'block';
      tableHeader.style.visibility = 'visible';

      // Fixes whitespace issue in Chrome.
      document.body.style.overflowX = 'hidden';
    },
    updateTableHeader: function (el) {
      const tableHeader = this.getTableHeader(el);
      if (!tableHeader) { return; }

      const offset = el.classList.contains('sticky-enabled') ? -7 : 1;
      tableHeader.style.marginBottom = `-${el.querySelector('thead').getBoundingClientRect().height + offset}px`;
      el.classList.add('--is-processed');

      tableHeader.querySelectorAll('thead th').forEach((th, index) => {
        th.style.width = `${el.querySelectorAll('thead th')[index].getBoundingClientRect().width}px`;
      });
    },
  };

})(Drupal, once);
