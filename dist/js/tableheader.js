((Drupal, once) => {
  Drupal.behaviors.ginTableHeader = {
    attach: context => {
      Drupal.ginTableHeader.init(context);
    }
  }, Drupal.ginTableHeader = {
    init: function(context) {
      once("ginTableHeaderSticky", "table.position-sticky, table.sticky-header", context).forEach((el => {
        this.updateTableHeader(el), this.showTableHeaderOnInit(el);
        const debouncedUpdate = Drupal.debounce((() => this.updateTableHeader(el)), 150);
        new ResizeObserver((() => {
          debouncedUpdate();
        })).observe(el), document.querySelectorAll('.gin--sticky-bulk-select > input[type="checkbox"]').forEach((checkbox => {
          checkbox.addEventListener("click", (event => {
            event.stopImmediatePropagation(), event.checked = !event.checked, document.querySelector(".gin-table-scroll-wrapper table.sticky-enabled thead .select-all > input, .gin-table-scroll-wrapper table.sticky-header thead .select-all > input").click();
          }));
        }));
      }));
    },
    getTableHeader: function(el) {
      const wrapper = el.closest(".gin-table-scroll-wrapper"), tableHeader = wrapper && wrapper.previousElementSibling;
      return tableHeader && tableHeader.classList.contains("gin--sticky-table-header") ? tableHeader : null;
    },
    showTableHeaderOnInit: function(el) {
      const tableHeader = this.getTableHeader(el);
      tableHeader && (tableHeader.hidden = !1, tableHeader.style.display = "block", tableHeader.style.visibility = "visible", 
      document.body.style.overflowX = "hidden");
    },
    updateTableHeader: function(el) {
      const tableHeader = this.getTableHeader(el);
      if (!tableHeader) return;
      const offset = el.classList.contains("sticky-enabled") ? -7 : 1;
      tableHeader.style.marginBottom = `-${el.querySelector("thead").getBoundingClientRect().height + offset}px`, 
      el.classList.add("--is-processed"), tableHeader.querySelectorAll("thead th").forEach(((th, index) => {
        th.style.width = `${el.querySelectorAll("thead th")[index].getBoundingClientRect().width}px`;
      }));
    }
  };
})(Drupal, once);