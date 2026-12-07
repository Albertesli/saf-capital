(() => {
  'use strict';
  if (navigator.doNotTrack === '1' || navigator.globalPrivacyControl === true) return;
  const names = new Set(['/', '/market-outlook.html', '/market-outlook-v2.html','/market-outlook-v3.html', '/exclusive.html']);
  const path = value => ['/index.html', '/homepage.html'].includes(value) ? '/' : value;
  const page = path(location.pathname);
  if (!names.has(page) || !window.crypto?.getRandomValues) return;

  const newId = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
  let visitor;
  try {
    visitor = localStorage.getItem('saf_visitor');
    if (!/^[a-f0-9]{32}$/.test(visitor)) {
      visitor = newId();
      localStorage.setItem('saf_visitor', visitor);
    }
  } catch {
    // A persistent visitor count is unavailable when browser storage is blocked.
    return;
  }

  let previous = null;
  if (document.referrer) {
    const ref = new URL(document.referrer);
    if (ref.origin === location.origin && names.has(path(ref.pathname))) previous = path(ref.pathname);
  }
  const query = new URLSearchParams(location.search);
  const utm = {};
  for (const key of ['source', 'medium', 'campaign', 'term', 'content']) {
    utm[key] = (query.get('utm_' + key) || '').slice(0, 128);
  }
  const send = (kind = "view") => {
    fetch('/hq/collect.php', {
      method: 'POST', credentials: 'omit', referrerPolicy: 'origin',
      headers: {'Content-Type': 'application/json'},
      keepalive: true, body: JSON.stringify({kind, event: newId(), visitor, page, previous, utm})
    }).catch(() => {});
  };
  if (document.prerendering) document.addEventListener('prerenderingchange', () => send(), {once: true});
  else send();
  if(['/market-outlook.html','/market-outlook-v2.html','/market-outlook-v3.html'].includes(page)){
    document.addEventListener('click', event => {
      if(event.target instanceof Element && event.target.closest('a[data-checkout]'))send('checkout');
    }, true);
  }
})();
