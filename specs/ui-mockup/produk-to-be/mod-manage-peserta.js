/* Labmania mockup — Manage Peserta.
   Bagian dari app.js yang dipecah per modul (05-11-2026). Semua file berbagi lingkup global;
   urutan muat ada di Labmania.html (core.js pertama, main.js terakhir). */
'use strict';
  // ---------- Manage Peserta (MP-FR-01 – MP-FR-10; input/Invoice & Pengajuan/2026-11-04-manage-peserta/) ----------
  // Setelah Deal quotation: peserta Deal per Penjualan Program Final dilist, dicetak (Daftar Peserta, Daftar Hadir, Name Table), diekspor; program dapat di-Close.
  const QMP = (n, t) => q(`Q-MPS-${String(n).padStart(2, '0')}`, t);
  const mpProgs = () => db.quot.filter(x => x.status === 'final');
  const mpDone = pj => !!pj.closed; // tab Selesai = sudah Close Program (Q-QTN-09, Q-MPS-01)
  const mpStatus = pj => pj.closed ? '<span class="badge off">Closed</span>' : pjSelesai(pj) ? `<span class="badge st-selesai">Acara selesai</span>${mpSyarat(pj).length ? '' : '<br><span class="muted">siap Close</span>'}` : '<span class="badge on">Berjalan</span>';
  // Syarat Close Program (Q-MPS-02, input/Master - Buat Program/2026-11-12-jawaban-pertanyaan-terbuka/): acara selesai dan semua invoice sudah dibayar.
  const mpSyarat = pj => {
    const qs = qtnOfPj(pj).filter(k => k.status === 'deal'), out = [];
    if (!pjSelesai(pj)) out.push(`acara belum selesai (tanggal selesai ${fmtRange(pj.tglSelesai)})`);
    const nIvc = qs.filter(k => ivcStatus(k) === 'uninvoiced').length; // [PGR] quotation gratis tidak ditagih
    if (nIvc) out.push(`${nIvc} quotation Deal masih punya peserta yang belum ditagih`);
    const nBayar = qs.reduce((n, k) => n + invOfQtn(k).filter(i => !i.bayar).length, 0);
    if (nBayar) out.push(`${nBayar} invoice belum dibayar`);
    // To be 10-12-2026 (input/Laporan Profit Loss/2026-12-10-aturan-close-kasbon-expense-report/): biaya aktual harus lengkap sebelum Close,
    // agar angka Report › Profit Loss Penjualan tidak berubah lagi.
    const kasBelum = pbOf(pj).filter(p => p.jenis === 'kasbon' && p.status === 'paid' && (erOfKas(p) || {}).status !== 'selesai');
    if (kasBelum.length) out.push(`${kasBelum.length} kasbon belum punya Expense Report Selesai (${kasBelum.map(p => p.nomor).join(', ')})`);
    const pbTunggu = pbOf(pj).filter(p => p.status === 'menunggu' || p.status === 'disetujui');
    if (pbTunggu.length) out.push(`${pbTunggu.length} pengajuan biaya masih Waiting Approval / Waiting Payment (${pbTunggu.map(p => p.nomor).join(', ')})`);
    return out;
  };
  const mpJudul = pj => (paketOf(mpOf(pj)) || {}).judul || '—';
  // Peserta = peserta berstatus Deal di quotation Deal program itu (satu-satunya sumber; tidak ditambah di modul ini).
  const mpPeserta = pj => qtnOfPj(pj).flatMap(k => dealRows(k).map(r => ({ p: pesertaById(r.id) || {}, k }))).filter(x => x.p.id);
  state.mpTab = 'ongoing'; state.mpPj = null;

  function viewMpst() {
    const pj = state.mpPj && db.quot.find(x => x.id === state.mpPj);
    if (!pj) state.mpPj = null;
    if (pj) {
      const tr = trainerById(pj.trainer), co = pj.jenis === 'b2b' ? companyOf(pj) : null, n = mpPeserta(pj).length;
      const info = `${jenisTag(pj.jenis)} <b>${esc(mpJudul(pj))}</b> · ${fmtRange(pj.tglMulai, pj.tglSelesai)} (${Number(pj.durasi) || 1} hari) · ${esc(pj.lokasi || '—')}
        <br>Trainer <b>${esc(tr ? tr.nama : '—')}</b>${co ? ` · Company <b>${esc(co.nama)}</b>` : ''} · Peserta Deal ${pjMulti(pj) ? targetDealTxt(pj, ' · ') : `<b>${n}</b> / ${nPeserta(pj)}`} · ${mpStatus(pj)}`;
      const dis = n ? '' : 'disabled title="Belum ada peserta Deal"';
      return `${pageHead(`Peserta — ${esc(pj.nomor)}`, info, 'MP-FR-04 – MP-FR-08, MP-FR-11',
        '<button class="btn btn-ghost" data-act="mp-back">← Semua Program</button>')}
        ${pj.closed ? `<div class="notice"><span>Program <b>Closed</b> oleh ${esc(pj.closed.by)} pada ${fmtWaktu(pj.closed.at)} — peserta tetap dapat dilihat, dicetak, dan diekspor.</span></div>` : ''}
        <div class="card"><div class="tabs">${[['peserta', 'Daftar Peserta'], ['sertifikat', 'Sertifikat'], ['survey', 'Survey']].map(([t, l]) => `<button class="tab ${state.mpvTab === t ? 'active' : ''}" data-act="mpv-tab" data-tab="${t}">${l}</button>`).join('')}</div>
        ${state.mpvTab === 'survey' ? srvHead(pj) : ''}
        ${toolbar(state.mpvTab === 'sertifikat' ? 'Cari nama, instansi, quotation, atau nomor sertifikat…' : state.mpvTab === 'survey' ? 'Cari nama, instansi, atau nomor quotation…' : 'Cari kode, nama, instansi, kontak, atau nomor quotation…', false,
          // Export Excel di dalam kartu, di atas tabel yang diekspor (input/Invoice & Pengajuan/2026-12-16-export-excel-manage-peserta-dalam-kartu/).
          state.mpvTab === 'peserta' ? `<button class="btn btn-outline tb-xls" data-act="mp-xls" data-id="${pj.id}" ${dis}>Export Excel</button>` : '')}<div id="list">${listMpst()}</div>
        ${state.mpvTab === 'survey' ? srvRekap(pj) : ''}
        <p class="hint" style="padding:0 16px 14px">Peserta diambil dari quotation berstatus <b>Deal</b> (peserta yang dicentang Deal). Data peserta diperbaiki di <b>Master Data › Master Peserta</b>, bukan di sini.</p></div>`;
    }
    const tabCnt = t => mpProgs().filter(x => (t === 'done') === mpDone(x)).length;
    const tabs = [['ongoing', 'On going'], ['done', 'Selesai']].map(([t, l]) =>
      `<button class="tab ${state.mpTab === t ? 'active' : ''}" data-act="mp-tab" data-tab="${t}">${l}<span class="nav-count">${tabCnt(t)}</span></button>`).join('');
    return `${pageHead('Manage Peserta', 'Setiap Penjualan Program Final beserta peserta yang sudah <b>Deal</b> di quotation. Buka <b>Lihat Peserta</b> untuk daftar, cetak Daftar Hadir / Name Table (menu gear kolom Aksi), dan export Excel. <b>Close Program</b> menutup program setelah selesai.', 'MP-FR-01 – MP-FR-03')}
      <div class="card"><div class="tabs">${tabs}<span class="tabs-note">${QMP(1, 'Tab Selesai = tanggal selesai acara sudah lewat atau program sudah Closed (usulan, sama dengan Quotation).')}</span></div>
        ${toolbar('Cari nomor, judul program, lokasi, atau trainer…', false,
          selectFilter('fjenis', 'Filter jenis program', state.jenis, [['all', 'Public & B2B'], ['public', 'Program Public'], ['b2b', 'Program B2B']]))}
        <div id="list">${listMpst()}</div></div>`;
  }
  function listMpst() {
    const pj = state.mpPj && db.quot.find(x => x.id === state.mpPj);
    if (pj && state.mpvTab === 'sertifikat') return listSertProg(pj);
    if (pj && state.mpvTab === 'survey') return listSurvey(pj);
    if (pj) {
      const rows = mpPeserta(pj).filter(({ p, k }) => matches([p.kode, p.nama, pesertaCo(p), p.telp, p.email, k.nomor])).map(({ p, k }) => ({ id: p.id, p, k }));
      return listBlock(rows, [
        NO_COL,
        { label: 'Kode', cls: 'nowrap', render: x => `<span class="code">${esc(x.p.kode)}</span>` },
        { label: 'Nama', render: x => `<b>${esc(x.p.nama)}</b>` },
        { label: 'Instansi / Company', render: x => esc(pesertaCo(x.p)) },
        { label: 'No. WA', cls: 'nowrap', render: x => esc(x.p.telp || '—') },
        { label: 'Email', render: x => esc(x.p.email || '—') },
        { label: 'No. Quotation', cls: 'nowrap', render: x => `<span class="code">${esc(x.k.nomor)}</span>` },
        // Cetak dipindah dari atas tabel ke kolom Aksi (permintaan BA 12-11-2026); Cetak Daftar Peserta tidak dipakai lagi.
        { label: 'Aksi', cls: 'act', render: x => gearMenu({ id: x.p.id }, [['mp-nt-ps', 'Cetak Name Table (peserta ini)'], ['mp-nt-all', 'Cetak Name Table (semua peserta)'], ['mp-hadir-all', 'Cetak Daftar Hadir (semua peserta)']]) }
      ]);
    }
    const rows = mpProgs().filter(x => (state.mpTab === 'done') === mpDone(x) && (state.jenis === 'all' || x.jenis === state.jenis)
      && matches([x.nomor, mpJudul(x), x.lokasi, (trainerById(x.trainer) || {}).nama]))
      .sort((a, b) => String(a.tglMulai || '').localeCompare(String(b.tglMulai || '')));
    return listBlock(rows, [
      NO_COL,
      { label: 'No. Program', cls: 'nowrap', render: x => `<span class="code">${esc(x.nomor)}</span>` },
      { label: 'Judul Program', render: x => `<b>${esc(mpJudul(x))}</b>${x.jenis === 'b2b' ? `<br><span class="muted">${esc((companyOf(x) || {}).nama || '—')}</span>` : ''}` },
      { label: 'Jenis', render: x => jenisTag(x.jenis) },
      { label: 'Tanggal & Lokasi', render: x => `${fmtRange(x.tglMulai, x.tglSelesai)}<br><span class="muted">${esc(x.lokasi || '—')}</span>` },
      { label: 'Trainer', render: x => esc((trainerById(x.trainer) || {}).nama || '—') },
      { label: 'Peserta (Deal / Target)', cls: 'nowrap', render: x => pjMulti(x) ? targetDealTxt(x) : `<b>${mpPeserta(x).length}</b> / ${nPeserta(x)}` },
      { label: 'Status', cls: 'nowrap', render: x => mpStatus(x) },
      { label: 'Action', cls: 'act', render: x => gearMenu(x, [['mp-open', 'Lihat Peserta']].concat(!x.closed && can('mpst', 'm') ? [['mp-close', 'Close Program', true]] : [])) }
    ]);
  }
  // Close Program (MP-FR-03): hanya bila acara selesai dan semua invoice dibayar (Q-MPS-02); sisanya peringatan.
  function mpClose(pj) {
    if (!can('mpst', 'm')) return toast('Anda tidak punya hak Manage di Manage Peserta (Role & Permission)', 'warn');
    const syarat = mpSyarat(pj);
    if (syarat.length) return toast(`Belum dapat Close: ${syarat.join('; ')}`, 'warn');
    const qs = qtnOfPj(pj), warn = [];
    const nTunggu = qs.filter(k => k.status === 'draft' || k.status === 'terkirim').length;
    if (nTunggu) warn.push(`${nTunggu} quotation masih Draft / Terkirim`);
    // Pengajuan biaya yang menunggu kini menjadi syarat (mpSyarat), bukan peringatan (10-12-2026).
    openModal({
      title: `Close Program ${esc(pj.nomor)}`,
      body: `<p style="margin:0 0 12px">Tutup program <b>${esc(mpJudul(pj))}</b> (${fmtRange(pj.tglMulai, pj.tglSelesai)})? Setelah Closed, program pindah ke tab <b>Selesai</b> (juga di Quotation), <b>tidak dapat diajukan biaya lagi</b>, serta quotation dan invoice program ini <b>terkunci</b>. Peserta tetap dapat dilihat dan dicetak.</p>
        ${warn.length ? `<div class="notice"><span><b>Perhatian:</b> ${warn.map(esc).join('; ')}.</span></div>` : ''}
        <p class="hint">Close tidak dapat dibatalkan${QMP(2, 'Terjawab 12-11-2026: Close hanya bila acara selesai dan invoice sudah dibayar; Manajemen dan Sales/Marketing. Masih terbuka: perlu tombol Buka Kembali?')}.</p>`,
      saveLabel: 'Close Program', danger: true,
      onSave: () => {
        pj.closed = { by: meName(), at: isoNow() };
        const sv = srvOf(pj); // survey ikut tertutup (SRV-FR-02)
        if (sv) { if (sv.status === 'buka') { sv.status = 'tutup'; sv.ditutup = { by: meName(), at: pj.closed.at }; } srvPublish(pj); }
        logAct('Manage Peserta', 'Manage Peserta', 'Close Program', pj.nomor, pj.id, `Close Program ${pj.nomor}`, [{ f: 'Status program', old: 'Final', new: 'Closed' }]);
        toast(`Program ${pj.nomor} Closed`);
      }
    });
  }
  // Cetak Daftar Peserta (MP-FR-06): template usulan, Labmania belum punya format (input/Invoice & Pengajuan/2026-11-04-manage-peserta/).
  const MP_PER_PAGE = 18;
  const mpChunks = list => { const out = []; for (let i = 0; i < list.length; i += MP_PER_PAGE) out.push(list.slice(i, i + MP_PER_PAGE)); return out.length ? out : [[]]; };
  const mpInfoTbl = (pj, extra = []) => {
    const tr = trainerById(pj.trainer), co = pj.jenis === 'b2b' ? companyOf(pj) : null;
    const rows = [['Program', mpJudul(pj)], ['No. Program', pj.nomor], ['Tanggal', rangePanjang(pj.tglMulai, pj.tglSelesai)], ['Lokasi', pj.lokasi || '—'], ['Trainer', tr ? tr.nama : '—']]
      .concat(co ? [['Company', co.nama]] : []).concat(extra);
    return `<table class="pdf-form mp-info">${rows.map(([l, v]) => `<tr><td>${esc(l)}</td><td>:</td><td>${esc(v)}</td></tr>`).join('')}</table>`;
  };
  const MP_FOOT = (kode, i, n) => pdfFoot(kode, `Halaman ${i} dari ${n}`, '— (template usulan)');
  function mpPrintPeserta(pj) {
    const list = mpPeserta(pj), pages = mpChunks(list);
    const html = pages.map((ch, pi) => pdfPage(`<h3 class="pdf-title">DAFTAR PESERTA</h3>${mpInfoTbl(pj, [['Jumlah peserta', `${list.length} orang`]])}
      <table class="pdf-tbl mp-tbl"><thead><tr><th>No</th><th>Nama Peserta</th><th>Instansi / Company</th><th>No. WA</th><th>Email</th></tr></thead>
      <tbody>${ch.map(({ p }, i) => `<tr><td>${pi * MP_PER_PAGE + i + 1}</td><td>${esc(p.nama)}</td><td>${esc(pesertaCo(p))}</td><td>${esc(p.telp || '')}</td><td>${esc(p.email || '')}</td></tr>`).join('')}</tbody></table>`,
      MP_FOOT('FR/LMI-TR-… (usulan)', pi + 1, pages.length))).join('');
    openModal({ title: `Daftar Peserta ${esc(pj.nomor)}`, wide: 'x', info: true, body: pdfWrap(html, `Daftar Peserta · ${list.length} peserta · template usulan${QMP(3, 'Format Daftar Peserta belum ada dari Labmania; ini template usulan (kolom: No, Nama, Instansi, No. WA, Email). Perlu kode dokumen / kolom lain?')}`), onMount: pdfMount });
    logAct('Manage Peserta', 'Manage Peserta', 'Cetak', pj.nomor, pj.id, `Cetak Daftar Peserta ${pj.nomor}`);
  }
  // Daftar Hadir (MP-FR-07): format Labmania FR/LMI-TR-05/17/Ed.Rev-1.0, A4 landscape, 10 baris per halaman
  // (input/FR LMI TR 05 17 Daftar Hadir Peserta OKk - Copy.pdf). Hari/Tanggal = tanggal program: satu set per hari pelaksanaan
  // (input/Master - Buat Program/2026-11-10-daftar-hadir-tanggal-program/); baris kosong bernomor menggenapkan halaman terakhir tiap set.
  const MP_HADIR_ROWS = 10;
  const MP_HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  const MP_KOP_L = '<div class="dh-kop"><div class="pdf-logo"><img src="logo-labmania.png" alt="LabMania"></div><b>PT LABMANIA INDONESIA</b></div>';
  function mpPrintHadir(pj) {
    const list = mpPeserta(pj), nPage = Math.max(1, Math.ceil(list.length / MP_HADIR_ROWS)), hari = Math.max(1, Number(pj.durasi) || 1);
    const html = Array.from({ length: hari }, (_, d) => {
      const tgl = pj.tglMulai ? addDays(pj.tglMulai, d) : '';
      const info = [['Jenis Kegiatan', varianTxt(pj)], ['Judul Kegiatan', mpJudul(pj)], ['Hari/Tanggal', tgl ? `${MP_HARI[new Date(`${tgl}T00:00:00`).getDay()]}/ ${tglPanjang(tgl)}` : ''], ['Tempat', pj.lokasi || '']];
      return Array.from({ length: nPage }, (_, pi) => {
        const rows = Array.from({ length: MP_HADIR_ROWS }, (_, i) => {
          const no = pi * MP_HADIR_ROWS + i + 1, x = list[no - 1], p = x ? x.p : null;
          return `<tr><td>${no}</td><td>${p ? esc(p.nama) : ''}</td><td>${p ? esc(pesertaCo(p)) : ''}</td><td>${p ? esc(p.telp || '') : ''}</td><td>${p ? esc(p.email || '') : ''}</td><td></td><td></td></tr>`;
        }).join('');
        return `<section class="pdf-page land dh-page">${MP_KOP_L}<div class="pdf-body">
          <h3 class="pdf-title">DAFTAR HADIR PESERTA</h3>
          <table class="dh-info">${info.map(([l, v]) => `<tr><td>${l}</td><td>: ${esc(v)}</td></tr>`).join('')}</table>
          <table class="dh-tbl"><thead><tr><th>No.</th><th>Nama</th><th>Instansi</th><th>No. HP</th><th>Email</th><th>Tanda Tangan</th><th>Ket.</th></tr></thead><tbody>${rows}</tbody></table>
          </div>${pdfFoot('FR/LMI-TR-05/17/Ed.Rev-1.0', `${pi + 1} dari ${nPage}`, '01/08/2023')}</section>`;
      }).join('');
    }).join('');
    openModal({ title: `Daftar Hadir ${esc(pj.nomor)}`, wide: 'x', info: true, body: pdfWrap(html, `Daftar Hadir · ${hari} hari × ${list.length} peserta · ${hari * nPage} halaman A4 landscape · format Labmania FR/LMI-TR-05/17, satu set per hari pelaksanaan (tanggal program)`), onMount: pdfMount });
    logAct('Manage Peserta', 'Manage Peserta', 'Cetak', pj.nomor, pj.id, `Cetak Daftar Hadir ${pj.nomor}`);
  }
  // Name Table (MP-FR-11): format Labmania input/Name Table.pptx, A4 landscape, satu peserta satu lembar.
  // Dilipat di tengah: separuh bawah Nama + Instansi, separuh atas isi sama diputar 180 derajat. Tanpa logo dan tanggal.
  function mpPrintNameTable(pj, pid) {
    const list = mpPeserta(pj).filter(x => !pid || x.p.id === pid);
    const half = (p, flip) => `<div class="nt-half${flip ? ' nt-flip' : ''}"><b>${esc(p.nama)}</b><span>${esc(pesertaCo(p))}</span></div>`;
    const html = list.map(({ p }) => `<section class="pdf-page land nt-page">${half(p, true)}${half(p, false)}</section>`).join('');
    openModal({ title: `Name Table ${esc(pj.nomor)}`, wide: 'x', info: true, body: pdfWrap(html, `Name Table · ${list.length} lembar A4 landscape (satu peserta satu lembar), dilipat di garis tengah · format Labmania`), onMount: pdfMount });
    logAct('Manage Peserta', 'Manage Peserta', 'Cetak', pj.nomor, pj.id, `Cetak Name Table ${pj.nomor}`);
  }
  // Export Excel (MP-FR-08): mockup mengunduh tabel HTML ber-ekstensi .xls (aplikasi: PhpSpreadsheet .xlsx).
  function mpXls(pj) {
    const list = mpPeserta(pj), cell = v => `<td>${esc(v == null ? '' : String(v))}</td>`;
    const html = `<html><head><meta charset="utf-8"></head><body><table border="1"><tr><th colspan="7">Daftar Peserta ${esc(pj.nomor)} — ${esc(mpJudul(pj))} (${esc(fmtRange(pj.tglMulai, pj.tglSelesai))}, ${esc(pj.lokasi || '')})</th></tr>
      <tr><th>No</th><th>Kode</th><th>Nama</th><th>Instansi / Company</th><th>No. WA</th><th>Email</th><th>No. Quotation</th></tr>
      ${list.map(({ p, k }, i) => `<tr>${cell(i + 1)}${cell(p.kode)}${cell(p.nama)}${cell(pesertaCo(p))}<td style="mso-number-format:'\\@'">${esc(p.telp || '')}</td>${cell(p.email)}${cell(k.nomor)}</tr>`).join('')}</table></body></html>`;
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + html], { type: 'application/vnd.ms-excel' }));
    a.download = `Peserta_${pj.nomor.replace(/[^\w-]+/g, '_')}.xls`;
    document.body.appendChild(a); a.click(); a.remove();
    logAct('Manage Peserta', 'Manage Peserta', 'Export', pj.nomor, pj.id, `Export Excel peserta ${pj.nomor}`);
    toast(`Excel peserta ${pj.nomor} diunduh (${list.length} peserta)`);
  }

  // ---------- Sertifikat Peserta & Monitoring Peserta (to be) ----------
  // input/Invoice & Pengajuan/2026-11-09-monitoring-peserta/ dan .../2026-11-09-sertifikat-monitoring-sesuai-sistem/:
  // data sertifikat diinput di tab Sertifikat halaman peserta program (Manage Peserta); Monitoring hanya membaca data
  // yang ada di sistem (peserta, program, PIC, invoice, sertifikat) dan menyimpan catatan.
  const QMON = (n, t) => q(`Q-MON-${String(n).padStart(2, '0')}`, t);
  db.sert = db.sert || {};
  state.mpvTab = 'peserta';
  const SERT_KIRIM = { belum: 'Belum dikirim', soft: 'Dikirim softcopy', hard: 'Dikirim hardcopy' };
  const SERT_METODE = { '': '—', ukom: 'Uji Kompetensi', porto: 'Portofolio' };
  const SERT_HASIL = { belum: 'Belum diuji', k: 'Kompeten', bk: 'Belum Kompeten' };
  const SERT_IDCARD = { belum: 'Belum dikirim', sudah: 'Sudah dikirim' };
  const SERT_EXT = ['pdf', 'jpg', 'jpeg', 'png'];
  const sertOf = p => db.sert[p.id] || (db.sert[p.id] = { namaSrt: '', draftAt: '', namaOk: '', namaOkAt: '', namaSumber: '', noLatih: '', tglTerbit: '', fileLatih: '', kirim: 'belum', tglKirim: '', via: '',
    lsp: (p.data && p.data.lsp) || '', skema: '', metode: '', hasil: 'belum', noBnsp: '', bnspTerima: '', bnspKirim: '', berlaku: (p.data && p.data.habis) || '', idcard: 'belum', fileBnsp: '', catatan: '' });
  // Tipe program dari Jenis Produk semua Product di Master Program: Pelatihan, Sertifikasi, atau Training & Sertifikasi.
  const monTipe = pj => {
    const jenis = new Set(paketList(mpOf(pj)).map(x => findRec('jenisProduk', x.produk).nama));
    return jenis.has('Sertifikasi') && jenis.has('Pelatihan') ? 'Training & Sertifikasi' : jenis.has('Sertifikasi') ? 'Sertifikasi' : 'Pelatihan';
  };
  const monSert = pj => monTipe(pj) !== 'Pelatihan';
  const monInv = (k, p) => invOfQtn(k).find(i => i.peserta.includes(p.id));
  const sisaHari = iso => iso ? Math.round((new Date(iso + 'T00:00:00') - new Date(todayIso + 'T00:00:00')) / 864e5) : null;
  const MON_TL = {
    inv: ['Belum dibuatkan invoice', x => !monInv(x.k, x.p)],
    latih: ['Sertifikat pelatihan belum dikirim', x => pjSelesai(x.pj) && x.s.kirim === 'belum'],
    bnsp: ['Sertifikat BNSP belum diterima', x => monSert(x.pj) && x.s.hasil === 'k' && !x.s.bnspTerima],
    exp: ['Sertifikat habis ≤ 90 hari', x => { const d = sisaHari(x.s.berlaku); return d !== null && d <= 90; }]
  };
  let sertSeeded = false;
  const monList = () => mpProgs().flatMap(pj => mpPeserta(pj).map(({ p, k }) => ({ pj, p, k, s: sertOf(p) })));
  const monAll = () => { if (!sertSeeded) { sertSeeded = true; sertSeed(); } return monList(); };
  const monRows = () => monAll()
    .filter(x => state.jenis === 'all' || monTipe(x.pj) === state.jenis)
    .filter(x => ymOk(x.pj.tglMulai))
    .filter(x => state.status === 'all' || (MON_TL[state.status] && MON_TL[state.status][1](x)))
    .filter(x => matches([x.p.nama, pesertaCo(x.p), x.p.email, x.p.telp, x.pj.nomor, mpJudul(x.pj), x.k.nomor, (salesOf(x.k) || {}).nama, x.s.lsp, x.s.skema, x.s.noLatih, x.s.noBnsp]));
  const badgeOn = (on, txt) => `<span class="badge ${on ? 'on' : 'off'}">${esc(txt)}</span>`;
  const latihTxt = s => `${s.noMp ? s.noMp.filter(Boolean).map(n => `<span class="code">${esc(n)}</span>`).join('<br>') : s.noLatih ? `<span class="code">${esc(s.noLatih)}</span>` : '<span class="muted">Belum terbit</span>'}<br>${badgeOn(s.kirim !== 'belum', SERT_KIRIM[s.kirim])}${s.tglKirim ? ` <span class="muted">${fmtTgl(s.tglKirim)}${s.via ? ` · ${esc(s.via)}` : ''}</span>` : ''}`;
  const bnspTxt = (pj, s) => !monSert(pj) ? '<span class="muted">— (program pelatihan)</span>'
    : `${badgeOn(s.hasil === 'k', SERT_HASIL[s.hasil])} <span class="muted">${SERT_METODE[s.metode]}</span><br><span class="muted">${esc(s.lsp || 'LSP —')} · ${esc(s.skema || 'skema —')}</span>
      <br><span class="muted">${s.noBnsp ? `No. <span class="code">${esc(s.noBnsp)}</span> · ` : ''}Diterima ${s.bnspTerima ? fmtTgl(s.bnspTerima) : '—'} · Dikirim ${s.bnspKirim ? fmtTgl(s.bnspKirim) : '—'} · ID card ${SERT_IDCARD[s.idcard].toLowerCase()}</span>`;
  const berlakuTxt = s => { const d = sisaHari(s.berlaku);
    return s.berlaku ? `${fmtTgl(s.berlaku)}<br>${d < 0 ? '<span class="neg">sudah habis</span>' : d <= 90 ? `<span class="neg">${d} hari lagi</span>` : `<span class="muted">${d} hari lagi</span>`}` : '<span class="muted">—</span>'; };

  // Tab Sertifikat di halaman peserta program (Manage Peserta › Lihat Peserta).
  // Sertifikat pelatihan dibuat di sistem dari data peserta & program; template dan format nomor sementara (input/Invoice & Pengajuan/2026-11-09-buat-sertifikat-di-sistem/).
  // Sertifikat BNSP tetap diunggah karena diterbitkan LSP/BNSP.
  const QSRT = q('Q-MON-06', 'Format sertifikat dan nomor menyusul dari LabMania. Sementara: nomor SRT/LMI/MM/yy-zzz (urut per bulan terbit), satu sertifikat per peserta per Master Program (Product) (13-11-2026), tanda tangan Trainer dan Direktur.');
  db.sertSeq = db.sertSeq || {};
  const sertNo = iso => { const mm = iso.slice(5, 7), yy = iso.slice(2, 4), key = yy + mm, n = (db.sertSeq[key] || 0) + 1; db.sertSeq[key] = n; return `SRT/LMI/${mm}/${yy}-${String(n).padStart(3, '0')}`; };
  // Nama tercetak = Nama di sertifikat yang sudah dikonfirmasi (SRT-FR-04), atau nama isian link selama belum diperbaiki.
  const namaSrt = x => x.s.namaSrt || x.p.nama;
  // Beberapa Master Program ([JMR-2]): satu sertifikat per Master Program (Product), nomor masing-masing di s.noMp;
  // konfirmasi nama tetap satu per peserta. Judul, tanggal, JP, dan trainer dari Master Program itu.
  // Sertifikat disediakan untuk semua Master Program yang diikuti; peserta quotation Per program hanya program pilihannya.
  // Sales memilih Master Program yang dicetak di tab Sertifikat (input/Master - Buat Program/2026-12-22-sertifikat-disediakan-semua-program/ [SDS]).
  const sertBagian = (pj, k) => { const pil = pjMulti(pj) && k && k.pjm !== '' && k.pjm != null && pj.mps[k.pjm] ? +k.pjm : null;
    return pjMps(pj).map((m, i) => ({ m, i })).filter(({ i }) => pil === null || i === pil)
      .map(({ m, i }) => (pjMulti(pj) ? { i, judul: paketOf(mprogById(m.mp)).judul, nomor: mprogById(m.mp).nomor, tglMulai: m.tglMulai, tglSelesai: m.tglSelesai, jp: m.jamPembelajaran, trainer: m.trainer, lokasi: mpLokasi(pj, m) } : null)); };
  const sertJudulTxt = x => (pjMulti(x.pj) ? `<span class="muted">${sertBagian(x.pj, x.k).map(b => esc(b.judul)).join(' · ')}</span><br>` : '');
  // Nomor per Master Program disimpan di s.noMp[indeks Master Program]; s.noLatih = nomor pertama (penanda sudah terbit).
  const sertTerbit = (x, t) => { const bag = sertBagian(x.pj, x.k), no = []; bag.forEach(b => { no[b ? b.i : 0] = sertNo(t); });
    Object.assign(x.s, { noLatih: no.find(Boolean), noMp: bag[0] ? no : null, tglTerbit: t, fileLatih: '' }); };
  const srtPilih = pj => (state.srtMp && state.srtMp.pj === pj.id ? state.srtMp.i : 'all');
  const sertCetak = x => sertBagian(x.pj, x.k).filter(b => !b || srtPilih(x.pj) === 'all' || b.i === +srtPilih(x.pj));
  const sertPages = (x, draft) => sertCetak(x).map(b => pageSertifikat(x, draft, b)).join('');
  function pageSertifikat(x, draft = false, b = null) {
    const pj = b ? Object.assign({}, x.pj, { tglMulai: b.tglMulai, tglSelesai: b.tglSelesai, jamPembelajaran: b.jp, trainer: b.trainer, lokasi: b.lokasi }) : x.pj, tr = trainerById(pj.trainer), s = x.s;
    const noS = b && s.noMp ? s.noMp[b.i] : s.noLatih;
    return pdfPage(`<div class="srt-doc${draft ? ' srt-draft' : ''}">${draft ? '<p class="srt-wm" aria-hidden="true">DRAFT</p>' : ''}<p class="srt-h">SERTIFIKAT</p><p class="srt-no">Nomor: ${draft ? '(terbit setelah nama dikonfirmasi)' : esc(noS)}</p>
      <p>diberikan kepada</p><p class="srt-nama">${esc(namaSrt(x))}</p><p class="srt-inst">${esc(pesertaCo(x.p))}</p>
      <p>atas partisipasinya sebagai <b>peserta</b> dalam</p><p class="srt-judul">${esc(b ? b.judul : mpJudul(pj))}</p>
      <p>${esc(varianTxt(pj))} · ${esc(rangePanjang(pj.tglMulai, pj.tglSelesai))} · ${esc(pj.lokasi || '')}${pj.jamPembelajaran ? ` · ${pj.jamPembelajaran} JP` : ''}</p>
      <div class="srt-ttd"><div>Trainer<div class="pdf-ttd"></div><b>${esc(tr ? tr.nama : '..............................')}</b></div>
        <div>Bekasi, ${draft ? '..................' : tglPanjang(s.tglTerbit)}<br>PT LabMania Indonesia Jaya<div class="pdf-ttd"></div><b>(..............................)</b><br>Direktur</div></div></div>`,
      pdfFoot('[kode dokumen menyusul]', '1 dari 1', '—'));
  }
  // Buat (bila belum ada nomor) lalu tampilkan pratinjau; dipakai per peserta dan untuk semua peserta program.
  // Nomor hanya terbit untuk peserta yang namanya sudah dikonfirmasi (SRT-FR-04, usulan Q-MON-08).
  function sertBuat(list, judul) {
    const tunda = list.filter(x => !x.s.noLatih && !x.s.namaOk);
    if (tunda.length && tunda.length === list.length) { toast(`Konfirmasi nama dulu: ${tunda.map(x => x.p.nama).join(', ')}. Kirim draft sertifikat ke peserta, lalu catat jawabannya.`, 'warn'); return; }
    list = list.filter(x => x.s.noLatih || x.s.namaOk);
    const baru = list.filter(x => !x.s.noLatih);
    baru.forEach(x => sertTerbit(x, todayIso));
    if (baru.length) logAct('Manage Peserta', 'Sertifikat', 'Tambah', judul, null, `Buat sertifikat pelatihan ${baru.length} peserta: ${baru.map(x => x.s.noLatih).join(', ')}`);
    if (!list.some(x => sertCetak(x).length)) { toast('Tidak ada sertifikat untuk Master Program yang dipilih; ubah pilihan Cetak di atas tabel', 'warn'); if (baru.length) toast(`${baru.length} sertifikat dibuat`); return; }
    openModal({ title: `Sertifikat: ${judul}`, wide: 'x', info: true, body: pdfWrap(list.map(x => sertPages(x)).join(''), `${list.reduce((t, x) => t + sertCetak(x).length, 0)} sertifikat${baru.length ? ` (${baru.length} baru dibuat)` : ''}${tunda.length ? ` · ${tunda.length} belum dibuat karena nama belum dikonfirmasi` : ''} · template sementara${QSRT}`), onMount: pdfMount });
    if (baru.length) toast(`${baru.length} sertifikat dibuat`);
  }
  // ---------- Konfirmasi nama sebelum sertifikat terbit (SRT-FR-04) ----------
  // Jawaban Labmania 12-11-2026: bila nama salah ketik, draft sertifikat dikonfirmasi ke peserta; setelah benar baru dikirim.
  function namaCell(x) {
    const s = x.s, beda = s.namaSrt && s.namaSrt !== x.p.nama;
    const st = s.namaOk ? `<span class="badge st-ps-deal">Nama dikonfirmasi</span><br><span class="muted">${esc(s.namaSumber || '')}${s.namaSumber ? ' · ' : ''}${fmtTgl(s.namaOkAt.slice(0, 10))}</span>`
      : s.draftAt ? `<span class="badge st-ps-menunggu">Draft dikirim</span><br><span class="muted">${fmtTgl(s.draftAt)}</span>` : '<span class="badge st-draft">Belum dicek</span>';
    return `<b>${esc(namaSrt(x))}</b>${beda ? `<br><span class="muted">isian link: ${esc(x.p.nama)}</span>` : ''}<br>${st}`;
  }
  const sertRow = p => monAll().find(r => r.p.id === p.id);
  function sertDraftOpen(list, judul) {
    const baru = list.filter(x => !x.s.draftAt);
    list.forEach(x => { x.s.draftAt = todayIso; });
    logAct('Manage Peserta', 'Sertifikat', 'Draft', judul, null, `Draft sertifikat untuk dicek peserta: ${list.map(x => namaSrt(x)).join(', ')}`);
    openModal({ title: `Draft sertifikat: ${esc(judul)}`, wide: 'x', info: true,
      body: pdfWrap(list.map(x => sertPages(x, true)).join(''), `${list.length} draft tanpa nomor${baru.length < list.length ? ` (${list.length - baru.length} pernah dikirim)` : ''}. Kirim ke peserta lewat WhatsApp atau email, lalu catat jawabannya lewat <b>Konfirmasi nama</b>.`), onMount: pdfMount });
    render();
  }
  function sertDraft(p) { const x = sertRow(p); if (!x) return; if (x.s.noLatih) { toast('Sertifikat sudah terbit; nama sudah terkunci', 'warn'); return; } sertDraftOpen([x], p.nama); }
  function sertDraftAll(pj) { const l = sertRowsOf(pj).filter(x => !x.s.noLatih && !x.s.namaOk); if (!l.length) { toast('Semua nama sudah dikonfirmasi', 'warn'); return; } sertDraftOpen(l, pj.nomor); }
  function sertNama(p) {
    const x = sertRow(p); if (!x) return;
    if (x.s.noLatih) { toast('Sertifikat sudah terbit; nama sudah terkunci', 'warn'); return; }
    openModal({
      title: `Konfirmasi nama: ${esc(p.nama)}`,
      body: `<div class="summary">${sumRow('Nama di isian link', esc(p.nama))}${sumRow('Draft dikirim', x.s.draftAt ? fmtTgl(x.s.draftAt) : '<span class="muted">belum</span>')}</div>
        <div class="grid2 gap-t">
          ${field('Nama di sertifikat' + req, `<input class="input" name="nama" maxlength="150" value="${esc(namaSrt(x))}" required><span class="hint">Ubah bila peserta menyebut penulisan yang benar. Isian link dan surat konfirmasi tidak berubah.</span>`, '', 'span2')}
          ${field('Dikonfirmasi lewat', `<input class="input" name="sumber" maxlength="100" value="${esc(x.s.namaSumber)}" placeholder="mis. WhatsApp 12-11">`, '', 'span2')}
        </div>`,
      saveLabel: 'Nama sudah benar',
      onSave: f => {
        const nama = f.nama.value.trim(); if (!nama) return invalid(f.nama, 'Isi nama di sertifikat');
        const lama = namaSrt(x);
        Object.assign(x.s, { namaSrt: nama === p.nama ? '' : nama, namaOk: meName(), namaOkAt: isoNow().slice(0, 16), namaSumber: f.sumber.value.trim() });
        logAct('Manage Peserta', 'Sertifikat', 'Konfirmasi Nama', p.nama, p.id, `Nama sertifikat dikonfirmasi: ${nama}`, lama !== nama ? [{ f: 'Nama di sertifikat', old: lama, new: nama }] : []);
        toast(`Nama ${nama} dikonfirmasi; sertifikat siap dibuat`);
      }
    });
  }
  const sertRowsOf = pj => mpPeserta(pj).map(({ p, k }) => ({ pj, p, k, s: sertOf(p) }));
  function listSertProg(pj) {
    const all = sertRowsOf(pj), belum = all.filter(x => !x.s.noLatih && x.s.namaOk).length, cek = all.filter(x => !x.s.noLatih && !x.s.namaOk).length;
    const bar = `<div class="srt-bar"><span class="muted">${all.filter(x => x.s.noLatih).length} dari ${all.length} peserta sudah dibuatkan sertifikat pelatihan${pjMulti(pj) ? '; satu sertifikat per Master Program yang diikuti' : ''}${QSRT}</span>
      <span>${pjMulti(pj) ? selectFilter('srt-mp', 'Sertifikat yang dicetak', srtPilih(pj), [['all', 'Cetak semua Master Program'], ...pj.mps.map((m, i) => [String(i), `Cetak ${esc(paketOf(mprogById(m.mp)).judul)} saja`])]) : ''}
      <button type="button" class="btn btn-outline sm" data-act="srt-draft-all" data-id="${pj.id}" ${cek ? '' : 'disabled'}>Draft untuk dicek (${cek})</button>
      <button type="button" class="btn btn-outline sm" data-act="sert-buat-all" data-id="${pj.id}" ${all.some(x => x.s.noLatih) ? '' : 'disabled'}>Lihat semua</button>
      <button type="button" class="btn btn-primary sm" data-act="sert-buat-all" data-id="${pj.id}" data-baru="1" ${belum ? '' : 'disabled'}>Buat sertifikat (${belum} siap)</button></span></div>`;
    const rows = mpPeserta(pj).filter(({ p, k }) => matches([p.nama, pesertaCo(p), k.nomor, sertOf(p).noLatih, sertOf(p).noBnsp])).map(({ p, k }) => ({ id: p.id, pj, p, k, s: sertOf(p) }));
    return listBlock(rows, [
      NO_COL,
      { label: 'Peserta', cls: 'title', render: x => `<b>${esc(x.p.nama)}</b><br><span class="muted">${esc(pesertaCo(x.p))}</span>` },
      { label: 'Nama di sertifikat' + QMON(8, 'Usulan: nomor sertifikat terbit setelah nama dikonfirmasi; perbaikan nama tidak mengubah isian link dan tidak otomatis mengubah Master Peserta. Perlu link agar peserta mengonfirmasi sendiri?'), render: x => namaCell(x) },
      { label: 'Sertifikat Pelatihan', render: x => `${sertJudulTxt(x)}${latihTxt(x.s)}${x.s.tglTerbit ? `<br><span class="muted">Terbit ${fmtTgl(x.s.tglTerbit)}</span>` : ''}` },
      // Tab ini hanya sertifikat LabMania; data LSP/BNSP diisi di Monitoring Peserta (SRT-FR-01, MON-FR-08, [MRS] 14-12-2026).
      { label: 'Action', cls: 'act', render: x => gearMenu({ id: x.p.id }, [...(x.s.noLatih ? [['sert-lihat', 'Lihat Sertifikat']] : [['srt-draft', 'Draft sertifikat'], ['srt-nama', 'Konfirmasi nama'], ...(x.s.namaOk ? [['sert-lihat', 'Buat Sertifikat']] : [])]), ['sert-edit', 'Pengiriman Sertifikat']]) }
    ]).replace(/^/, bar);
  }
  // Dua form terpisah ([MRS] 14-12-2026): bagian 'latih' = Pengiriman Sertifikat LabMania (tab Sertifikat, SRT-FR-02);
  // bagian 'bnsp' = Sertifikasi LSP/BNSP (Monitoring Peserta, MON-FR-08). Sistem tidak membuat sertifikat LSP/BNSP, hanya mencatatnya.
  function sertEdit(p, bagian = 'latih') {
    const x = monAll().find(r => r.p.id === p.id); if (!x) return;
    const s = x.s, bnsp = bagian === 'bnsp';
    if (bnsp && !monSert(x.pj)) { toast('Program ini bertipe Pelatihan, tidak ada sertifikasi LSP/BNSP', 'warn'); return; }
    const opt = (o, v) => Object.entries(o).map(([k, l]) => `<option value="${k}" ${k === v ? 'selected' : ''}>${l}</option>`).join('');
    const fileField = (name, cur) => `<label class="pb-drop"><input type="file" name="${name}" accept=".pdf,.jpg,.jpeg,.png" hidden><b>${cur ? 'Ganti file' : 'Pilih file'}</b><span class="hint">PDF, JPG, PNG · maks. 5 MB</span></label><div class="hint" data-file-out="${name}">${cur ? fileLink(cur) : 'Belum ada file'}</div>`;
    openModal({
      title: `${bnsp ? 'Sertifikasi LSP/BNSP' : 'Pengiriman Sertifikat'}: ${p.nama}`, wide: true,
      body: `<div class="summary">${sumRow('Program', `<span class="code">${esc(x.pj.nomor)}</span> ${esc(mpJudul(x.pj))} · ${esc(monTipe(x.pj))}`)}${sumRow('Instansi', esc(pesertaCo(p)))}</div>
        ${!bnsp ? `<p class="csec-h gap-t">Sertifikat pelatihan (LabMania)</p><div class="grid2">
          ${field('Nomor sertifikat', `<div class="static">${s.noLatih ? `<span class="code">${esc(s.noLatih)}</span> · terbit ${tglPanjang(s.tglTerbit)}` : '<span class="muted">Belum dibuat. Gunakan <b>Buat Sertifikat</b>.</span>'}</div>`, '', 'span2')}
          ${field('Status kirim', `<select class="input" name="kirim">${opt(SERT_KIRIM, s.kirim)}</select>`)}
          ${field('Tanggal kirim', `<input class="input" type="date" name="tglKirim" value="${esc(s.tglKirim)}">`)}
          ${field('Dikirim lewat', `<input class="input" name="via" maxlength="100" value="${esc(s.via)}" placeholder="mis. TIKI, GoSend a.n. PIC, email">`, '', 'span2')}</div>` : ''}
        ${bnsp ? `<p class="hint gap-t">Sertifikat ini diterbitkan LSP/BNSP, bukan oleh sistem. Catat data dari sertifikat yang diterima dan unggah salinannya.</p><div class="grid2">
          ${field('LSP' + QMON(7, 'LSP diketik bebas (usulan sementara). Perlu Master LSP dan Master Skema agar pilihan seragam?'), `<input class="input" name="lsp" maxlength="100" value="${esc(s.lsp)}">`)}
          ${field('Skema', `<input class="input" name="skema" maxlength="150" value="${esc(s.skema)}">`)}
          ${field('Metode', `<select class="input" name="metode">${opt(SERT_METODE, s.metode)}</select>`)}
          ${field('Hasil', `<select class="input" name="hasil">${opt(SERT_HASIL, s.hasil)}</select>`)}
          ${field('Nomor sertifikat BNSP', `<input class="input" name="noBnsp" maxlength="60" value="${esc(s.noBnsp)}">`)}
          ${field('Berlaku sampai', `<input class="input" type="date" name="berlaku" value="${esc(s.berlaku)}"><span class="hint">untuk pengingat resertifikasi</span>`)}
          ${field('Diterima dari LSP', `<input class="input" type="date" name="bnspTerima" value="${esc(s.bnspTerima)}">`)}
          ${field('Dikirim ke peserta', `<input class="input" type="date" name="bnspKirim" value="${esc(s.bnspKirim)}">`)}
          ${field('ID card', `<select class="input" name="idcard">${opt(SERT_IDCARD, s.idcard)}</select>`)}
          ${field('File sertifikat BNSP', fileField('fileBnsp', s.fileBnsp))}</div>` : ''}`,
      saveLabel: 'Simpan',
      onMount: form => form.querySelectorAll('input[type=file]').forEach(el => el.addEventListener('change', () => { $(`[data-file-out="${el.name}"]`, form).textContent = el.files[0] ? el.files[0].name : 'Belum ada file'; })),
      onSave: f => {
        const keys = bnsp ? ['lsp', 'skema', 'metode', 'hasil', 'noBnsp', 'berlaku', 'bnspTerima', 'bnspKirim', 'idcard'] : ['kirim', 'tglKirim', 'via'];
        const baru = Object.fromEntries(keys.map(k => [k, f[k].value.trim()]));
        let ok = true;
        for (const name of bnsp ? ['fileBnsp'] : []) {
          const file = f[name].files[0];
          if (!file) continue;
          if (!SERT_EXT.includes(file.name.split('.').pop().toLowerCase())) ok = invalid(f[name], `${file.name}: hanya PDF, JPG, atau PNG`);
          else if (file.size > 5 * 1024 * 1024) ok = invalid(f[name], `${file.name} lebih dari 5 MB`);
          else { fileSimpan([file]); baru[name] = file.name; }
        }
        if (!bnsp && baru.kirim !== 'belum' && !baru.tglKirim) ok = invalid(f.tglKirim, 'Isi tanggal kirim');
        if (!bnsp && baru.kirim !== 'belum' && !s.noLatih) ok = invalid(f.kirim, 'Buat sertifikat dulu sebelum ditandai dikirim');
        if (bnsp && baru.bnspKirim && !baru.bnspTerima) ok = invalid(f.bnspTerima, 'Isi tanggal diterima dari LSP dulu');
        if (bnsp && baru.bnspKirim && baru.bnspTerima && baru.bnspKirim < baru.bnspTerima) ok = invalid(f.bnspKirim, 'Tidak boleh sebelum tanggal diterima');
        if (!ok) return false;
        const ubah = Object.keys(baru).filter(k => (s[k] || '') !== baru[k]);
        Object.assign(s, baru);
        if (ubah.length) logAct('Manage Peserta', 'Sertifikat', 'Edit', p.nama, p.id, `Update ${bnsp ? 'sertifikasi LSP/BNSP' : 'pengiriman sertifikat'} ${p.nama} (${x.pj.nomor}): ${ubah.join(', ')}`);
        toast(`${bnsp ? 'Sertifikasi LSP/BNSP' : 'Pengiriman sertifikat'} ${p.nama} disimpan`);
      }
    });
  }

  // Sub menu Monitoring Peserta. Tab Peserta: data sistem + isian catatan dan Sertifikasi LSP/BNSP.
  // Tab Reschedule: hanya memantau konfirmasi ulang dan refund; prosesnya tetap di Quotation
  // (MON-FR-07, MP-NFR-05; input/Invoice & Pengajuan/2026-12-14-monitoring-reschedule-sertifikasi-lsp/).
  state.monTab = 'peserta';
  const kpiBtn = (key, label, n) => `<button type="button" class="mon-kpi ${state.status === key ? 'on' : ''} ${n ? 'ada' : ''}" data-act="mon-tl" data-s="${key}" aria-pressed="${state.status === key}"><b>${n}</b><span>${label}</span></button>`;
  function viewMon() {
    const rs = state.monTab === 'reschedule', all = monAll(), rsN = rsAll().length;
    const tabs = `<div class="tabs" role="tablist">${[['peserta', 'Peserta', 0], ['reschedule', 'Reschedule', rsN]].map(([t, l, n]) =>
      `<button type="button" class="tab ${state.monTab === t ? 'active' : ''}" role="tab" aria-selected="${state.monTab === t}" data-act="mon-tab" data-tab="${t}">${l}${n ? `<span class="nav-count">${n}</span>` : ''}</button>`).join('')}</div>`;
    return `${pageHead('Monitoring Peserta', rs
        ? 'Hasil konfirmasi ulang peserta setelah program di-reschedule, dan refund yang terbentuk. Halaman ini hanya untuk memantau: <b>proses konfirmasi ulang, Batal ikut, Refund, dan Deal ulang tetap di Quotation</b>.'
        : 'Pantauan peserta Deal dari data yang sudah ada di sistem: program, PIC, invoice, dan sertifikat. Sertifikat LabMania dibuat di <b>Manage Peserta › Lihat Peserta › tab Sertifikat</b>; data sertifikasi LSP/BNSP diisi di sini.',
      rs ? 'MON-FR-07' : 'MON-FR-01 – MON-FR-06, MON-FR-08')}
      <div class="mon-kpis" role="group" aria-label="${rs ? 'Ringkasan reschedule' : 'Perlu tindak lanjut'}">${rs ? rsKpi() : monKpi(all)}</div>
      <div class="card mon-card">${tabs}${rs ? rsToolbar() : monToolbar(all)}
        <div id="list">${listMon()}</div>${rs ? '' : MON_NOTE}</div>`;
  }
  const monKpi = all => Object.entries(MON_TL).map(([key, [label, fn]]) => kpiBtn(key, label, all.filter(fn).length)).join('');
  function monToolbar(all) {
    const cnt = t => all.filter(x => monTipe(x.pj) === t).length, TIPE = ['Pelatihan', 'Sertifikasi', 'Training & Sertifikasi'];
    return `${toolbar('Cari peserta, instansi, kontak, program, quotation, PIC, LSP, atau nomor sertifikat…', false,
        selectFilter('fjenis', 'Filter tipe program', state.jenis, [['all', 'Semua tipe'], ...TIPE.map(t => [t, `${t} (${cnt(t)})`])])
        + selectFilter('fstatus', 'Filter tindak lanjut', state.status, [['all', 'Semua status'], ...Object.entries(MON_TL).map(([k, [l]]) => [k, l])]) + ymFilter(mpProgs().map(pj => pj.tglMulai))
        + `<button class="btn btn-outline tb-xls" data-act="mon-xls" ${all.length ? '' : 'disabled'}>Export Excel</button>`)}`;
  }
  // Catatan desain di bawah tabel (sebelumnya di antara filter dan tabel; dirapikan 16-12-2026).
  const MON_NOTE = `<p class="hint mon-note">Satu daftar untuk semua peserta Deal; jenis kegiatan dipilih lewat filter Tipe.${QMON(1, 'Satu daftar dengan filter Tipe menggantikan sheet-sheet Excel (usulan). Masih perlu: rekap per program seperti sheet IHT (atau cukup Manage Peserta)? Pendampingan dikelola di sistem ini?')}</p>`;
  const listMon = () => state.monTab === 'reschedule' ? listRs() : listMonPeserta();
  function listMonPeserta() {
    // Dirapikan 16-12-2026: kolom sertifikat digabung (kolom LSP/BNSP dan Berlaku sampai kosong untuk program pelatihan),
    // catatan pindah ke bawah nama peserta, PIC dan quotation satu baris.
    const sertCell = x => {
      const latih = `<div class="mon-sert"><span class="mon-lbl">Pelatihan</span>${latihTxt(x.s)}</div>`;
      if (!monSert(x.pj)) return latih;
      const d = sisaHari(x.s.berlaku);
      const berlaku = x.s.berlaku ? ` · berlaku s.d. ${fmtTgl(x.s.berlaku)}${d < 0 ? ' <span class="neg">(habis)</span>' : d <= 90 ? ` <span class="neg">(${d} hari lagi)</span>` : ''}` : '';
      return latih + `<div class="mon-sert"><span class="mon-lbl">LSP / BNSP</span>${badgeOn(x.s.hasil === 'k', SERT_HASIL[x.s.hasil])}<br><span class="muted">${x.s.noBnsp ? `<span class="code">${esc(x.s.noBnsp)}</span>` : 'No. BNSP —'}${berlaku}</span></div>`;
    };
    return listBlock(monRows(), [
      NO_COL,
      { label: 'Peserta', cls: 'mon-c-ps', render: x => `<b>${esc(x.p.nama)}</b><br><span class="muted">${esc([x.p.data && x.p.data.jabatan, pesertaCo(x.p)].filter(Boolean).join(' · '))}</span><br><span class="muted">${esc(x.p.telp || '—')}</span><br><span class="muted mon-kontak">${esc(x.p.email || '—')}</span>${x.s.catatan ? `<span class="mon-cat">Catatan: ${esc(x.s.catatan)}</span>` : ''}` },
      { label: 'Program', cls: 'mon-c-pr', render: x => `<span class="code">${esc(x.pj.nomor)}</span> ${jenisTag(x.pj.jenis)}<br><span class="mon-judul">${esc(mpJudul(x.pj))}</span><br><span class="muted">${fmtRange(x.pj.tglMulai, x.pj.tglSelesai)} · ${esc(monTipe(x.pj))}</span><br><span class="muted"><span class="code">${esc(x.k.nomor)}</span> · PIC ${esc((salesOf(x.k) || {}).nama || '—')}</span>` },
      { label: 'Invoice' + QMON(2, 'Status bayar belum ada di sistem (modul Invoice belum mencatat pelunasan). Monitoring menampilkan nomor invoice saja; status lunas ditambahkan setelah pelunasan tersedia di Invoice?'), cls: 'nowrap',
        render: x => { const inv = monInv(x.k, x.p); return inv ? `<span class="code">${esc(inv.nomor)}</span>` : qtnGratis(x.k) ? '<span class="tag tag-gratis">Gratis</span>' : '<span class="badge off">Uninvoiced</span>'; } },
      { label: 'Sertifikat', cls: 'mon-c-st', render: sertCell },
      { label: 'Action', cls: 'act', render: x => gearMenu({ id: x.p.id }, [['sert-open', 'Kelola Sertifikat'], ...(monSert(x.pj) ? [['mon-bnsp', 'Sertifikasi LSP/BNSP']] : []), ['mon-note', 'Catatan'], ['qtn-view-ps', 'Lihat quotation']])
        .replace(`data-act="qtn-view-ps" data-id="${x.p.id}"`, `data-act="qtn-view-ps" data-id="${x.k.id}"`) }
    ]);
  }

  // ---------- Tab Reschedule (MON-FR-07) ----------
  // Satu baris per peserta target konfirmasi ulang pada revisi terakhir quotation (pilihan A, BA 14-12-2026);
  // pendaftar baru sesudah reschedule tidak termasuk karena tidak perlu konfirmasi ulang.
  // Semua status dihitung dari data Quotation, Invoice, dan Refund saat dibaca; tidak ada yang disimpan di sini.
  const RS_TL = { proses: 'Perlu diproses di Quotation', belum: 'Belum menjawab', refund: 'Refund berjalan', selesai: 'Selesai' };
  const rsRefund = (k, r) => db.refund.filter(rf => rf.qtn === k.id && (rf.rev || 0) === k.rev && (rf.ps === r.id || (!rf.ps && isB2bQtn(k)))).pop();
  function rsStatus(k, r) {
    const pj = pjOfQtn(k), rf = rsRefund(k, r), jawab = !!r.konf && r.konf.rev === k.rev;
    if (rf) return { grp: rf.status === 'selesai' ? 'selesai' : 'refund', cls: RF_BADGE[rf.status], t: 'Refund', sub: `<span class="code">${esc(rf.nomor)}</span> · ${RF_ST[rf.status]}`, rf };
    if (r.keluar && r.keluar.rev === k.rev) {
      const inv = r.keluar.invBatal ? `invoice ${esc(r.keluar.invBatal)} dibatalkan` : '';
      if (r.keluar.jenis === 'lepas') return { grp: 'selesai', cls: 'st-ps-keluar', t: 'Dicoret PIC', sub: esc(r.keluar.alasan || '') };
      return { grp: 'selesai', cls: 'st-ps-keluar', t: jawab ? 'Batal, sudah diproses' : 'Tidak menjawab, dianggap batal', sub: inv || `diproses ${esc(r.keluar.oleh || '')}` };
    }
    if (k.status === 'batal') return { grp: 'selesai', cls: 'st-ps-keluar', t: 'Quotation dibatalkan', sub: '' };
    if (!jawab) {
      const d = sisaHari(pj.tglMulai);
      return d !== null && d < 0
        ? { grp: 'proses', cls: 'st-ps-menunggu', t: 'Lewat hari H, dianggap batal', sub: 'belum diproses Sales' }
        : { grp: 'belum', cls: 'st-ps-menunggu', t: 'Belum menjawab', sub: `batas ${fmtTgl(pj.tglMulai)} (hari H)${d === null ? '' : d ? `, ${d} hari lagi` : ', hari ini'}` };
    }
    if (r.konf.keputusan === 'ikut') return k.dealUlang
      ? { grp: 'proses', cls: 'st-ps-deal', t: 'Ikut jadwal baru', sub: 'menunggu Deal ulang' }
      : { grp: 'selesai', cls: 'st-ps-deal', t: 'Ikut jadwal baru', sub: k.status === 'deal' ? 'sudah Deal' : `quotation ${QTN_STATUS[k.status]}` };
    return { grp: 'proses', cls: 'st-ps-menunggu', t: `${KONF_KEP[r.konf.keputusan]}, perlu diproses`, sub: r.konf.catatan ? `"${esc(r.konf.catatan)}"` : 'jawaban lewat link' };
  }
  // Pembayaran dibaca per peserta; B2B per company (invoice gabungan).
  function rsBayar(k, r) {
    const rid = isB2bQtn(k) ? null : r.id, lunas = invBayar(k, rid), terbit = invTerbit(k, rid);
    return lunas ? `<span class="badge on">Sudah bayar</span><br><span class="code">${esc(lunas.nomor)}</span>`
      : terbit ? `<span class="badge off">Belum bayar</span><br><span class="code">${esc(terbit.nomor)}</span>`
      : '<span class="muted">Belum ditagih</span>';
  }
  const rsAll = () => db.qtn.filter(k => k.rev).flatMap(k => k.peserta
    .filter(r => (r.st === 'menunggu' || r.st === 'deal' || (r.keluar && r.keluar.rev === k.rev)) && !(r.konf && r.konf.rev === k.rev && r.konf.sumber === 'daftar'))
    .map(r => ({ id: k.id, k, r, p: pesertaById(r.id) || {}, pj: pjOfQtn(k), st: rsStatus(k, r) })));
  const RS_URUT = { proses: 0, belum: 1, refund: 2, selesai: 3 };
  const rsRows = () => rsAll()
    .filter(x => state.jenis === 'all' || String(x.pj.id) === state.jenis)
    .filter(x => state.status === 'all' || x.st.grp === state.status)
    .filter(x => matches([x.p.nama, pesertaCo(x.p), x.p.telp, x.pj.nomor, mpJudul(x.pj), x.k.nomor, (salesOf(x.k) || {}).nama, x.st.rf && x.st.rf.nomor]))
    .sort((a, b) => RS_URUT[a.st.grp] - RS_URUT[b.st.grp] || String(a.pj.tglMulai).localeCompare(String(b.pj.tglMulai)));
  function rsKpi() {
    const all = rsAll();
    return Object.entries(RS_TL).map(([key, label]) => kpiBtn(key, label, all.filter(x => x.st.grp === key).length)).join('');
  }
  function rsToolbar() {
    const progs = [...new Map(rsAll().map(x => [x.pj.id, x.pj])).values()];
    return toolbar('Cari peserta, instansi, program, quotation, Sales, atau nomor refund…', false,
      selectFilter('fjenis', 'Filter program', state.jenis, [['all', 'Semua program'], ...progs.map(pj => [String(pj.id), `${pj.nomor} · ${mpJudul(pj)}`])])
      + selectFilter('fstatus', 'Filter status reschedule', state.status, [['all', 'Semua status'], ...Object.entries(RS_TL)]));
  }
  function listRs() {
    if (!rsAll().length) return `<div class="empty-state"><h2>Belum ada peserta yang terdampak reschedule</h2>
      <p>Peserta muncul di sini setelah tanggal Penjualan Program diubah dan quotation-nya naik revisi (<b>-rev</b>). Status diambil dari jawaban link konfirmasi ulang dan proses Sales di Quotation.</p></div>`;
    return listBlock(rsRows(), [
      NO_COL,
      { label: 'Peserta', cls: 'mon-c-ps', render: x => `<b>${esc(x.p.nama || '')}</b><br><span class="muted">${esc(pesertaCo(x.p))}</span>${x.p.telp ? `<br><span class="muted">${esc(x.p.telp)}</span>` : ''}` },
      { label: 'Program', cls: 'mon-c-pr', render: x => { const lama = (x.k.revInfo || {}).lama;
        return `<span class="code">${esc(x.pj.nomor)}</span> ${jenisTag(x.pj.jenis)}<br><span class="mon-judul">${esc(mpJudul(x.pj))}</span>
          <span class="mon-jadwal">${lama ? `<span class="muted">Lama: <s>${fmtRange(lama.tglMulai, lama.tglSelesai)}</s></span>` : ''}<span>Baru: <b>${fmtRange(x.pj.tglMulai, x.pj.tglSelesai)}</b></span></span>`; } },
      { label: 'Quotation', cls: 'nowrap', render: x => `<span class="code">${esc(x.k.nomor)}</span><br><span class="muted">${esc((salesOf(x.k) || {}).nama || 'Sales belum diisi')}</span>` },
      { label: 'Pembayaran', cls: 'nowrap', render: x => rsBayar(x.k, x.r) },
      { label: 'Status', cls: 'mon-c-st', render: x => `<span class="badge ${x.st.cls}">${esc(x.st.t)}</span>${x.st.sub ? `<br><span class="muted">${x.st.sub}</span>` : ''}` },
      { label: 'Action', cls: 'act', render: x => gearMenu({ id: x.k.id }, [['qtn-view-ps', 'Buka di Quotation'], ...(x.st.rf ? [['rf-view', 'Lihat Refund']] : [])])
        .replace(`data-act="rf-view" data-id="${x.k.id}"`, `data-act="rf-view" data-id="${x.st.rf ? x.st.rf.id : ''}"`) }
    ]);
  }
  // Buka halaman peserta program di tab Sertifikat (dari Monitoring).
  function sertOpen(p) {
    const x = monAll().find(r => r.p.id === p.id); if (!x) return;
    state.view = 'mpst'; state.mpPj = x.pj.id; state.mpvTab = 'sertifikat'; state.q = ''; state.page = 1; render(); window.scrollTo(0, 0);
  }
  function monNote(p) {
    const s = sertOf(p);
    openModal({ title: `Catatan monitoring: ${p.nama}`, body: field('Catatan', `<textarea class="input" name="catatan" rows="3" maxlength="500">${esc(s.catatan)}</textarea>`),
      saveLabel: 'Simpan', onSave: f => { const v = f.catatan.value.trim(); if (v !== s.catatan) logAct('Manage Peserta', 'Monitoring Peserta', 'Edit', p.nama, p.id, `Catatan monitoring ${p.nama}`); s.catatan = v; toast('Catatan disimpan'); } });
  }
  // Export Excel: kolom mengikuti file Excel Labmania, hanya dari data yang ada di sistem.
  function monXls() {
    const rows = monRows(), cell = v => `<td>${esc(v == null ? '' : String(v))}</td>`, txt = v => `<td style="mso-number-format:'\\@'">${esc(v || '')}</td>`;
    const H = ['No', 'Nama', 'Instansi', 'Jabatan', 'NIK KTP', 'Email', 'WA Aktif', 'Judul Program', 'No. Program', 'Tanggal Pelaksanaan', 'Tipe', 'Lokasi', 'PIC', 'Nama PIC Customer', 'No. Quotation', 'No Invoice',
      'No. Sertifikat Pelatihan', 'Status Kirim Sertifikat', 'Tanggal Kirim', 'Ukom/Porto', 'LSP', 'Skema', 'Hasil', 'No. Sertifikat BNSP', 'Penerimaan BNSP', 'Pengiriman BNSP', 'ID Card', 'Berlaku Sampai', 'Catatan'];
    const html = `<html><head><meta charset="utf-8"></head><body><table border="1"><tr><th colspan="${H.length}">Monitoring Peserta ${esc(tglPanjang(todayIso))}</th></tr><tr>${H.map(h => `<th>${h}</th>`).join('')}</tr>
      ${rows.map((x, i) => { const b = monSert(x.pj), inv = monInv(x.k, x.p), d = x.p.data || {}, s = x.s;
        return `<tr>${cell(i + 1)}${cell(x.p.nama)}${cell(pesertaCo(x.p))}${cell(d.jabatan)}${txt(d.nik)}${cell(x.p.email)}${txt(x.p.telp)}${cell(mpJudul(x.pj))}${cell(x.pj.nomor)}${cell(rangePanjang(x.pj.tglMulai, x.pj.tglSelesai))}${cell(monTipe(x.pj))}
          ${cell(x.pj.lokasi)}${cell((salesOf(x.k) || {}).nama)}${cell(x.k.tujuan === 'company' ? x.k.up : '')}${cell(x.k.nomor)}${cell(inv ? inv.nomor : qtnGratis(x.k) ? 'Gratis' : 'Uninvoiced')}${cell(s.noLatih)}${cell(SERT_KIRIM[s.kirim])}${cell(s.tglKirim)}
          ${cell(b ? SERT_METODE[s.metode] : '')}${cell(b ? s.lsp : '')}${cell(b ? s.skema : '')}${cell(b ? SERT_HASIL[s.hasil] : '')}${cell(b ? s.noBnsp : '')}${cell(b ? s.bnspTerima : '')}${cell(b ? s.bnspKirim : '')}${cell(b ? SERT_IDCARD[s.idcard] : '')}${cell(b ? s.berlaku : '')}${cell(s.catatan)}</tr>`; }).join('')}</table></body></html>`;
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + html], { type: 'application/vnd.ms-excel' }));
    a.download = `Monitoring_Peserta_${todayIso}.xls`;
    document.body.appendChild(a); a.click(); a.remove();
    logAct('Manage Peserta', 'Monitoring Peserta', 'Export', 'Monitoring Peserta', null, `Export Excel monitoring peserta (${rows.length} peserta)`);
    toast(`Excel monitoring peserta diunduh (${rows.length} peserta)`);
  }
  // ---------- Survey Peserta (to be, SRV-FR-01 – SRV-FR-06; input/Invoice & Pengajuan/2026-11-11-link-survey-peserta/) ----------
  // Satu link survey per program, diisi peserta Deal tanpa login di survey.html. Pertanyaan masih contoh; daftar final menyusul (Q-SRV-04).
  // Mockup tanpa server: konfigurasi dan isian dioper lewat localStorage (srvPublish → survey.html → srvSync), pola link Konfirmasi Kehadiran.
  const QSRV = (n, t) => q(`Q-SRV-0${n}`, t);
  const SRV_SKALA = ['Sangat kurang', 'Kurang', 'Cukup', 'Baik', 'Sangat baik'];
  const SRV_TANYA = [
    { id: 1, bagian: 'A. Materi', teks: 'Materi sesuai dengan kebutuhan pekerjaan saya', tipe: 'skala', wajib: true },
    { id: 2, bagian: 'A. Materi', teks: 'Materi mudah dipahami', tipe: 'skala', wajib: true },
    { id: 3, bagian: 'B. Trainer', teks: 'Trainer menguasai materi', tipe: 'skala', wajib: true },
    { id: 4, bagian: 'B. Trainer', teks: 'Trainer menjawab pertanyaan dengan jelas', tipe: 'skala', wajib: true },
    { id: 5, bagian: 'C. Penyelenggaraan', teks: 'Tempat, fasilitas, dan konsumsi', tipe: 'skala', wajib: true },
    { id: 6, bagian: 'C. Penyelenggaraan', teks: 'Dari mana Anda mengetahui program ini?', tipe: 'pilihan', opsi: ['Website LabMania', 'Media sosial', 'Sales LabMania', 'Rekan kerja / atasan', 'Lainnya'], wajib: true },
    { id: 7, bagian: 'D. Saran', teks: 'Saran untuk perbaikan program ini', tipe: 'teks', wajib: false },
    { id: 8, bagian: 'D. Saran', teks: 'Pelatihan lain yang Anda butuhkan', tipe: 'teks', wajib: false }
  ];
  const SRV_ST = { belum: 'Belum dibuka', buka: 'Dibuka', tutup: 'Ditutup' };
  const SRV_KEY = t => `labmania-tobe:survey:${t}`, SRV_ISI_KEY = t => `labmania-tobe:survey-isi:${t}`;
  db.survey = [];
  const srvOf = pj => db.survey.find(x => x.pj === pj.id);
  // Program Closed = survey tertutup, apa pun status terakhirnya (SRV-FR-02).
  const srvSt = pj => { const sv = srvOf(pj); return !sv ? 'belum' : pj.closed ? 'tutup' : sv.status; };
  const srvUrl = sv => new URL(`survey.html?t=${encodeURIComponent(sv.token)}`, location.href).href;
  const srvBadge = st => `<span class="badge ${st === 'buka' ? 'st-terkirim' : st === 'tutup' ? 'off' : 'st-draft'}">${SRV_ST[st]}</span>`;
  const srvJwb = (sv, pid) => sv ? sv.jawaban.find(j => j.peserta === pid) : null;
  const srvKet = (pj, sv) => !sv ? 'Peserta belum dapat mengisi. Link dibuat saat survey pertama kali dibuka.'
    : pj.closed ? `Ditutup otomatis saat program Closed (${fmtWaktu(pj.closed.at)})`
    : sv.status === 'buka' ? `Dibuka ${fmtWaktu(sv.dibuka.at)} oleh ${sv.dibuka.by}` : `Ditutup ${fmtWaktu(sv.ditutup.at)} oleh ${sv.ditutup.by}`;
  const srvJawabTeks = (t, v) => v == null || v === '' ? '' : t.tipe === 'skala' ? `${v} (${SRV_SKALA[v - 1]})` : String(v);
  const koma1 = n => n.toFixed(1).replace('.', ',');

  function srvHead(pj) {
    const sv = srvOf(pj), st = srvSt(pj), n = mpPeserta(pj).length, isi = sv ? sv.jawaban.length : 0;
    if (sv) srvPublish(pj);
    const aksi = pj.closed || !can('mpst', 'm') ? ''
      : st === 'buka' ? `<button type="button" class="btn btn-ghost" data-act="srv-tutup" data-id="${pj.id}">Tutup survey</button>`
      : `<button type="button" class="btn btn-accent" data-act="srv-buka" data-id="${pj.id}" ${n ? '' : 'disabled title="Belum ada peserta Deal"'}>${st === 'tutup' ? 'Buka kembali' : 'Buka survey'}</button>`;
    return `<div class="srv-head">
      <p class="lk-lead">Peserta Deal program ini mengisi survey lewat link tanpa login: memilih nama sendiri, lalu menjawab pertanyaan. Satu peserta satu kali isi.${QSRV(1, 'Peserta memilih namanya dari daftar (usulan; daftar B2B sering hanya berisi nama), mengisi No. WA/email untuk dicocokkan, atau survey anonim?')}</p>
      ${sv ? `<div class="lk-copy"><label class="sr-only" for="srv-url">Link survey</label><input class="input lk-url" id="srv-url" value="${esc(srvUrl(sv))}" readonly>
        <button type="button" class="btn btn-primary" data-act="srv-copy" data-id="${pj.id}">Salin link</button>
        <a class="btn btn-outline" href="${esc(srvUrl(sv))}" target="_blank" rel="noopener">Buka<span class="sr-only"> halaman survey di tab baru</span></a></div>` : ''}
      <div class="srv-state"><p class="lk-state">${srvBadge(st)} <span class="muted">${esc(srvKet(pj, sv))}</span>${QSRV(2, 'Survey dibuka dan ditutup manual oleh admin (usulan), atau otomatis (mis. dibuka di hari terakhir acara)?')}</p>${aksi}</div>
      <div class="srv-sum"><span><b>${isi}</b> dari ${n} peserta sudah mengisi</span>${isi ? `<button type="button" class="btn btn-ghost sm" data-act="srv-xls" data-id="${pj.id}">Export Excel</button>` : ''}</div>
      <p class="hint">Pertanyaan di survey ini masih <b>contoh</b> (${SRV_TANYA.length} pertanyaan); daftar final menyusul dari LabMania.${QSRV(4, 'Daftar pertanyaan final: bagian, teks, jenis (skala 1 – 5, pilihan, teks), opsi, wajib/opsional.')}</p>
    </div>`;
  }
  function listSurvey(pj) {
    const sv = srvOf(pj);
    const rows = mpPeserta(pj).filter(({ p, k }) => matches([p.nama, pesertaCo(p), k.nomor])).map(({ p, k }) => ({ id: p.id, p, k, j: srvJwb(sv, p.id) }));
    return listBlock(rows, [
      NO_COL,
      { label: 'Nama', render: x => `<b>${esc(x.p.nama)}</b><br><span class="muted">${esc(pesertaCo(x.p))}</span>` },
      { label: 'No. Quotation', cls: 'nowrap', render: x => `<span class="code">${esc(x.k.nomor)}</span>` },
      { label: 'Status', cls: 'nowrap', render: x => x.j ? '<span class="badge st-ps-deal">Sudah mengisi</span>' : '<span class="badge st-draft">Belum</span>' },
      { label: 'Waktu isi', cls: 'nowrap', render: x => x.j ? fmtWaktu(x.j.tgl) : '—' },
      { label: 'Action', cls: 'act', render: x => x.j ? gearMenu({ id: x.p.id }, [['srv-view', 'Lihat jawaban']]) : '' }
    ]);
  }
  function srvRekap(pj) {
    const sv = srvOf(pj), list = sv ? sv.jawaban : [];
    if (!list.length) return '<div class="srv-rekap"><h3>Rekap jawaban</h3><p class="dash-empty">Belum ada peserta yang mengisi.</p></div>';
    const blok = SRV_TANYA.map(t => {
      const vals = list.map(j => ({ v: (j.isi.find(a => a.id === t.id) || {}).nilai, nama: j.nama })).filter(x => x.v != null && x.v !== '');
      let isi = '';
      if (t.tipe === 'skala') {
        const avg = vals.reduce((a, x) => a + Number(x.v), 0) / (vals.length || 1);
        isi = `<p class="srv-avg">Rata-rata <b>${vals.length ? koma1(avg) : '—'}</b> dari 5 · ${vals.length} jawaban</p>
          <table class="srv-dist"><thead><tr>${SRV_SKALA.map((l, i) => `<th scope="col">${i + 1}<span>${l}</span></th>`).join('')}</tr></thead>
          <tbody><tr>${SRV_SKALA.map((l, i) => `<td>${vals.filter(x => +x.v === i + 1).length}</td>`).join('')}</tr></tbody></table>`;
      } else if (t.tipe === 'pilihan') {
        isi = `<ul class="srv-opsi">${t.opsi.map(o => `<li><span>${esc(o)}</span><b>${vals.filter(x => x.v === o).length}</b></li>`).join('')}</ul>`;
      } else {
        isi = vals.length ? `<ul class="srv-teks">${vals.map(x => `<li>${esc(x.v)} <span class="muted">(${esc(x.nama)})</span></li>`).join('')}</ul>` : '<p class="muted">Tidak ada jawaban.</p>';
      }
      return `<div class="srv-q"><p class="srv-q-h"><span class="muted">${esc(t.bagian)}</span> ${esc(t.teks)}</p>${isi}</div>`;
    }).join('');
    return `<div class="srv-rekap"><h3>Rekap jawaban <span class="muted">(${list.length} peserta)</span></h3>${blok}</div>`;
  }
  function srvView(pj, pid) {
    const sv = srvOf(pj), j = srvJwb(sv, pid);
    if (!j) return;
    openModal({
      title: `Jawaban survey: ${esc(j.nama)}`, info: true, wide: true,
      body: `<p class="hint top">${esc(pj.nomor)} · ${esc(mpJudul(pj))} · diisi ${fmtWaktu(j.tgl)}</p>
        <dl class="srv-jwb">${j.isi.map(a => `<dt><span class="muted">${esc(a.bagian)}</span> ${esc(a.teks)}</dt><dd>${esc(srvJawabTeks(a, a.nilai)) || '<span class="muted">Tidak diisi</span>'}</dd>`).join('')}</dl>`
    });
  }
  function srvBuka(pj) {
    if (!can('mpst', 'm') || pj.closed) return;
    let sv = srvOf(pj);
    if (!sv) { sv = { id: uid(), pj: pj.id, token: `S${Math.random().toString(36).slice(2, 8).toUpperCase()}`, status: 'belum', jawaban: [] }; db.survey.push(sv); }
    sv.status = 'buka'; sv.dibuka = { by: meName(), at: isoNow() };
    srvPublish(pj);
    logAct('Manage Peserta', 'Survey', 'Buka', pj.nomor, pj.id, `Buka survey ${pj.nomor}`, [{ f: 'Status survey', old: SRV_ST.belum, new: SRV_ST.buka }]);
    toast(`Survey ${pj.nomor} dibuka. Salin link lalu bagikan ke peserta.`);
  }
  function srvTutup(pj) {
    const sv = srvOf(pj);
    if (!sv || !can('mpst', 'm')) return;
    sv.status = 'tutup'; sv.ditutup = { by: meName(), at: isoNow() };
    srvPublish(pj);
    logAct('Manage Peserta', 'Survey', 'Tutup', pj.nomor, pj.id, `Tutup survey ${pj.nomor}`, [{ f: 'Status survey', old: SRV_ST.buka, new: SRV_ST.tutup }]);
    toast(`Survey ${pj.nomor} ditutup. Peserta tidak dapat mengisi lagi.`);
  }
  function srvCopy(pj) {
    const sv = srvOf(pj); if (!sv) return;
    const url = srvUrl(sv), done = () => toast('Link survey disalin');
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(url).then(done, () => toast(`Salin manual: ${url}`, 'warn'));
    else toast(`Salin manual: ${url}`, 'warn');
  }
  function srvXls(pj) {
    const sv = srvOf(pj), list = sv ? sv.jawaban : [], cell = v => `<td>${esc(v == null ? '' : String(v))}</td>`;
    const H = ['No', 'Nama', 'Instansi', 'No. Quotation', 'Waktu isi'].concat(SRV_TANYA.map(t => `${t.bagian}: ${t.teks}`));
    const html = `<html><head><meta charset="utf-8"></head><body><table border="1"><tr><th colspan="${H.length}">Survey ${esc(pj.nomor)}, ${esc(mpJudul(pj))} (${esc(fmtRange(pj.tglMulai, pj.tglSelesai))})</th></tr>
      <tr>${H.map(h => `<th>${esc(h)}</th>`).join('')}</tr>
      ${list.map((j, i) => `<tr>${cell(i + 1)}${cell(j.nama)}${cell(j.instansi)}${cell(j.qtn)}${cell(fmtWaktu(j.tgl))}${SRV_TANYA.map(t => cell((j.isi.find(a => a.id === t.id) || {}).nilai)).join('')}</tr>`).join('')}</table></body></html>`;
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + html], { type: 'application/vnd.ms-excel' }));
    a.download = `Survey_${pj.nomor.replace(/[^\w-]+/g, '_')}.xls`;
    document.body.appendChild(a); a.click(); a.remove();
    logAct('Manage Peserta', 'Survey', 'Export', pj.nomor, pj.id, `Export Excel survey ${pj.nomor} (${list.length} jawaban)`);
    toast(`Excel survey ${pj.nomor} diunduh (${list.length} jawaban)`);
  }
  // Konfigurasi yang dibaca survey.html: program, status, peserta Deal (nama + sudah mengisi), pertanyaan.
  function srvPublish(pj) {
    const sv = srvOf(pj); if (!sv) return;
    const tr = trainerById(pj.trainer);
    lsSet(SRV_KEY(sv.token), {
      token: sv.token, nomor: pj.nomor, judul: mpJudul(pj), jadwal: rangePanjang(pj.tglMulai, pj.tglSelesai), lokasi: pj.lokasi || '', trainer: tr ? tr.nama : '',
      status: srvSt(pj), peserta: mpPeserta(pj).map(({ p }) => ({ id: p.id, nama: p.nama, instansi: pesertaCo(p), sudah: !!srvJwb(sv, p.id) })),
      pertanyaan: SRV_TANYA, skala: SRV_SKALA
    });
  }
  // Ambil isian dari survey.html. Server nanti memeriksa hal yang sama (MP-NFR-04): link Dibuka, peserta Deal program itu, belum pernah mengisi.
  const srvDiambil = new Set();
  function srvSimpan(pj, sv, x, by) {
    const ps = mpPeserta(pj).find(r => r.p.id === x.peserta);
    if (srvSt(pj) !== 'buka' || !ps || srvJwb(sv, x.peserta)) return false;
    sv.jawaban.push({ peserta: x.peserta, nama: ps.p.nama, instansi: pesertaCo(ps.p), qtn: ps.k.nomor, tgl: x.tgl,
      isi: SRV_TANYA.map(t => ({ id: t.id, bagian: t.bagian, teks: t.teks, tipe: t.tipe, nilai: x.isi[t.id] == null ? '' : x.isi[t.id] })) });
    logAct('Manage Peserta', 'Survey', 'Isi', pj.nomor, pj.id, `Survey ${pj.nomor} diisi ${ps.p.nama} lewat link`, [], x.tgl, by || ps.p.nama);
    return true;
  }
  function srvSync() {
    let n = 0;
    db.survey.forEach(sv => {
      const pj = db.quot.find(x => x.id === sv.pj), list = lsGet(SRV_ISI_KEY(sv.token)) || [];
      list.forEach(x => {
        if (srvDiambil.has(x.id)) return;
        srvDiambil.add(x.id);
        if (srvSimpan(pj, sv, x)) n++; else x.ditolak = true;
      });
      if (list.length) lsSet(SRV_ISI_KEY(sv.token), list);
      srvPublish(pj);
    });
    if (n) { toast(`${n} jawaban survey baru masuk`); render(); }
    return n;
  }
  // Data contoh: satu program berjalan dengan survey Dibuka dan dua jawaban.
  function srvSeed() {
    const pj = mpProgs().find(x => !x.closed && mpPeserta(x).length >= 3);
    if (!pj) return;
    const sv = { id: uid(), pj: pj.id, token: `S${pj.id}CNTH`, status: 'buka', dibuka: { by: 'Admin LabMania', at: `${pj.tglSelesai || todayIso} 15:00:00` }, jawaban: [] };
    db.survey.push(sv);
    const contoh = [{ 1: 5, 2: 4, 3: 5, 4: 5, 5: 4, 6: 'Sales LabMania', 7: 'Waktu praktik ditambah.', 8: 'Validasi metode' },
      { 1: 4, 2: 4, 3: 5, 4: 4, 5: 3, 6: 'Website LabMania', 7: '', 8: '' }];
    mpPeserta(pj).slice(0, 2).forEach(({ p }, i) => srvSimpan(pj, sv, { id: `seed${i}`, peserta: p.id, tgl: `${pj.tglSelesai || todayIso} 15:${String(20 + i * 7)}:00`, isi: contoh[i] }));
  }
  // Data contoh sertifikat (mockup); diisi saat pertama dibaca, setelah semua data contoh modul lain termuat.
  function sertSeed() {
    monList().forEach((x, i) => {
      const s = x.s;
      // Program contoh bertanda sertManual (uji kasus [SDS]) dibiarkan untuk penguji.
      if (x.pj.sertManual) { /* tidak diisi */ }
      else if (i % 3 === 0) { const t = x.pj.tglSelesai || todayIso; Object.assign(s, { draftAt: t, namaOk: 'Admin Sistem', namaOkAt: `${t}T10:00`, namaSumber: 'WhatsApp' }); sertTerbit(x, t); }
      else if (i % 3 === 1) Object.assign(s, { draftAt: x.pj.tglSelesai || todayIso });
      if (monSert(x.pj)) Object.assign(s, { metode: i % 2 ? 'porto' : 'ukom', lsp: s.lsp || 'LSP Kimia Industri', skema: 'Petugas Pengambil Contoh', hasil: i % 4 === 0 ? 'k' : 'belum', berlaku: i % 5 === 0 ? addDays(todayIso, 60) : '' });
    });
  }
  // ---------- Tutorial highlight driver.js (permintaan BA 12-11-2026; menggantikan callout Panduan) ----------
  // Dimulai dari tombol Tutorial di atas kartu tabel. Helper tS/tRows/tKol/tGear/tAdd ada di core.js; langkah yang elemennya tidak ada dilewati.

  TOUR.mpst = () => {
    const first = mpProgs().find(x => mpPeserta(x).length);
    return [
      tS(null, 'Manage Peserta', 'Peserta Deal per program: cetak, sertifikat, survey, lalu Close Program. Close dilakukan <b>Manajemen</b> atau <b>Sales/Marketing</b>.'),
      tS('#view .card .tabs', 'On going / Selesai', 'Program yang acaranya belum / sudah lewat atau sudah Closed.'),
      tS(tKol(tRows()[0], 'Peserta'), 'Peserta', 'Jumlah peserta Deal dibanding target.'),
      tS(tGear(), 'Aksi', '<b>Lihat Peserta</b>: halaman peserta program. <b>Close Program</b>: bisa bila acara sudah selesai, semua invoice sudah dibayar, semua kasbon punya Expense Report Selesai, dan tidak ada pengajuan biaya yang menunggu; setelah itu quotation dan invoice program terkunci.'),
      first && { popover: { title: 'Buka peserta program', description: 'Lanjut ke halaman peserta satu program.' }, lanjut: { label: 'Lihat Peserta', run: () => { state.mpPj = first.id; state.mpvTab = 'peserta'; state.q = ''; state.page = 1; render(); }, ke: 'mpstDetail' } }
    ];
  };
  TOUR.mpstDetail = () => {
    const tab = state.mpvTab;
    return [
      tS('#view .card .tabs', 'Daftar Peserta / Sertifikat / Survey', 'Pilih tab sesuai pekerjaan.'),
      tab === 'peserta' && tS('[data-act="mp-xls"]', 'Export Excel', 'Mengunduh daftar peserta.'),
      tab === 'peserta' && tS(tGear(), 'Aksi cetak', '<b>Cetak Name Table</b> (peserta ini / semua) dan <b>Cetak Daftar Hadir</b>.'),
      tab === 'peserta' && { popover: { title: 'Lanjut ke Sertifikat', description: 'Sertifikat dibuat setelah nama peserta dikonfirmasi.' }, lanjut: { label: 'Tab Sertifikat', run: () => { state.mpvTab = 'sertifikat'; render(); }, ke: 'mpstDetail' } },
      tab === 'sertifikat' && tS('.srt-bar', 'Sertifikat semua peserta', '<b>Draft untuk dicek</b>: PDF tanpa nomor untuk dikirim ke peserta. <b>Buat sertifikat</b>: nomor terbit untuk yang namanya sudah dikonfirmasi. Program dengan beberapa Master Program: satu sertifikat per program yang diikuti; pilih <b>Cetak</b> semua atau satu Master Program saja.'),
      tab === 'sertifikat' && tS(tKol(tRows()[0], 'Nama di sertifikat'), 'Nama di sertifikat', 'Belum dicek → Draft dikirim → Nama dikonfirmasi.'),
      tab === 'sertifikat' && tS(tGear(), 'Aksi', '<b>Draft sertifikat</b>, <b>Konfirmasi nama</b>, <b>Buat / Lihat Sertifikat</b>, dan <b>Pengiriman Sertifikat</b> (softcopy / hardcopy). Data sertifikasi LSP/BNSP diisi di Monitoring Peserta.'),
      tab === 'sertifikat' && { popover: { title: 'Lanjut ke Survey', description: 'Survey diisi peserta lewat link.' }, lanjut: { label: 'Tab Survey', run: () => { state.mpvTab = 'survey'; render(); }, ke: 'mpstDetail' } },
      tab === 'survey' && tS('[data-act="srv-buka"], #srv-url', 'Link survey', '<b>Buka survey</b>, salin link ke peserta, lalu <b>Tutup survey</b> setelah selesai.'),
      tab === 'survey' && tS(tKol(tRows()[0], 'Status') || tRows()[0], 'Daftar pengisi', 'Siapa yang sudah mengisi; <b>Lihat jawaban</b> per peserta.'),
      tab === 'survey' && tS('[data-act="srv-xls"]', 'Export Excel', 'Rekap jawaban survey.')
    ];
  };
  TOUR.mon = () => state.monTab === 'reschedule' ? [
    tS(null, 'Tab Reschedule', 'Hasil konfirmasi ulang semua program yang di-reschedule, satu baris per peserta. Halaman ini hanya memantau; prosesnya di Quotation.'),
    tS('#view .mon-kpis', 'Ringkasan', '<b>Perlu diproses di Quotation</b>: jawaban Batal ikut / Refund yang belum diproses, lewat hari H, atau menunggu Deal ulang.'),
    tS(tKol(tRows()[0], 'Status'), 'Status', 'Jawaban peserta dan hasil prosesnya, termasuk nomor dan status refund.'),
    tS(tGear(), 'Aksi', '<b>Buka di Quotation</b> untuk memproses; <b>Lihat Refund</b> bila refund sudah terbentuk.')
  ] : [
    tS(null, 'Monitoring Peserta', 'Pantauan semua peserta Deal dari data yang sudah ada: program, PIC, invoice, sertifikat.'),
    tS('#view .card .tabs', 'Peserta / Reschedule', 'Tab <b>Reschedule</b> memantau jawaban konfirmasi ulang dan refund setelah program di-reschedule.'),
    tS('#view .mon-kpis', 'Tindak lanjut', 'Klik kartu untuk menyaring, mis. sertifikat belum dikirim.'),
    tS('.toolbar', 'Cari dan saring', 'Saring tipe program dan bulan.'),
    tS(tGear(), 'Aksi', '<b>Kelola Sertifikat</b> (sertifikat LabMania), <b>Sertifikasi LSP/BNSP</b> (program Sertifikasi), <b>Catatan</b> tindak lanjut, <b>Lihat quotation</b>.'),
    tS('[data-act="mon-xls"]', 'Export Excel', 'Mengunduh daftar sesuai saringan.')
  ];
