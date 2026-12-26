/*
 * Snow across the site. Loaded only when it is on. It never catches clicks, and
 * stops for readers who ask for less movement.
 */
/* SPDX-License-Identifier: MIT, Copyright (c) 2026 njsack */
{
  const still = matchMedia('(prefers-reduced-motion: reduce)'),
    dark = matchMedia('(prefers-color-scheme: dark)');
  const c = document.createElement('canvas'),
    x = c.getContext('2d');
  c.id = 'snow';
  c.setAttribute('aria-hidden', 'true');
  let w = 0,
    h = 0,
    flakes = [],
    raf = 0,
    last = 0;
  const make = y => ({
    x: Math.random() * w,
    y: y ?? Math.random() * h,
    r: 1 + Math.random() * 2.2,
    s: 18 + Math.random() * 34,
    a: 0.35 + Math.random() * 0.5,
    d: Math.random() * 6.3,
    k: 8 + Math.random() * 16,
  });
  const size = () => {
    const r = Math.min(devicePixelRatio || 1, 2),
      ow = w,
      oh = h;
    w = innerWidth;
    h = innerHeight;
    c.width = w * r;
    c.height = h * r;
    x.scale(r, r);
    x.fillStyle = getComputedStyle(c).color;
    const n = Math.min(120, Math.round((w * h) / 11000));
    for (const f of flakes) {
      f.x *= w / (ow || w);
      f.y *= h / (oh || h);
    }
    flakes.length = Math.min(flakes.length, n);
    while (flakes.length < n) flakes.push(make());
  };
  const step = t => {
    const e = Math.min((t - last) / 1000, 0.05);
    last = t;
    x.clearRect(0, 0, w, h);
    for (const f of flakes) {
      f.y += f.s * e;
      f.d += e;
      const px = f.x + Math.sin(f.d) * f.k;
      if (f.y > h + 4) Object.assign(f, make(-4));
      x.globalAlpha = f.a;
      x.beginPath();
      x.arc(px, f.y, f.r, 0, 6.3);
      x.fill();
    }
    raf = requestAnimationFrame(step);
  };
  const start = () => {
    cancelAnimationFrame(raf);
    if (still.matches) {
      c.remove();
      return;
    }
    document.body.append(c);
    size();
    last = performance.now();
    raf = requestAnimationFrame(step);
  };
  addEventListener('resize', () => c.isConnected && size());
  still.addEventListener('change', start);
  dark.addEventListener('change', () => c.isConnected && size());
  start();
}
