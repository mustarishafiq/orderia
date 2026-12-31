(() => {
'use strict';
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
const ms = document.documentElement.lang === 'ms', MS = {
  'Copied': 'Dah disalin', 'Copy this link:': 'Salin pautan ni:', 'This photo cannot be read. Choose another one.': 'Gambar ni tak boleh dibaca. Pilih yang lain.',
  ':n orders ticked': ':n order ditanda', '1 order ticked': '1 order ditanda', 'All :n orders chosen': 'Semua :n order dipilih', 'Choose products first.': 'Pilih produk dulu.',
  'Point the camera at the code': 'Halakan kamera pada kod', 'The camera is not allowed. Allow it in the browser settings.': 'Kamera tak dibenarkan. Benarkan dalam tetapan browser.', 'No camera was found.': 'Kamera tak dijumpai.', 'The camera only works on a secure (https) address.': 'Kamera hanya boleh guna di alamat selamat (https).',
  ':c is not in this order. Take it out.': ':c tiada dalam order ni. Keluarkan.', 'Too many. :p only needs :n.': 'Terlebih. :p perlu :n sahaja.', ':p, :a of :b': ':p, :a / :b', 'Everything is in. Press Packed.': 'Semua dah masuk. Tekan Siap pack.', 'Saving': 'Sedang simpan',
  'Exact': 'Cukup', ':n in the cart': ':n dalam troli', ':n on hold': ':n jualan ditahan', ':c was not found.': ':c tak dijumpai.', 'Only :n of :p left here.': 'Tinggal :n :p sahaja di sini.', ':p added': ':p dimasukkan', 'Still short': 'Masih kurang', 'Rounded from :rm': 'Dibundarkan daripada :rm', 'Change': 'Baki', 'Balanced': 'Cukup', 'Over': 'Lebih', 'Short': 'Kurang', 'Less': 'Kurangkan', 'More': 'Tambah', 'Quantity': 'Bilangan', 'Continue': 'Sambung',
  'Too many. :p is already in the parcel.': 'Terlebih. :p dah ada dalam parcel.', 'Not saved. Check the internet connection and try again.': 'Belum disimpan. Semak sambungan internet dan cuba lagi.', 'units': 'unit', ':n short': 'kurang :n', 'put back :n': 'pulangkan :n',
  'Choose a state': 'Pilih negeri', 'Checking': 'Sedang kira', 'Only :n of :p left.': 'Tinggal :n :p sahaja.', '1 item': '1 barang', ':n items': ':n barang', 'Added': 'Dah masuk', 'No more': 'Dah habis',
  'sending': 'sedang hantar', 'Try again': 'Cuba lagi', 'Not sent. Check the internet connection and try again.': 'Belum dihantar. Semak sambungan internet dan cuba lagi.',
  ':n points, worth :rm': ':n mata, bernilai :rm', 'Use :rm': 'Guna :rm', 'Used in this order': 'Digunakan dalam order ni', 'Can be used from :n points': 'Boleh digunakan bila cukup :n mata', 'Add at least :rm of products to use them': 'Tambah barang sekurang-kurangnya :rm untuk guna', 'The points could not be used. Try again.': 'Mata tak dapat digunakan. Cuba lagi.',
  'Uses :n points, :b left': 'Guna :n mata, baki :b', 'Enter RM:a to RM:b': 'Isi RM:a hingga RM:b', 'A buyer who spends RM100 gets :n points, worth :rm.': 'Pembeli yang belanja RM100 dapat :n mata, bernilai :rm.',
  'Add :rm more to use this code.': 'Tambah :rm lagi untuk guna kod ni.', 'The code could not be checked. Try again.': 'Kod tak dapat disemak. Cuba lagi.', ':rm each': ':rm seunit', 'and :n more': 'dan :n lagi',
};
const num = n => n.toLocaleString('en');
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
  const p = $('#p-laras'), f = $('form', p); f.action = f.dataset.url.replace('__', d.id); f.dataset.id = d.id; f.dataset.nama = d.nama; f.dataset.ada = d.ada; f.dataset.w = d.w || ''; f.dataset.g = d.g || ''; f.warehouse.value = f.dataset.w; $('[data-gudang]', p).textContent = d.g ? `${d.g}, ` : '';
  $('p [data-nama]', p).textContent = d.nama; $('p [data-ada]', p).textContent = d.ada; $(`[value=${kind}]`, f).checked = true; f.qty.value = d.qty || ''; open('p-laras'); f.qty.focus();
}

// Kod 6 digit dihantar terus bila cukup.
$('[data-enam]')?.addEventListener('input', e => { if (e.target.value.replace(/\D/g, '').length === 6 && !e.target.dataset.dah) { e.target.dataset.dah = 1; e.target.form.requestSubmit(); } });

/* ---------- loceng notis ---------- */
const loceng = $('[data-loceng]');
if (loceng) {
  const p = $('#p-loceng'), bil = $('[data-bil]', loceng), nama = document.title, tok = loceng.dataset.kunci; let n = +bil.dataset.bil, last = Date.now(), t;
  const set = x => { if (x > n) { loceng.classList.remove('bunyi'); void loceng.offsetWidth; loceng.classList.add('bunyi'); } n = x; bil.textContent = x > 9 ? '9+' : x; bil.hidden = !x; document.title = x ? `(${x}) ${nama}` : nama; };
  if (location.hash === '#p-loceng') { history.replaceState(null, '', location.pathname + location.search); setTimeout(() => loceng.click()); }
  addEventListener('hashchange', e => { if (location.hash === '#p-loceng') { e.stopImmediatePropagation(); history.replaceState(null, '', location.pathname + location.search); loceng.click(); } });
  if (n) document.title = `(${n}) ${nama}`;
  loceng.addEventListener('click', () => {
    if (!p.open) p.showModal(); p.scrollTop = 0; if (!n) return; set(0); last = Date.now();
    fetch(loceng.dataset.seen, { method: 'POST', keepalive: true, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': tok }, body: JSON.stringify({ seen: JSON.parse($('[data-loceng-isi]', p).dataset.tanda) }) }).catch(() => {});
  });
  // Dibaca semula setiap minit, hanya bila halaman ni sedang dilihat dan loceng tertutup.
  const baca = async () => {
    if (document.hidden || p.open || Date.now() - last < 55000) return; last = Date.now();
    try { const r = await fetch(loceng.dataset.loceng, { headers: { Accept: 'application/json' } }); if (r.status === 401 || r.status === 403) return clearInterval(t); if (!r.ok) return; const j = await r.json(); if (p.open) return; $('[data-loceng-isi]', p).outerHTML = j.html; set(j.n); } catch {}
  };
  t = setInterval(baca, 60000); document.addEventListener('visibilitychange', baca);
}

/* ---------- notis di peranti ni ---------- */
const kotakPush = $('[data-push]');
if (kotakPush) (async () => {
  const say = k => $$('[data-k]', kotakPush).forEach(x => x.hidden = x.dataset.k !== k), ada = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const ios = /iPhone|iPad/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1), app = navigator.standalone || matchMedia('(display-mode: standalone)').matches, ini = $('[data-peranti=ini]', kotakPush);
  if (!ada) return say(ios && !app ? 'ios' : 'none');
  let reg; try { reg = await navigator.serviceWorker.register('/sw.js'); } catch { return say('none'); }
  const kini = await reg.pushManager.getSubscription(), tutup = $('[data-tutup-push]', kotakPush);
  if (!(ini && kini && Notification.permission === 'granted')) say(Notification.permission === 'denied' ? 'blocked' : 'off');
  const kunci = Uint8Array.from(atob(kotakPush.dataset.push.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
  $('[data-hidup]', kotakPush).addEventListener('click', async e => {
    const b = e.currentTarget; b.disabled = true;
    try {
      if (await Notification.requestPermission() !== 'granted') { say(Notification.permission === 'denied' ? 'blocked' : 'off'); return; }
      await navigator.serviceWorker.ready; await (await reg.pushManager.getSubscription())?.unsubscribe();
      const s = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: kunci });
      const r = await fetch(kotakPush.dataset.simpan, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': kotakPush.dataset.kunci }, body: JSON.stringify(s.toJSON()) });
      if (!r.ok) { await s.unsubscribe(); throw 0; } location.reload();
    } catch { $('[data-k=fail]', kotakPush).hidden = false; } finally { b.disabled = false; }
  });
  tutup?.addEventListener('submit', () => { kini?.unsubscribe().catch(() => {}); });
})();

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
  // Muat turun tak menukar halaman, jadi borang ditutup dan dikosongkan supaya boleh dipakai lagi.
  if (f.matches('[data-fail]')) setTimeout(() => { delete f.dataset.sent; sessionStorage.removeItem(KEY); f.reset(); d?.close(); }, 1500);
});
addEventListener('pageshow', e => e.persisted && $$('form[data-sent]').forEach(f => delete f.dataset.sent));
$$('.tabs [aria-current], .cip [aria-current], .hutang [aria-current]').forEach(t => { const b = t.parentNode; b.scrollLeft = t.offsetLeft - (b.clientWidth - t.offsetWidth) / 2; });
document.addEventListener('change', e => e.target.matches('[data-hantar]') && e.target.form.requestSubmit());

/* ---------- chat pembeli ---------- */
const cht = $('[data-chat]');
if (cht) {
  const url = cht.dataset.chat, f = $('[data-ch-tulis]'), isi = () => $('[data-ch-isi]', cht); let busy = 0, seq = 0;
  const bawah = b => b && (b.scrollTop = b.scrollHeight);
  const put = (sel, html) => { if (html) $$(sel).forEach(old => { const t = el('template'); t.innerHTML = html.trim(); const n = t.content.firstElementChild; const clean = x => x.outerHTML.replace(/name="_?token" value="[^"]*"/g, ''); if (clean(n) !== clean(old)) { const s = $('.ch-l', old)?.scrollTop; old.replaceWith(n); if (s) $('.ch-l', n).scrollTop = s; } }); };
  const lukis = (j, turun) => {
    // Ruang menulis dibuka atau ditutup oleh WhatsApp. Ayat yang belum dihantar tersimpan.
    if (j.boleh != null && j.boleh !== cht.dataset.boleh && !$('dialog[open]')) return location.reload();
    put('[data-ch-senarai]', j.list); put('[data-ch-order]', j.side); put('[data-ch-pegang]', j.hold);
    const b = isi(), at = b && (turun || b.scrollHeight - b.scrollTop - b.clientHeight < 90), top = b?.scrollTop; put('[data-ch-isi]', j.talk); if (b) at ? bawah(isi()) : isi().scrollTop = top;
    const d = $('[data-ch-selesai]'); if (d) d.hidden = !j.tunggu;
    const m = $('[data-bil-chat]'); if (m) { m.textContent = j.wait; m.hidden = !j.wait; }
  };
  const minta = async (to, body) => {
    const n = ++seq, r = await fetch(to, body ? { method: 'POST', body, headers: { Accept: 'application/json' } } : { headers: { Accept: 'application/json' } });
    const j = await r.json().catch(() => ({})); if (!r.ok) throw Object.assign(new Error(j.message || ''), { code: r.status }); return n === seq ? j : null;
  };
  const baca = async () => { if (busy || document.hidden || $('dialog[open]')) return; try { const j = await minta(url); if (j && !busy) lukis(j); } catch (e) { if ([401, 403, 404, 419].includes(e.code)) clearInterval(t); } };
  const t = setInterval(baca, 8000); document.addEventListener('visibilitychange', baca); bawah(isi());
  $$('.ch-k img', cht).forEach(i => i.complete || i.addEventListener('load', () => bawah(isi()), { once: true }));
  const uid = () => [...crypto.getRandomValues(new Uint8Array(16))].map(x => x.toString(16).padStart(2, '0')).join('');
  const q = u => u + (u.includes('?') ? '&' : '?') + url.split('?').slice(1).join('?');
  const hantar = async (form, data, gagal) => {
    busy++; try { const j = await minta(q(form.action), data); j && lukis(j, true); } catch (e) { gagal((e.code < 500 && e.message) || T('Not sent. Check the internet connection and try again.')); } finally { busy--; }
  };
  const salah = (b, why, lagi) => { b.classList.add('gagal'); $('small', b).textContent = ''; const e = el('div', 'ch-e'), s = el('span', '', why); e.append(s); b.append(e); if (lagi) { const k = el('button', 'bt', T('Try again')); k.type = 'button'; k.prepend($('.bt.h .ico', f).cloneNode(true)); k.onclick = () => { e.remove(); b.classList.remove('gagal'); lagi(); }; e.append(k); } bawah(isi()); };
  const gelembung = (teks, img) => { const g = el('div', 'ch-g kita'), k = el('div', 'ch-k' + (img ? ' k-image' : '')); if (img) { const i = el('img'); i.src = img; i.alt = ''; i.onload = () => bawah(isi()); k.append(i); } else k.append(el('p', '', teks)); g.append(k, el('small', '', T('sending'))); $('.kosong', isi())?.remove(); isi().append(g); bawah(isi()); return g; };
  if (f) {
    const x = f.text, foto = f.photo, box = $('[data-ch-foto]', f), KD = 'chat:' + f.action; let pic = null;
    const tinggi = () => { const b = isi(), at = b && b.scrollHeight - b.scrollTop - b.clientHeight < 40; x.style.height = 'auto'; x.style.height = Math.min(x.scrollHeight + 2, 150) + 'px'; if (at) bawah(b); };
    if (!x.value) x.value = sessionStorage.getItem(KD) || ''; tinggi();
    x.addEventListener('input', () => { tinggi(); x.value ? sessionStorage.setItem(KD, x.value) : sessionStorage.removeItem(KD); });
    // Enter hantar pada keyboard biasa. Di telefon, Enter buat baris baru.
    x.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && matchMedia('(pointer: fine)').matches) { e.preventDefault(); f.requestSubmit(); } });
    const buang = () => { pic = null; foto.value = ''; box.hidden = true; };
    $('button', box).onclick = buang;
    foto.addEventListener('change', async () => {
      const file = foto.files[0]; if (!file) return;
      try {
        const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' }), r = Math.min(1, 1600 / Math.max(bmp.width, bmp.height)), c = el('canvas'); c.width = Math.round(bmp.width * r); c.height = Math.round(bmp.height * r);
        const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(bmp, 0, 0, c.width, c.height); pic = await new Promise(ok => c.toBlob(ok, 'image/jpeg', .85));
        $('img', box).src = URL.createObjectURL(pic); box.hidden = false;
      } catch { buang(); alert(T('This photo cannot be read. Choose another one.')); }
    });
    f.addEventListener('submit', e => {
      e.preventDefault(); e.stopImmediatePropagation(); const teks = x.value.trim(), send = [];
      if (pic) send.push([null, pic]); if (teks) send.push([teks]); if (!send.length) return x.focus();
      buang(); x.value = ''; sessionStorage.removeItem(KD); tinggi(); x.focus();
      let queue = Promise.resolve();
      send.forEach(([s, p]) => {
        const d = new FormData(); d.set('_token', f._token.value); d.set('token', uid()); p ? d.set('photo', p, 'gambar.jpg') : d.set('text', s);
        const g = gelembung(s, p && URL.createObjectURL(p)), go = () => hantar(f, d, why => { if (!g.isConnected) isi().append(g); salah(g, why, go); }); queue = queue.then(go);
      });
    });
    document.addEventListener('click', e => { const b = e.target.closest('[data-ch-isi-teks]'); if (!b) return; b.closest('dialog')?.close(); x.value = (x.value.trim() ? x.value.trimEnd() + '\n' : '') + b.dataset.chIsiTeks; x.dispatchEvent(new Event('input')); x.focus(); });
    document.addEventListener('click', e => { const b = e.target.closest('[data-ch-ubah]'); if (!b) return; const p = $('#b-cepat'), baru = !b.dataset.tajuk; b.closest('dialog').close(); p.action = $('#b-cepat-buang').action = b.dataset.chUbah; p.elements._method.value = baru ? 'post' : 'put'; p.elements.title.value = b.dataset.tajuk; p.elements.text.value = b.dataset.teks; $('[data-ch-buang]').hidden = baru; open('p-cepat-ubah'); });
  }
  cht.parentNode.addEventListener('submit', e => {
    const k = e.target; if (!k.matches('[data-ch-hantar], [data-ch-selesai]')) return; e.preventDefault(); e.stopPropagation(); const b = e.submitter || $('button', k), kotak = b && k.closest('dialog'); if (b?.disabled) return; let gagal = 0;
    const d = new FormData(k); if (b?.name) d.set(b.name, b.value); if (d.has('token')) d.set('token', uid()); if (b) b.disabled = true; kotak?.close();
    hantar(k, d, why => { gagal = 1; alert(why); }).finally(() => { if (b) b.disabled = false; if (k.matches('[data-kosongkan]')) gagal ? open(kotak.id) : k.reset(); });
  });
}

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

/* ---------- harga dan kod diskaun, sama macam PriceDesk dan Coupon::off ---------- */
const anak = (t, n) => t.reduce((a, s) => s[0] <= n ? s : a, t[0])[1];
// Mata ganjaran pembeli yang telefonnya dah dikenali. Tukar menghasilkan kod diskaun dan terus memasukkannya ke medan kod.
const mataGuna = (form, kp, url) => {
  const box = $('[data-mata]', form); if (!box || !url) return;
  const but = $('button', box), kata = $('[data-mt-s]', box), tel = form.elements.phone; let m = null, sub = 0, kod = '', dulu = null, silap = '';
  const papar = () => {
    box.hidden = !m || m.n < 1; if (box.hidden) return; const n = Math.min(m.most, Math.floor(sub / 100)), guna = kod.startsWith('MATA'), boleh = m.most >= m.least && n >= m.least && !guna;
    $('[data-mt-n]', box).textContent = T(':n points, worth :rm', { n: num(m.n), rm: rm(m.worth) }); but.hidden = !boleh; $('span', but).textContent = T('Use :rm', { rm: 'RM' + num(n) }); but.dataset.rm = n;
    kata.textContent = silap || (guna ? T('Used in this order') : m.most < m.least ? T('Can be used from :n points', { n: num(m.min) }) : boleh ? '' : T('Add at least :rm of products to use them', { rm: 'RM' + num(m.least) })); kata.classList.toggle('silap', !!silap);
  };
  const cari = async () => { const v = tel.value; if (v === dulu) return; dulu = v; m = null; silap = ''; papar(); if (v.replace(/\D/g, '').length < 9) return; try { const c = await (await fetch(`${url}?phone=${encodeURIComponent(v)}`, { headers: { Accept: 'application/json' } })).json(); if (v === tel.value) { m = c.points || null; papar(); box.hidden || !box.closest('dialog') || box.scrollIntoView({ block: 'center', behavior: 'smooth' }); } } catch { /* mata boleh ditukar di halaman pelanggan */ } };
  kp.ikut((s, k) => { sub = s; kod = k; papar(); }); tel.addEventListener('change', cari); cari();
  but.addEventListener('click', async () => {
    const f = new FormData(); f.append('_token', form.elements._token.value); f.append('rm', but.dataset.rm); but.disabled = true; silap = '';
    try { const x = await fetch(m.url, { method: 'POST', body: f, headers: { Accept: 'application/json' } }), j = await x.json(); if (x.ok) kp.set(j.code); else silap = Object.values(j.errors || {})[0]?.[0] || T('The points could not be used. Try again.'); } catch { silap = T('The points could not be used. Try again.'); }
    but.disabled = false; papar();
  });
};
$$('[data-tukar-mata]').forEach(f => {
  const i = f.elements.rm, v = +f.dataset.tukarMata, baki = +f.dataset.baki, kata = $('[data-tm]', f);
  const kira = () => { const n = parseInt(i.value) || 0; kata.textContent = n >= +i.min && n <= +i.max ? T('Uses :n points, :b left', { n: num(n * v), b: num(baki - n * v) }) : T('Enter RM:a to RM:b', { a: num(+i.min), b: num(+i.max) }); $('[data-kurang]', f).disabled = n <= +i.min; $('[data-lebih]', f).disabled = n >= +i.max; };
  f.addEventListener('click', e => { const b = e.target.closest('[data-kurang],[data-lebih]'); if (!b) return; i.value = Math.min(+i.max, Math.max(+i.min, (parseInt(i.value) || 0) + ('lebih' in b.dataset ? 1 : -1))); kira(); }); i.addEventListener('input', kira); kira();
});
$$('[data-kadar-mata]').forEach(f => {
  const kira = () => { const n = k => Math.max(0, parseInt(f.elements[k].value) || 0), v = n('value'), d = n('rate') * 100; $('[data-km]', f).textContent = v && d ? T('A buyer who spends RM100 gets :n points, worth :rm.', { n: num(d), rm: rm(Math.floor(d * 100 / v)) }) : ''; };
  f.addEventListener('input', kira); kira();
});
const kupon = (form, kira) => {
  const box = $('[data-kupon]', form); if (!box) return { off: () => 0, sedia: async () => true, set() {}, ikut() {}, kod: () => '', telefon: () => false };
  const inp = $('input', box), isi = $('.kp-i', box), ada = $('.kp-a', box), kata = $('.kp-s', box); let r = null, salah = '', sub = 0, kini = null, turn = 0, dengar = null;
  const kod = () => inp.value.replace(/\s+/g, '').toUpperCase(), kurang = () => r && sub > 0 && sub < r.min;
  const off = s => {
    sub = s; const n = !r || !s || s < r.min ? 0 : Math.min(r.kind === 'percent' ? Math.round(s * r.value / 10000) : r.value, r.max ?? Infinity, s), t = salah || (kurang() ? T('Add :rm more to use this code.', { rm: rm(r.min - s) }) : '');
    isi.hidden = !!r; ada.hidden = !r; if (r) { $('[data-kp-kod]', box).textContent = r.code; $('[data-kp-teks]', box).textContent = r.text; $('[data-kp-rm]', box).textContent = rm(-n); }
    kata.hidden = !t; kata.textContent = t; kata.classList.toggle('tunggu', !salah); dengar?.(s, r?.code || ''); return n;
  };
  const semak = () => {
    const c = kod(); if (!c) { turn++; r = null; salah = ''; kira(); return Promise.resolve(); } if (kini?.c === c) return kini.p;
    const me = ++turn, f = new FormData(); f.append('_token', form.elements._token.value); f.append('code', c); f.append('phone', form.elements.phone.value);
    const p = (async () => { let d = null, w = ''; try { const x = await fetch(box.dataset.kupon, { method: 'POST', body: f, headers: { Accept: 'application/json' } }), j = await x.json(); if (x.ok) d = j; else w = j.errors?.coupon?.[0] || ''; } catch { /* mesej di bawah */ } if (me !== turn) return; r = d; salah = d ? '' : w || T('The code could not be checked. Try again.'); kini = null; kira(); })();
    kini = { c, p }; return p;
  };
  box.addEventListener('click', e => { if (e.target.closest('[data-guna-kod]')) { inp.value.trim() ? semak() : inp.focus(); } if (e.target.closest('[data-buang-kod]')) { inp.value = ''; semak(); inp.focus(); } });
  inp.addEventListener('input', () => { if (salah) { salah = ''; kira(); } }); inp.addEventListener('change', semak); inp.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); semak(); } });
  form.elements.phone.addEventListener('change', () => (r?.phone || salah) && semak());
  return { off, kod, ikut: f => { dengar = f; }, telefon: () => !!r?.phone, set: c => { inp.value = c || ''; r = null; semak(); }, sedia: async () => { if (!kod()) return true; if (!r) await semak(); if (r && !kurang()) return true; (r ? $('[data-buang-kod]', box) : inp).focus(); return false; } };
};

