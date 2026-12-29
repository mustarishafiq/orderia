(() => {
'use strict';
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
const ms = document.documentElement.lang === 'ms', MS = {
  'Copied': 'Dah disalin', 'Copy this link:': 'Salin pautan ni:', 'This photo cannot be read. Choose another one.': 'Gambar ni tak boleh dibaca. Pilih yang lain.',
  ':n orders ticked': ':n order ditanda', '1 order ticked': '1 order ditanda', 'All :n orders chosen': 'Semua :n order dipilih', 'Choose products first.': 'Pilih produk dulu.',
};
const T = (s, v = {}) => (ms && MS[s] || s).replace(/:(\w+)/g, (m, k) => v[k] ?? m);
const rm = sen => (sen < 0 ? '-RM' : 'RM') + (Math.abs(sen) / 100).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const sen = v => Math.round((parseFloat(v) || 0) * 100);

/* ---------- panel dan menu ---------- */
const open = id => { const d = document.getElementById(id); if (d?.showModal && !d.open) d.showModal(); return d; };
const menu = on => { document.body.classList.toggle('buka', on); $$('[data-menu][aria-controls]').forEach(b => b.setAttribute('aria-expanded', on)); if (on) $('#menu a').focus(); };
document.addEventListener('click', async e => {
  const at = s => e.target.closest(s); let b;
  if ((b = at('[data-buka]'))) { b.closest('dialog')?.close(); open(b.dataset.buka); }
  if (at('[data-tutup]')) at('dialog').close();
  if (e.target.matches('dialog.panel')) { const r = e.target.getBoundingClientRect(); if (e.clientY < r.top || e.clientY > r.bottom || e.clientX < r.left || e.clientX > r.right) e.target.close(); }
  if (at('[data-menu]')) menu(!document.body.classList.contains('buka'));
  if (at('[data-buang]')) at('.mesej').remove();
  if (at('[data-cetak]')) print();
  if ((b = at('[data-tunjuk]'))) { const i = document.getElementById(b.dataset.tunjuk), on = i.type === 'password'; i.type = on ? 'text' : 'password'; b.setAttribute('aria-pressed', on); }
  if ((b = at('[data-buka-tapis]'))) b.setAttribute('aria-expanded', b.closest('.tapis').classList.toggle('buka-t'));
  if ((b = at('[data-pilih-graf]'))) { const k = b.dataset.pilihGraf, box = b.closest('[data-graf]'); $$('[data-pilih-graf]', box).forEach(x => x.setAttribute('aria-pressed', x === b)); $$('[data-graf-isi]', box).forEach(x => x.hidden = x.dataset.grafIsi !== k); }
  if ((b = at('[data-sebab]'))) {
    const p = $('#p-sebab'), d = b.dataset, f = $('form', p); $('[data-teks]', p).textContent = d.sebab; ['siapa', 'apa', 'alamat'].forEach(k => $(`[data-${k}]`, p).textContent = d[k]);
    f.action = d.lagi; $('[data-lagi]', f).hidden = !d.lagi; open('p-sebab');
  }
  if ((b = at('[data-laras]'))) stock(b.dataset.laras, b.dataset);
  if ((b = at('[data-salin]'))) { const t = $('span', b), old = t.textContent; try { await navigator.clipboard.writeText(b.dataset.salin); t.textContent = T('Copied'); } catch { prompt(T('Copy this link:'), b.dataset.salin); } setTimeout(() => t.textContent = old, 2000); }
});
addEventListener('keydown', e => e.key === 'Escape' && document.body.classList.contains('buka') && menu(false));
function stock(kind, d) {
  const p = $('#p-laras'), f = $('form', p); f.action = f.dataset.url.replace('__', d.id); f.dataset.id = d.id; f.dataset.nama = d.nama; f.dataset.ada = d.ada;
  $('p [data-nama]', p).textContent = d.nama; $('p [data-ada]', p).textContent = d.ada; $(`[value=${kind}]`, f).checked = true; f.qty.value = d.qty || ''; open('p-laras'); f.qty.focus();
}

/* Kalau borang dalam panel ditolak, buka semula panel itu bersama mesejnya. */
const KEY = 'panel-akhir', bad = $('.mesej.salah'), last = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY);
const fromHash = () => /^#p-[\w-]+$/.test(location.hash) && open(location.hash.slice(1));
addEventListener('hashchange', fromHash);
if (bad && last?.path === location.pathname && document.getElementById(last.id)) {
  last.stok ? stock(last.stok.kind, last.stok) : open(last.id);
  $('.panel-atas', document.getElementById(last.id)).after(bad);
} else fromHash();
document.addEventListener('submit', e => {
  const f = e.target, d = f.closest('dialog');
  if (d && f.method === 'get') sessionStorage.setItem(KEY, JSON.stringify({ id: d.id, path: location.pathname }));
  if (f.method !== 'post' || e.submitter?.formTarget === '_blank') return;
  if (f.dataset.sent) return e.preventDefault();
  if (d) sessionStorage.setItem(KEY, JSON.stringify({ id: d.id, path: location.pathname, stok: d.id === 'p-laras' ? { ...f.dataset, qty: f.qty.value, kind: f.kind.value } : null }));
  f.dataset.sent = 1;
});
addEventListener('pageshow', e => e.persisted && $$('form[data-sent]').forEach(f => delete f.dataset.sent));
$$('.tabs [aria-current], .cip [aria-current], .hutang [aria-current]').forEach(t => { const b = t.parentNode; b.scrollLeft = t.offsetLeft - (b.clientWidth - t.offsetWidth) / 2; });
document.addEventListener('change', e => e.target.matches('[data-hantar]') && e.target.form.requestSubmit());

/* ---------- gambar: kecilkan dalam telefon dulu supaya muat naik laju ---------- */
document.addEventListener('change', async e => {
  const i = e.target; if (!i.matches('[data-foto]') || !i.files[0]) return;
  const box = i.closest('.foto');
  try {
    const bmp = await createImageBitmap(i.files[0], { imageOrientation: 'from-image' }), r = Math.min(1, 1280 / Math.max(bmp.width, bmp.height)), c = el('canvas');
    c.width = Math.round(bmp.width * r); c.height = Math.round(bmp.height * r); c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
    const blob = await new Promise(ok => c.toBlob(ok, i.files[0].type === 'image/jpeg' ? 'image/jpeg' : 'image/webp', .85));
    if (blob && (r < 1 || blob.size < i.files[0].size)) { const t = new DataTransfer(); t.items.add(new File([blob], 'gambar.' + blob.type.split('/')[1], { type: blob.type })); i.files = t.files; }
    const old = $('[data-lihat]', box), im = el('img', old.className); im.alt = ''; im.dataset.lihat = ''; im.style.cssText = '--s: 72px'; im.src = URL.createObjectURL(i.files[0]); old.replaceWith(im);
  } catch { i.value = ''; $('small', box).textContent = T('This photo cannot be read. Choose another one.'); }
});

/* ---------- tanda banyak order ---------- */
const bulk = $('[data-pukal]');
if (bulk && $('.pukal', bulk)) {
  const all = $('[data-semua]', bulk), rows = $$('[name="ids[]"]', bulk), take = $('[data-ambil]', bulk), total = +bulk.dataset.jumlah;
  const sync = () => {
    const n = rows.filter(r => r.checked).length, every = bulk.elements.all.value === '1';
    if (n < rows.length) bulk.elements.all.value = '';
    const w = n === rows.length && every;
    all.checked = n === rows.length; all.indeterminate = n > 0 && n < rows.length;
    $('.pukal', bulk).classList.toggle('ada', n > 0);
    $('[data-tiada]', bulk).hidden = n > 0; const t = $('[data-ada]', bulk); t.hidden = !n;
    t.textContent = w ? T('All :n orders chosen', { n: total.toLocaleString('en') }) : n === 1 ? T('1 order ticked') : T(':n orders ticked', { n });
    const jum = $('[data-jum]', bulk); if (jum) { jum.hidden = !n || w; jum.textContent = rm(rows.reduce((t, r) => t + (r.checked ? +r.dataset.rm : 0), 0)); }
    if (take) take.hidden = n < rows.length || w;
    $$('[data-perlu]', bulk).forEach(b => b.disabled = !n);
  };
  all.addEventListener('change', () => { rows.forEach(r => r.checked = all.checked); sync(); });
  rows.forEach(r => r.addEventListener('change', sync));
  take?.addEventListener('click', () => { bulk.elements.all.value = '1'; sync(); });
  addEventListener('pageshow', sync); sync();
}

/* ---------- order manual ---------- */
const man = $('[data-manual]');
if (man) {
  const items = $$('[data-produk]', man), cart = $('[data-troli]', man);
  let touched = $('.mesej.salah') !== null;
  const sum = () => {
    let sub = 0; cart.replaceChildren();
    items.forEach(p => { const n = Math.max(0, parseInt($('.bil input', p).value) || 0); if (!n) return; const v = n * p.dataset.harga; sub += v; const d = el('div', 'du'); d.append(el('span', '', `${n} x ${p.dataset.nama}`), el('span', '', rm(v))); cart.append(d); });
    if (!sub && !cart.children.length) cart.append(el('p', 'kelabu', T('Choose products first.')));
    $('[data-sub]', man).textContent = rm(sub); $('[data-total]', man).textContent = rm(sub + sen(man.shipping.value) - sen(man.discount.value));
  };
  man.addEventListener('click', e => { const b = e.target.closest('[data-lebih],[data-kurang]'); if (!b) return; const i = $('input', b.parentNode); i.value = Math.min(9999, Math.max(0, (parseInt(i.value) || 0) + ('lebih' in b.dataset ? 1 : -1))); sum(); });
  man.addEventListener('input', e => { if (e.target === man.shipping) touched = true; sum(); });
  man.addEventListener('change', e => { if (e.target.name === 'courier' && !touched) { man.shipping.value = (e.target.dataset.caj / 100).toFixed(2); sum(); } });
  man.addEventListener('focusin', e => e.target.matches('.bil input') && e.target.select());
  man.addEventListener('keydown', e => e.key === 'Enter' && e.target.matches('input:not([type=radio])') && e.preventDefault());
  $('[data-cari-produk]', man)?.addEventListener('input', e => { const q = e.target.value.trim().toLowerCase(); let n = 0; items.forEach(p => { p.hidden = !p.dataset.kata.includes(q); n += !p.hidden; }); $('[data-tiada-produk]', man).hidden = n > 0; });
  let seen = man.phone.value;
  man.phone.addEventListener('change', async () => {
    if (man.phone.value === seen) return; seen = man.phone.value; const known = $('[data-kenal]', man); known.hidden = true;
    try { const c = await (await fetch(`${man.dataset.cariPelanggan}?phone=${encodeURIComponent(seen)}`, { headers: { Accept: 'application/json' } })).json(); if (!c.name || seen !== man.phone.value) return; ['name', 'email', 'address', 'postcode', 'city', 'state'].forEach(k => { if (!man.elements[k].value && c[k]) man.elements[k].value = c[k]; }); known.hidden = false; } catch { /* borang masih boleh diisi sendiri */ }
  });
  addEventListener('pageshow', sum); sum();
}

/* ---------- pulangan ---------- */
const ret = $('[data-pulang]'), chk = $('[data-semak]');
const put = (i, n) => { i.value = Math.min(+i.max, Math.max(0, n || 0)); };
[ret, chk].forEach(f => f?.addEventListener('click', e => { const b = e.target.closest('[data-langkah]'); if (!b) return; const i = $('input', b.parentNode); put(i, (parseInt(i.value) || 0) + +b.dataset.langkah); i.dispatchEvent(new Event('input', { bubbles: true })); }));
[ret, chk].forEach(f => f?.addEventListener('focusin', e => e.target.matches('.bil input') && e.target.select()));
if (ret) {
  const money = $('[data-duit]', ret); let own = $('.mesej.salah') !== null;
  const worth = () => {
    if (!money || own) return;
    const v = $$('[data-barang]', ret).reduce((t, p) => t + p.dataset.harga * (parseInt($('.bil input', p).value) || 0), 0);
    money.value = (Math.min(+ret.dataset.max, Math.round(v * ret.dataset.kadar)) / 100).toFixed(2);
  };
  ret.addEventListener('input', e => { if (e.target === money) own = true; else worth(); });
  $('[data-semua-barang]', ret).addEventListener('click', () => { $$('.bil input', ret).forEach(i => put(i, +i.max)); worth(); });
  worth();
}
if (chk) {
  // Elok dan rosak berkongsi bilangan yang sama: tambah satu, kurangkan yang satu lagi bila terlebih.
  const line = (r, from) => {
    const [g, d] = $$('.bil input', r), max = +r.dataset.jangka, n = i => parseInt(i.value) || 0;
    if (n(g) + n(d) > max) { const other = from === g ? d : g; put(other, max - n(from || d)); }
    const miss = max - n(g) - n(d), t = $('[data-kurang-n]', r); t.hidden = miss <= 0; t.textContent = t.dataset.kurangN.replace(':n', miss);
  };
  $$('.semak', chk).forEach(r => { r.addEventListener('input', e => line(r, e.target)); line(r); });
}

/* ---------- tempah courier ---------- */
const kur = $('[data-kurier]');
if (kur) {
  const W = JSON.parse($('[data-perkataan]', kur).dataset.perkataan), C = Object.fromEntries($$('template[data-c]', kur).map(t => [t.dataset.c, t]));
  const put = (t, v) => t.replace(/:(\w+)/g, (m, k) => v[k] ?? m), logo = (k, s) => { const i = C[k].content.firstElementChild.cloneNode(true); i.style.setProperty('--s', s + 'px'); return i; };
  // Setiap harga: id servis, courier, sen, nama servis. Yang pertama sentiasa paling murah.
  const rows = $$('[data-baris]', kur).map(r => ({ r, on: $('[data-hantar-ni]', r), i: $('input[name^=service]', r), q: JSON.parse(r.dataset.harga) })).filter(x => x.i);
  const go = $('[data-tempah]', kur), low = $('[data-kurang-baki]', kur), bal = $('[data-baki]', kur), bil = $('[data-bil-k]', kur), one = $('[data-satu]', kur), pan = $('#p-courier'), list = $('[data-senarai-k]', pan), find = $('[data-cari-k]', pan);
  const now = x => x.q.find(q => q[0] === x.i.value), of = (x, k) => x.q.find(q => q[1] === k), want = (x, k) => k === 'low' ? x.q[0] : of(x, k === 'own' ? x.r.dataset.asal : k);
  const use = () => rows.filter(x => x.on.checked);
  const show = () => {
    let sum = 0; const by = {}, on = use();
    rows.forEach(x => {
      const q = now(x), least = x.q[0], b = $('[data-tukar]', x.r), j = $('[data-murah]', x.r), gap = q[2] - least[2];
      x.r.classList.toggle('tak', !x.on.checked); x.i.disabled = b.disabled = j.disabled = !x.on.checked;
      if (b.dataset.k !== q[1]) { $('.tanda', b).replaceWith(logo(q[1], 32)); b.dataset.k = q[1]; }
      $('[data-pk-n]', b).textContent = C[q[1]].dataset.n; $('[data-pk-rm]', b).textContent = rm(q[2]); b.setAttribute('aria-label', `${put(W.one, { n: x.r.dataset.baris })}: ${C[q[1]].dataset.n}, ${rm(q[2])}`);
      j.hidden = !gap; $('.mu', x.r).hidden = !!gap; if (gap) $('span', j).replaceChildren(el('strong', '', put(W.save, { rm: rm(gap) })), ` ${C[least[1]].dataset.n} ${rm(least[2])}`);
    });
    on.forEach(x => { const q = now(x); sum += q[2]; by[q[1]] = (by[q[1]] || 0) + 1; });
    const top = Object.entries(by).sort((a, b) => b[1] - a[1]), box = $('[data-kiraan]', kur); box.replaceChildren();
    top.slice(0, 4).forEach(([k, n]) => { const s = el('span'); s.title = C[k].dataset.n; s.append(logo(k, 26), el('strong', '', n)); box.append(s); });
    if (top.length > 4) box.append(el('span', 'kelabu', put(W.more, { n: top.length - 4 })));
    $$('[data-semua-k]', kur).forEach(b => b.setAttribute('aria-pressed', on.length > 0 && on.every(x => now(x) === (want(x, b.dataset.semuaK) || x.q[0]))));
    const solo = on.length > 1 && top.length === 1 ? top[0][0] : null, n = $('[data-satu-n]', one), p = $('[data-satu-rm]', one);
    one.setAttribute('aria-pressed', !!solo); n.textContent = solo ? C[solo].dataset.n : n.dataset.asalN; p.textContent = solo ? rm(sum) : p.dataset.asalRm;
    $('[data-jumlah-k]', kur).textContent = rm(sum); kur.elements.seen.value = sum; go.disabled = !on.length; bil.textContent = bil.dataset.bilK.replace(':n', on.length);
    if (low) low.hidden = sum <= +bal.dataset.baki;
  };
  /* Senarai courier, dari harga terendah, jadi bilangan courier tak mengubah susun atur jadual. */
  const pick = (say, items, done) => {
    $('[data-untuk]', pan).textContent = say; list.replaceChildren();
    items.forEach(q => {
      const b = el('button', 'pk'), t = el('span'), r = el('b', '', rm(q.rm)); b.type = 'button'; b.dataset.kata = C[q.k].dataset.n.toLowerCase(); if (q.on) b.setAttribute('aria-current', 'true');
      t.append(el('strong', '', C[q.k].dataset.n), el('small', q.best ? 'mu' : '', q.note)); b.append(logo(q.k, 36), t, r); b.addEventListener('click', () => { done(q.k); pan.close(); show(); }); list.append(b);
    });
    if (find) find.value = ''; open('p-courier'); ($('[aria-current]', list) || list.firstElementChild)?.focus();
  };
  find?.addEventListener('input', () => { const w = find.value.trim().toLowerCase(); $$('.pk', list).forEach(b => b.hidden = !b.dataset.kata.includes(w)); });
  kur.addEventListener('click', e => {
    const at = s => e.target.closest(s), b = at('[data-tukar],[data-murah]'), all = at('[data-semua-k]'), x = b && rows.find(x => x.r.contains(b));
    if (all) { rows.forEach(x => x.i.value = (want(x, all.dataset.semuaK) || x.q[0])[0]); show(); }
    if (x && 'murah' in b.dataset) { x.i.value = x.q[0][0]; show(); $('[data-tukar]', x.r).focus(); }
    else if (x) pick(`#${x.r.dataset.baris} ${x.r.dataset.nama}`, x.q.map((q, i) => ({ k: q[1], rm: q[2], on: q[0] === x.i.value, best: !i, note: i ? `+${rm(q[2] - x.q[0][2])}` : W.low })), k => x.i.value = of(x, k)[0]);
    if (at('[data-satu]')) {
      const on = use(), sum = Object.keys(C).map(k => { const can = on.filter(x => of(x, k)); return { k, n: can.length, rm: can.reduce((t, x) => t + of(x, k)[2], 0) }; }).filter(q => q.n).sort((a, b) => b.n - a.n || a.rm - b.rm);
      pick(one.dataset.kata, sum.map(q => ({ ...q, on: on.length > 0 && on.every(x => now(x)[1] === q.k), note: q.n === on.length ? W.all : put(W.some, { n: q.n, all: on.length }) })), k => on.forEach(x => { const q = of(x, k); if (q) x.i.value = q[0]; }));
    }
  });
  kur.addEventListener('change', show); addEventListener('pageshow', show); show();
}

/* ---------- atur penghantaran marketplace ---------- */
const atur = $('[data-atur]');
if (atur) {
  const out = $('[data-bil-a]', atur), day = $('[data-hari]', atur), show = () => { const n = $$('[name="ids[]"]:checked', atur).length; out.textContent = out.dataset.bilA.replace(':n', n); $('[data-hantar-a]', atur).disabled = !n; };
  const how = () => { const k = $('[name=how]:checked', atur)?.value; if (!k) return; if (day) day.hidden = k === 'drop'; $$('[data-baris]', atur).forEach(r => { const i = $('input', r), can = !!r.dataset[k]; if (i.disabled !== !can) { i.disabled = !can; i.checked = can; } r.classList.toggle('tak', !can); }); show(); };
  atur.addEventListener('change', e => e.target.name === 'how' ? how() : show()); addEventListener('pageshow', how); how();
}

/* ---------- padan iklan marketplace dengan produk ---------- */
const padan = $('#p-padan');
if (padan) {
  const cari = $('[data-tapis-produk]', padan), saring = () => { const w = cari.value.toLowerCase().split(/\s+/).filter(Boolean); let n = 0; $$('.pdn', padan).forEach(p => { p.hidden = !w.every(x => p.dataset.kata.includes(x)); n += !p.hidden; }); $('[data-tiada-p]', padan).hidden = n > 0; };
  cari.addEventListener('input', saring); cari.addEventListener('keydown', e => e.key === 'Enter' && e.preventDefault());
  document.addEventListener('click', e => { const b = e.target.closest('[data-padan]'); if (!b) return; const f = $('form', padan); f.action = b.dataset.padan; $('[data-iklan]', padan).textContent = b.dataset.nama; f.reset(); $$('[type=radio]', f).forEach(r => r.checked = r.value === b.dataset.kini); $('[data-lepas]', padan).hidden = !b.dataset.kini; saring(); open('p-padan'); cari.focus(); });
}

/* ---------- bayaran COD ---------- */
const cod = $('[data-cod]');
if (cod) {
  const want = +cod.dataset.cod, out = $('[data-beza]', cod), show = () => { const v = sen(cod.received.value), d = want - v; $('strong', out).textContent = rm(d); $('small', out).textContent = want && v && d > 0 ? (d / want * 100).toFixed(1) + '%' : ''; out.classList.toggle('lebih', d < 0); };
  cod.addEventListener('input', show); show();
}

/* ---------- cadangan beli: jumlah setiap supplier ---------- */
$$('[data-cadang]').forEach(f => {
  const rows = $$('[data-c]', f), sum = () => {
    let t = 0, n = 0; rows.forEach(r => { const on = $('[type=checkbox]', r).checked, q = parseInt($('.bil input', r).value) || 0; r.classList.toggle('tak', !on); if (on) { n++; t += q * r.dataset.c; } });
    $('[data-jumlah-c]', f).textContent = rm(t); $('[data-buat]', f).disabled = !n;
  };
  f.addEventListener('click', e => { const b = e.target.closest('[data-langkah]'); if (!b) return; const i = $('input', b.parentNode), on = $('[type=checkbox]', b.closest('[data-c]')); i.value = Math.min(+i.max, Math.max(1, (parseInt(i.value) || 0) + +b.dataset.langkah)); on.checked = true; sum(); });
  f.addEventListener('focusin', e => e.target.matches('.bil input') && e.target.select());
  f.addEventListener('input', sum); addEventListener('pageshow', sum); sum();
});

/* ---------- borang belian ---------- */
const beli = $('[data-belian]');
if (beli) {
  const box = $('[data-baris-b]', beli), tpl = $('template', beli), pan = $('#p-produk'), find = $('[data-tapis-b]', pan), opts = $$('[data-id]', pan), sup = beli.elements.supplier_id;
  const has = id => $(`[data-b="${id}"]`, box);
  const sum = () => {
    let t = 0, u = 0; const all = $$('[data-b]', box);
    all.forEach(r => { const [q, c] = $$('input', r), v = (parseInt(q.value) || 0) * sen(c.value); u += parseInt(q.value) || 0; t += v; $('[data-jum-b]', r).textContent = rm(v); });
    $('[data-unit-b]', beli).textContent = u.toLocaleString('en'); $('[data-sub-b]', beli).textContent = rm(t); $('[data-total-b]', beli).textContent = rm(t + sen(beli.elements.shipping.value));
    $('[data-kosong-b]', beli).hidden = all.length > 0; opts.forEach(o => o.setAttribute('aria-pressed', !!has(o.dataset.id)));
    $$('[data-simpan]', beli).forEach(b => b.disabled = !all.length);
  };
  const add = (id, qty, cost) => {
    const o = opts.find(o => o.dataset.id === String(id)); if (!o || has(id)) return;
    const r = tpl.content.firstElementChild.cloneNode(true), d = o.dataset, [q, c] = $$('input', r); r.dataset.b = id;
    $('.pic', r).replaceWith($('.pic', o).cloneNode(true)); $('strong', r).textContent = d.nama; $('.kelabu', r).textContent = d.sku;
    q.name = `items[${id}][qty]`; q.value = qty; q.setAttribute('aria-label', `${q.dataset.n}, ${d.nama}`); c.name = `items[${id}][cost]`; c.value = cost ?? d.kos; c.setAttribute('aria-label', `${c.dataset.n}, ${d.nama}`);
    $('[data-buang-b]', r).setAttribute('aria-label', `${$('[data-buang-b]', r).dataset.n} ${d.nama}`); box.append(r);
  };
  JSON.parse(beli.dataset.belian).forEach(x => add(...x));
  beli.addEventListener('click', e => {
    const b = e.target.closest('[data-langkah],[data-buang-b]'); if (!b) return;
    if ('langkah' in b.dataset) { const i = $('input', b.parentNode); i.value = Math.min(999999, Math.max(1, (parseInt(i.value) || 0) + +b.dataset.langkah)); } else b.closest('[data-b]').remove();
    sum();
  });
  pan.addEventListener('click', e => { const o = e.target.closest('[data-id]'); if (!o) return; const r = has(o.dataset.id); r ? r.remove() : add(o.dataset.id, 1); sum(); });
  find.addEventListener('input', () => { const w = find.value.toLowerCase().split(/\s+/).filter(Boolean); let n = 0; opts.forEach(o => { o.hidden = !w.every(x => o.dataset.kata.includes(x)); n += !o.hidden; }); $('[data-tiada-b]', pan).hidden = n > 0; });
  find.addEventListener('keydown', e => e.key === 'Enter' && e.preventDefault());
  beli.addEventListener('focusin', e => e.target.matches('[data-b] input') && e.target.select());
  beli.addEventListener('keydown', e => e.key === 'Enter' && e.target.matches('input') && e.preventDefault());
  // Tarikh jangka sampai ikut tempoh biasa supplier, selagi belum diubah sendiri.
  let own = !!beli.elements.expect_on.value;
  beli.elements.expect_on.addEventListener('input', () => own = true);
  const when = () => { const d = sup.selectedOptions[0]?.dataset.hari; if (own || d == null) return; const t = new Date(); t.setDate(t.getDate() + +d); beli.elements.expect_on.value = new Date(t - t.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); };
  sup.addEventListener('change', when); when();
  beli.addEventListener('input', sum); addEventListener('pageshow', sum); sum();
}
})();
