/* Labmania mockup: Non Operation › Expense & Kasbon: Input Expense dan Expense List dengan Expense Report satu pintu.
   Dokumen: docs-to-be/fr-nfr-expense-satu-pintu.md (ESP-); permintaan: input/Invoice & Pengajuan/2026-12-22-expense-report-satu-pintu-non-operation/.
   Laporan program tetap memakai db.er, aturan simpan (erSimpan), dan approval di mod-pengajuan-biaya.js; file ini menyediakan pintu masuk, form, dan daftar.
   Dimuat setelah modul lain supaya id data contoh modul lain tidak bergeser. */
'use strict';
  // ---------- Data contoh ----------
  const XL_COA = ['6106 · Biaya Administrasi', '6105 · Biaya Pemasaran', '6102 · Biaya Transport & Akomodasi', '6103 · Biaya Konsumsi']; // dari COA contoh di core.js
  const XL_ST = { menunggu_finance: ['Menunggu Approval Finance', 'menunggu'], menunggu_management: ['Menunggu Approval Management', 'menunggu'], disetujui: ['Disetujui', 'paid'],
    ditolak_finance: ['Ditolak Finance', 'ditolak'], ditolak_management: ['Ditolak Management', 'ditolak'] };
  const XL_MAX_BARIS = 30, XL_MAX_BUKTI = 2, XL_MAX_MB = 5;
  db.kpr = []; // Kasbon PR yang sudah dibayar
  db.xl = []; // Direct Expense dan Expense Report Kasbon PR
  // Contoh isi Master Bank (ms_bank: coa_bank, nama) untuk tujuan pengembalian Kasbon PR (ESP-15).
  const XL_BANK = { bca: ['1101-xx-01', 'Bank BCA PT LabMania'], mandiri: ['1101-xx-02', 'Bank Mandiri PT LabMania'] };
  // Akun yang didebit saat kasbon dibayar, sama dengan RpSources::debitLines (ESP-16).
  const xlCoaKas = k => [k.coa || '1103-01-14', 'Akun Kasbon'];
  const xlNo = (kode, iso) => { const key = `${kode}-${iso.slice(0, 4)}`, n = (codeSeq[key] || 0) + 1; codeSeq[key] = n; return `${key}-${String(n).padStart(5, '0')}`; };
  {
    const sales = (db.user.find(u => u.username === 'user.dua') || db.user[0]).id, fin = (db.user.find(u => roleOf(u) === 'Keuangan') || db.user[0]).id, mgr = db.user[0].id;
    // Item kasbon: [deskripsi, qty, harga, indeks COA, spesifikasi]. COA dan spesifikasi mengikuti item PR (ESP-FR-28).
    const kpr = (tgl, pr, perlu, ket, items) => { const rows = items.map(([desk, qty, harga, coa = 0, spek = '']) => ({ desk, qty, harga, spek, coa: XL_COA[coa] }));
      const k = { id: uid(), nomor: xlNo('KS', tgl), pr, tgl, bank: 'BCA', norek: '000-000-0001', anrek: 'Contoh pemilik rekening', perlu, desk: perlu, ket, rows, total: rows.reduce((s, r) => s + r.qty * r.harga, 0), by: sales }; db.kpr.push(k); return k; };
    const k1 = kpr('2026-11-12', 'PR26110001', 'Alat tulis kantor', 'Stok meja front office', [['Kertas A4 80 gsm', 10, 55000, 0, 'A4, 80 gsm, per rim'], ['Tinta printer hitam', 2, 125000, 0, 'Botol 100 ml']]);
    kpr('2026-12-03', 'PR26120001', 'Perbaikan AC ruang rapat', 'Servis dan isi freon', [['Jasa servis AC', 2, 150000, 0, 'AC split 1,5 PK'], ['Isi freon', 1, 350000, 0, 'R32']]);
    kpr('2026-12-10', 'PR26120004', 'Konsumsi rapat bulanan', 'Rapat evaluasi Desember', [['Paket makan siang', 15, 35000, 3, 'Nasi kotak']]);
    const doc = (jenis, k, tgl, info, rows, phase, lain) => db.xl.push(Object.assign({ id: uid(), nomor: xlNo('ER', tgl), jenis, kas: k ? k.id : null, tgl, info, ketSel: '', phase, by: sales, alasan: '', apprBy: '', apprAt: '', log: [],
      rows: rows.map(([desk, qty, harga, coa, bukti], i) => ({ tgl, desk, qty, harga, coa: XL_COA[coa], bukti: bukti ? [bukti] : [], ket: '', kena: false, spek: k ? k.rows[i].spek : '', kQty: k ? k.rows[i].qty : 0, kHarga: k ? k.rows[i].harga : 0 })), ppn: 0, pph: 0, pphJenis: '23', kTotal: k ? k.total : 0, real: rows.reduce((s, r) => s + r[1] * r[2], 0) }, lain));
    doc('kasbon', k1, '2026-11-18', 'Realisasi alat tulis kantor', [['Kertas A4 80 gsm', 10, 52000, 0, 'nota-kertas.pdf'], ['Tinta printer hitam', 2, 125000, 0, 'nota-tinta.jpg']], 'disetujui', { ketSel: 'Harga kertas turun', apprBy: mgr, apprAt: '2026-11-20 14:10', status: 'kembali' });
    doc('direct', null, '2026-11-25', 'Pengiriman dokumen ke customer', [['Kurir dokumen', 1, 85000, 0, '']], 'menunggu_management', { apprBy: fin, apprAt: '2026-11-26 09:30' });
    doc('direct', null, '2026-12-08', 'Parkir dan tol kunjungan customer', [['Tol pulang pergi', 1, 62000, 2, ''], ['Parkir', 1, 15000, 2, '']], 'ditolak_finance', { apprBy: fin, apprAt: '2026-12-09 10:05', alasan: 'Lampirkan struk tol' });
    // status: pengembalian lebih kasbon (kembali, verif, selesai). rp: status Request Payment untuk lebih expense, sama dengan RpSources::state di aplikasi.
    const k4 = kpr('2026-12-11', 'PR26120005', 'Cetak kartu nama', 'Kartu nama tim sales', [['Kartu nama', 10, 40000, 1, 'Art carton 260 gsm, per box']]);
    const k5 = kpr('2026-12-11', 'PR26120006', 'Galon dan air minum', 'Kebutuhan pantry', [['Air galon', 20, 22000, 0, '19 liter']]);
    const k6 = kpr('2026-12-12', 'PR26120007', 'Servis printer', 'Printer ruang admin', [['Jasa servis printer', 1, 300000, 0, 'Printer laser']]);
    doc('kasbon', k4, '2026-12-14', 'Realisasi cetak kartu nama', [['Kartu nama', 10, 46000, 1, 'nota-kartu-nama.jpg']], 'disetujui', { ketSel: 'Harga cetak naik', apprBy: mgr, apprAt: '2026-12-16 11:20', rp: { state: 'belum' }, ppn: 50600, pph: 9200 });
    db.xl[db.xl.length - 1].rows[0].kena = true;
    doc('kasbon', k5, '2026-12-14', 'Realisasi air minum', [['Air galon', 17, 22000, 0, 'nota-galon.jpg']], 'disetujui', { ketSel: 'Tiga galon batal dikirim', apprBy: mgr, apprAt: '2026-12-16 11:25', status: 'verif', kembali: { bank: 'bca', tgl: '2026-12-17', files: ['bukti-transfer-galon.jpg'], at: '2026-12-17 15:40' } });
    doc('kasbon', k6, '2026-12-15', 'Realisasi servis printer', [['Jasa servis printer', 1, 385000, 0, 'nota-servis.jpg']], 'disetujui', { ketSel: 'Biaya servis naik karena roller ikut diganti', apprBy: mgr, apprAt: '2026-12-17 09:15', rp: { state: 'diajukan', pgj: 'PGJ2612001' } });
  }
  // Hak awal contoh: role yang boleh membuat Expense Report program juga mendapat Input Expense (Q-ESP-02, usulan). Direktur dan Admin sudah mendapat semua menu.
  Object.values(db.akses).forEach(a => { if (a.er && a.er.a && !a.xl) a.xl = { v: true, a: true, m: true }; });
  db.akses[roleIdOf('Keuangan')].xlAll = { v: true };

  // ---------- Aturan ----------
  Object.assign(state, { xlTahap: 1, xlPop: 'isi', xlJenis: 'all', xlRb: 'belum', xlBaru: null, xlf: null, xlSel: null, xp: null });
  const xlById = id => db.xl.find(x => x.id === id);
  const xlKas = x => db.kpr.find(k => k.id === x.kas);
  const xlMine = x => x.by === state.me || isSuper();
  const xlTotal = rows => rows.reduce((s, r) => s + Math.round((Number(r.qty) || 0) * (Number(r.harga) || 0)), 0);
  const xlBadge = x => `<span class="badge st-pb-${XL_ST[x.phase][1]}">${XL_ST[x.phase][0]}</span>`;
  const xlRevisi = x => x.phase.startsWith('ditolak') && xlMine(x) && can('xl', 'm');
  const xlKprBuka = () => db.kpr.filter(k => xlMine(k) && !db.xl.some(x => x.kas === k.id));
  const xlPbBuka = () => db.pb.filter(canBuatEr); // ESP-FR-02: aturan yang sama dengan menu Expense Report
  const xlSumber = () => [
    can('xl', 'a') && { k: 'kpr', label: 'Kasbon PR', rows: xlKprBuka(), kosong: 'Belum ada Kasbon PR yang perlu dilaporkan.', bantu: 'Kasbon PR muncul di sini setelah dibayar.',
      cari: 'Cari no kasbon, no PR, keperluan…', isi: k => [k.nomor, k.pr, k.perlu, k.ket], tgl: k => k.tgl },
    can('er', 'a') && { k: 'pb', label: 'Pengajuan Biaya', rows: xlPbBuka(), kosong: 'Belum ada kasbon Pengajuan Biaya yang perlu dilaporkan.', bantu: 'Kasbon program muncul di sini setelah berstatus Paid. Direct Payment tidak memerlukan Expense Report.',
      cari: 'Cari no kasbon, program, keperluan…', isi: p => [p.nomor, pjById(p.pj).nomor, paketOf(mpOf(pjById(p.pj))).judul, p.desk, userName(p.by)], tgl: p => p.tanggal }
  ].filter(Boolean);

  // ---------- Popup Tambah Expense Report (ESP-FR-01 – ESP-FR-08) ----------
  const XP_HAL = 10;
  function xlPopup() {
    const s = xlSumber(); if (!s.length) return toast('Anda tidak punya hak membuat Expense Report', 'warn');
    state.xp = { tab: (s.find(x => x.rows.length) || s[0]).k, q: '', page: 1 };
    openModal({ title: 'Tambah Expense Report', wide: 'x', info: true, body: `<p class="hint top">Pilih kasbon yang akan dilaporkan.</p><div id="xp"></div>`,
      onMount: form => { xpRender();
        form.addEventListener('input', e => { if (e.target.id === 'xp-q') { state.xp.q = e.target.value; state.xp.page = 1; $('#xp-list').innerHTML = xpList(); } });
        form.addEventListener('keydown', e => { if (e.target.getAttribute('role') !== 'tab' || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
          const t = [...form.querySelectorAll('[role=tab]')], i = t.indexOf(e.target), n = { ArrowLeft: i - 1, ArrowRight: i + 1, Home: 0, End: t.length - 1 }[e.key];
          e.preventDefault(); xpTab(t[(n + t.length) % t.length].dataset.tab); }); } });
  }
  const xpNow = () => xlSumber().find(x => x.k === state.xp.tab);
  function xpRender() {
    const s = xlSumber(), now = xpNow();
    $('#xp').innerHTML = `<div class="tabs xp-tabs" role="tablist" aria-label="Sumber kasbon">${s.map(x => `<button type="button" class="tab ${x === s.find(y => y.k === now.k) ? 'active' : ''}" role="tab" id="xp-t-${x.k}" aria-controls="xp-p" aria-selected="${x.k === now.k}" tabindex="${x.k === now.k ? 0 : -1}" data-act="xp-tab" data-tab="${x.k}">${x.label}<span class="nav-count" aria-label="${x.rows.length} kasbon">${x.rows.length}</span></button>`).join('')}</div>
      <div role="tabpanel" id="xp-p" aria-labelledby="xp-t-${now.k}"><div class="toolbar xp-bar"><div class="search">${SEARCH_ICON}<input type="search" class="input" id="xp-q" value="${esc(state.xp.q)}" placeholder="${now.cari}" aria-label="Cari ${now.label}"></div></div>
      <div id="xp-list" aria-live="polite">${xpList()}</div></div>`;
  }
  function xpTab(k) { Object.assign(state.xp, { tab: k, q: '', page: 1 }); xpRender(); $(`#xp-t-${k}`).focus(); }
  function xpList() {
    const now = xpNow(), P = state.xp;
    if (state.xlPop === 'muat') return `<div class="xp-info" role="status"><b>Memuat ${now.label}…</b></div>`;
    if (state.xlPop === 'gagal') return `<div class="xp-info" role="alert"><b>Data ${now.label} gagal diambil.</b><p>Periksa koneksi, lalu coba lagi. Tab lain tetap dapat dibuka.</p><button type="button" class="btn btn-outline" data-act="xp-ulang">Coba lagi</button></div>`;
    if (state.xlPop === 'kosong' || !now.rows.length) return `<div class="xp-info"><b>${now.kosong}</b><p>${now.bantu}</p></div>`;
    const kw = P.q.trim().toLowerCase(), rows = now.rows.filter(r => !kw || now.isi(r).some(v => String(v || '').toLowerCase().includes(kw))).sort((a, b) => now.tgl(b).localeCompare(now.tgl(a)) || b.nomor.localeCompare(a.nomor));
    if (!rows.length) return `<div class="xp-info"><b>Tidak ada kasbon yang cocok dengan “${esc(P.q.trim())}”.</b><p>Coba nomor kasbon atau kata lain.</p></div>`;
    const hal = Math.ceil(rows.length / XP_HAL), dari = (P.page - 1) * XP_HAL, slice = rows.slice(dari, dari + XP_HAL), pb = now.k === 'pb';
    const tombol = r => `<button type="button" class="btn btn-accent sm" data-act="xp-proses" data-id="${r.id}" aria-label="Proses Report ${esc(r.nomor)}">Proses Report</button>`;
    return `<div class="table-wrap"><table class="table xp-t"><thead><tr><th class="num">#</th><th>No. Kasbon</th><th>Tanggal</th>${pb ? '<th>Program</th><th>Keperluan</th><th>Pengaju</th>' : '<th>Keperluan</th><th>Keterangan</th>'}<th class="money">Jumlah (Rp)</th><th class="er-act">Aksi</th></tr></thead><tbody>
      ${slice.map((r, i) => { const pj = pb && pjById(r.pj);
        return `<tr><td class="num">${dari + i + 1}</td><td><span class="code"><b>${esc(r.nomor)}</b></span>${pb ? '' : `<br><span class="muted">PR ${esc(r.pr)}</span>`}</td><td>${fmtTgl(now.tgl(r))}</td>
          ${pb ? `<td><span class="code">${esc(pj.nomor)}</span><br><span class="muted">${esc(paketOf(mpOf(pj)).judul)} · ${PB_KAT[r.kat]}</span></td><td>${esc(r.desk)}</td><td>${esc(userName(r.by))}</td>` : `<td>${esc(r.perlu)}</td><td>${esc(r.ket)}</td>`}
          <td class="money"><b>${Number(r.total).toLocaleString('id-ID')}</b></td><td class="er-act">${tombol(r)}</td></tr>`; }).join('')}</tbody></table></div>
      <div class="pager"><span>Menampilkan ${dari + 1} sampai ${dari + slice.length} dari ${rows.length} kasbon</span>${hal > 1 ? `<div class="pg-btns"><button type="button" class="pg" data-act="xp-hal" data-n="-1" ${P.page === 1 ? 'disabled' : ''} aria-label="Sebelumnya">‹</button><span>${P.page} / ${hal}</span><button type="button" class="pg" data-act="xp-hal" data-n="1" ${P.page === hal ? 'disabled' : ''} aria-label="Berikutnya">›</button></div>` : ''}</div>`;
  }

  // ---------- Input Expense dan Expense List ----------
  // Kontrol mockup, bukan bagian aplikasi: membandingkan dua tahap dan melihat keadaan popup tanpa server.
  const xlPratinjau = () => `<div class="xl-prev" role="group" aria-label="Pratinjau mockup"><b>Pratinjau mockup</b>
      ${[[1, 'Tahap 1: daftar terpisah'], [2, 'Tahap 2: daftar gabungan']].map(([n, l]) => `<button type="button" class="er-pill ${state.xlTahap === n ? 'on' : ''}" data-act="xl-tahap" data-n="${n}" aria-pressed="${state.xlTahap === n}">${l}</button>`).join('')}
      ${state.view === 'xl' ? `<label>Isi popup ${selectFilter('fxlpop', 'Keadaan popup', state.xlPop, [['isi', 'Data contoh'], ['kosong', 'Kosong'], ['muat', 'Memuat'], ['gagal', 'Gagal']])}</label>` : ''}</div>`;
  const xlGabung = () => state.xlTahap === 2 && can('er');
  const xlTab = () => state.erTab;
  // Tab Pengembalian Kasbon dan Lebih Expense: Kasbon PR sejak Tahap 1; laporan program ikut di Tahap 2 (ESP-FR-21, ESP-FR-24, ESP-FR-13).
  const xlLihatSaja = f => e => (state.view !== 'xl' || xlMine(e)) && f(e);
  const xlUrut = l => l.sort((a, b) => b.apprAt.localeCompare(a.apprAt));
  const xlPk = () => xlUrut(db.xl.concat(xlGabung() ? erPk() : []).filter(xlLihatSaja(e => !!e.status && erSel(e) > 0)));
  const xlRb = () => xlUrut(db.xl.filter(x => x.rp).concat(xlGabung() ? erRb() : []).filter(xlLihatSaja(() => true)));
  const XL_RP = { belum: ['Menunggu Diajukan', 'menunggu', 'belum'], ditolak: ['Ditolak di Request Payment', 'ditolak', 'belum'], diajukan: ['Diajukan ke Request Payment', 'disetujui', 'proses'], disetujui: ['Waiting Payment', 'disetujui', 'proses'], dibayar: ['Dibayar', 'paid', 'selesai'] };
  const xlRbGrup = e => (e.rp ? XL_RP[e.rp.state][2] : e.status === 'selesai' ? 'selesai' : 'belum');
  const xlRbBadge = e => (e.rp ? `<span class="badge st-pb-${XL_RP[e.rp.state][1]}">${XL_RP[e.rp.state][0]}</span>${e.rp.pgj ? `<br><span class="muted">${esc(e.rp.pgj)}</span>` : ''}${e.rp.alasan ? `<br><span class="neg">${esc(e.rp.alasan)}</span>` : ''}` : e.status === 'selesai' ? '<span class="badge st-pb-paid">Dibayar</span>' : '<span class="badge st-pb-menunggu">Menunggu Dibayar</span>');
  const viewXl = () => {
    const own = state.view === 'xl', tab = xlTab(), pk = xlPk(), rb = xlRb(), baru = own && !xlGabung() && erById(state.xlBaru);
    const n = (l, s) => l.filter(e => e.status === s).length, g = k => rb.filter(e => xlRbGrup(e) === k).length;
    const t = (k, l, c) => `<button type="button" class="tab ${tab === k ? 'active' : ''}" aria-pressed="${tab === k}" data-act="er-tab" data-tab="${k}">${l}${c ? `<span class="nav-count">${c}</span>` : ''}</button>`;
    const aksi = own ? `${can('xl', 'a') ? '<button type="button" class="btn btn-outline" data-act="xl-direct">+ Tambah Expense</button>' : ''}${xlSumber().length ? '<button type="button" class="btn btn-accent" data-act="xl-report">+ Tambah Expense Report</button>' : ''}` : '';
    const pills = tab === 'pk' ? erPills([['kembali', 'Perlu Upload', n(pk, 'kembali')], ['verif', 'Menunggu Verifikasi', n(pk, 'verif')], ['selesai', 'Selesai', n(pk, 'selesai')]], state.erPk, 'er-pk')
      : tab === 'rb' ? erPills([['belum', 'Belum Diproses', g('belum')], ['proses', 'Diproses', g('proses')], ['selesai', 'Dibayar', g('selesai')]], state.xlRb, 'xl-rb') : '';
    return `${xlPratinjau()}${pageHead(own ? 'Input Expense' : 'Expense List', own ? 'Expense dan Expense Report yang Anda ajukan.' : 'Expense dan Expense Report dari semua pengaju.', state.xlTahap === 2 ? 'ESP-FR-10 – ESP-FR-15' : tab === 'pk' ? 'ESP-FR-21 – ESP-FR-23' : tab === 'rb' ? 'ESP-FR-24' : 'ESP-FR-01 – ESP-FR-09', aksi)}
      ${baru ? `<div class="notice xl-baru" role="status"><span><b>${esc(baru.nomor)} tersimpan</b> dan menunggu approval Finance. Laporan program tercatat di menu Pengajuan Biaya › Expense Report.</span><button type="button" class="btn btn-outline" data-act="er-view" data-id="${baru.id}">Lihat Laporan</button></div>` : ''}
      <div class="card"><div class="tabs xl-tabs">${t('ls', 'Laporan Expense', 0)}${t('pk', 'Pengembalian Kasbon', n(pk, 'kembali'))}${t('rb', 'Lebih Expense', g('belum') + g('proses'))}</div>${pills}
      ${toolbar('Cari no dokumen, no kasbon, keterangan, nama…', false, xlGabung() && tab === 'ls' ? selectFilter('fxljenis', 'Jenis laporan', state.xlJenis, [['all', 'Semua jenis'], ['direct', 'Direct Expense'], ['kasbon', 'Kasbon PR'], ['program', 'Pengajuan Biaya']]) : '')}
      <div id="list">${listXl()}</div>${tab === 'ls' ? '' : `<p class="hint er-foot">${tab === 'pk' ? 'Laporan muncul di sini setelah disetujui dengan sisa kasbon.' : 'Lebih expense Kasbon PR dibayar Finance lewat Request Payment. Tab ini hanya memantau statusnya.'}${xlGabung() ? '' : ' Laporan Pengajuan Biaya ada di menu Pengajuan Biaya › Expense Report.'}</p>`}</div>`;
  };
  // Satu bentuk baris untuk kedua jenis laporan; status dan aksi tetap milik modul asal (ESP-FR-12).
  const xlRows = () => {
    const own = state.view === 'xl';
    const np = db.xl.filter(x => !own || xlMine(x)).map(x => ({ id: x.id, jenis: x.jenis, nomor: x.nomor, asal: x.jenis === 'direct' ? 'Direct Expense' : `Kasbon PR · ${xlKas(x).nomor}`, tgl: x.tgl, by: x.by, real: x.real, ket: x.info, badge: xlBadge(x),
      appr: x.apprBy ? userName(x.apprBy) : '', apprAt: x.apprAt, tolak: x.alasan, sisa: (x.status && x.status !== 'selesai') || (x.rp && x.rp.state !== 'dibayar') ? erSel(x) : 0, revisi: xlRevisi(x), actL: 'xl-view', actR: 'xl-rev' }));
    const pr = !xlGabung() ? [] : (own && !isSuper() ? db.er.filter(erMine) : db.er).map(e => { const l = erLastAppr(e);
      return { id: e.id, jenis: 'program', nomor: e.nomor, asal: `Pengajuan Biaya · ${kasOf(e).nomor}`, prog: pjById(kasOf(e).pj).nomor, tgl: e.tanggal, by: e.by, real: e.real, ket: e.ket, badge: erBadge(e), appr: l ? userName(l.oleh) : '', apprAt: l ? l.at : '',
        tolak: e.status === 'ditolak' ? e.alasanTolak : '', sisa: ['kembali', 'verif', 'reimburse'].includes(e.status) ? erSel(e) : 0, revisi: e.status === 'ditolak' && erMine(e), actL: 'er-view', actR: 'er-rev' }; });
    return np.concat(pr).sort((a, b) => b.tgl.localeCompare(a.tgl) || b.nomor.localeCompare(a.nomor));
  };
  function listXlSelisih(pk) {
    const rows = (pk ? xlPk().filter(e => e.status === state.erPk) : xlRb().filter(e => xlRbGrup(e) === state.xlRb)).filter(e => matches([e.nomor, kasOf(e).nomor, erAsal(e)[1], kasOf(e).desk, userName(e.by)]));
    const btn = (act, e, label, utama) => `<button type="button" class="btn ${utama ? 'btn-accent' : 'btn-outline'} sm" data-act="${act}" data-id="${e.id}" aria-label="${label} ${esc(e.nomor)}">${label}</button>`;
    if (!rows.length && !state.q) return `<div class="dash-empty"><b>Tidak ada laporan di sub-tab ini.</b> ${pk ? { kembali: 'Laporan muncul setelah disetujui dengan sisa kasbon.', verif: 'Laporan muncul setelah pemohon mengirim bukti transfer.', selesai: 'Laporan muncul setelah Finance memverifikasi bukti transfer.' }[state.erPk] : { belum: 'Laporan muncul setelah disetujui dengan lebih expense.', proses: 'Laporan muncul setelah Finance memproses pembayarannya.', selesai: 'Laporan muncul setelah dibayar.' }[state.xlRb]}</div>`;
    return listBlock(rows, [NO_COL,
      { label: 'No. Expense / No. Kasbon', render: e => `<span class="code"><b>${esc(e.nomor)}</b></span><br><span class="er-tag">${esc(kasOf(e).nomor)}</span>` },
      { label: 'Sumber', render: e => `${e.jenis ? 'Kasbon PR' : 'Pengajuan Biaya'}<br><span class="muted">${esc(erAsal(e)[1])}</span>` },
      { label: 'Keperluan / Pemohon', render: e => `<div class="er-ket">${esc(kasOf(e).desk)}<br><span class="muted">${esc(userName(e.by))}</span>${pk && e.status === 'kembali' && e.vNote ? `<br><span class="neg">Ditolak Finance: ${esc(e.vNote)}</span>` : ''}</div>` },
      { label: 'Tanggal Approval', render: e => fmtTgl(e.apprAt.slice(0, 10)) },
      { label: pk ? 'Kelebihan Kasbon' : 'Hutang Expense', cls: 'money', render: e => rp(Math.abs(erSel(e))) },
      { label: 'Status', render: e => (pk ? erKbBadge(e) : xlRbBadge(e)) },
      { label: 'Aksi', cls: 'er-act', render: e => pk ? (erBolehUp(e) ? btn('er-up', e, 'Upload Bukti', true) : btn('er-up', e, 'Lihat')) : !e.rp && e.status === 'reimburse' && canErPay() ? btn('er-reimb', e, 'Tandai Dibayar', true) : btn(e.rp ? 'xl-view' : 'er-view', e, 'Lihat') }]);
  }
  function listXl() {
    if (xlTab() !== 'ls') return listXlSelisih(xlTab() === 'pk');
    const rows = xlRows().filter(r => (!xlGabung() || state.xlJenis === 'all' || r.jenis === state.xlJenis) && matches([r.nomor, r.asal, r.prog, r.ket, userName(r.by)]));
    const btn = (act, r, label, utama) => `<button type="button" class="btn ${utama ? 'btn-accent' : 'btn-outline'} sm" data-act="${act}" data-id="${r.id}" aria-label="${label} ${esc(r.nomor)}">${label}</button>`;
    return listBlock(rows, [NO_COL,
      { label: 'No Dokumen', render: r => `<span class="code"><b>${esc(r.nomor)}</b></span><br><span class="muted">${esc(r.asal)}${r.prog ? `<br>${esc(r.prog)}` : ''}</span>` },
      { label: 'Tanggal', render: r => fmtTgl(r.tgl) },
      { label: 'Nama Pemohon', render: r => esc(userName(r.by)) },
      { label: 'Total Realisasi', cls: 'money', render: r => rp(r.real) },
      { label: 'Approval', render: r => r.appr ? `${esc(r.appr)}<br><span class="muted">${fmtTgl(r.apprAt.slice(0, 10))}</span>` : '<span class="muted">-</span>' },
      { label: 'Keterangan', render: r => `<div class="er-ket">${esc(r.ket)}${r.tolak ? `<br><span class="neg">Alasan ditolak: ${esc(r.tolak)}</span>` : ''}</div>` },
      { label: 'Status', render: r => `${r.badge}${r.sisa ? `<br><span class="muted">${r.sisa > 0 ? 'Lebih kasbon' : 'Lebih expense'} ${rp(Math.abs(r.sisa))}</span>` : ''}` },
      { label: 'Aksi', cls: 'er-act', render: r => (r.revisi ? btn(r.actR, r, 'Revisi', true) : btn(r.actL, r, 'Lihat')) }]);
  }

  // ---------- Form Expense: Direct, Kasbon PR (ELP-FR-06 – ELP-FR-11), dan Pengajuan Biaya (ESP-FR-05) ----------
  const xlBaris = () => ({ tgl: todayIso, desk: '', spek: '', qty: 1, harga: '', coa: '', bukti: [], ket: '', kena: false });
  function xlForm(k, x = null) {
    const rows = x ? clone(x.rows) : k ? k.rows.map(r => Object.assign(xlBaris(), r, { kQty: r.qty, kHarga: r.harga })) : [xlBaris()];
    if (!x && rows.length === 1) rows[0].kena = true; // satu item: Kena PPh langsung tercentang, sama dengan Sendigs
    state.xlf = { edit: x ? x.id : null, kas: k ? k.id : null, tgl: x ? x.tgl : todayIso, info: x ? x.info : k ? k.perlu : '', ketSel: x ? x.ketSel : '', ppn: x ? x.ppn : 0, pph: x ? x.pph : 0, pphJenis: x ? x.pphJenis : '23', rows };
    // Rekening tujuan reimburse terisi dari kasbon dan dapat diubah (ESP-FR-25).
    ['bank', 'norek', 'anrek'].forEach(f => { state.xlf[f] = (x || k || {})[f] || ''; });
    go('xlForm');
  }
  // Kasbon Pengajuan Biaya memakai form yang sama dengan Kasbon PR (ESP-FR-32). COA mengikuti kategori biaya; approval tetap aturan ER.
  function xlPbForm(p, e = null) {
    const coa = ER_COA[p.kat].join(' · ');
    const rows = (e ? e.rows : p.items.map(r => ({ key: r.key, item: r.item, kQty: r.qty, kHarga: r.harga, kTotal: r.total, qty: r.qty, harga: r.harga, nota: [], ket: '' })))
      .map((r, _, semua) => Object.assign({ tgl: todayIso, spek: '', kena: !e && semua.length === 1 }, r, { coa, desk: r.item, bukti: r.nota.slice() }));
    state.xlf = { edit: e ? e.id : null, pb: p.id, tgl: todayIso, info: e ? e.ket : p.desk, ketSel: e ? e.alasan : '', ppn: (e && e.ppn) || 0, pph: (e && e.pph) || 0, pphJenis: (e && e.pphJenis) || '23', rows,
      bank: (e && e.bank) || p.bank || '', norek: (e && e.norek) || p.norek || '', anrek: (e && e.anrek) || p.nmRek || '' };
    go('xlForm');
  }
  // Sumber kasbon dalam satu bentuk untuk form: nomor, total, dan batas berkas tiap jenis.
  const xlSrc = F => {
    if (F.pb) { const p = db.pb.find(y => y.id === F.pb), pj = pjById(p.pj);
      return { pb: p, nomor: p.nomor, total: p.total, mb: 2, maks: Infinity, accept: '.pdf,.jpg,.jpeg,.png', info: [['Program', `${pj.nomor} · ${paketOf(mpOf(pj)).judul}`], ['Kategori', PB_KAT[p.kat]]],
        hint: 'Item mengikuti kasbon. Isi 0 pada Qty bila item tidak jadi dibeli. Bukti JPG, PNG, atau PDF, maksimal 2 MB per file.' }; }
    const k = F.kas && db.kpr.find(y => y.id === F.kas), batas = { mb: XL_MAX_MB, maks: XL_MAX_BUKTI, accept: '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx', hint: `Maksimal ${XL_MAX_BARIS} baris dan ${XL_MAX_BUKTI} bukti per baris (${XL_MAX_MB} MB per file).` };
    return k ? Object.assign({ kpr: k, nomor: k.nomor, total: k.total, info: [['No. PR', k.pr]] }, batas, { hint: `Item, akun COA, dan spesifikasi mengikuti PR. Isi 0 pada Qty bila item tidak jadi dibeli. Maksimal ${XL_MAX_BUKTI} bukti per baris (${XL_MAX_MB} MB per file).` }) : Object.assign({ info: [] }, batas);
  };
  const xlWajib = (r, S) => !!(S.pb || S.kpr) && xlTotal([r]) > 0; // bukti wajib
  const xlSelTxt = d => (d > 0 ? 'Lebih kasbon, harus dikembalikan' : d < 0 ? 'Expense melebihi kasbon' : 'Sesuai kasbon');
  const xlSelCls = d => `sel ${d > 0 ? 'lebih' : d < 0 ? 'kurang' : ''}`; // warna baris selisih, sama dengan Sendigs
  // PPN dan PPh mengikuti Sendigs (ESP-FR-30, ESP-FR-31): realisasi = dibayar ke vendor sebelum PPN dan sudah dipotong PPh.
  // Kode akun disalin dari Sendigs sebagai contoh; akun Labmania belum ditetapkan (Q-ESP-10).
  const XL_PAJAK = { ppn: ['1106-01-06', 'PPN Masukan'], 21: ['2104-01-02', 'Hutang PPh 21'], 23: ['2104-01-03', 'Hutang PPh 23'] };
  // PPh dibagi ke item yang dicentang Kena PPh, proporsional; sisa pembulatan di item terakhir.
  function xlAlokasi(rows, pph) {
    const out = rows.map(() => 0), kena = rows.map((r, i) => (r.kena && xlTotal([r]) > 0 ? i : -1)).filter(i => i >= 0), dasar = xlTotal(kena.map(i => rows[i]));
    let sisa = pph;
    kena.forEach((i, n) => { out[i] = n === kena.length - 1 ? sisa : Math.round(pph * xlTotal([rows[i]]) / dasar); sisa -= out[i]; });
    return out;
  }
  // Angka ringkasan form. Selisih dibandingkan dengan yang benar-benar dibayar ke vendor.
  const xlAngka = (F, S) => { const real = xlTotal(F.rows), ppn = Number(F.ppn) || 0, pph = Number(F.pph) || 0;
    return { real, ppn, pph, biaya: real + pph, vendor: real + ppn, selisih: S.nomor ? S.total - real - ppn : 0 }; };
  // Preview jurnal di bawah form. Kasbon PR mengikuti ExpenseLap::journal di aplikasi: kasbon dikredit sebesar yang terpakai, tanpa baris piutang.
  const XL_HUTANG = ['9999-99-99', 'Hutang Reimburse'];
  function xlJurnal(F, S) {
    const real = xlTotal(F.rows), tgl = F.tgl || todayIso;
    if (!(real > 0)) return `<p class="muted">${S.nomor ? 'Jurnal' : 'Alokasi'} tampil setelah qty dan harga diisi.</p>`;
    const A = xlAngka(F, S), alokasi = xlAlokasi(F.rows, A.pph), pphMasuk = alokasi.some(n => n > 0);
    const awas = A.pph && !pphMasuk ? '<span class="neg">PPh diisi, tetapi belum ada item yang dicentang Kena PPh.</span> ' : '';
    if (S.pb) return erJtable(erJrows(S.total, real, S.pb.kat, S.nomor, { ppn: A.ppn, pph: A.pph, pphJenis: F.pphJenis }), tgl, { hint: awas + ER_JHINT });
    const rows = F.rows.map((r, i) => { const [coa, acc] = r.coa ? r.coa.split(' · ') : ['-', 'COA belum dipilih'];
      return { coa, acc, desc: r.desk.trim() || 'Deskripsi belum diisi', d: xlTotal([r]) + alokasi[i], k: 0 }; }).filter(r => r.d > 0);
    if (A.ppn) rows.push({ coa: XL_PAJAK.ppn[0], acc: XL_PAJAK.ppn[1], desc: 'PPN', d: A.ppn, k: 0 });
    const [coaPph, accPph] = XL_PAJAK[F.pphJenis];
    if (!S.kpr) {
      if (A.pph) rows.push({ coa: coaPph, acc: accPph, desc: `PPh ${F.pphJenis} (dipotong)`, d: -A.pph, k: 0 });
      return erJtable(rows, tgl, { satu: true, hint: `${awas}Alokasi mengikuti COA tiap baris. Akun pajak masih contoh.` });
    }
    if (A.pph) rows.push({ coa: coaPph, acc: accPph, desc: `PPh ${F.pphJenis} (dipotong)`, d: 0, k: A.pph });
    const pakai = Math.min(S.total, A.vendor), sisa = A.selisih;
    const [coaKas, accKas] = xlCoaKas(S.kpr);
    rows.push({ coa: coaKas, acc: accKas, desc: `Pelunasan kasbon ${S.nomor}`, d: 0, k: pakai });
    if (sisa < 0) rows.push({ coa: XL_HUTANG[0], acc: XL_HUTANG[1], desc: 'Lebih expense (reimburse ke pemohon)', d: 0, k: -sisa, cls: 'r' });
    return erJtable(rows, tgl, { hint: `${awas}${sisa > 0 ? `Sisa kasbon ${rp(sisa)} tetap tercatat di akun kasbon sampai dikembalikan. ` : ''}Akun kasbon mengikuti akun yang didebit saat kasbon dibayar. Akun pajak masih contoh. Tanggal jurnal final mengikuti tanggal approval Management.` });
  }
  const viewXlForm = () => {
    const F = state.xlf; if (!F) { state.view = 'xl'; return viewXl(); }
    const S = xlSrc(F), pb = !!S.pb, kas = !!S.nomor, direct = !pb && !kas, x = F.edit && (pb ? erById(F.edit) : xlById(F.edit)), tolak = x && (pb ? x.alasanTolak : x.alasan), A = xlAngka(F, S), d = A.selisih;
    const a = (n, i) => `aria-label="${n} baris ${i + 1}"`, ro = (l, v, cls = '') => field(l, `<input class="input ${cls}" value="${esc(v)}" aria-label="${l}" readonly>`);
    // Kolom tiap jenis (ESP-FR-27 – ESP-FR-30): item kasbon terkunci dengan kasbon awal di sampingnya; hanya Direct Expense yang barisnya bebas.
    const txt = (n, i, v, label, max) => `<input class="input sm" name="${n}-${i}" maxlength="${max}" value="${esc(v)}" ${a(label, i)}>`;
    const tglIn = (r, i) => `<td><input class="input sm" type="date" name="t-${i}" value="${esc(r.tgl)}" ${a('Tanggal', i)}></td>`;
    const angkaIn = (r, i) => `<td class="money"><input class="input sm" type="number" min="0" step="0.5" name="q-${i}" value="${r.qty}" ${a('Qty', i)}></td><td class="money">${moneyIn(`name="h-${i}" ${a('Harga', i)}`, r.harga)}</td><td class="money"><b id="xlt-${i}">${rp(xlTotal([r]))}</b></td>`;
    const kasbonTd = r => `<td class="money xl-k">${fmtQty(r.kQty)}</td><td class="money xl-k">${rp(r.kHarga)}</td><td class="money xl-k">${rp(r.kQty * r.kHarga)}</td>`;
    const kenaTd = (r, i) => `<td class="xl-kena"><input type="checkbox" name="x-${i}" ${r.kena ? 'checked' : ''} ${a('Kena PPh', i)}></td>`;
    const ekorTd = (r, i) => `<td class="xl-bukti"><label class="btn btn-primary sm xl-file"><svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M1 3.5C1 2.7 1.7 2 2.5 2H6l1.5 2h6c.8 0 1.5.7 1.5 1.5v7c0 .8-.7 1.5-1.5 1.5h-11C1.7 14 1 13.3 1 12.5z"/></svg>Pilih File<input type="file" name="b-${i}" class="xl-fin" multiple accept="${S.accept}" ${a('Pilih File bukti', i)}></label><span class="hint" id="xlb-${i}">${xlBukti(r, S)}</span></td><td>${txt('k', i, r.ket, 'Keterangan', 300)}</td>`;
    const bukti = `<th rowspan="2" class="xl-h-bukti">Bukti${kas ? req : ''}</th><th rowspan="2">Keterangan</th>`;
    const grup = `<th colspan="3" class="grp xl-h-kas">Kasbon Awal</th><th colspan="3" class="grp xl-h-real">Realisasi Expense Report</th>`;
    const subKas = `<tr>${['kas2', 'real2'].map(c => ['Qty', 'Harga', 'Total'].map(l => `<th class="money xl-h-${c}">${l}</th>`).join('')).join('')}</tr>`;
    const head = direct
      ? `<tr><th class="num">No</th><th>Tanggal</th><th>COA</th><th>Deskripsi</th><th>Spesifikasi</th><th class="money">Qty</th><th class="money">Harga</th><th class="money">Total</th><th class="xl-h-kena">Kena PPh</th><th class="xl-h-bukti">Bukti</th><th>Keterangan</th><th class="er-act">Aksi</th></tr>`
      : `<tr><th class="num" rowspan="2">No</th><th rowspan="2">Akun COA</th><th rowspan="2">Barang / Jasa</th><th rowspan="2">Spesifikasi</th><th rowspan="2">Tanggal</th>${grup}<th rowspan="2" class="xl-h-kena">Kena PPh</th>${bukti}</tr>${subKas}`;
    const baris = (r, i) => direct
      ? `<td class="num">${i + 1}</td>${tglIn(r, i)}<td><select class="input sm" name="c-${i}" ${a('COA', i)}><option value="">Pilih COA</option>${opts(XL_COA, r.coa)}</select></td><td>${txt('d', i, r.desk, 'Deskripsi', 500)}</td><td>${txt('s', i, r.spek, 'Spesifikasi', 200)}</td>${angkaIn(r, i)}${kenaTd(r, i)}${ekorTd(r, i)}<td class="er-act"><button type="button" class="btn btn-ghost sm" data-act="xlf-del" data-i="${i}" ${F.rows.length < 2 ? 'disabled' : ''} aria-label="Hapus baris ${i + 1}">Hapus</button></td>`
      : `<td class="num">${i + 1}</td><td><span class="code">${esc(r.coa.split(' · ')[0])}</span><br><span class="muted">${esc(r.coa.split(' · ')[1])}</span></td><td><b>${esc(r.desk)}</b></td><td>${esc(r.spek) || '-'}</td>${tglIn(r, i)}${kasbonTd(r)}${angkaIn(r, i)}${kenaTd(r, i)}${ekorTd(r, i)}`;
    // Ringkasan di bawah tabel, urutan mengikuti Sendigs.
    const tot = (label, isi, warna = '') => `<dt class="${warna}">${label}</dt><dd class="${warna}">${isi}</dd>`, nilai = (id, n) => `<b id="${id}">${rp(n)}</b>`;
    const pajak = tot('<label for="xl-ppn">PPN</label>', moneyIn('id="xl-ppn" name="ppn"', F.ppn || ''))
      + tot(`PPh <select class="input sm" name="pphJenis" aria-label="Jenis PPh">${['23', '21'].map(j => `<option value="${j}" ${F.pphJenis === j ? 'selected' : ''}>PPh ${j}</option>`).join('')}</select><span class="hint">Dipotong dari pembayaran vendor. Centang Kena PPh pada item yang dipotong.</span>`, moneyIn('name="pph" aria-label="Nominal PPh"', F.pph || ''))
      + tot('Total Biaya / DPP (Realisasi + PPh)', nilai('xl-biaya', A.biaya)) + tot('Total Dibayar ke Vendor (Realisasi + PPN)', nilai('xl-vendor', A.vendor))
      + (direct ? tot('Total Diganti ke Karyawan (Realisasi + PPN)', nilai('xl-ganti', A.vendor)) : '');
    const ringkas = `<dl class="xl-tot">${kas ? tot('Total Pengajuan Kasbon', `<b>${rp(S.total)}</b>`, 'kas') : ''}${tot(kas ? 'Total Realisasi Expense Report' : 'Total Pengeluaran (sebelum PPN)', nilai('xl-real', A.real), 'real')}${pajak}
      ${kas ? tot(`<span id="xl-selt">${xlSelTxt(d)}</span><span class="hint">Selisih: Kasbon - Dibayar ke Vendor</span>`, nilai('xl-sel', d), xlSelCls(d)) : ''}</dl>`;
    return `${pageHead(`${x ? 'Revisi' : 'Tambah'} ${kas ? 'Expense Report' : 'Expense'}`, kas ? `Realisasi kasbon ${esc(S.nomor)} dari ${pb ? 'Pengajuan Biaya' : 'Kasbon PR'}.` : 'Pengeluaran tanpa kasbon.', pb ? 'ESP-FR-05, ESP-FR-32' : 'ESP-FR-27 – ESP-FR-31')}
      ${tolak ? `<div class="notice er-rev"><span><b>Alasan penolakan:</b> ${esc(tolak)}</span></div>` : ''}
      <form id="xl-page" novalidate><section class="card er-gap"><div class="grid3 er-pad xl-top">
        ${ro('No Dokumen', x ? x.nomor : 'Otomatis saat disimpan')}${pb ? ro('Tanggal', tglPanjang(F.tgl)) : field('Tanggal' + req, `<input class="input" type="date" name="tgl" value="${esc(F.tgl)}" aria-label="Tanggal">`)}
        ${kas ? ro('No. Kasbon', S.nomor) + ro('Total Kasbon', rp(S.total), 'money-ro') : ''}${S.info.map(([l, v]) => ro(l, v)).join('')}
        ${field('Informasi' + req, `<input class="input" name="info" maxlength="250" value="${esc(F.info)}" placeholder="Keperluan expense" aria-label="Informasi">`, '', 'span3')}
        ${[['bank', 'Bank', 100], ['norek', 'Nomor Rekening', 50], ['anrek', 'Nama Rekening', 100]].map(([n, l, max]) => field(l, `<input class="input" name="${n}" maxlength="${max}" value="${esc(F[n])}" aria-label="${l}">`)).join('')}</div></section>
      <section class="card er-gap"><div class="er-card-h"><b>Detail Realisasi</b>${!direct ? '' : `<button type="button" class="btn btn-outline" data-act="xlf-add" ${F.rows.length >= XL_MAX_BARIS ? 'disabled' : ''}>+ Tambah Baris</button>`}</div>
        <div class="table-wrap"><table class="table er-in xl-in"><thead>${head}</thead><tbody>
        ${F.rows.map((r, i) => `<tr>${baris(r, i)}</tr>`).join('')}</tbody></table></div>
        ${ringkas}
        <p class="hint er-pad">${S.hint}</p>
        ${kas ? `<div class="er-pad" id="xl-ks" ${d ? '' : 'hidden'}>${field(`Keterangan selisih${pb ? ' (opsional)' : req}`, `<textarea class="input" name="ketSel" rows="2" maxlength="300" placeholder="Jelaskan selisih kasbon dan expense" aria-label="Keterangan selisih">${esc(F.ketSel)}</textarea>`)}</div>` : ''}
        <div class="er-pad" id="xl-err" role="alert"></div></section>
      <section class="card er-gap"><div class="er-card-h"><b>${kas ? 'Preview Jurnal Expense dan Pertanggungjawaban Kasbon' : 'Alokasi Akun Pembebanan (COA)'}</b>${kas ? `<span class="badge st-draft">Terbentuk setelah approval ${pb ? 'Finance' : 'Management'}</span>` : ''}</div><div class="er-pad" id="xl-jr">${xlJurnal(F, S)}</div></section>
      <div class="form-actions"><button type="button" class="btn btn-ghost" data-act="xl-back">Kembali</button><button type="submit" class="btn btn-primary">${kas ? 'Simpan Expense Report' : 'Simpan Expense'}</button></div></form>`;
  };
  const xlBukti = (r, S) => (r.bukti.length ? esc(r.bukti.join(', ')) : xlWajib(r, S) ? 'Belum ada bukti' : S.pb ? 'Tidak perlu bukti' : 'Opsional');
  // Isian pertama yang belum benar: [pesan, nama field].
  function xlCek(F, S, real) {
    if (!F.tgl) return ['Tanggal wajib diisi.', 'tgl'];
    if (!F.info.trim()) return ['Informasi wajib diisi.', 'info'];
    const direct = !S.nomor, A = xlAngka(F, S);
    if (!direct && !(real > 0)) return ['Total realisasi harus lebih dari 0.', 'q-0'];
    for (const [i, r] of F.rows.entries()) {
      const b = `Baris ${i + 1}: `;
      // Item kasbon terkunci, jadi hanya tanggal (Kasbon PR) dan bukti yang diperiksa; Qty 0 berarti item tidak jadi dibeli.
      if (!r.tgl) return [`${b}tanggal wajib diisi.`, `t-${i}`];
      if (direct) {
        if (!r.desk.trim()) return [`${b}deskripsi wajib diisi.`, `d-${i}`];
        if (!(r.qty > 0)) return [`${b}qty harus lebih dari 0.`, `q-${i}`];
        if (!(r.harga > 0)) return [`${b}harga harus lebih dari 0.`, `h-${i}`];
        if (!r.coa) return [`${b}COA wajib dipilih.`, `c-${i}`];
      }
      if (xlWajib(r, S) && !r.bukti.length) return [`${b}bukti wajib dilampirkan.`, `b-${i}`];
    }
    if (A.pph && !F.rows.some(r => r.kena && xlTotal([r]) > 0)) return ['PPh diisi, tetapi belum ada item yang dicentang Kena PPh.', 'x-0'];
    return S.kpr && A.selisih && !F.ketSel.trim() ? ['Keterangan selisih wajib diisi.', 'ketSel'] : null;
  }
  function xlBind() {
    const form = $('#xl-page'); if (!form) return;
    const F = state.xlf, S = xlSrc(F), k = S.kpr, KEY = { t: 'tgl', d: 'desk', s: 'spek', q: 'qty', h: 'harga', c: 'coa', k: 'ket', x: 'kena' };
    const isi = (id, n) => { const el = $(id); if (el) el.textContent = rp(n); };
    const hitung = () => { const A = xlAngka(F, S);
      isi('#xl-real', A.real); isi('#xl-biaya', A.biaya); isi('#xl-vendor', A.vendor); isi('#xl-ganti', A.vendor);
      if (S.nomor) { isi('#xl-sel', A.selisih); $('#xl-selt').textContent = xlSelTxt(A.selisih); [$('#xl-sel').parentElement, $('#xl-selt').parentElement].forEach(el => { el.className = xlSelCls(A.selisih); }); $('#xl-ks').hidden = !A.selisih; }
      $('#xl-jr').innerHTML = xlJurnal(F, S); };
    form.addEventListener('input', ev => { const t = ev.target, m = /^([tdsqhckx])-(\d+)$/.exec(t.name || '');
      if (!m) { if (t.name === 'ppn' || t.name === 'pph') F[t.name] = Number(digits(t.value)) || 0; else if (t.name === 'pphJenis') F.pphJenis = t.value;
        else if (['tgl', 'info', 'ketSel', 'bank', 'norek', 'anrek'].includes(t.name)) F[t.name] = t.value;
        if (['tgl', 'ppn', 'pph', 'pphJenis'].includes(t.name)) hitung(); return; }
      const i = +m[2], r = F.rows[i];
      r[KEY[m[1]]] = m[1] === 'h' ? Number(digits(t.value)) || 0 : m[1] === 'q' ? Number(t.value) || 0 : m[1] === 'x' ? t.checked : t.value;
      if (m[1] === 'q' || m[1] === 'h') { $('#xlt-' + i).textContent = rp(xlTotal([r])); $('#xlb-' + i).textContent = r.bukti.length ? r.bukti.join(', ') : xlBukti(r, S); }
      hitung(); });
    form.addEventListener('change', ev => { const t = ev.target; if (!/^b-/.test(t.name || '')) return;
      const i = +t.name.slice(2), r = F.rows[i], files = [...t.files], big = files.find(f => f.size > S.mb * 1024 * 1024);
      if (big) toast(`${big.name} lebih dari ${S.mb} MB`, 'warn');
      else if (r.bukti.length + files.length > S.maks) toast(`Maksimal ${S.maks} bukti per baris`, 'warn');
      else { r.bukti = r.bukti.concat(fileSimpan(files).map(f => f.name)); $('#xlb-' + i).textContent = r.bukti.join(', '); }
      t.value = ''; });
    form.addEventListener('submit', ev => { ev.preventDefault();
      const { real, ppn, pph, selisih: d } = xlAngka(F, S), salah = xlCek(F, S, real);
      if (salah) { $('#xl-err').innerHTML = `<div class="err xl-err"><i aria-hidden="true">!</i>${salah[0]}</div>`; form.elements[salah[1]].focus(); return; }
      if (S.pb) {
        const rows = F.rows.map(({ desk, bukti, ...r }) => Object.assign(r, { nota: bukti, total: xlTotal([r]) }));
        state.xlf = null; return erSimpan({ edit: F.edit, ket: F.info, alasan: d ? F.ketSel : '', rows, ppn, pph, pphJenis: F.pphJenis, bank: F.bank.trim(), norek: F.norek.trim(), anrek: F.anrek.trim() }, S.pb, real);
      }
      const isi = { tgl: F.tgl, info: F.info.trim(), bank: F.bank.trim(), norek: F.norek.trim(), anrek: F.anrek.trim(), ketSel: d ? F.ketSel.trim() : '', rows: clone(F.rows), real, ppn, pph, pphJenis: F.pphJenis, phase: 'menunggu_finance', alasan: '', apprBy: '', apprAt: '' };
      let x = F.edit && xlById(F.edit);
      if (x) Object.assign(x, isi); else { x = Object.assign({ id: uid(), nomor: xlNo('ER', F.tgl), jenis: k ? 'kasbon' : 'direct', kas: k ? k.id : null, kTotal: k ? k.total : 0, by: state.me, log: [] }, isi); db.xl.push(x); }
      logAct('Expense & Kasbon', 'Input Expense', F.edit ? 'Ubah' : 'Tambah', x.nomor, x.id, `${k ? `Expense Report atas ${k.nomor}` : 'Direct Expense'}: realisasi ${rp(real)}`);
      state.xlf = null; state.erTab = 'ls'; toast(`${x.nomor} tersimpan dan menunggu approval Finance`); go('xl'); });
  }
  const viewXlLihat = () => {
    const x = xlById(state.xlSel); if (!x) { state.view = 'xl'; return viewXl(); }
    const k = xlKas(x), d = erSel(x), pajak = x.ppn || x.pph;
    return `${pageHead(`${k ? 'Expense Report' : 'Expense'}: ${esc(x.nomor)}`, esc(x.info), 'ELP-FR-20')}
      ${x.alasan ? `<div class="notice er-rev"><span><b>Alasan penolakan:</b> ${esc(x.alasan)}</span></div>` : ''}
      <section class="card er-gap"><div class="er-card-h"><b>Informasi</b>${xlBadge(x)}</div><div class="summary er-pad">${sumRow('Jenis', k ? 'Expense Report Kasbon PR' : 'Direct Expense')}${sumRow('Pemohon', esc(userName(x.by)))}${sumRow('Tanggal', tglPanjang(x.tgl))}
        ${k ? sumRow('No. Kasbon', `<span class="er-tag">${esc(k.nomor)}</span>`) + sumRow('Total Kasbon', rp(x.kTotal)) : ''}${sumRow('Total Realisasi', `<b>${rp(x.real)}</b>`)}${pajak ? sumRow('PPN', rp(x.ppn)) + sumRow(`PPh ${x.pphJenis}`, rp(x.pph)) + sumRow('Total Biaya / DPP', rp(x.real + x.pph)) + sumRow('Total Dibayar ke Vendor', rp(x.real + x.ppn)) : ''}${k ? sumRow('Selisih', erSelTag(d)) : ''}${x.status ? sumRow('Pengembalian kasbon', erKbBadge(x)) : ''}${x.rp ? sumRow('Reimburse', xlRbBadge(x)) : ''}${x.ketSel ? sumRow('Keterangan selisih', esc(x.ketSel)) : ''}${sumRow('Rekening', esc([x.bank || (k || {}).bank, x.norek || (k || {}).norek, x.anrek || (k || {}).anrek].filter(Boolean).join(' · ')) || '-')}</div></section>
      <section class="card er-gap"><div class="er-card-h"><b>Detail Realisasi</b></div><div class="table-wrap"><table class="table"><thead><tr><th class="num">No</th><th>Tanggal</th><th>Deskripsi</th><th>Spesifikasi</th>${k ? '<th class="money">Total Kasbon</th>' : ''}<th class="money">Qty</th><th class="money">Harga</th><th class="money">Total</th><th>COA</th><th>Kena PPh</th><th>Bukti</th><th>Keterangan</th></tr></thead><tbody>
        ${x.rows.map((r, i) => `<tr><td class="num">${i + 1}</td><td>${fmtTgl(r.tgl)}</td><td>${esc(r.desk)}</td><td>${esc(r.spek) || '-'}</td>${k ? `<td class="money">${rp(r.kQty * r.kHarga)}</td>` : ''}<td class="money">${fmtQty(r.qty)}</td><td class="money">${rp(r.harga)}</td><td class="money">${rp(xlTotal([r]))}</td><td>${esc(r.coa)}</td><td>${r.kena ? 'Ya' : '-'}</td><td>${r.bukti.length ? fileLinks(r.bukti) : '-'}</td><td>${esc(r.ket) || '-'}</td></tr>`).join('')}</tbody></table></div></section>
      <div class="form-actions"><button type="button" class="btn btn-ghost" data-act="xl-back">Kembali</button></div>`;
  };

  // ---------- Dipasang di main.js ----------
  const XL_LIST = { xl: listXl, xlAll: listXl };
  const XL_VIEWS = { xl: viewXl, xlAll: viewXl, xlForm: viewXlForm, xlLihat: viewXlLihat };
  const XL_ACTIONS = {
    'xl-tahap': el => { state.xlTahap = +el.dataset.n; state.erTab = 'ls'; state.q = ''; state.page = 1; render(); },
    'xl-rb': el => { state.xlRb = el.dataset.k; state.page = 1; render(); },
    'xl-report': () => xlPopup(),
    'xl-direct': () => xlForm(null),
    'xl-view': el => { state.xlSel = +el.dataset.id; go('xlLihat'); },
    'xl-rev': el => { const x = xlById(+el.dataset.id); xlForm(xlKas(x), x); },
    'xl-back': () => { state.xlf = null; go(state.erFrom || 'xl'); },
    'xlf-add': () => { state.xlf.rows.push(xlBaris()); render(); $(`[name="d-${state.xlf.rows.length - 1}"]`).focus(); },
    'xlf-del': el => { state.xlf.rows.splice(+el.dataset.i, 1); render(); },
    'xp-tab': el => xpTab(el.dataset.tab),
    'xp-hal': el => { state.xp.page += +el.dataset.n; $('#xp-list').innerHTML = xpList(); },
    'xp-ulang': () => { state.xlPop = 'isi'; xpRender(); $('#xp-q').focus(); },
    'xp-proses': el => { const id = +el.dataset.id, pb = state.xp.tab === 'pb'; closeModal(); if (pb) xlPbForm(db.pb.find(p => p.id === id)); else xlForm(db.kpr.find(k => k.id === id)); }
  };
  TOUR.xl = () => [
    tS(null, 'Input Expense', 'Tempat membuat Direct Expense dan Expense Report, baik dari Kasbon PR maupun kasbon Pengajuan Biaya.'),
    tS('[data-act="xl-report"]', '+ Tambah Expense Report', 'Pilih tab <b>Kasbon PR</b> atau <b>Pengajuan Biaya</b>, lalu klik <b>Proses Report</b> pada kasbon yang akan dilaporkan.'),
    tS('[data-act="xl-direct"]', '+ Tambah Expense', 'Untuk pengeluaran yang tidak memakai kasbon.'),
    tS('.xl-tabs [data-tab="pk"]', 'Pengembalian Kasbon', 'Bila kasbon tersisa, transfer kembali ke rekening perusahaan lalu unggah buktinya di sini.'),
    tS('.xl-tabs [data-tab="rb"]', 'Lebih Expense', 'Pantau pembayaran bila pengeluaran lebih besar dari kasbon.')
  ];