/* ---------- order manual ---------- */
const man = $('[data-manual]');
if (man) {
  const items = $$('[data-produk]', man), cart = $('[data-troli]', man) || el('div'), awam = man.dataset.awam;
  // Dalam kedai online, caj pos sentiasa datang daripada kedai.
  let touched = !awam && $('.mesej.salah') !== null;
  const sum = () => {
    let sub = 0, kom = 0; const beli = []; cart.replaceChildren();
    items.forEach(p => { const n = Math.max(0, parseInt($('.bil input', p).value) || 0), baris = $('[data-b]', p); p.classList.toggle('tak', !n); p.classList.toggle('satu', n === 1); if (baris) baris.textContent = rm(n * anak(JSON.parse(p.dataset.tangga), n || 1)); if (!n) return; const t = JSON.parse(p.dataset.tangga), h = anak(t, n), v = n * h, d = el('div', 'du'), s = el('span', '', `${n} x ${p.dataset.nama}`); sub += v; beli.push([p, n, v]); if (h < t[0][1]) s.append(el('small', 'jimat', T(':rm each', { rm: rm(h) }))); d.append(s, el('span', '', rm(v))); cart.append(d); });
    if (!sub && !cart.children.length) cart.append(el('p', 'kelabu', T('Choose products first.')));
    const tolak = kp.off(sub) + sen(man.discount?.value || '0');
    beli.forEach(([p, n, v]) => { kom += p.dataset.seunit ? n * p.dataset.seunit : Math.round(v * Math.max(0, sub - tolak) / sub * (p.dataset.peratus || 0) / 10000); });
    $('[data-sub]', man).textContent = rm(sub); $('[data-total]', man).textContent = rm(sub + sen(man.shipping.value) - tolak);
    const pos = $('[data-pos]', man), k = $('[data-kom]', man); if (pos) pos.textContent = awam && man.courier.value === 'auto' && man.shipping.value === '' ? T(man.state.value ? 'Checking' : 'Choose a state') : rm(sen(man.shipping.value)); if (awam) man.expected.value = sub + sen(man.shipping.value) - tolak; if (k) k.textContent = rm(kom);
  };
  const kp = kupon(man, () => sum()); mataGuna(man, kp, man.dataset.cariPelanggan); if (kp.kod()) kp.set(kp.kod());
  man.addEventListener('click', e => { const b = e.target.closest('[data-lebih],[data-kurang]'); if (!b) return; const i = $('input', b.parentNode); i.value = Math.min(+i.max || 9999, Math.max(0, (parseInt(i.value) || 0) + ('lebih' in b.dataset ? 1 : -1))); sum(); });
  man.addEventListener('input', e => { if (e.target === man.shipping) touched = true; sum(); });
  man.addEventListener('change', e => { if (e.target.name === 'courier' && !touched && e.target.dataset.caj) { man.shipping.value = (e.target.dataset.caj / 100).toFixed(2); sum(); } });
  man.addEventListener('focusin', e => e.target.matches('.bil input') && e.target.select());
  man.addEventListener('keydown', e => e.key === 'Enter' && e.target.matches('input:not([type=radio])') && e.preventDefault());
  $('[data-cari-produk]', man)?.addEventListener('input', e => { const q = e.target.value.trim().toLowerCase(); let n = 0; items.forEach(p => { p.hidden = !p.dataset.kata.includes(q); n += !p.hidden; }); $('[data-tiada-produk]', man).hidden = n > 0; });
  let seen = man.phone.value;
  // Ejen luar tak dapat mencari pelanggan kedai.
  man.dataset.cariPelanggan && man.phone.addEventListener('change', async () => {
    if (man.phone.value === seen) return; seen = man.phone.value; const known = $('[data-kenal]', man); known.hidden = true;
    try { const c = await (await fetch(`${man.dataset.cariPelanggan}?phone=${encodeURIComponent(seen)}`, { headers: { Accept: 'application/json' } })).json(); if (!c.name || seen !== man.phone.value) return; ['name', 'email', 'address', 'postcode', 'city', 'state'].forEach(k => { if (!man.elements[k].value && c[k]) man.elements[k].value = c[k]; }); known.hidden = false; } catch { /* borang masih boleh diisi sendiri */ }
  });
  // Courier yang peraturan kedai akan pilih, ditanya semula bila sesuatu yang penting berubah.
  const auto = $('[data-auto]', man);
  if (auto) {
    const on = $('input', auto), note = $('[data-auto-n]', auto), fee = $('[data-auto-rm]', auto), idle = note.textContent; let t, turn = 0, was = '';
    const ask = async () => {
      const f = new FormData(); f.append('_token', man._token.value); ['state', 'pay', 'channel'].forEach(k => f.append(k, man.elements[k].value));
      items.forEach(p => { const i = $('.bil input', p); if (+i.value > 0) f.append(i.name, i.value); });
      const key = [...f.values()].join('|') + [...f.keys()].join('|'); if (!on.checked) return;
      if (key === was) return; was = key; const me = ++turn;
      if (![...f.keys()].some(k => k.startsWith('qty'))) { note.textContent = idle; fee.textContent = ''; if (!touched) { man.shipping.value = ''; sum(); } return; }
      if (awam) { man.shipping.value = ''; sum(); }
      try { const r = await fetch(auto.dataset.auto, { method: 'POST', body: f, headers: { Accept: 'application/json' } }); if (!r.ok) throw 0; const d = await r.json(); if (me !== turn || !on.checked) return; if (d.fee === null) { note.textContent = idle; fee.hidden = true; return; } note.textContent = d.why ? `${d.name}: ${d.why}` : d.name; fee.hidden = false; fee.textContent = rm(d.fee); if (!touched) { man.shipping.value = (d.fee / 100).toFixed(2); sum(); } } catch { was = ''; }
    };
    const soon = () => { clearTimeout(t); t = setTimeout(ask, 300); };
    man.addEventListener('input', soon); man.addEventListener('click', soon); man.addEventListener('change', e => { if (e.target === on) was = ''; soon(); }); addEventListener('pageshow', () => { was = ''; soon(); });
  }
  if (awam) {
    const ambil = () => { const self = man.courier.value === 'self'; $$('[data-alamat]', man).forEach(l => { l.hidden = self; $('input,select', l).disabled = self; }); const kedai = $('[data-ambil]', man); if (kedai) kedai.hidden = !self; if (self) man.shipping.value = '0.00'; sum(); };
    man.addEventListener('change', e => { if (e.target.name === 'courier') { if (e.target.value === 'auto') man.shipping.value = ''; ambil(); } }); ambil();
    // Bilangan disimpan dalam troli supaya kekal bila pembeli patah balik.
    const had = $('[data-had-s]', man), bil = p => $('.bil input', p); let t;
    const simpan = () => { clearTimeout(t); t = setTimeout(() => { const f = new FormData(); f.append('_token', man._token.value); items.forEach(p => f.append(bil(p).name, bil(p).value || 0)); fetch(awam, { method: 'POST', body: f, keepalive: true, headers: { Accept: 'application/json' } }).catch(() => {}); }, 400); };
    const semak = p => { const i = bil(p), lebih = +i.value > +i.max, n = lebih || +i.value === +i.max && +i.max < 999; if (lebih) { i.value = i.max; sum(); } had.hidden = !n; if (n) had.textContent = T('Only :n of :p left.', { n: i.max, p: p.dataset.nama }); simpan(); };
    man.addEventListener('click', e => { const b = e.target.closest('[data-lebih],[data-kurang]'); if (b) semak(b.closest('[data-produk]')); }); man.addEventListener('input', e => e.target.matches('.bil input') && semak(e.target.closest('[data-produk]')));
    // Troli hanya disimpan untuk diingatkan bila kotaknya ditanda. Nyahtanda memadamnya.
    const ingat = $('[data-ingat]', man);
    if (ingat) {
      let t2, akhir = ''; const tik = $('input', ingat);
      const catat = () => { clearTimeout(t2); t2 = setTimeout(() => { if (man.dataset.sent || tik.checked && man.phone.value.replace(/\D/g, '').length < 9 || !tik.checked && !akhir) return; const f = new FormData(); ['token', 'name', 'phone', 'website'].forEach(k => f.append(k, man.elements[k].value)); f.append('lang', document.documentElement.lang); f.append('remind', tik.checked ? 1 : 0); items.forEach(p => +bil(p).value > 0 && f.append(bil(p).name, bil(p).value)); const kunci = [...f.values()].join('|'); if (kunci === akhir) return; akhir = kunci; fetch(ingat.dataset.ingat, { method: 'POST', body: f, keepalive: true, credentials: 'omit' }).catch(() => {}); }, 500); };
      man.addEventListener('change', e => e.target.matches('[name=name],[name=phone],[name=remind],.bil input') && catat()); man.addEventListener('click', e => e.target.closest('[data-lebih],[data-kurang]') && catat()); if (man.phone.value) catat();
    }
    // Jumlah yang dihantar mesti jumlah yang pembeli nampak, jadi tunggu caj pos dulu.
    man.addEventListener('submit', e => { if (man.courier.value === 'auto' && man.shipping.value === '') { e.preventDefault(); delete man.dataset.sent; } });
  }
  addEventListener('pageshow', sum); sum();
}

