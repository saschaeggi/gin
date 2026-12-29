(Drupal => {
  const getDescriptions = container => Array.from(container.querySelectorAll(".claro-details__description, .fieldset__description, .form-item__description")).filter((description => description.closest(".form-item, details") === container)).slice(0, 2);
  Drupal.behaviors.formDescriptionToggle = {
    attach: context => {
      context.querySelectorAll(".help-icon__description-toggle").forEach(((elem, index) => {
        if (elem.dataset.formDescriptionToggleAttached) return;
        elem.dataset.formDescriptionToggleAttached = !0, elem.setAttribute("aria-expanded", "false");
        const descriptionIds = getDescriptions(elem.closest(".help-icon__description-container")).map((description => description.id)).filter(Boolean);
        descriptionIds.length && elem.setAttribute("aria-controls", descriptionIds.join(" ")), 
        elem.addEventListener("click", (event => {
          event.preventDefault(), event.stopPropagation(), "SUMMARY" === event.currentTarget.parentElement.tagName && !1 === event.currentTarget.parentElement.parentElement.open && (event.currentTarget.parentElement.parentElement.open = !0), 
          event.currentTarget.focus(), getDescriptions(event.currentTarget.closest(".help-icon__description-container")).forEach((description => {
            const setStatus = description.classList.contains("visually-hidden");
            event.currentTarget.setAttribute("aria-expanded", setStatus), description.classList.toggle("visually-hidden"), 
            description.setAttribute("aria-hidden", !setStatus);
          }));
        }));
      }));
    }
  };
})(Drupal);