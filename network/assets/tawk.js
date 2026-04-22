// Tawk.to live-chat widget loader.
// Shared Aana Solutions property — same ID as the elytz/jobs site.
// To switch properties: update TAWK_ID below.
(function () {
  var TAWK_ID = '6793342c825083258e0a6ed1/1iibg7kep';
  if (!TAWK_ID) return;

  window.Tawk_API = window.Tawk_API || {};
  window.Tawk_LoadStart = new Date();

  var s1 = document.createElement('script');
  var s0 = document.getElementsByTagName('script')[0];
  s1.async = true;
  s1.src = 'https://embed.tawk.to/' + TAWK_ID;
  s1.charset = 'UTF-8';
  s1.setAttribute('crossorigin', '*');
  s0.parentNode.insertBefore(s1, s0);
})();