// Borang yang membuka tab lain mengubah senarai di sini juga.
document.addEventListener('submit', e => e.target.matches('[data-luar]') && setTimeout(() => location.reload(), 1200));

/* ---------- kedai online ---------- */
document.addEventListener('submit', async e => {
  const f = e.target; if (!f.matches('[data-masuk]') || !window.fetch) return; e.preventDefault(); delete f.dataset.sent;
  const b = $('button.l, button.h', f), d = new FormData(f), s = $('span', b), i = $('.bil input', f); if (b.name) d.append(b.name, b.value); if (b.dataset.sibuk) return; b.dataset.sibuk = 1; b.classList.add('sibuk');
  try {
    const r = await fetch(f.action, { method: 'POST', body: d, headers: { Accept: 'application/json' } }); if (!r.ok) throw 0; const j = await r.json(), id = (b.name || i.name).match(/\d+/)[0], n = j.qty[id] || 0;
    $$('[data-bil]').forEach(x => { x.textContent = j.n; x.hidden = !j.n; }); const bar = $('[data-bar]'); if (bar) { bar.hidden = !j.n; document.body.classList.toggle('sf-ada', !!j.n); $('[data-bar-n]', bar).textContent = j.n === 1 ? T('1 item') : T(':n items', { n: j.n }); $('[data-bar-rm]', bar).textContent = rm(j.total); }
    const m = $('[data-dalam]', b); if (m) { m.textContent = n; m.hidden = !n; } const old = b.dataset.asal ??= s.textContent; s.textContent = T(j.say ? 'No more' : 'Added'); b.classList.toggle('dah', !j.say); if (i) i.value = 1; clearTimeout(b.t); b.t = setTimeout(() => { s.textContent = old; b.classList.remove('dah'); }, 1600); cakap(j.say);
  } catch { f.submit(); } finally { delete b.dataset.sibuk; b.classList.remove('sibuk'); }
});
const cakap = t => { $('.sf-ck')?.remove(); if (!t) return; const p = el('p', 'sf-ck', t); p.role = 'status'; document.body.append(p); setTimeout(() => p.remove(), 4000); };
$$('[data-masuk] .bil').forEach(b => b.addEventListener('click', e => { const x = e.target.closest('[data-langkah]'), i = $('input', b); if (x) i.value = Math.min(+i.max, Math.max(1, (parseInt(i.value) || 1) + +x.dataset.langkah)); }));
$$('[data-tunjuk-bank]').forEach(i => { const b = $('[data-bank]', i.form), show = () => { b.hidden = !i.checked; $$('input', b).forEach(x => x.required = i.checked); }; i.addEventListener('change', show); show(); });

