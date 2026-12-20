/* Fondak · applies the saved theme before the page is painted. */
(function () {
  var pref = 'auto';
  try { pref = localStorage.getItem('fondak-theme') || 'auto'; } catch (e) {}
  var dark = pref === 'dark' || (pref === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.dataset.theme = dark ? 'dark' : 'light';
  document.documentElement.dataset.pref = pref;
})();
