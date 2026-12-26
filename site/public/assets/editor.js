/*
 * The post editor. Works on the HTML in #body; the server cleans it again on
 * save.
 */
/* SPDX-License-Identifier: MIT, Copyright (c) 2026 njsack */
{
  const ta = document.getElementById('body'),
    form = document.getElementById('pf'),
    D = JSON.parse(document.getElementById('edata').textContent);
  const esc = s =>
      String(s).replace(/[&<>"]/g, c => '&#' + c.charCodeAt() + ';'),
    mk = h => {
      const d = document.createElement('div');
      d.innerHTML = h;
      return d.firstElementChild;
    };
  const base = document.body.dataset.base,
    csrf = document.body.dataset.csrf;
  const ic = p => `<svg viewBox="0 0 24 24" aria-hidden="true">${p}</svg>`;
  // A toolbar button: command, name and what is on it
  const B = (c, l, h) =>
      `<button type="button" data-c="${c}" title="${l}" aria-label="${l}">` +
      `${h}</button>`,
    G = '<i class="g"></i>',
    opt = (v, t) => `<option value="${v}">${t}</option>`;
  // The toolbar, line by line. G is the gap between two groups
  const bar = [
    '<select data-c="block" aria-label="Paragraph style">' +
      opt('p', 'Paragraph') +
      opt('h3', 'Heading') +
      opt('h4', 'Subheading') +
      '</select>',
    B('bold', 'Bold (Ctrl+B)', '<b>B</b>') +
      B('italic', 'Italic (Ctrl+I)', '<i>I</i>') +
      B('underline', 'Underline (Ctrl+U)', '<u>U</u>') +
      B('strikeThrough', 'Strikethrough', '<s>S</s>') +
      B('icode', 'Inline code (Ctrl+E)', '<code>x</code>') +
      G,
    B(
      'link',
      'Link (Ctrl+K)',
      ic(
        '<path d="M10 14l4-4M8 11l-3 3a3.500 3.500 0 005 5l3-3' +
          'M16 13l3-3a3.500 3.500 0 00-5-5l-3 3"/>',
      ),
    ) +
      B(
        'image',
        'Image',
        ic(
          '<path d="M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 5"/>' +
            '<circle cx="15.500" cy="9" r="1.500"/>',
        ),
      ) +
      B(
        'insertUnorderedList',
        'Bulleted list',
        ic('<path d="M9 6h12M9 12h12M9 18h12M3 6h2M3 12h2M3 18h2"/>'),
      ) +
      B(
        'insertOrderedList',
        'Numbered list',
        ic('<path d="M10 6h11M10 12h11M10 18h11M4 4v5M3 14h3l-3 5h3"/>'),
      ) +
      B(
        'table',
        'Table',
        ic('<path d="M3 5h18v14H3zM3 10h18M3 15h18M9 5v14M15 5v14"/>'),
      ) +
      G,
    B('code', 'Code block', 'Code') + B('quote', 'Quote', 'Quote'),
    '<select data-c="tag" aria-label="Insert BB code">' +
      opt('', 'BB code...') +
      D.tags
        .map((t, i) => opt('t' + i, `${esc(t.label)} [${esc(t.tag)}]`))
        .join('') +
      Object.entries(D.polls)
        .map(([i, q]) => opt('p' + i, 'Poll: ' + esc(q)))
        .join('') +
      '</select>',
    B('hr', 'Divider line', ic('<path d="M3 12h18"/>')) +
      B('more', 'Read more break', 'More') +
      G,
    B('undo', 'Undo', ic('<path d="M8 5L4 9l4 4M4 9h10a5 5 0 010 10h-3"/>')) +
      B(
        'redo',
        'Redo',
        ic('<path d="M16 5l4 4-4 4M20 9H10a5 5 0 000 10h3"/>'),
      ) +
      B('clear', 'Clear formatting', 'Clear') +
      G,
    B('html', 'Edit HTML', 'HTML') + B('preview', 'Preview', 'Preview'),
  ].join('\n');
  const ed = mk(
    '<div class="ed">' +
      '<div class="tb" role="toolbar" aria-label="Formatting">\n' +
      `${bar}</div>\n` +
      '<div class="area post" contenteditable="true" role="textbox" ' +
      'aria-multiline="true" aria-label="Post" spellcheck="true"></div>\n' +
      '<textarea class="src" hidden aria-label="Post HTML" ' +
      'spellcheck="false"></textarea><div class="pvw post" hidden></div>\n' +
      '<div class="edst"><span id="est" role="status"></span>' +
      '<span id="ewc"></span></div></div>',
  );
  ta.hidden = true;
  ta.after(ed);
  const area = ed.querySelector('.area'),
    src = ed.querySelector('.src'),
    pv = ed.querySelector('.pvw'),
    st = ed.querySelector('#est'),
    wc = ed.querySelector('#ewc'),
    btn = c => ed.querySelector(`[data-c="${c}"]`);
  let mode = 'edit',
    saved = null,
    dirty = false;
  document.execCommand('defaultParagraphSeparator', false, 'p');
  try {
    document.execCommand('styleWithCSS', false, false);
  } catch {}

  /* ---- Load and read ---- */
  // Gets blocks ready for editing: code gets its colors and cannot be typed in,
  // and there is always a line to type on at the end
  const dress = () => {
    area.querySelectorAll('pre').forEach(p => {
      p.contentEditable = 'false';
      p.dataset.lang ||= 'plaintext';
      p.dataset.name = D.langs[p.dataset.lang] || 'Plain text';
      if (window.hljs && !p.dataset.hl) {
        const t = p.textContent;
        p.dataset.hl = 1;
        if (p.dataset.lang != 'plaintext' && hljs.getLanguage(p.dataset.lang))
          p.innerHTML = hljs.highlight(t, { language: p.dataset.lang }).value;
      }
    });
    area.querySelectorAll('hr').forEach(h => (h.contentEditable = 'false'));
    const l = area.lastElementChild;
    if (!l || l.matches('pre,hr,figure,table,blockquote'))
      area.append(mk('<p><br></p>'));
  };
  // Puts HTML into the editor
  const load = h => {
    area.innerHTML = h;
    dress();
  };
  // Takes the HTML out again, without what dress() added
  const read = () => {
    if (mode == 'html') return src.value;
    const c = area.cloneNode(true);
    c.querySelectorAll('pre').forEach(p => {
      const n = document.createElement('pre');
      n.dataset.lang = p.dataset.lang;
      n.textContent = p.textContent;
      p.replaceWith(n);
    });
    c.querySelectorAll('[contenteditable]').forEach(x =>
      x.removeAttribute('contenteditable'),
    );
    c.querySelectorAll('.sel').forEach(x => x.classList.remove('sel'));
    c.querySelectorAll('[class=""]').forEach(x => x.removeAttribute('class'));
    while (
      c.lastElementChild?.matches('p') &&
      !c.lastElementChild.textContent.trim() &&
      !c.lastElementChild.querySelector('img')
    )
      c.lastElementChild.remove();
    return c.innerHTML.replace(/\u200b/g, '');
  };
  const count = () => {
    const n = (area.textContent.match(/\S+/g) || []).length;
    wc.textContent = n + (n == 1 ? ' word' : ' words');
  };

  /* ---- Selection ---- */
  // Remembers the selection, because a dialog or button takes it away. back()
  // restores it
  const keep = () => {
    const s = getSelection();
    if (s.rangeCount && area.contains(s.anchorNode))
      saved = s.getRangeAt(0).cloneRange();
  };
  document.addEventListener('selectionchange', () => {
    keep();
    if (mode == 'edit') marks();
  });
  const back = () => {
    area.focus();
    const s = getSelection();
    if (saved && area.contains(saved.startContainer)) {
      s.removeAllRanges();
      s.addRange(saved);
    } else {
      const r = document.createRange();
      r.selectNodeContents(area);
      r.collapse(false);
      s.removeAllRanges();
      s.addRange(r);
    }
  };
  // The nearest element around the cursor that matches, or null
  const up = sel => {
    const n = saved?.startContainer,
      e = n && (n.nodeType == 1 ? n : n.parentElement);
    const f = e?.closest(sel);
    return f && f != area && area.contains(f) ? f : null;
  };
  // Runs one of the browser's own editing commands
  const cmd = (c, v) => {
    back();
    document.execCommand(c, false, v);
    after();
  };
  // Call this after every change
  const after = () => {
    keep();
    dirty = true;
    stash();
    count();
    marks();
  };
  // Shows on the toolbar what is on at the cursor
  const marks = () => {
    if (!saved) return;
    [
      'bold',
      'italic',
      'underline',
      'strikeThrough',
      'insertUnorderedList',
      'insertOrderedList',
    ].forEach(c => {
      let o = false;
      try {
        o = document.queryCommandState(c);
      } catch {}
      btn(c).setAttribute('aria-pressed', o);
    });
    btn('icode').setAttribute('aria-pressed', !!up('code'));
    btn('quote').setAttribute('aria-pressed', !!up('blockquote'));
    btn('block').value = up('h3') ? 'h3' : up('h4') ? 'h4' : 'p';
  };
  /*
   * Put a block after the current top-level block, replacing it when it is
   * empty.
   */
  const block = node => {
    back();
    let t = getSelection().anchorNode;
    while (t && t.parentNode != area && t != area) t = t.parentNode;
    if (!t || t == area) area.append(node);
    else if (
      t.nodeType == 1 &&
      t.matches('p') &&
      !t.textContent.trim() &&
      !t.querySelector('img')
    )
      t.replaceWith(node);
    else t.after(node);
    dress();
    let n = node.nextElementSibling;
    if (!n) {
      n = mk('<p><br></p>');
      node.after(n);
    }
    const r = document.createRange();
    r.selectNodeContents(n);
    r.collapse(true);
    getSelection().removeAllRanges();
    getSelection().addRange(r);
    after();
  };

  /* ---- Dialogs ---- */
  // Opens a dialog and waits. Gives the fields, with the button in _, or null
  // when canceled
  const ask = (title, fields, ok = 'Insert', extra = '') =>
    new Promise(res => {
      const d = mk(
        `<dialog aria-label="${title}"><form method="dialog"><div ` +
          `class="cat">` +
          `${title}</div><div class="a1">${fields}</div><div ` +
          `class="head act2"><button class="btn go" value="ok">` +
          `${ok}</button><button class="btn" value="cancel" ` +
          `formnovalidate>Cancel</button><span class="sp"></span>` +
          `${extra}</div></form></dialog>`,
      );
      document.body.append(d);
      d.onclose = () => {
        const v = d.returnValue,
          o =
            v && v != 'cancel'
              ? Object.fromEntries(new FormData(d.querySelector('form')))
              : null;
        d.remove();
        back();
        res(o && { ...o, _: v });
      };
      d.showModal();
      d.querySelector('textarea,input')?.focus();
      d.dispatchEvent(new Event('ready'));
      d.querySelectorAll('textarea').forEach(
        t =>
          (t.onkeydown = e => {
            if (e.key == 'Tab' && !e.shiftKey) {
              e.preventDefault();
              t.setRangeText('    ', t.selectionStart, t.selectionEnd, 'end');
            }
          }),
      );
      d.querySelectorAll('[data-src]').forEach(
        b =>
          (b.onclick = () => {
            d.querySelector('[name=url]').value = b.dataset.src;
          }),
      );
      const f = d.querySelector('input[type=file]');
      if (f)
        f.onchange = async () => {
          const r = await upload(f.files[0]);
          if (r) d.querySelector('[name=url]').value = r.url;
        };
    });
  let lastLang = 'bash';
  try {
    lastLang = localStorage.getItem('imns-lang') || 'bash';
  } catch {}
  // Dialogs to insert something, or to edit it when it is there already
  const codeBox = async pre => {
    const sel = pre ? '' : String(getSelection());
    const l = pre ? pre.dataset.lang : lastLang;
    const r = await ask(
      pre ? 'Edit code block' : 'Insert code block',
      `<label>Language<select name="lang">${Object.entries(D.langs)
        .map(
          ([k, n]) =>
            `<option value="${k}"${k == l ? ' selected' : ''}>${n}</option>`,
        )
        .join('')}</select></label><label>Code<textarea name="code" ` +
        `spellcheck="false">` +
        `${esc(pre ? pre.textContent : sel)}</textarea></label>`,
      pre ? 'Save' : 'Insert',
      pre ? '<button class="btn red" value="remove">Remove</button>' : '',
    );
    if (!r) return;
    if (r._ == 'remove') {
      pre.remove();
      dress();
      after();
      return;
    }
    const code = r.code.replace(/\r\n/g, '\n').replace(/^\n+|\s+$/g, '');
    if (!code) return;
    lastLang = r.lang;
    try {
      localStorage.setItem('imns-lang', r.lang);
    } catch {}
    const n = document.createElement('pre');
    n.dataset.lang = r.lang;
    n.textContent = code;
    if (pre) {
      pre.replaceWith(n);
      dress();
      after();
    } else {
      if (sel) document.execCommand('delete');
      block(n);
    }
  };
  const linkBox = async () => {
    const a = up('a'),
      sel = String(getSelection());
    const r = await ask(
      a ? 'Edit link' : 'Insert link',
      `<label>Address<input name="url" required value="` +
        esc(a ? a.getAttribute('href') : 'https://') +
        `"></label><label>Text<input name="text" value="` +
        `${esc(a ? a.textContent : sel)}"></label>`,
      'Save',
      a
        ? '<button class="btn red" value="remove" formnovalidate>Remove ' +
            'link</button>'
        : '',
    );
    if (!r) return;
    if (r._ == 'remove') {
      a.replaceWith(...a.childNodes);
      after();
      return;
    }
    let u = r.url.trim();
    if (!/^(https?:|mailto:|\/|#)/i.test(u)) u = 'https://' + u;
    if (a) {
      a.setAttribute('href', u);
      if (r.text != a.textContent) a.textContent = r.text || u;
      after();
    } else if (sel && r.text == sel) cmd('createLink', u);
    else cmd('insertHTML', `<a href="${esc(u)}">${esc(r.text || u)}</a>`);
  };
  // One image in the list to pick from
  const pick = ([src, name]) =>
    `<button type="button" data-src="${esc(src)}" title="${esc(name)}">` +
    `<img src="${esc(src)}" alt="${esc(name)}" loading="lazy"></button>`;
  const imgBox = async im => {
    const f = im?.closest('figure'),
      cap = f?.querySelector('figcaption')?.textContent || '';
    const r = await ask(
      im ? 'Edit image' : 'Insert image',
      `<label>Upload<input type="file" ` +
        `accept="image/jpeg,image/png,image/gif,image/webp"></label>` +
        (D.media.length
          ? '<div class="pick">' + D.media.map(pick).join('') + '</div>'
          : '') +
        `<label>Address<input name="url" required value="` +
        esc(im ? im.getAttribute('src') : '') +
        `"></label><label>Description for screen readers<input name="alt" ` +
        `value="${esc(im?.alt || '')}"></label><label>Caption (optional)` +
        `<input name="cap" value="${esc(cap)}"></label>`,
      im ? 'Save' : 'Insert',
      im
        ? '<button class="btn red" value="remove" ' +
            'formnovalidate>Remove</button>'
        : '',
    );
    if (!r) return;
    const old = f || im;
    if (r._ == 'remove') {
      old.remove();
      dress();
      after();
      return;
    }
    const m = D.media.find(m => m[0] == r.url),
      n = mk(
        `<figure><img src="${esc(r.url)}" alt="${esc(r.alt)}"` +
          (m ? ` width="${m[2]}" height="${m[3]}"` : '') +
          '>' +
          (r.cap ? `<figcaption>${esc(r.cap)}</figcaption>` : '') +
          '</figure>',
      );
    if (old) {
      old.replaceWith(n);
      dress();
      after();
    } else block(n);
  };
  // Sends an image to the server. Gives its address and size, or null
  async function upload(file) {
    if (!file) return null;
    st.textContent = 'Uploading image...';
    const f = new FormData();
    f.append('image', file, file.name || 'pasted.png');
    try {
      const r = await fetch(base + '/admin/upload', {
          method: 'POST',
          body: f,
          headers: { 'X-CSRF': csrf, Accept: 'application/json' },
        }),
        j = await r.json().catch(() => ({
          error:
            'The server refused the upload. It may be over the size limit.',
        }));
      if (j.error) {
        st.textContent = j.error;
        return null;
      }
      st.textContent = 'Image uploaded.';
      D.media.unshift([j.url, file.name || 'pasted image', j.width, j.height]);
      return j;
    } catch {
      st.textContent = 'The upload failed. Check your connection.';
      return null;
    }
  }
  // Uploads images that were dropped or pasted, and puts them in the text
  const drop = async files => {
    for (const f of files)
      if (f.type.startsWith('image/')) {
        const r = await upload(f);
        if (r)
          block(
            mk(
              `<figure><img src="${esc(r.url)}" alt="" ` +
                `width="${r.width}" height="${r.height}"></figure>`,
            ),
          );
      }
  };

  /* ---- Commands ---- */
  // Puts a poll or one of your own BB codes in the text
  const insertTag = async v => {
    if (v[0] == 'p') {
      block(mk(`<p>[poll=${+v.slice(1)}]</p>`));
      return;
    }
    const t = D.tags[+v.slice(1)],
      s = getSelection(),
      r = s.rangeCount ? s.getRangeAt(0) : null,
      d = document.createElement('div');
    if (r && area.contains(r.startContainer)) d.append(r.cloneContents());
    let o = '';
    if (t.opt) {
      const a = await ask(
        esc(t.label),
        '<label>Option (the part after =)<input name="o"></label>',
      );
      if (!a) return;
      o = '=' + a.o.replace(/[\[\]<]/g, '');
    }
    cmd('insertHTML', `[${t.tag}${o}]${d.innerHTML || 'text'}[/${t.tag}]`);
  };
  // Switches between editing, HTML and preview
  const view = async m => {
    if (m == mode) m = 'edit';
    if (m == 'preview') {
      st.textContent = 'Loading preview...';
      try {
        const f = new FormData();
        f.append('body', read());
        const r = await fetch(base + '/admin/preview', {
            method: 'POST',
            body: f,
            headers: { 'X-CSRF': csrf, Accept: 'application/json' },
          }),
          j = await r.json();
        if (j.error) {
          st.textContent = j.error;
          return;
        }
        pv.innerHTML = j.html;
        imns.colors(pv);
        st.textContent = '';
      } catch {
        st.textContent = 'The preview could not load.';
        return;
      }
    }
    const h = read();
    if (m == 'html') {
      src.value = h.replace(
        /(<\/(?:p|h3|h4|pre|ul|ol|blockquote|figure|table)>|<hr[^>]*>)(?=<)/g,
        '$1\n',
      );
    } else if (mode == 'html') {
      load(h);
      count();
    }
    mode = m == 'preview' && mode == 'html' ? 'preview' : m;
    area.hidden = mode != 'edit';
    src.hidden = mode != 'html';
    pv.hidden = mode != 'preview';
    ['html', 'preview'].forEach(c =>
      btn(c).setAttribute('aria-pressed', mode == c),
    );
    ed.querySelectorAll('.tb [data-c]').forEach(b => {
      if (!['html', 'preview'].includes(b.dataset.c))
        b.disabled = mode != 'edit';
    });
  };
  // What each toolbar button does
  const run = async c => {
    switch (c) {
      case 'icode': {
        const e = up('code');
        if (e) {
          e.replaceWith(...e.childNodes);
          after();
        } else {
          back();
          const t = String(getSelection()) || 'code';
          cmd('insertHTML', `<code>${esc(t)}</code>\u200b`);
        }
        break;
      }
      case 'link':
        back();
        linkBox();
        break;
      case 'image':
        imgBox();
        break;
      case 'code':
        back();
        codeBox();
        break;
      case 'quote': {
        const q = up('blockquote');
        if (q) {
          q.replaceWith(...q.childNodes);
          after();
          break;
        }
        back();
        const t = String(getSelection());
        const r = await ask(
          'Insert quote',
          `<label>Who said it (optional)<input name="who" ` +
            `maxlength="60"></label><label>Quote<textarea name="t" ` +
            `required style="height:120px;white-space:pre-wrap">` +
            `${esc(t)}</textarea></label>`,
        );
        if (!r) break;
        if (t) document.execCommand('delete');
        const b = document.createElement('blockquote');
        if (r.who) b.dataset.cite = r.who;
        b.innerHTML = r.t
          .trim()
          .split(/\n+/)
          .map(x => `<p>${esc(x)}</p>`)
          .join('');
        block(b);
        break;
      }
      case 'table': {
        const r = await ask(
          'Insert table',
          '<label>Columns<input name="c" type="number" min="1" max="10" ' +
            'value="3"></label><label>Rows, not counting the heading<input ' +
            'name="r" type="number" min="1" max="50" value="3"></label>',
        );
        if (r)
          block(
            mk(
              '<table><thead><tr>' +
                '<th>Heading</th>'.repeat(+r.c) +
                '</tr></thead><tbody>' +
                `<tr>${'<td><br></td>'.repeat(+r.c)}</tr>`.repeat(+r.r) +
                '</tbody></table>',
            ),
          );
        break;
      }
      case 'hr':
        block(mk('<hr>'));
        break;
      case 'more':
        area.querySelectorAll('hr.more').forEach(x => x.remove());
        block(mk('<hr class="more">'));
        break;
      case 'clear':
        cmd('removeFormat');
        cmd('formatBlock', 'p');
        break;
      case 'html':
      case 'preview':
        view(c);
        break;
      default:
        cmd(c);
    }
  };
  ed.querySelector('.tb').addEventListener('mousedown', e => {
    if (e.target.closest('button')) e.preventDefault();
  });
  ed.querySelector('.tb').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (b) run(b.dataset.c);
  });
  btn('block').onchange = e => cmd('formatBlock', e.target.value);
  btn('tag').onchange = e => {
    const v = e.target.value;
    e.target.value = '';
    if (v) {
      back();
      insertTag(v);
    }
  };

  /* ---- Typing, pasting, clicking ---- */
  area.addEventListener('input', () => {
    if (!area.firstChild) load('');
    after();
  });
  src.addEventListener('input', () => {
    dirty = true;
    stash();
  });
  area.addEventListener('click', e => {
    const p = e.target.closest('pre'),
      i = e.target.closest('img');
    area.querySelectorAll('.sel').forEach(x => x.classList.remove('sel'));
    if (p) codeBox(p);
    else if (i) imgBox(i);
    else {
      const h = e.target.closest('hr');
      if (h) h.classList.add('sel');
    }
    if (e.target.closest('a')) e.preventDefault();
  });
  area.addEventListener('keydown', e => {
    const s = area.querySelector('.sel');
    if (s && (e.key == 'Delete' || e.key == 'Backspace')) {
      e.preventDefault();
      s.remove();
      after();
      return;
    }
    if ((e.ctrlKey || e.metaKey) && !e.altKey) {
      const k = { k: 'link', e: 'icode' }[e.key.toLowerCase()];
      if (k) {
        e.preventDefault();
        run(k);
      }
    }
    if (e.key == 'Enter' && !e.shiftKey) {
      const q = up('blockquote');
      if (q && !up('p')?.textContent.trim()) {
        e.preventDefault();
        const old = up('p'),
          n = mk('<p><br></p>');
        q.after(n);
        old?.remove();
        const r = document.createRange();
        r.setStart(n, 0);
        getSelection().removeAllRanges();
        getSelection().addRange(r);
        after();
      }
    }
  });
  // Cleans up pasted HTML, for example from Word. The server cleans it again
  const tidy = h => {
    const d = new DOMParser().parseFromString(h, 'text/html'),
      ok = (
        'P BR H3 H4 STRONG EM U S CODE KBD SUB SUP PRE UL OL LI ' +
        'BLOCKQUOTE A IMG FIGURE FIGCAPTION TABLE THEAD TBODY TR TH TD HR'
      ).split(' '),
      map = {
        B: 'strong',
        I: 'em',
        H1: 'h3',
        H2: 'h3',
        H5: 'h4',
        H6: 'h4',
        DEL: 's',
        STRIKE: 's',
      };
    d.querySelectorAll(
      'script,style,meta,link,title,iframe,svg,button,input',
    ).forEach(x => x.remove());
    d.querySelectorAll('pre').forEach(p => {
      const l = (
        p.className +
        ' ' +
        (p.querySelector('code')?.className || '')
      ).match(/lang(?:uage)?-([\w+#-]+)/);
      const n = d.createElement('pre');
      n.setAttribute('data-lang', l && D.langs[l[1]] ? l[1] : 'plaintext');
      n.textContent = p.textContent.replace(/\n$/, '');
      p.replaceWith(n);
    });
    [...d.body.querySelectorAll('*')].forEach(x => {
      const bold =
        x.tagName == 'B' &&
        /font-weight:\s*(normal|400)/.test(x.getAttribute('style') || '');
      let n = map[x.tagName];
      if (n && !bold) {
        const y = d.createElement(n);
        y.append(...x.childNodes);
        x.replaceWith(y);
        x = y;
      } else if (bold || !ok.includes(x.tagName)) {
        x.replaceWith(...x.childNodes);
        return;
      }
      [...x.attributes].forEach(a => {
        if (
          ![
            'href',
            'src',
            'alt',
            'data-lang',
            'data-cite',
            'colspan',
            'rowspan',
          ].includes(a.name) ||
          /^\s*(javascript|data):/i.test(a.value)
        )
          x.removeAttribute(a.name);
      });
    });
    return d.body.innerHTML;
  };
  area.addEventListener('paste', e => {
    const c = e.clipboardData,
      f = [...c.files].filter(x => x.type.startsWith('image/')),
      h = c.getData('text/html');
    if (f.length && !h.replace(/<[^>]+>/g, '').trim()) {
      e.preventDefault();
      drop(f);
      return;
    }
    e.preventDefault();
    if (h && !up('blockquote'))
      document.execCommand('insertHTML', false, tidy(h));
    else {
      const t = c.getData('text/plain').replace(/\r/g, '');
      if (t.includes('\n'))
        document.execCommand(
          'insertHTML',
          false,
          t
            .trim()
            .split(/\n{2,}/)
            .map(p => `<p>${esc(p).replace(/\n/g, '<br>')}</p>`)
            .join(''),
        );
      else document.execCommand('insertText', false, t);
    }
    dress();
    after();
  });
  area.addEventListener('dragover', e => {
    if ([...e.dataTransfer.types].includes('Files')) e.preventDefault();
  });
  area.addEventListener('drop', e => {
    if (e.dataTransfer.files.length) {
      e.preventDefault();
      const r = document.caretRangeFromPoint?.(e.clientX, e.clientY);
      if (r) saved = r;
      drop([...e.dataTransfer.files]);
    }
  });

  /* ---- Unsaved work is kept in this browser until the server has it ---- */
  const key = 'imns-' + form.dataset.key,
    ls = f => {
      try {
        return f(localStorage);
      } catch {
        return null;
      }
    };
  let timer;
  const title = document.getElementById('f_title');
  // Backs up the text in this browser, shortly after the last change
  const stash = () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      ls(s =>
        s.setItem(
          key,
          JSON.stringify({ t: Date.now(), title: title.value, body: read() }),
        ),
      );
      st.textContent = 'Unsaved changes are backed up in this browser.';
    }, 800);
  };
  if ('clear' in form.dataset)
    ls(s => {
      s.removeItem(key);
      s.removeItem('imns-post-new');
      s.removeItem('imns-page-new');
    });
  load(ta.value);
  count();
  const old = ls(s => JSON.parse(s.getItem(key)));
  if (old && (old.body != read() || old.title != title.value)) {
    const m = mk(
        `<div class="a2 s"><b>Unsaved work from ` +
          `${esc(new Date(old.t).toLocaleString())} was found.</b> ` +
          `<button type="button" class="btn">Restore it</button> <button ` +
          `type="button" class="btn">Discard</button></div>`,
      ),
      [y, n] = m.querySelectorAll('button');
    form.querySelector('.cat').after(m);
    y.onclick = () => {
      title.value = old.title;
      load(old.body);
      dirty = true;
      count();
      m.remove();
    };
    n.onclick = () => {
      ls(s => s.removeItem(key));
      m.remove();
    };
  }
  title.addEventListener('input', () => {
    dirty = true;
    stash();
  });
  title.addEventListener('keydown', e => {
    if (e.key == 'Enter') {
      e.preventDefault();
      area.focus();
    }
  });
  form.addEventListener('change', () => (dirty = true));
  form.addEventListener('submit', () => {
    ta.value = read();
    dirty = false;
    clearTimeout(timer);
  });
  addEventListener('beforeunload', e => {
    if (dirty) e.preventDefault();
  });
}