// Email wajib hanya bila pembeli pilih bayar online dengan penyedia yang memerlukannya.
$$('[data-email]').forEach(l => { const i = $('input', l), s = $('small', l), show = () => { const on = i.form.pay.value === 'online'; i.required = on; s.hidden = on; }; i.form.addEventListener('change', show); addEventListener('pageshow', show); show(); });

/* ---------- promosi ---------- */
$$('[data-cari-pdn]').forEach(i => { const box = i.closest('label').parentNode, all = $$('.pdn', box); i.addEventListener('input', () => { const w = i.value.toLowerCase().split(/\s+/).filter(Boolean); let n = 0; all.forEach(p => { p.hidden = !w.every(x => p.dataset.kata.includes(x)); n += !p.hidden; }); $('[data-tiada-pdn]', box).hidden = n > 0; }); i.addEventListener('keydown', e => e.key === 'Enter' && e.preventDefault()); });
$$('[data-potongan]').forEach(f => { const had = $('[data-had-off]', f), kira = () => had && (had.hidden = f.elements.off_kind.value !== 'percent'); f.addEventListener('change', kira); kira(); });
const promo = $('[data-promo]');
if (promo) {
  const semua = $$('.pdn', promo), contoh = $('[data-contoh]', promo), F = promo.elements;
  const kira = () => {
    const ikut = F.everything.value === '1', v = sen(F.off_value.value), pct = F.off_kind.value === 'percent'; $('[data-pilih-p]', promo).hidden = ikut; let murah = 0;
    const kena = semua.filter(p => ikut || $('input', p).checked).map(p => { const h = +p.dataset.harga, b = pct ? h - Math.round(h * v / 10000) : h - v; if (b <= 0) murah++; return [p, h, b > 0 ? b : h]; });
    contoh.replaceChildren(...(v ? kena.slice(0, 6) : []).map(([p, h, b]) => { const d = el('div'), t = el('span'), g = el('span'); t.append(el('strong', '', $('strong', p).textContent), el('small', '', $('small', p).textContent.replace(/,? ?RM[\d.,]+$/, ''))); if (b < h) g.append(el('s', '', rm(h))); g.append(el('b', '', rm(b))); d.append($('.pic', p).cloneNode(true), t, g); return d; }));
    if (v && kena.length > 6) contoh.append(el('p', 'kelabu', T('and :n more', { n: kena.length - 6 }))); $('[data-tiada-c]', promo).hidden = contoh.children.length > 0; $('[data-murah]', promo).hidden = !v || !murah;
  };
  promo.addEventListener('input', kira); promo.addEventListener('change', kira); addEventListener('pageshow', kira); kira();
}
const borong = $('[data-borong]');
if (borong) {
  const box = $('[data-tangga]', borong), tpl = $('template', borong), hasil = $('[data-hasil]', borong), D = borong.dataset, tambahB = $('[data-tambah-t]', borong); let no = 0;
  const kira = () => {
    const rows = $$('.bg-r', box).map(r => [parseInt($('[data-q]', r).value) || 0, sen($('[data-h]', r).value)]).filter(x => x[0] > 1 && x[1] > 0).sort((a, b) => a[0] - b[0]), all = [[1, +D.harga], ...rows];
    hasil.replaceChildren(...all.map(([q, h], i) => { const d = el('div', 'hb-h'), next = all[i + 1]?.[0], u = h - D.kos; d.append(el('span', '', next ? (next - 1 > q ? `${q} - ${next - 1}` : `${q}`) : `${q}+`), el('b', '', rm(h)), el('span', u < 0 ? 'rugi' : 'untung', rm(u))); return d; }));
    $('[data-rugi-t]', borong).hidden = !all.some(x => x[1] < D.kos); tambahB.hidden = $$('.bg-r', box).length >= +D.had;
  };
  const tambah = (q = '', h = '', fokus) => { const r = tpl.content.firstElementChild.cloneNode(true), a = $('[data-q]', r), b = $('[data-h]', r); a.name = `tiers[${no}][qty]`; b.name = `tiers[${no++}][price]`; a.value = q; b.value = h; box.append(r); if (fokus) a.focus(); };
  JSON.parse(D.borong).forEach(x => tambah(...x)); tambahB.addEventListener('click', () => { tambah('', '', true); kira(); });
  box.addEventListener('click', e => { if (e.target.closest('[data-buang-t]')) { e.target.closest('.bg-r').remove(); kira(); } }); borong.addEventListener('input', kira); kira();
}

