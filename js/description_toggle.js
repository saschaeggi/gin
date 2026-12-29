((Drupal) => {
  const descriptionSelector = '.claro-details__description, .fieldset__description, .form-item__description';

  // Descriptions that belong to this container, not to nested form items or
  // groups, e.g. Summary inside a text_with_summary field or a multi-value
  // field inside a details group.
  const getDescriptions = (container) => Array.from(container.querySelectorAll(descriptionSelector))
    .filter((description) => description.closest('.form-item, details') === container)
    .slice(0, 2);

  Drupal.behaviors.formDescriptionToggle = {
    attach: (context) => {
      context
        .querySelectorAll('.help-icon__description-toggle')
        .forEach((elem, index) => {
          if (elem.dataset.formDescriptionToggleAttached) {
            return;
          }
          elem.dataset.formDescriptionToggleAttached = true;
          elem.setAttribute('aria-expanded', 'false');
          const descriptionIds = getDescriptions(elem.closest('.help-icon__description-container'))
            .map((description) => description.id)
            .filter(Boolean);
          if (descriptionIds.length) {
            elem.setAttribute('aria-controls', descriptionIds.join(' '));
          }

          elem.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();

            // Open details element on toggle.
            if (event.currentTarget.parentElement.tagName === 'SUMMARY'
              && event.currentTarget.parentElement.parentElement.open === false) {
              event.currentTarget.parentElement.parentElement.open = true;
            }

            event.currentTarget.focus(); // firefox button focus issue
            getDescriptions(event.currentTarget.closest('.help-icon__description-container'))
              .forEach((description) => {
                const setStatus = description.classList.contains('visually-hidden');
                event.currentTarget.setAttribute('aria-expanded', setStatus);
                description.classList.toggle('visually-hidden');
                description.setAttribute('aria-hidden', !setStatus);
              });
          });
        });
    }
  };
})(Drupal);
