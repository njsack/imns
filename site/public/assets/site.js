/*
 * Reader-side behavior: collapsing boxes, quick reply, code colors, previews.
 */
/* SPDX-License-Identifier: MIT, Copyright (c) 2026 njsack */
{
  const all = (s, f) => document.querySelectorAll(s).forEach(f),
    $ = i => document.getElementById(i);
  let shut = [];
  try {
    shut = JSON.parse(localStorage.getItem('imns-shut')) || [];
  } catch {}
  const cp = !!document.querySelector('.cp');
  all('.box>.cat', c => {
    const box = c.parentNode;
    if (
      box.tagName == 'FORM' ||
      (cp && (box.matches('article,.inpoll') || box.closest('aside')))
    )
      return;
    const b = document.createElement('button');
    b.className = 'min';
    b.type = 'button';
    const name = c.textContent.trim(),
      id = box.id;
    const set = o => {
      b.textContent = o ? '\u2212' : '+';
      b.setAttribute('aria-expanded', o);
      b.setAttribute('aria-label', (o ? 'Collapse ' : 'Expand ') + name);
      [...box.children].forEach(x => {
        if (x != c) x.hidden = !o;
      });
    };
    b.onclick = () => {
      const o = b.textContent == '+';
      set(o);
      if (id && !id.startsWith('post')) {
        shut = shut.filter(x => x != id);
        if (!o) shut.push(id);
        try {
          localStorage.setItem('imns-shut', JSON.stringify(shut));
        } catch {}
      }
    };
    c.append(b);
    set(!shut.includes(id) || location.hash == '#' + id);
  });
  // Menu bar on phones: fade the side that has more links, and start with the
  // current page in view
  all('.menu>.ml', m => {
    const fade = () => {
      const x = m.scrollLeft,
        end = m.scrollWidth - m.clientWidth;
      m.classList.toggle('l', x > 4);
      m.classList.toggle('r', end - x > 4);
    };
    m.onscroll = fade;
    new ResizeObserver(fade).observe(m);
    const c = m.querySelector('[aria-current]');
    if (c)
      m.scrollLeft =
        c.offsetLeft - m.offsetLeft - (m.clientWidth - c.offsetWidth) / 2;
    fade();
  });
  // Colors the code blocks and gives each one a Copy button
  const colors = root =>
    root.querySelectorAll('pre code[class^=language-]').forEach(c => {
      if (
        window.hljs &&
        c.className != 'language-plaintext' &&
        !c.dataset.highlighted
      )
        hljs.highlightElement(c);
      const w = c.closest('.codew');
      if (!w || w.querySelector('.copy')) return;
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'copy';
      b.textContent = 'Copy';
      b.onclick = () => copy(c.textContent, b);
      w.append(b);
    });
  // Copies text and says so on the button. Without HTTPS the browser needs the
  // older way
  function copy(t, b) {
    const old = b.textContent,
      done = m => {
        b.textContent = m;
        setTimeout(() => (b.textContent = old), 1500);
      };
    if (navigator.clipboard)
      navigator.clipboard.writeText(t).then(
        () => done('Copied'),
        () => done('Copy failed'),
      );
    else {
      const a = document.createElement('textarea');
      a.value = t;
      document.body.append(a);
      a.select();
      done(document.execCommand('copy') ? 'Copied' : 'Copy failed');
      a.remove();
    }
  }
  window.imns = { colors, copy };
  colors(document);
  all('[data-pv]', b => {
    const r = b.closest('tr').nextElementSibling;
    b.onclick = () => {
      r.hidden = !r.hidden;
      b.setAttribute('aria-expanded', !r.hidden);
    };
  });
  // Hosted captchas: match the page's light or dark mode, then load the
  // provider's script
  all('.captcha[data-src]', c => {
    const t = document.documentElement.dataset.theme,
      dark = t
        ? t == 'dark'
        : matchMedia('(prefers-color-scheme: dark)').matches;
    c.firstElementChild.dataset.theme = dark ? 'dark' : 'light';
    const s = document.createElement('script');
    s.src = c.dataset.src;
    s.async = true;
    document.head.append(s);
  });
  all('[data-newcap]', b => {
    const fresh = () => {
      const i = b.parentNode.querySelector('img');
      i.src = i.src.replace(/\?.*/, '') + '?r=' + Math.random();
      $('cap').value = '';
    };
    b.onclick = () => {
      fresh();
      $('cap').focus();
    };
    // Back can show a page the browser kept, but its letters no longer count
    addEventListener('pageshow', e => e.persisted && fresh());
  });
  // Notice: the server leaves it out while the cookie matches the current
  // message
  all('[data-notice]', b => {
    b.hidden = false;
    b.onclick = () => {
      document.cookie =
        `imns_notice=${b.dataset.notice};path=${document.body.dataset.base}/;` +
        'max-age=31536000;samesite=lax' +
        (location.protocol == 'https:' ? ';secure' : '');
      const n = $('notice');
      n.classList.add('out');
      b.disabled = true;
      setTimeout(
        () => n.remove(),
        matchMedia('(prefers-reduced-motion:reduce)').matches ? 0 : 400,
      );
    };
  });
  const m = $('msg');
  if (m) {
    all('[data-quote]', b =>
      b.addEventListener('click', e => {
        e.preventDefault();
        m.value +=
          (m.value && !m.value.endsWith('\n') ? '\n' : '') +
          `[quote=${b.dataset.who.replace(/[\[\]]/g, '')}]` +
          `${b.dataset.text}[/quote]\n`;
        later();
        m.focus();
        m.selectionStart = m.value.length;
        $('reply').scrollIntoView({ block: 'center' });
      }),
    );
    $('bar').onclick = e => {
      const b = e.target.closest('[data-t]');
      if (!b) return;
      const t = b.dataset.t,
        s = m.selectionStart,
        x = m.value.slice(s, m.selectionEnd);
      let o = `[${t}]`;
      if (t == 'code') o = `[code=${$('clang').value}]\n`;
      if (t == 'url') {
        const u = /^https?:\S+$/.test(x) ? x : 'https://';
        o = `[url=${u}]`;
      }
      m.setRangeText(o + x + (t == 'code' ? '\n' : '') + `[/${t}]`);
      m.focus();
      m.selectionStart = m.selectionEnd =
        t == 'url' && !x ? s + o.length - 1 : s + o.length + x.length;
      later();
    };
    // Preview: made by the server with the same code that shows the posted
    // comment. It follows along while open.
    const pv = $('pv'),
      pb = $('pvb'),
      f = $('reply');
    let wait,
      turn = 0;
    const show = async () => {
      const n = ++turn;
      if (!m.value.trim()) {
        pv.textContent = 'Write something and it will show up here.';
        return;
      }
      let j;
      try {
        const d = new FormData();
        d.append('post', f.elements.post.value);
        d.append('body', m.value);
        j = await (
          await fetch(document.body.dataset.base + '/comment/preview', {
            method: 'POST',
            body: d,
            headers: {
              'X-CSRF': document.body.dataset.csrf,
              Accept: 'application/json',
            },
          })
        ).json();
      } catch {
        j = { error: 'The preview could not load. Try again.' };
      }
      if (n != turn || pv.hidden) return;
      if (j.error) {
        pv.textContent = j.error;
        return;
      }
      pv.innerHTML = j.html;
      if (pv.querySelector('pre') && !window.hljs)
        await new Promise(r => {
          const s = document.createElement('script');
          s.src = pb.dataset.hl;
          s.onload = s.onerror = r;
          document.head.append(s);
        });
      colors(pv);
    };
    const later = () => {
      clearTimeout(wait);
      if (!pv.hidden) wait = setTimeout(show, 600);
    };
    pb.hidden = false;
    pb.onclick = () => {
      pv.hidden = !pv.hidden;
      pb.textContent = pv.hidden ? 'Preview' : 'Hide preview';
      pb.setAttribute('aria-expanded', !pv.hidden);
      if (!pv.hidden) show();
    };
    m.addEventListener('input', later);
  }
}