/* ---------- peraturan courier ---------- */
$$('[data-peraturan]').forEach(f => {
  const box = s => $(`input[name="states[]"][value="${s}"]`, f), all = b => JSON.parse(b.dataset.negeri).map(box);
  const mark = () => $$('[data-negeri]', f).forEach(b => b.setAttribute('aria-pressed', all(b).every(i => i.checked)));
  f.addEventListener('click', e => { const b = e.target.closest('[data-negeri]'); if (!b) return; const l = all(b), v = !l.every(i => i.checked); l.forEach(i => { i.checked = v; }); mark(); });
  f.addEventListener('change', mark); mark();
});
document.addEventListener('click', e => {
  const b = e.target.closest('[data-isi]'), f = b && $('#p-baru form'); if (!f) return; const d = JSON.parse(b.dataset.isi); f.reset();
  $$('input[type=checkbox]', f).forEach(i => { i.checked = (d[i.name.replace('[]', '')] || []).includes(i.value); }); if (d.kg_from) f.kg_from.value = d.kg_from; f.dispatchEvent(new Event('change'));
});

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
    const [g, d] = $$('.bil input', r), max = +r.dataset.jangka, n = i => parseInt(i?.value) || 0;
    if (!d) put(g, n(g)); else if (n(g) + n(d) > max) { const other = from === g ? d : g; put(other, max - n(from || d)); }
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

/* ---------- komisen ---------- */
const kom = $('[data-komisen]');
if (kom && kom.extra) {
  const show = () => { const v = Math.round((parseFloat(kom.extra.value) || 0) * 100), t = +kom.dataset.komisen + v, o = $('[data-bayar-k]', kom); o.textContent = rm(t); o.classList.toggle('turun', t < 0); $('[data-sebab-k]', kom).hidden = !v; };
  kom.addEventListener('input', show); show();
}
/* Staf yang dipilih dah ada nama sendiri. */
$$('[data-penjual]').forEach(f => { const u = $('[name=user]', f), n = $('[data-nama]', f), l = $('[data-login]', f), show = () => { n.hidden = !!(u && u.value); if (l) l.hidden = n.hidden; $('input', n).required = !n.hidden; }; u && u.addEventListener('change', show); show(); });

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

/* ---------- import Excel ---------- */
const muat = $('[data-muat]');
if (muat) {
  const z = $('.lepas', muat), t = $('[data-muat-t]', muat), asal = t.textContent;
  ['dragenter', 'dragover'].forEach(k => z.addEventListener(k, () => z.classList.add('atas-z'))); ['dragleave', 'drop'].forEach(k => z.addEventListener(k, () => z.classList.remove('atas-z')));
  muat.file.addEventListener('change', () => { if (!muat.file.files.length) return; t.textContent = `${t.dataset.sibuk}: ${muat.file.files[0].name}`; z.classList.add('sibuk'); muat.requestSubmit(); });
  addEventListener('pageshow', e => { if (e.persisted) { t.textContent = asal; z.classList.remove('sibuk'); muat.file.value = ''; } });
}
$('[data-jalan-x]')?.addEventListener('submit', e => { const b = $('button', e.target), s = $('span', b); s.textContent = b.dataset.sibuk; b.classList.add('sibuk'); });

/* ---------- bundle ---------- */
const set = $('[data-bundle]');
if (set) {
  const box = $('[data-baris-b]', set), tpl = $('template', set), pan = $('#p-produk'), find = $('[data-tapis-b]', pan), opts = $$('[data-id]', pan), has = id => $(`[data-b="${id}"]`, box), put = (k, v) => $(`[data-${k}]`, set).textContent = v;
  const sum = () => {
    const all = $$('[data-b]', box).map(r => [opts.find(o => o.dataset.id === r.dataset.b).dataset, Math.max(0, parseInt($('input', r).value) || 0)]), tot = k => all.reduce((t, [d, n]) => t + d[k] * n, 0);
    const asing = tot('harga'), kos = tot('kos'), harga = sen(set.elements.price.value), gap = asing - harga, laba = harga - kos, j = $('[data-jimat-b]', set), u = $('[data-untung-b]', set), ada = harga > 0 && all.length > 0;
    put('asing', rm(asing)); put('harga-b', rm(harga)); put('kos-b', rm(kos)); u.textContent = ada ? rm(laba) : '-'; u.className = ada ? (laba < 0 ? 'rugi' : 'untung') : '';
    const lb = $('span', j); lb.dataset.asal ??= lb.textContent; lb.textContent = ada && gap < 0 ? lb.dataset.lebih : lb.dataset.asal; $('strong', j).textContent = ada ? rm(Math.abs(gap)) + (asing && gap > 0 ? ` (${Math.round(gap / asing * 100)}%)` : '') : '-';
    const lu = u.previousElementSibling; lu.dataset.asal ??= lu.textContent; lu.textContent = ada && laba < 0 ? lu.dataset.rugi : lu.dataset.asal;
    // Isi satu bundle mesti datang dari gudang yang sama, jadi kira setiap gudang dulu.
    const ada2 = all.map(([d, n]) => JSON.parse(d.ada).map(x => n ? Math.floor(x / n) : 0));
    put('boleh-b', (all.length ? ada2[0].reduce((t, _, g) => t + Math.min(...ada2.map(x => x[g])), 0) : 0).toLocaleString('en'));
    $('[data-kosong-b]', set).hidden = all.length > 0; $('[data-ada-b]', set).hidden = !all.length; opts.forEach(o => o.setAttribute('aria-pressed', !!has(o.dataset.id))); $('[data-simpan]', set).disabled = all.reduce((t, [, n]) => t + n, 0) < 2;
  };
  const add = (id, n) => {
    const o = opts.find(o => o.dataset.id === String(id)); if (!o || has(id)) return;
    const r = tpl.content.firstElementChild.cloneNode(true), d = o.dataset, q = $('input', r), x = $('[data-buang-b]', r); r.dataset.b = id;
    $('.pic', r).replaceWith($('.pic', o).cloneNode(true)); $('strong', r).textContent = d.nama; $('.kelabu', r).textContent = d.sku; q.name = `parts[${id}]`; q.value = n; q.setAttribute('aria-label', `${q.dataset.n}, ${d.nama}`); x.setAttribute('aria-label', `${x.dataset.n} ${d.nama}`); box.append(r);
  };
  JSON.parse(set.dataset.bundle).forEach(x => add(...x));
  set.addEventListener('click', e => { const b = e.target.closest('[data-langkah],[data-buang-b]'); if (!b) return; if ('langkah' in b.dataset) { const i = $('input', b.parentNode); i.value = Math.min(999, Math.max(1, (parseInt(i.value) || 0) + +b.dataset.langkah)); } else b.closest('[data-b]').remove(); sum(); });
  pan.addEventListener('click', e => { const o = e.target.closest('[data-id]'); if (!o) return; const r = has(o.dataset.id); r ? r.remove() : add(o.dataset.id, 1); sum(); });
  find.addEventListener('input', () => { const w = find.value.toLowerCase().split(/\s+/).filter(Boolean); let n = 0; opts.forEach(o => { o.hidden = !w.every(x => o.dataset.kata.includes(x)); n += !o.hidden; }); $('[data-tiada-b]', pan).hidden = n > 0; });
  [find, ...$$('input', set)].forEach(i => i.type !== 'file' && i.addEventListener('keydown', e => e.key === 'Enter' && e.preventDefault()));
  set.addEventListener('focusin', e => e.target.matches('[data-b] input') && e.target.select());
  set.addEventListener('input', sum); addEventListener('pageshow', sum); sum();
}

