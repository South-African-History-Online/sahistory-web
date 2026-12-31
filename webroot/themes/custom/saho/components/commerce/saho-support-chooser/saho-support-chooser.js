/**
 * @file
 * Says in one sentence what was chosen, and keeps the choices consistent.
 */
((Drupal, once) => {
  Drupal.behaviors.sahoSupportChooser = {
    attach(context) {
      const full = '.saho-support:not(.saho-support--compact)';
      once('saho-support', full, context).forEach((chooser) => {
        chooser.closest('form').noValidate = false;
        const picked = (name) => chooser.querySelector(`[name="${name}"]:checked`);
        const other = chooser.querySelector('[name="other"]');
        const presets = [...chooser.querySelectorAll('[name="amount"]')];
        const summary = chooser.querySelector('[data-support-summary]');
        const first = presets.find((preset) => preset.checked);

        const say = () => {
          const give = picked('give')?.value;
          const pay = give === 'once' ? picked('pay') : chooser.querySelector('[value="payfast"]');
          const amount = other.value ? `R${other.value}` : picked('amount')?.dataset.say;
          const price =
            give === 'yearly' ? picked('tier')?.dataset.say : picked('give')?.dataset.say;
          const what = {
            monthly: () => Drupal.t('@price every month', { '@price': price }),
            yearly: () => Drupal.t('@price every year', { '@price': price }),
            once: () => Drupal.t('@price, once', { '@price': amount }),
          }[give];
          summary.textContent = what
            ? Drupal.t('@what, through @how.', { '@what': what(), '@how': pay.dataset.say })
            : '';
        };

        chooser.addEventListener('input', ({ target }) => {
          if (target.name === 'amount') {
            other.value = '';
          }
          if (target === other) {
            presets.forEach((preset) => {
              preset.checked = !other.value && preset === first;
            });
          }
          // A hidden field with a wrong value would block the form in silence.
          if (target.name === 'give' && target.value !== 'once') {
            other.value = '';
            if (first && !picked('amount')) {
              first.checked = true;
            }
          }
          say();
        });
        say();
      });
    },
  };
})(Drupal, once);
