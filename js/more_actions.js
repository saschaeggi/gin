/* eslint-disable func-names, no-mutable-exports, comma-dangle, strict */

'use strict';

((Drupal, once) => {
  Drupal.behaviors.ginFormActions = {
    attach: (context) => {
      Drupal.ginStickyFormActions.init(context);
    },
  };

  Drupal.ginStickyFormActions = {
    init: function (context) {
      const newParent = document.querySelector('.gin-sticky-form-actions');
      if (!newParent) { return }

      // If form updates, update form IDs.
      if (context.classList?.contains('gin--has-sticky-form-actions') && context.getAttribute('id')) {
        this.updateFormId(newParent, context);
      }

      once('ginEditForm', '.region-content form.gin--has-sticky-form-actions', context).forEach(form => {
        // Sync form ID.
        this.updateFormId(newParent, form);

        // Move focus to sticky header.
        this.moveFocus(newParent, form);
      });

      // More actions menu toggle
      once('ginMoreActionsToggle', '.gin-more-actions__trigger', context).forEach(el => el.addEventListener('click', e => {
        e.preventDefault();
        this.toggleMoreActions();
        document.addEventListener('click', this.closeMoreActionsOnClickOutside, false);
      }));
    },

    updateFormId: function (newParent, form) {
      // Attach form elements to main form
      const formActions = form.querySelector('[data-drupal-selector="edit-actions"]');
      const actionButtons = Array.from(formActions.children);

      // Keep buttons in sync.
      if (actionButtons.length > 0) {
        const formId = form.getAttribute('id');
        once('ginSyncActionButtons-' + formId, actionButtons).forEach((el) => {
          // Handle dropbutton wrappers (e.g. Workbench Moderation): the
          // data-drupal-selector lives on the inner <ul>, not the wrapper <div>.
          if (!el.dataset.drupalSelector && el.classList.contains('dropbutton-wrapper')) {
            this.syncDropbuttonActions(newParent, el, formId);
            return;
          }

          const formElement = el.dataset.drupalSelector;
          const buttonDrupalDataSelector = el.getAttribute('data-drupal-selector');
          const buttonSelector = newParent.querySelector(`[data-drupal-selector="gin-sticky-${formElement}"]`);

          if (buttonSelector) {
            // Remove old event listener first.
            buttonSelector.removeEventListener('click', this.actionButtonEventListener)

            // Update form id.
            buttonSelector.setAttribute('form', formId);
            buttonSelector.setAttribute('data-gin-sticky-form-selector', buttonDrupalDataSelector);

            // Trigger original button from within the form.
            buttonSelector.addEventListener('click', this.actionButtonEventListener);
          }
        });
      }
    },

    syncDropbuttonActions: function (newParent, dropbuttonWrapper, formId) {
      // Find the inner element with data-drupal-selector (the <ul>).
      const innerList = dropbuttonWrapper.querySelector('[data-drupal-selector]');
      if (!innerList) {
        return;
      }

      const formElement = innerList.dataset.drupalSelector;
      const stickyList = newParent.querySelector(`[data-drupal-selector="gin-sticky-${formElement}"]`);
      if (!stickyList) {
        return;
      }

      // Match each sticky submit button to its real counterpart by DOM order.
      const realSubmits = dropbuttonWrapper.querySelectorAll('.dropbutton__item:not(.dropbutton-toggle) input[type="submit"]');
      const stickySubmits = stickyList.querySelectorAll('.dropbutton__item:not(.dropbutton-toggle) input[type="submit"]');

      stickySubmits.forEach((stickyBtn, i) => {
        const realBtn = realSubmits[i];
        if (!realBtn) {
          return;
        }
        stickyBtn.setAttribute('form', formId);
        stickyBtn.addEventListener('click', (e) => {
          e.preventDefault();
          // Additionally trigger mouse down event in case of AJAX.
          once.filter('drupal-ajax', realBtn).length && realBtn.dispatchEvent(new Event('mousedown'));
          realBtn.click();
        });
      });
    },

    actionButtonEventListener: function (e) {
      const stickyButton = e.currentTarget;
      const buttonDrupalDataSelector = stickyButton.getAttribute('data-gin-sticky-form-selector');
      const formId = stickyButton.getAttribute('form');
      const button = document.querySelector(`#${formId} .gin-sticky-form-actions [data-drupal-selector="${buttonDrupalDataSelector}"]`);
      if (button === null) {
        return;
      }
      e.preventDefault();
      // Additionally trigger mouse down event in case of AJAX.
      once.filter('drupal-ajax', button).length && button.dispatchEvent(new Event('mousedown'));
      button.click();
    },

    moveFocus: function (newParent, form) {
      once('ginMoveFocusToStickyBar', '[gin-move-focus-to-sticky-bar]', form).forEach(el => el.addEventListener('focus', e => {
        e.preventDefault();
        const focusableElements = ['button, input, select, textarea, .action-link'];

        // Moves focus to first item.
        newParent.querySelector(focusableElements).focus();

        // Add temporary element to handle moving focus back to end of form.
        const markup = '<a href="#" class="visually-hidden" role="button" gin-move-focus-to-end-of-form></a>';
        let element = document.createElement('div');
        element.style.display = 'contents';
        element.innerHTML = markup;
        element.querySelector('[gin-move-focus-to-end-of-form]').textContent = Drupal.t('Moves focus back to form');
        newParent.appendChild(element);

        document.querySelector('[gin-move-focus-to-end-of-form]').addEventListener('focus', eof => {
          eof.preventDefault();

          // Let's remove ourselves.
          element.remove();

          // Let's try to move focus back to end of form.
          if (e.target.nextElementSibling) {
            e.target.nextElementSibling.focus();
          } else if (e.target.parentNode.nextElementSibling) {
            e.target.parentNode.nextElementSibling.focus();
          }
        });
      }));
    },

    toggleMoreActions: function () {
      const trigger = document.querySelector('.gin-more-actions__trigger');
      const value = trigger.classList.contains('is-active');

      if (value) {
        this.hideMoreActions();
      } else {
        this.showMoreActions();
      }
    },

    showMoreActions: function () {
      const trigger = document.querySelector('.gin-more-actions__trigger');
      if (trigger === null) {
        return;
      }
      trigger.setAttribute('aria-expanded', 'true');
      trigger.classList.add('is-active');
    },

    hideMoreActions: function () {
      const trigger = document.querySelector('.gin-more-actions__trigger');
      if (trigger === null) {
        return;
      }
      trigger.setAttribute('aria-expanded', 'false');
      trigger.classList.remove('is-active');
      document.removeEventListener('click', this.closeMoreActionsOnClickOutside);
    },

    closeMoreActionsOnClickOutside: function (e) {
      const trigger = document.querySelector('.gin-more-actions__trigger');
      if (trigger === null) {
        return;
      }

      if (trigger.getAttribute('aria-expanded') === "false") return;

      if (!e.target.closest('.gin-more-actions')) {
        Drupal.ginStickyFormActions.hideMoreActions();
      }
    },

  };
})(Drupal, once);