/* ---------- imbas: pengimbas USB, kamera, bunyi ---------- */
document.addEventListener('keydown', e => e.key === 'Enter' && e.target.matches('[data-tahan-enter]') && e.preventDefault());
// Barcode EAN kadang dibaca tanpa sifar di depan, jadi sifar dibuang pada kedua-dua belah.
const kod = v => { const t = String(v).trim().toUpperCase(); return /^\d{8,14}$/.test(t) ? t.replace(/^0+/, '') : t; };
let bunyi;
const bip = ok => {
  try {
    bunyi ??= new AudioContext(); bunyi.resume();
    (ok ? [[880, 0, .09]] : [[220, 0, .16], [180, .2, .24]]).forEach(([f, at, len]) => { const o = bunyi.createOscillator(), g = bunyi.createGain(), t = bunyi.currentTime + at; o.type = ok ? 'sine' : 'square'; o.frequency.value = f; g.gain.setValueAtTime(ok ? .25 : .14, t); g.gain.exponentialRampToValueAtTime(.001, t + len); o.connect(g).connect(bunyi.destination); o.start(t); o.stop(t + len); });
  } catch {}
  navigator.vibrate?.(ok ? 40 : [120, 60, 120]);
};
const imb = $('[data-imbas]');
if (imb) {
  const inp = $('[data-kod]', imb), form = imb.closest('form'), kam = $('[data-kamera]', imb), vid = $('video', kam), say = $('[data-kam-teks]', kam), sw = $('[data-kam-suis]', imb), packing = form.matches('[data-pack]');
  const usb = matchMedia('(pointer: fine)').matches;
  // Kod terakhir dibawa ke halaman seterusnya, sebab kamera masih menghala ke label yang sama.
  let hidup = false, giliran = 0, akhir = [sessionStorage.getItem('kod-akhir') || '', 0], terima = c => { inp.value = c; form.requestSubmit(); };
  if (usb) inp.focus({ preventScroll: true });
  // Pengimbas USB menaip ke mana-mana, jadi huruf pertama terus dibawa ke kotak imbas.
  document.addEventListener('keydown', e => { if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey && !$('dialog[open]') && !e.target.closest('input, select, textarea') && e.key !== ' ') inp.focus({ preventScroll: true }); });
  if ($('[data-bunyi=ok]')) bip(true); else if ($('.mesej.salah')) bip(false);

  const baca = async () => {
    const F = ['qr_code', 'code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'upc_e'];
    try { const ada = await BarcodeDetector.getSupportedFormats(); if (['qr_code', 'code_128', 'ean_13'].every(f => ada.includes(f))) { const d = new BarcodeDetector({ formats: F.filter(f => ada.includes(f)) }); return async () => (await d.detect(vid))[0]?.rawValue; } } catch {}
    // iPhone dan sesetengah browser tiada pembaca sendiri. Pembaca kita hanya dimuat turun bila perlu.
    if (!window.ZXingWASM) await new Promise((ok, no) => { const s = el('script'); s.src = imb.dataset.lib; s.onload = ok; s.onerror = no; document.head.append(s); });
    ZXingWASM.prepareZXingModule({ overrides: { locateFile: () => imb.dataset.wasm } });
    const c = el('canvas'), x = c.getContext('2d', { willReadFrequently: true });
    return async () => { const r = Math.min(1, 1280 / vid.videoWidth); c.width = vid.videoWidth * r; c.height = vid.videoHeight * r; x.drawImage(vid, 0, 0, c.width, c.height); return (await ZXingWASM.readBarcodes(x.getImageData(0, 0, c.width, c.height), { formats: ['QRCode', 'Code128', 'Code39', 'EAN13', 'EAN8', 'UPCA', 'UPCE'], maxNumberOfSymbols: 1 }))[0]?.text; };
  };
  const tutup = () => { hidup = false; giliran++; vid.srcObject?.getTracks().forEach(t => t.stop()); vid.srcObject = null; };
  const buka = async () => {
    const g = ++giliran; hidup = true; kam.hidden = false; kam.classList.remove('gagal'); sw.setAttribute('aria-pressed', 'true'); sessionStorage.setItem('kamera', '1');
    try {
      if (!navigator.mediaDevices) throw Object.assign(new Error(), { name: 'Selamat' });
      const s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } });
      if (g !== giliran) return s.getTracks().forEach(t => t.stop());
      vid.srcObject = s; await vid.play(); const lihat = await baca(); say.textContent = T('Point the camera at the code'); akhir[1] = Date.now() + 600;
      while (g === giliran) {
        const c = vid.videoWidth ? await lihat().catch(() => null) : null, now = Date.now();
        // Kod yang sama hanya diterima lagi selepas ia hilang dari kamera, supaya satu barang tak dikira dua kali.
        if (c && g === giliran) { const baru = c !== akhir[0] || now - akhir[1] > 900; akhir = [c, now]; sessionStorage.setItem('kod-akhir', c); if (baru) terima(c); }
        await new Promise(ok => setTimeout(ok, 120));
      }
    } catch (e) {
      if (g !== giliran) return;
      tutup(); kam.classList.add('gagal'); sessionStorage.removeItem('kamera'); sw.setAttribute('aria-pressed', 'false');
      say.textContent = T(e.name === 'Selamat' ? 'The camera only works on a secure (https) address.' : e.name === 'NotAllowedError' ? 'The camera is not allowed. Allow it in the browser settings.' : 'No camera was found.');
    }
  };
  sw.addEventListener('click', () => { if (hidup) { tutup(); kam.hidden = true; sw.setAttribute('aria-pressed', 'false'); sessionStorage.removeItem('kamera'); } else buka(); });
  addEventListener('pagehide', tutup);
  if (sessionStorage.getItem('kamera')) buka();

  /* Kaunter: troli, bayaran dan jualan yang ditahan. */
  if (form.matches('[data-kaunter]')) {
    const kad = $$('[data-id]', form), P = new Map(kad.map(k => [k.dataset.id, { k, id: k.dataset.id, tangga: JSON.parse(k.dataset.tangga), ada: +k.dataset.ada, nama: k.dataset.nama, kod: JSON.parse(k.dataset.kod2).map(kod) }]));
    const troli = $('.kn-t', form), baris = $('[data-baris]', form), kata = $('[data-kata]', form), bar = $('.kn-bar', form), byr = $('#p-bayar'), KUNCI = `kaunter-${form.dataset.kaunter}`, TAHAN = KUNCI + '-tahan', F = form.elements;
    const simpan = (k, v) => { try { v ? localStorage.setItem(k, JSON.stringify(v)) : localStorage.removeItem(k); } catch {} }, baca2 = k => { try { return JSON.parse(localStorage.getItem(k)); } catch { return null; } };
    const isi = new Map(); let jumlah = 0; const kp = kupon(form, () => kira());
    const set = (id, n, d, c) => { isi.clear(); Object.entries(n || {}).forEach(([k, v]) => P.has(k) && P.get(k).ada && isi.set(k, Math.min(P.get(k).ada, +v || 1))); F.discount_text.value = d || ''; kp.set(c); };
    const cakap = (t, ok) => { kata.hidden = ok && kam.hidden; kata.textContent = say.textContent = t; kata.className = 'imb-t ' + (ok ? 'ya' : 'tak'); kam.classList.toggle('silap', !ok); };
    const ikon = d => { const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), p = document.createElementNS(s.namespaceURI, 'path'); s.setAttribute('class', 'ico'); Object.entries({ width: 20, height: 20, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': 1.9, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }).forEach(([k, v]) => s.setAttribute(k, v)); p.setAttribute('d', d); s.append(p); return s; };
    const TOLAK = 'M5 12h14', TAMBAH = 'M12 5v14M5 12h14', DUIT = $('[data-bayar] path', form).getAttribute('d');
    const palang = bil => { const t = (baca2(TAHAN) || []).length; bar.hidden = !bil && !t; $('[data-bil]', bar).textContent = bil || !t ? T(':n in the cart', { n: bil }) : T(':n on hold', { n: t }); $('[data-total]', bar).hidden = !bil; };
    const satu = id => {
      const p = P.get(id), d = el('div', 'kn-i'), n = el('div'), b = el('div', 'bil'), i = el('input'), but = (x, c, t, g) => { const e = el('button', 'bt ' + c); e.type = 'button'; e.dataset.ubah = x; e.setAttribute('aria-label', `${T(t)} ${p.nama}`); e.append(ikon(g)); return e; };
      d.dataset.baris2 = id; n.append(el('strong', '', p.nama), el('span', 'kelabu')); i.type = 'number'; i.name = `qty[${id}]`; i.min = 1; i.max = p.ada; i.inputMode = 'numeric'; i.setAttribute('aria-label', `${T('Quantity')}, ${p.nama}`);
      b.append(but(-1, 'x', 'Less', TOLAK), i, but(1, 'l', 'More', TAMBAH)); d.append($('.pic', p.k).cloneNode(true), n, b, el('b')); return d;
    };
    const kira = () => {
      let sub = 0, bil = 0; $$('[data-baris2]', baris).forEach(r => isi.has(r.dataset.baris2) || r.remove());
      isi.forEach((n, id) => { let r = $(`[data-baris2="${id}"]`, baris); if (!r) { r = satu(id); baris.append(r); } const t = P.get(id).tangga, h = anak(t, n), v = n * h, i = $('input', r), g = $('.kelabu', r); g.textContent = h < t[0][1] ? T(':rm each', { rm: rm(h) }) : rm(h); g.classList.toggle('jimat', h < t[0][1]); sub += v; bil += n; if (document.activeElement !== i) i.value = n; $(':scope > b', r).textContent = rm(v); });
      const t = F.discount_text.value.trim().replace(',', '.'), kod = kp.off(sub), pot = Math.min(sub - kod, Math.max(0, /%$/.test(t) ? Math.round(sub * (parseFloat(t) || 0) / 100) : sen(t))); jumlah = sub - kod - pot; F.phone.required = kp.telefon();
      F.discount.value = pot; F.expected.value = jumlah; $('[data-sub]', form).textContent = rm(sub); $$('[data-total]', form).forEach(e => e.textContent = rm(jumlah));
      P.forEach(p => { const n = isi.get(p.id), e = $('[data-n]', p.k); e.hidden = !n; e.textContent = n || ''; p.k.classList.toggle('pilih', !!n); });
      $('[data-kosong]', form).hidden = bil > 0; $('[data-jumlah]', form).hidden = !bil; $$('[data-bayar], [data-simpan], [data-kosongkan]', form).forEach(b => b.disabled = !bil); palang(bil); bil || troli.classList.remove('buka-k');
      simpan(KUNCI, bil ? { q: Object.fromEntries(isi), d: F.discount_text.value, c: kp.kod() } : null); tunai();
    };
    const tambah = (id, n = 1) => { const p = P.get(id), k = isi.get(id) || 0; if (k + n > p.ada) { bip(false); cakap(T('Only :n of :p left here.', { n: p.ada, p: p.nama }), false); return false; } k + n > 0 ? isi.set(id, k + n) : isi.delete(id); kata.hidden = true; kira(); return true; };
    const tapis = () => { const q = inp.value.trim().toLowerCase(); let n = 0; P.forEach(p => { p.k.hidden = !p.k.dataset.kata2.includes(q); n += !p.k.hidden; }); $('[data-tiada]', form).hidden = n > 0; };
    terima = v => {
      const c = kod(v); if (!c) return; const siap = () => { inp.value = ''; tapis(); };
      let p = [...P.values()].find(p => p.kod.includes(c)); const nampak = [...P.values()].filter(p => !p.k.hidden); if (!p && inp.value && nampak.length === 1) p = nampak[0];
      if (!p) { bip(false); cakap(T(':c was not found.', { c: v.trim() }), false); inp.select(); return; }
      siap(); if (tambah(p.id)) { bip(true); cakap(T(':p added', { p: p.nama }), true); }
    };
    // Bayaran. Tunai dibundarkan kepada 5 sen terdekat.
    const lima = () => Math.round(jumlah / 5) * 5;
    const tunai = () => {
      const by = F.pay_by.value === 'cash', perlu = by ? lima() : jumlah, beri = F.tendered.value.trim() === '' ? perlu : sen(F.tendered.value), r = $('[data-bundar]', byr), b = $('[data-baki]', byr); $('[data-perlu]', byr).textContent = rm(perlu); r.hidden = perlu === jumlah; r.textContent = T('Rounded from :rm', { rm: rm(jumlah) }); $('[data-tunai]', byr).hidden = !by; $('[data-rujuk]', byr).hidden = by;
      b.classList.toggle('kurang', beri < perlu); $('span', b).textContent = T(beri < perlu ? 'Still short' : 'Change'); $('b', b).textContent = rm(Math.abs(beri - perlu)); $('[data-siap]', byr).disabled = by && beri < perlu;
    };
    const cepat = () => { const v = [...new Set([lima(), ...[500, 1000, 2000, 5000, 10000].map(k => Math.ceil(lima() / k) * k)])].filter(x => x > 0).slice(0, 4); $('[data-cepat]', byr).replaceChildren(...v.map((x, k) => { const b = el('button', 'bt'); b.type = 'button'; b.dataset.beri = (x / 100).toFixed(2); b.append(ikon(k ? DUIT : 'M5 12.500l4.500 4.500L19 7.500'), k ? rm(x).replace('.00', '') : T('Exact')); return b; })); };
    const tel = $('.kn-d', byr), buka2 = async () => { if (!await kp.sedia()) return bip(false); if (F.phone.required) tel.open = true; cepat(); tunai(); open('p-bayar'); if (usb) { F.tendered.focus(); F.tendered.select(); } };
    // Jualan yang ditahan sementara pelanggan ambil barang lain. Disimpan dalam peranti ini sahaja.
    const tahan = () => { const a = baca2(TAHAN) || [], box = $('[data-tahan]', form); box.hidden = !a.length; palang([...isi.values()].reduce((t, y) => t + y, 0)); box.replaceChildren(...a.map((x, i) => { const b = el('button', 'bt'), n = Object.values(x.q).reduce((t, y) => t + y, 0); b.type = 'button'; b.dataset.sambung = i; b.append(ikon('M8 5v14l11-7z'), `${T('Continue')} ${x.t} (${n})`); return b; })); };
    const tolak = () => { const a = baca2(TAHAN) || []; a.push({ q: Object.fromEntries(isi), d: F.discount_text.value, c: kp.kod(), t: new Date().toTimeString().slice(0, 5) }); simpan(TAHAN, a.slice(-8)); set(0, {}); kira(); };
    form.addEventListener('click', e => {
      const at = s => e.target.closest(s); let b;
      if ((b = at('.kn-k'))) tambah(b.dataset.id) && bip(true);
      if ((b = at('[data-ubah]'))) tambah(b.closest('[data-baris2]').dataset.baris2, +b.dataset.ubah);
      if (at('[data-bayar]')) buka2();
      if ((b = at('[data-beri]'))) { F.tendered.value = b.dataset.beri; tunai(); }
      if (at('[data-simpan]')) { tolak(); tahan(); }
      if (at('[data-kosongkan]')) { set(0, {}); kira(); }
      if ((b = at('[data-sambung]'))) { const a = baca2(TAHAN) || [], [x] = a.splice(+b.dataset.sambung, 1); simpan(TAHAN, a.length ? a : null); if (isi.size) tolak(); set(0, x.q, x.d, x.c); kira(); tahan(); troli.classList.add('buka-k'); }
      if (at('[data-troli-buka]')) troli.classList.add('buka-k'); if (at('[data-troli-tutup]')) troli.classList.remove('buka-k');
    });
    form.addEventListener('input', e => { if (e.target === inp) { kata.hidden = true; return tapis(); } if (e.target.closest('.kn-i')) { const id = e.target.closest('[data-baris2]').dataset.baris2, n = parseInt(e.target.value) || 0; if (n > 0) isi.set(id, Math.min(P.get(id).ada, n)); } kira(); });
    form.addEventListener('change', e => { if (e.target.closest('.kn-i')) { e.target.value = isi.get(e.target.closest('[data-baris2]').dataset.baris2); } if (e.target.name === 'pay_by') { tunai(); if (usb && e.target.value === 'cash') F.tendered.focus(); } });
    form.addEventListener('focusin', e => e.target.matches('.kn-i input') && e.target.select());
    form.addEventListener('keydown', e => { if (e.key !== 'Enter' || !e.target.matches('input')) return; if (e.target === inp) { e.preventDefault(); terima(inp.value); } else if (!e.target.closest('#p-bayar')) e.preventDefault(); });
    F.phone.addEventListener('invalid', () => { tel.open = true; });
    addEventListener('keydown', e => { if (e.key === 'F2' && isi.size && !$('dialog[open]')) { e.preventDefault(); buka2(); } });
    const cp = $('[data-cari-pelanggan]', form); mataGuna(form, kp, cp.dataset.cariPelanggan); F.phone.addEventListener('change', async () => { try { const c = await (await fetch(`${cp.dataset.cariPelanggan}?phone=${encodeURIComponent(F.phone.value)}`, { headers: { Accept: 'application/json' } })).json(); if (c.name && !F.name.value) F.name.value = c.name; } catch {} });
    // Kalau jualan ditolak, troli dipulihkan daripada borang. Kalau halaman hanya dibuka semula, daripada peranti.
    const lama = JSON.parse(form.dataset.lama), dulu = 'baru' in form.dataset ? null : baca2(KUNCI);
    Object.keys(lama.qty).length ? set(0, lama.qty, lama.discount, lama.coupon) : dulu && set(0, dulu.q, dulu.d, dulu.c); kira(); tahan();
    addEventListener('pageshow', e => e.persisted && location.reload());
  }

  /* Pack: kira setiap barang yang masuk ke dalam parcel. */
  if (packing) {
    const rows = $$('[data-item]', form).map(r => ({ r, codes: JSON.parse(r.dataset.kod2).map(kod), need: +r.dataset.perluN, set: r.dataset.set, tiap: +r.dataset.setN, setKod: JSON.parse(r.dataset.setKod || '[]').map(kod), n: 0, name: r.dataset.nama, i: $('input', r) })), all = rows.reduce((t, x) => t + x.need, 0), kata = $('[data-kata]', form), siap = $('[data-siap]', form), label = JSON.parse(form.dataset.label).map(kod);
    const cakap = (t, ok) => { kata.textContent = t; kata.className = 'imb-t ' + (ok ? 'ya' : 'tak'); say.textContent = t; kam.classList.toggle('silap', !ok); };
    const kira = () => { let t = 0; rows.forEach(x => { t += x.n; x.i.value = x.n; $('[data-kira]', x.r).textContent = x.n; x.r.classList.toggle('penuh', x.n === x.need); $('[data-pk="-1"]', x.r).disabled = !x.n; $$('[data-pk]:not([data-pk="-1"])', x.r).forEach(b => b.disabled = x.n === x.need); }); $('[data-jum-k]', form).textContent = t; $('[data-bar]', form).style.width = t / all * 100 + '%'; siap.disabled = t < all; return t === all; };
    terima = v => {
      const c = kod(v); inp.value = ''; if (!c || form.dataset.sent) return;
      if (label.includes(c)) return;
      const hit = rows.filter(x => x.codes.includes(c)), x = hit.find(x => x.n < x.need);
      rows.forEach(y => y.r.classList.remove('baru'));
      const sets = rows.filter(x => x.setKod.includes(c));
      if (!hit.length && sets.length) {
        // Satu imbasan bundle mengisi semua barang di dalamnya.
        const g = Object.values(Object.groupBy ? Object.groupBy(sets, x => x.set) : sets.reduce((o, x) => ((o[x.set] ??= []).push(x), o), {})).find(g => g.every(x => x.n + x.tiap <= x.need)), nama = sets[0].r.dataset.setNama;
        if (!g) return bip(false), cakap(T('Too many. :p is already in the parcel.', { p: nama }), false);
        g.forEach(x => { x.n += x.tiap; x.r.classList.add('baru'); }); bip(true); cakap(nama, true);
        if (kira()) { cakap(T('Saving'), true); form.requestSubmit(siap); }
        return;
      }
      if (!hit.length) return bip(false), cakap(T(':c is not in this order. Take it out.', { c: v.trim() }), false);
      if (!x) return bip(false), cakap(T('Too many. :p only needs :n.', { p: hit[0].name, n: hit.reduce((t, y) => t + y.need, 0) }), false);
      x.n++; bip(true); x.r.classList.add('baru'); x.r.scrollIntoView({ block: 'nearest' }); cakap(T(':p, :a of :b', { p: x.name, a: x.n, b: x.need }), true);
      if (kira()) { cakap(T('Saving'), true); form.requestSubmit(siap); }
    };
    inp.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); terima(inp.value); } });
    form.addEventListener('click', e => { const b = e.target.closest('[data-pk]'); if (!b) return; const x = rows.find(x => x.r.contains(b)), was = x.n; x.n = Math.max(0, Math.min(x.need, x.n + +b.dataset.pk)); form.hand.value = Math.max(0, +form.hand.value + x.n - was); if (kira()) cakap(T('Everything is in. Press Packed.'), true); });
    addEventListener('pageshow', kira); kira();
  }
}

