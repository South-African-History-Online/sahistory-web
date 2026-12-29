/**
 * @file
 * Shares a link without the share dialog.
 *
 * Handles links with data-share-link, and the Share buttons on pages that do
 * not load the dialog (saho_tools/sharing). Uses the share menu of the device,
 * or copies the link where there is none.
 */
((Drupal) => {
  const notify = (message) => {
    document.querySelector('.saho-share-status')?.remove();
    const status = document.createElement('div');
    status.className = 'saho-share-status';
    status.setAttribute('role', 'status');
    document.body.appendChild(status);
    // Screen readers announce a change of the region, not its first content.
    setTimeout(() => {
      status.textContent = message;
    }, 100);
    setTimeout(() => status.remove(), 4000);
  };

  const copy = async (url) => {
    try {
      await navigator.clipboard.writeText(url);
      notify(Drupal.t('Link copied'));
    } catch (_err) {
      window.prompt(Drupal.t('Copy this link'), url);
    }
  };

  document.addEventListener('click', async (event) => {
    const trigger = event.target.closest('[data-share-link], [data-sharing-trigger]');
    if (!trigger || (trigger.matches('[data-sharing-trigger]') && Drupal.sahoSharing)) {
      return;
    }
    if (event.ctrlKey || event.metaKey || event.shiftKey) {
      return;
    }
    event.preventDefault();
    const url = trigger.href || window.location.href;
    if (!navigator.share) {
      await copy(url);
      return;
    }
    try {
      await navigator.share({ title: document.title, url });
    } catch (err) {
      if (err.name !== 'AbortError') {
        await copy(url);
      }
    }
  });
})(Drupal);
