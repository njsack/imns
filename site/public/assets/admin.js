/* Control panel helpers */
/* SPDX-License-Identifier: MIT, Copyright (c) 2026 njsack */
{
  const all = (s, f) => document.querySelectorAll(s).forEach(f);
  all('[data-sure]', b =>
    b.addEventListener('click', e => {
      if (!confirm(b.dataset.sure)) e.preventDefault();
      else b.form.noValidate = true;
    }),
  );
  all(
    '[data-copy]',
    b =>
      (b.onclick = () =>
        imns.copy(new URL(b.dataset.copy, location.href).href, b)),
  );
  all(
    '[data-copytext]',
    b =>
      (b.onclick = () =>
        imns.copy(document.getElementById(b.dataset.copytext).textContent, b)),
  );
  all('[data-qr]', d => {
    const q = qrcode(0, 'M');
    q.addData(d.dataset.qr);
    q.make();
    d.innerHTML = q.createSvgTag({ cellSize: 4, margin: 12, scalable: true });
  });
  all(
    '[data-all]',
    b =>
      (b.onchange = () =>
        b.form
          .querySelectorAll('[name="id[]"]')
          .forEach(x => (x.checked = b.checked))),
  );
  all(
    '[data-addopt]',
    b =>
      (b.onclick = () => {
        const d = document.createElement('div');
        d.innerHTML =
          '<input name="opt[]" maxlength="120" aria-label="New option" ' +
          'placeholder="New option">';
        document.getElementById('f_opts').append(d);
        d.firstChild.focus();
      }),
  );
  const a = document.getElementById('f_avatar');
  if (a)
    a.onchange = () => {
      if (a.files.length)
        document.querySelector('[name=avatar_type][value=upload]').checked =
          true;
    };
  /* Menu bar editor: reorder rows and show the result above them. */
  const me = document.getElementById('menued'),
    bar = document.querySelector('#navpv .ml');
  if (me && bar) {
    const rowsOf = () => [...me.children],
      inp = (r, k) => r.querySelector(`[name$="[${k}]"]`);
    const draw = () => {
      bar.replaceChildren(
        ...rowsOf()
          .filter(r => inp(r, 'label').value.trim() && !inp(r, 'del').checked)
          .sort((a, b) => inp(a, 'pos').value - inp(b, 'pos').value)
          .map(r => {
            const a = document.createElement('a');
            a.textContent = inp(r, 'label').value;
            return a;
          }),
      );
      bar.firstChild?.setAttribute('aria-current', 'page');
      bar.onscroll?.();
      rowsOf().forEach(r => r.classList.toggle('gone', inp(r, 'del').checked));
    };
    draw();
    const number = () =>
      rowsOf().forEach((r, i) => (inp(r, 'pos').value = i + 1));
    me.addEventListener('input', draw);
    me.addEventListener('change', e => {
      if (e.target.name.endsWith('[pos]')) {
        rowsOf()
          .sort((a, b) => inp(a, 'pos').value - inp(b, 'pos').value)
          .forEach(r => me.append(r));
        number();
        draw();
      }
    });
    me.addEventListener('click', e => {
      const b = e.target.closest('[data-mv]');
      if (!b) return;
      const r = b.closest('.mrow');
      if (b.dataset.mv < 0) r.previousElementSibling?.before(r);
      else r.nextElementSibling?.after(r);
      number();
      draw();
      b.focus();
    });
    let n = me.children.length;
    all(
      '[data-addlink]',
      b =>
        (b.onclick = () => {
          const r = me.lastElementChild.cloneNode(true);
          r.classList.remove('gone');
          r.querySelectorAll('p').forEach(x => x.remove());
          r.querySelectorAll('input').forEach(i => {
            i.name = i.name.replace(/\d+/, n);
            i.type == 'checkbox' ? (i.checked = false) : (i.value = '');
          });
          n++;
          me.append(r);
          number();
          inp(r, 'label').placeholder = 'New link';
          inp(r, 'label').focus();
        }),
    );
  }
  all('[name=menu_style]', r =>
    r.addEventListener('change', () => {
      const n = document.getElementById('navpv');
      if (n) n.className = 'menu m-' + r.value;
    }),
  );
  /* Sidebar page: reorder rows. The numbers are what gets saved. */
  const wo = document.getElementById('worder');
  if (wo) {
    const p = r => r.querySelector('[name$="[pos]"]'),
      num = () => [...wo.children].forEach((r, i) => (p(r).value = i + 1));
    wo.addEventListener('click', e => {
      const b = e.target.closest('[data-up],[data-down]');
      if (!b) return;
      const r = b.closest('.wrow');
      if ('up' in b.dataset) r.previousElementSibling?.before(r);
      else r.nextElementSibling?.after(r);
      num();
      b.focus();
    });
    wo.addEventListener('change', e => {
      const r = e.target.closest('.wrow');
      if ('on' in e.target.dataset)
        r.classList.toggle('gone', !e.target.checked);
      else {
        [...wo.children]
          .sort((a, b) => p(a).value - p(b).value)
          .forEach(x => wo.append(x));
        num();
      }
    });
  }
  /*
   * Email page: show only what the chosen way of sending needs, and fill in a
   * provider's settings.
   */
  const mm = document.getElementById('f_mail_mode'),
    pr = document.getElementById('f_smtp_provider');
  if (mm && pr) {
    const el = k => document.getElementById('f_' + k),
      row = k => el(k).closest('.f'),
      keys = ['host', 'port', 'secure', 'user'],
      P = JSON.parse(pr.dataset.presets),
      hint = document.getElementById('phint'),
      pass = el('smtp_pass');
    const was = { p: pr.value, ph: pass.placeholder };
    keys.forEach(k => (was[k] = el('smtp_' + k).value));
    const show = () => {
      ['smtp_provider', 'smtp_pass', ...keys.map(k => 'smtp_' + k)].forEach(
        k => (row(k).hidden = mm.value != 'smtp'),
      );
      row('mail_from').hidden = mm.value == 'off';
    };
    const moved = () =>
      (pass.placeholder =
        el('smtp_host').value == was.host ? was.ph : 'Not set');
    pr.onchange = () => {
      const p = P[pr.value],
        v = pr.value == was.p && was.host ? was : p;
      hint.textContent = p.hint;
      if (v.host) keys.forEach(k => (el('smtp_' + k).value = v[k]));
      moved();
    };
    mm.onchange = show;
    el('smtp_host').oninput = moved;
    show();
  }
  /*
   * Page templates: the text becomes an intro, and the entries belong to a
   * saved Downloads page only.
   */
  const tp = document.getElementById('f_template');
  if (tp) {
    const f = tp.form,
      en = document.getElementById('entries'),
      h = document.getElementById('tplh'),
      l = f.querySelector('label[for=body] b'),
      was = tp.value,
      had = !!en;
    const show = () => {
      const v = tp.value;
      f.dataset.tpl = v;
      l.textContent = v == 'standard' ? 'Page' : 'Intro (optional)';
      if (en) en.hidden = v != 'downloads';
      h.textContent =
        v == 'downloads'
          ? en
            ? 'Your entries are listed above. Name the page anything ' +
              'you like, such as Tools.'
            : 'A list of tools and files. Save the page, and you can ' +
              'add entries here.'
          : v == 'archive'
            ? 'Lists your posts, with fields that let readers filter by date.'
            : 'An ordinary page with your own text.' +
              (en
                ? ' Your entries are kept, but readers no longer see them.'
                : '');
    };
    tp.onchange = show;
    show();
  }
  /*
   * Files are sent in pieces, so the size limit of one upload does not matter.
   * A piece that fails is tried again.
   */
  all('form[data-pieces]', f =>
    f.addEventListener('submit', async e => {
      const file = f.elements.file.files[0];
      if (!file) return;
      e.preventDefault();
      const bar = f.querySelector('.upbar'),
        pr = bar.firstElementChild,
        say = t => (bar.lastElementChild.textContent = t),
        btn = f.querySelector('.act2 .btn'),
        end = t => {
          say(t);
          btn.disabled = false;
          f.elements.file.disabled = false;
          removeEventListener('beforeunload', stay);
        },
        stay = x => x.preventDefault();
      bar.hidden = false;
      pr.value = 0;
      if (!file.size) return say('That file is empty.');
      if (file.size > +f.dataset.max)
        return say(
          'That file is too large. The limit is ' +
            Math.round(f.dataset.max / 1048576) +
            ' MB.',
        );
      btn.disabled = true;
      f.elements.file.disabled = true;
      addEventListener('beforeunload', stay);
      const key = [...crypto.getRandomValues(new Uint8Array(16))]
          .map(x => x.toString(16).padStart(2, '0'))
          .join(''),
        pub = f.querySelector('[name=public]:checked');
      let at = 0,
        bad = 0;
      say('Uploading...');
      while (true) {
        const d = new FormData();
        d.append('piece', file.slice(at, at + +f.dataset.pieces), 'piece');
        for (const [k, v] of Object.entries({
          key,
          at,
          size: file.size,
          name: file.name,
          id: f.elements.id.value,
          public: pub ? pub.value : 0,
        }))
          d.append(k, v);
        let j;
        try {
          const r = await fetch(
            document.body.dataset.base + '/admin/files/upload',
            {
              method: 'POST',
              body: d,
              headers: {
                'X-CSRF': document.body.dataset.csrf,
                Accept: 'application/json',
              },
            },
          );
          j = await r.json();
        } catch {
          j = null;
        }
        if (j && j.go) {
          removeEventListener('beforeunload', stay);
          pr.value = 100;
          say('Done.');
          location.href = j.go;
          return;
        }
        if (j && j.error) return end(j.error);
        if (j && j.have >= 0) {
          at = j.have;
          bad = 0;
          pr.value = (at / file.size) * 100;
          say(Math.round(pr.value) + '%');
          continue;
        }
        if (++bad > 4)
          return end('The connection keeps failing. Try again later.');
        say('Connection lost. Trying again...');
        await new Promise(r => setTimeout(r, 1500 * bad));
      }
    }),
  );
}