/* ---------- resit dan syif kaunter ---------- */
// Dalam bingkai tersembunyi, supaya juruwang tak tinggalkan skrin jualan. Telefon buka resit dalam tab baru.
if ($('[data-resit-cetak]') && self !== top) addEventListener('load', () => document.fonts.ready.then(() => print()));
document.addEventListener('click', e => { const a = e.target.closest('[data-resit]'); if (!a || !matchMedia('(pointer: fine)').matches || e.ctrlKey || e.metaKey) return; e.preventDefault(); $('#bingkai-resit')?.remove(); const f = el('iframe'); f.id = 'bingkai-resit'; f.title = ''; f.style.cssText = 'position:fixed;width:0;height:0;border:0;visibility:hidden'; f.src = a.href; document.body.append(f); });
if ($('[data-buka-terus]')) open($('[data-buka-terus]').closest('dialog').id);
$$('[data-kira-laci]').forEach(f => { const b = $('[data-beza]', f), i = f.counted, kira = () => { const d = sen(i.value) - f.dataset.kiraLaci; b.hidden = i.value.trim() === ''; b.classList.toggle('kurang', d < 0); $('span', b).textContent = T(d ? (d < 0 ? 'Short' : 'Over') : 'Balanced'); $('b', b).textContent = rm(Math.abs(d)); }; i.addEventListener('input', kira); kira(); });
$('[data-elok]') && document.addEventListener('change', e => { if (e.target.name === 'reason') $('[data-elok] [type=checkbox]').checked = e.target.value !== 'damaged'; });

