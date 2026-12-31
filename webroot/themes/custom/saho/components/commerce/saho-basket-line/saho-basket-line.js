/**
 * @file
 * Buttons for one fewer and one more. A change sends the form after a pause.
 *
 * While the form is on its way, nothing else in it can be used. After the page
 * has loaded again, the focus is back where it was.
 */
((Drupal, once) => {
  const KEY = 'saho-basket';
  const controls = (form) => [...form.querySelectorAll('a, button, input:not([type="hidden"])')];

  const connect = (form) => {
    const update = form.querySelector('[data-basket-update]');
    const fields = [...form.querySelectorAll('.saho-line__quantity input')];
    let timer;
    const send = () => form.requestSubmit(update);

    fields.forEach((field) => {
      const box = field.closest('.saho-line__quantity');
      const button = (step, sign, label) => {
        const element = document.createElement('button');
        element.type = 'button';
        element.textContent = sign;
        element.setAttribute('aria-label', label);
        element.addEventListener('click', () => {
          element.focus();
          field.value = Math.max(1, Number(field.value) + step);
          fewer.disabled = Number(field.value) <= 1;
          if (element.disabled) {
            field.focus();
          }
          clearTimeout(timer);
          timer = setTimeout(send, 600);
        });
        return element;
      };
      const fewer = button(-1, '\u2212', Drupal.t('One fewer'));
      fewer.disabled = Number(field.value) <= 1;
      box.prepend(fewer);
      box.append(button(1, '+', Drupal.t('One more')));
      box.setAttribute('role', 'group');
      box.setAttribute('aria-label', field.labels[0]?.textContent.trim() ?? '');
      field.addEventListener('change', () => {
        clearTimeout(timer);
        timer = setTimeout(send, 600);
      });
    });

    form.addEventListener('submit', (event) => {
      clearTimeout(timer);
      const { submitter } = event;
      const state = { form: form.id };
      if (submitter?.closest('.saho-line')) {
        if (fields.some((field) => field.value !== field.defaultValue)) {
          // Removing does not save quantities: save them first, then remove.
          event.preventDefault();
          event.stopPropagation();
          sessionStorage.setItem(KEY, JSON.stringify({ ...state, press: submitter.name }));
          setTimeout(send);
          return;
        }
        state.top = true;
      } else if (submitter?.value === update.value) {
        state.focus = controls(form).indexOf(document.activeElement);
      } else if (submitter?.hasAttribute('aria-pressed')) {
        // A choice such as the amount of a gift. The page may get more controls.
        state.name = submitter.name;
      }
      // Keep a removal that waits for this save.
      if (!JSON.parse(sessionStorage.getItem(KEY))?.press) {
        sessionStorage.setItem(KEY, JSON.stringify(state));
      }
      // Later, because the browser still has to read the fields.
      setTimeout(() => {
        form.inert = true;
      });
    });
    window.addEventListener('pageshow', () => {
      form.inert = false;
    });
  };

  const restore = () => {
    const state = JSON.parse(sessionStorage.getItem(KEY));
    sessionStorage.removeItem(KEY);
    if (!state) {
      return;
    }
    const form = document.getElementById(state.form);
    if (state.press) {
      form?.elements[state.press]?.click();
    } else if (state.top) {
      document.getElementById('main-content')?.focus();
    } else if (state.name) {
      form?.elements[state.name]?.focus();
    } else if (form && state.focus >= 0) {
      controls(form)[state.focus]?.focus();
    }
  };

  Drupal.behaviors.sahoBasketLine = {
    attach(context) {
      const lines = once('saho-line', '.saho-line', context);
      new Set(lines.map((line) => line.closest('form'))).forEach((form) => {
        if (form?.querySelector('[data-basket-update]')) {
          connect(form);
        }
      });
      if (lines.length) {
        restore();
      }
    },
  };
})(Drupal, once);
