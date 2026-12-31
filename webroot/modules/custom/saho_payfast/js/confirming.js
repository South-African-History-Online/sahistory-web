((Drupal, once) => {
  // Looks every five seconds, for ten minutes, whether the payment is there.
  Drupal.behaviors.sahoConfirming = {
    attach(context) {
      once('saho-confirming', '[data-saho-confirming]', context).forEach((link) => {
        let tries = 120;
        const look = async () => {
          try {
            const response = await fetch(link.href, { cache: 'no-store' });
            if (response.redirected) {
              window.location.replace(response.url);
              return;
            }
          } catch {
            // No connection. Try again.
          }
          tries -= 1;
          if (tries > 0) {
            setTimeout(look, 5000);
          }
        };
        setTimeout(look, 3000);
      });
    },
  };
})(Drupal, once);