/* ---------- senarai ambil ---------- */
const pick = $('[data-ambil-k]');
if (pick) {
  const ralat = t => { $('.mesej')?.remove(); const m = el('div', 'mesej salah'); m.setAttribute('role', 'alert'); m.append(el('div', '', t)); $('#isi').prepend(m); m.scrollIntoView({ block: 'nearest' }); bip(false); };
  const lukis = d => {
    let need = 0, got = 0, dah = 0;
    d.lines.forEach(([id, n, g]) => {
      need += n; got += Math.min(n, g); n === g && dah++;
      const f = $(`[data-am="${id}"]`); if (!f) return; const b = $('.am-t', f);
      f.dataset.need = n; f.dataset.got = g; f.classList.toggle('dah', n === g); f.classList.toggle('kurang', g > 0 && g < n); f.classList.toggle('lebih', g > n);
      $('.am-q b', f).textContent = n.toLocaleString('en'); $('[data-am-teks]', f).textContent = g > n ? T('put back :n', { n: g - n }) : g && g < n ? T(':n short', { n: n - g }) : T('units');
      b.value = n === g && n ? 0 : n; b.setAttribute('aria-pressed', n === g);
    });
    $('[data-dah]', pick).textContent = dah; $('[data-semua-n]', pick).textContent = d.lines.length; $('[data-got]', pick).textContent = got.toLocaleString('en'); $('[data-need]', pick).textContent = need.toLocaleString('en'); $('[data-bar]', pick).style.width = (need ? got / need * 100 : 0) + '%';
  };
  const simpan = async (f, qty) => {
    if (f.dataset.jalan) return; f.dataset.jalan = 1; const d = new FormData(f); d.set('qty', qty);
    try { const r = await fetch(pick.dataset.url, { method: 'POST', body: d, headers: { Accept: 'application/json' } }), j = await r.json(); if (!r.ok) throw Object.assign(new Error(j.message), { kita: r.status === 422 }); $('.mesej.salah')?.remove(); lukis(j); bip(true); return true; }
    catch (e) { ralat(e.kita ? e.message : T('Not saved. Check the internet connection and try again.')); } finally { delete f.dataset.jalan; }
  };
  document.addEventListener('submit', async e => {
    const f = e.target; if (!f.matches('[data-am], [data-ada-f]')) return;
    e.preventDefault(); e.stopImmediatePropagation(); f.closest('dialog')?.close(); simpan(f, f.matches('[data-am]') ? e.submitter?.value ?? f.dataset.need : f.qty.value);
  }, true);
  document.addEventListener('click', e => { const b = e.target.closest('[data-ada-ini]'); if (!b) return; const f = b.closest('[data-am]'), p = $('[data-ada-f]'); p.product.value = f.dataset.am; $('[data-ada-nama]', p).textContent = $('.am-n strong', f).textContent; $('[data-ada-need]', p).textContent = f.dataset.need; p.qty.max = f.dataset.need; p.qty.value = f.dataset.got > 0 ? f.dataset.got : ''; p.qty.focus(); });
}

/* ---------- pindah stok antara gudang ---------- */
const pdh = $('[data-pindah]');
if (pdh) {
  const box = $('[data-baris-b]', pdh), tpl = $('template', pdh), pan = $('#p-produk'), find = $('[data-tapis-b]', pan), opts = $$('[data-id]', pan), from = pdh.elements.from, to = pdh.elements.to, has = id => $(`[data-b="${id}"]`, box), num = n => n.toLocaleString('en');
  const stok = o => JSON.parse(o.dataset.stok)[from.value] || 0, val = r => parseInt($('.bil input', r).value) || 0;
  const list = () => { const w = find.value.toLowerCase().split(/\s+/).filter(Boolean); let n = 0; opts.forEach(o => { const a = stok(o); $('[data-ada-p]', o).textContent = num(a); o.hidden = !(a || has(o.dataset.id)) || !w.every(x => o.dataset.kata.includes(x)); n += !o.hidden; o.setAttribute('aria-pressed', !!has(o.dataset.id)); }); $('[data-tiada-b]', pan).hidden = n > 0; };
  const sum = () => {
    let u = 0, bad = false; const all = $$('[data-b]', box);
    all.forEach(r => { const a = stok(opts.find(o => o.dataset.id === r.dataset.b)), n = val(r), s = $('[data-semua-u]', r), x = n > a; u += n; bad ||= x || n < 1; s.textContent = s.dataset.n.replace(':n', num(a)); s.hidden = !a; $('[data-lebih-u]', r).hidden = !x; r.classList.toggle('lebih', x); });
    $('[data-jenis]', pdh).textContent = num(all.length); $('[data-unit]', pdh).textContent = num(u); $('[data-kosong-b]', pdh).hidden = all.length > 0; $('[data-simpan]', pdh).disabled = !all.length || bad || from.value === to.value; list();
  };
  const add = (id, n) => {
    const o = opts.find(o => o.dataset.id === String(id)); if (!o || has(id)) return;
    const r = tpl.content.firstElementChild.cloneNode(true), d = o.dataset, q = $('.bil input', r), x = $('[data-buang-b]', r); r.dataset.b = id;
    $('.pic', r).replaceWith($('.pic', o).cloneNode(true)); $('strong', r).textContent = d.nama; $('.kelabu', r).textContent = d.sku; q.name = `items[${id}]`; q.value = n; q.setAttribute('aria-label', `${q.dataset.n}, ${d.nama}`); x.setAttribute('aria-label', `${x.dataset.n} ${d.nama}`); box.append(r);
  };
  JSON.parse(pdh.dataset.pindah).forEach(x => add(...x));
  pdh.addEventListener('click', e => {
    const b = e.target.closest('[data-langkah],[data-buang-b],[data-semua-u]'); if (!b) return; const r = b.closest('[data-b]'), i = $('.bil input', r);
    if ('langkah' in b.dataset) i.value = Math.max(1, (parseInt(i.value) || 0) + +b.dataset.langkah); else if ('semuaU' in b.dataset) i.value = stok(opts.find(o => o.dataset.id === r.dataset.b)); else r.remove(); sum();
  });
  pan.addEventListener('click', e => { const o = e.target.closest('[data-id]'); if (!o) return; const r = has(o.dataset.id); r ? r.remove() : add(o.dataset.id, 1); sum(); });
  find.addEventListener('input', list); find.addEventListener('keydown', e => e.key === 'Enter' && e.preventDefault());
  // Dua pilihan tak boleh sama: yang satu lagi bertukar tempat.
  let was = [from.value, to.value];
  [from, to].forEach((s, k) => s.addEventListener('change', () => { if (from.value === to.value) (k ? from : to).value = was[k]; was = [from.value, to.value]; sum(); }));
  pdh.addEventListener('focusin', e => e.target.matches('.bil input') && e.target.select()); pdh.addEventListener('keydown', e => e.key === 'Enter' && e.target.matches('input') && e.preventDefault());
  pdh.addEventListener('input', sum); addEventListener('pageshow', sum); sum();
}

/* ---------- e-Invois: muat semula sementara LHDN menyemak, makin lama makin jarang ---------- */
if ($('[data-segar]')) {
  let n = 0; try { const k = 'segar' + location.pathname; n = +sessionStorage.getItem(k) || 0; sessionStorage.setItem(k, n + 1); } catch {}
  const lagi = () => document.querySelector('dialog[open]') || document.hidden ? setTimeout(lagi, 5000) : location.reload();
  setTimeout(lagi, [5, 8, 15, 30][n] * 1000 || 60000);
}

/* ---------- waktu kerja ---------- */
const wkt = $('[data-waktu]');
if (wkt) {
  const jam = li => [...li.querySelectorAll('[type=time]')], tanda = () => wkt.querySelectorAll('li').forEach(li => { const [a, b] = jam(li); li.querySelector('small').textContent = !a.value || !b.value || a.value < b.value ? '' : a.value === b.value ? wkt.dataset.penuh : wkt.dataset.esok; });
  wkt.addEventListener('input', tanda);
  // Hari buka yang pertama jadi contoh untuk yang lain.
  wkt.querySelector('[data-samakan]').addEventListener('click', () => { const r = [...wkt.querySelectorAll('li')].filter(li => li.querySelector('[type=checkbox]').checked); if (!r[0]) return; const v = jam(r[0]).map(x => x.value); r.forEach(li => jam(li).forEach((x, k) => x.value = v[k])); tanda(); });
}
const ttp = $('[data-tutup-teks]');
if (ttp) {
  const d = ttp.dataset, isi = { name: d.pembeli, nama: d.pembeli, shop: d.kedai, kedai: d.kedai, open: d.bila, buka: d.bila }, t = ttp.querySelector('textarea');
  t.addEventListener('input', () => ttp.querySelector('[data-contoh]').textContent = (t.value.trim() || t.defaultValue).replace(/\{(\w+)\}/g, (m, k) => isi[k.toLowerCase()] ?? m));
}
})();
