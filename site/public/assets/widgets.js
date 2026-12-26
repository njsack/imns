/* Sealed-off widget frames report their height so they never scroll. */
/* SPDX-License-Identifier: MIT, Copyright (c) 2026 njsack */
addEventListener('message', e => {
  const h = e.data && e.data.imnsHeight;
  if (typeof h != 'number' || !(h >= 0)) return;
  document.querySelectorAll('iframe.wf').forEach(f => {
    if (f.contentWindow === e.source)
      f.style.height = Math.min(1200, Math.max(20, h)) + 'px';
  });
});
