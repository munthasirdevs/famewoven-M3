(() => {
  // Observe browser navigations without delaying links, submissions or downloads.
  const reset = () => document.body.classList.remove('fw-leaving');
  if (window.navigation) {
    window.navigation.addEventListener('navigate', event => {
      if (event.hashChange || event.downloadRequest !== null || !event.canIntercept || event.signal.aborted) return;
      const next = new URL(event.destination.url);
      if (next.origin !== location.origin || next.pathname === location.pathname && next.search === location.search) return;
      document.body.classList.add('fw-leaving');
      event.signal.addEventListener('abort', reset, {once:true});
      // A file response or rejected navigation can leave this document in place.
      setTimeout(reset, 1200);
    });
    window.navigation.addEventListener('navigateerror', reset);
  }
  window.addEventListener('pageshow', reset);
})();
