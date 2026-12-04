(function () {
  const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const sources = JSON.parse(document.currentScript.dataset.scripts);

  window.addEventListener('load', () => {
    requestAnimationFrame(() => {
      requestAnimationFrame(() => {
        if (motion.matches || navigator.connection?.saveData) return;

        for (const source of sources) {
          const script = document.createElement('script');
          script.async = false;
          script.fetchPriority = 'low';
          script.src = source;
          document.head.append(script);
        }
      });
    });
  }, { once: true });
})();
