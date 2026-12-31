/* Labmania mockup to be: modul Report › Profit Loss Penjualan (paket Laporan Profit Loss).
   Sumber: docs-to-be/laporan-profit-loss/fr-nfr-profit-loss-penjualan.md draf 3 (PL-FR-01 – PL-FR-10),
   input/Laporan Profit Loss/2026-12-10-*. Hanya membaca data modul lain; tidak mengubah apa pun kecuali data contoh plSeed().
   Dimuat setelah semua modul dan sebelum main.js; plSeed() dipanggil main.js setelah data contoh lain selesai. */
'use strict';
  state.plJenis = 'all'; state.plHasil = 'all';

  // Program yang masuk report: Penjualan Program Final yang sudah Closed (PL-FR-02); Batal tidak masuk. Kelengkapan aktual dijamin syarat Close (MP-FR-03).
  // Hak data (PL-FR-12): Manajemen, Finance, Admin, Superadmin semua program; role lain hanya program timnya (inTim, sama dengan Pengajuan Biaya).
  const plSeeAll = () => seeAllData() || isMgmt() || roleOf(meUser()) === 'Keuangan';
  const plAll = () => db.quot.filter(x => x.status === 'final' && x.closed && (plSeeAll() || inTim(x)));
  const plQtnPj = id => (db.qtn.find(k => k.id === id) || {}).pj;
  const plInvAll = pj => db.inv.filter(i => plQtnPj(i.qtn) === pj.id);
  const plRf = pj => db.refund.filter(rf => rf.status === 'selesai' && plQtnPj(rf.qtn) === pj.id);
  // Biaya aktual: kasbon Paid dengan Expense Report Selesai (nilai realisasi) + Direct Payment Paid (nominal), sama dengan Realisasi di Monitoring Budget.
  const plDocs = pj => pbOf(pj).filter(p => p.status === 'paid').map(p => {
    const e = p.jenis === 'kasbon' ? erOfKas(p) : null;
    return { p, e, rows: p.jenis === 'kasbon' ? (e && e.status === 'selesai' ? e.rows : []) : p.items };
  });
  function plCalc(pj) {
    const c = calc(pj), inv = plInvAll(pj).filter(i => i.status !== 'batal'), docs = plDocs(pj);
    const kat = k => docs.filter(d => d.p.kat === k).reduce((t, d) => t + sumBy(d.rows, 'total'), 0);
    const pendapatan = sumBy(inv, 'penjualan'), refund = plRf(pj).reduce((t, rf) => t + rfNominal(rf), 0), fixed = kat('fixed'), variable = kat('variable');
    const bersih = pendapatan - refund, biaya = fixed + variable, profit = bersih - biaya, gratis = pjGratis(pj);
    // [PGR] program gratis tidak punya invoice: peserta aktual = peserta Deal, pendapatan Rp0, profit = minus biaya.
    // [QGR] quotation gratis di program berbayar: pesertanya ikut dihitung (tanpa invoice), pendapatannya tidak.
    const qGratis = gratis ? [] : qtnOfPj(pj).filter(k => k.gratis && k.status === 'deal'), nGratis = qGratis.reduce((t, k) => t + dealRows(k).length, 0);
    const peserta = gratis ? dealOf(pj) : inv.reduce((t, i) => t + i.peserta.length, 0) + nGratis;
    // Keterangan selisih pendapatan (Q-PL-18, input/Laporan Profit Loss/2026-12-10-keterangan-selisih-diskon/): karena jumlah peserta,
    // karena diskon quotation (dari quotation yang di-invoice; aplikasi: snapshot invoice), dan sisanya (mis. harga paket B2B all-in).
    const diskon = [...new Set(inv.map(i => i.qtn))].map(id => db.qtn.find(k => k.id === id)).filter(Boolean).reduce((t, k) => t + qtnNilai(k, dealRows(k)).diskTot, 0);
    // [LTP] beberapa Master Program: peserta dihitung per Master Program (kursi program; peserta Paket event di tiap Master Program,
    // Per program di program pilihannya) dan selisihnya × harga Master Program itu.
    const qOf = i => db.qtn.find(k => k.id === i.qtn);
    const aktMp = c.multi ? c.parts.map((x, m) => gratis ? dealMp(pj, m) : inv.reduce((t, i) => t + (qOf(i) && ikutMp(qOf(i), m) ? i.peserta.length : 0), 0) + qGratis.reduce((t, k) => t + (ikutMp(k, m) ? dealRows(k).length : 0), 0)) : null;
    const pesPlan = c.multi ? c.parts.reduce((t, x) => t + x.n, 0) : c.target, pesAkt = c.multi ? aktMp.reduce((t, v) => t + v, 0) : peserta;
    const dPeserta = c.multi ? c.parts.reduce((t, x, m) => t + (aktMp[m] - x.n) * x.h, 0) : (peserta - c.target) * c.harga, dDiskon = -diskon, dGratis = -qGratis.reduce((t, k) => t + dealRows(k).length * hargaPj(pj, k.pjm), 0), dLain = (pendapatan - c.pendapatan) - dPeserta - dDiskon - dGratis;
    return {
      pj,
      plan: { peserta: pesPlan, pendapatan: c.pendapatan, diskon: 0, refund: 0, bersih: c.pendapatan, fixed: c.fixed, variable: c.totalVar, biaya: c.hpp, profit: c.profit, dPeserta: 0, dDiskon: 0, dLain: 0, dGratis: 0, nGratis: 0 },
      akt: { peserta: pesAkt, pendapatan, diskon, refund, bersih, fixed, variable, biaya, profit, dPeserta, dDiskon, dLain, dGratis, nGratis }
    };
  }
  // Satu kalimat keterangan selisih pendapatan plan vs aktual.
  const plKet = (T, harga) => { const a = T.akt, dPs = a.peserta - T.plan.peserta;
    return `Selisih pendapatan ${plSel(a.pendapatan - T.plan.pendapatan)}: jumlah peserta ${harga && dPs ? `(${dPs > 0 ? '+' : dPs < 0 ? '−' : ''}${Math.abs(dPs)} × ${rp(harga)}) ` : ''}${plSel(a.dPeserta)}, diskon quotation ${plSel(a.dDiskon)}${a.dGratis ? `, peserta gratis ${a.nGratis} orang ${plSel(a.dGratis)}` : ''}${a.dLain ? `, harga paket / lainnya ${plSel(a.dLain)}` : ''}.`; };
  const plMargin = (profit, bersih) => bersih ? `${(profit / bersih * 100).toFixed(1).replace('.', ',')}%` : '-';
  const plJudul = pj => (paketOf(mpOf(pj)) || {}).judul || '-';
  // Waktu Closed tersimpan "YYYY-MM-DD HH:MM:SS" atau "YYYY-MM-DDTHH:MM" (data uji); keduanya ditampilkan sama.
  const plWaktu = s => s ? `${fmtTgl(String(s).slice(0, 10))} ${String(s).slice(11, 16)}` : '-';
  const plCust = pj => pj.jenis === 'b2b' ? ((companyOf(pj) || {}).nama || '-') : 'Public';
  // Selisih aktual − plan. naik = true bila angka lebih besar lebih baik (pendapatan, profit); biaya sebaliknya.
  const plSel = (d, naik = true) => !d ? '<span class="muted">0</span>'
    : `<span class="${(d > 0) === naik ? 'pos' : 'neg'}">${d > 0 ? '+' : '−'}${rp(Math.abs(d))}</span>`;
  const plRows = () => plAll().filter(pj => ymOk(pj.tglMulai) && (state.plJenis === 'all' || pj.jenis === state.plJenis))
    .map(plCalc).filter(r => state.plHasil === 'all' || (state.plHasil === 'untung' ? r.akt.profit >= 0 : r.akt.profit < 0))
    .sort((a, b) => (b.pj.tglMulai || '').localeCompare(a.pj.tglMulai || ''));
  const plTotal = rows => { const t = (s, f) => rows.reduce((x, r) => x + r[s][f], 0), keys = ['peserta', 'pendapatan', 'diskon', 'refund', 'bersih', 'fixed', 'variable', 'biaya', 'profit', 'dPeserta', 'dDiskon', 'dLain', 'dGratis', 'nGratis'];
    return { plan: Object.fromEntries(keys.map(k => [k, t('plan', k)])), akt: Object.fromEntries(keys.map(k => [k, t('akt', k)])) }; };
  // Baris Plan / Aktual / Selisih, dipakai di ringkasan dan rincian program (PL-FR-04, PL-FR-06, PL-FR-07).
  const PL_BARIS = [['peserta', 'Peserta', true, false], ['pendapatan', 'Pendapatan (sebelum PPN)', true, true], ['refund', 'Refund', false, true], ['bersih', 'Pendapatan Bersih', true, true],
    ['fixed', 'Biaya Fixed', false, true], ['variable', 'Biaya Variable', false, true], ['biaya', 'Total Biaya', false, true], ['profit', 'Profit (Rugi)', true, true]];
  const plPva = (T, harga) => `<div class="table-wrap"><table class="table pl-pva"><thead><tr><th>Komponen</th><th class="money">Plan</th><th class="money">Aktual</th><th class="money">Selisih</th></tr></thead><tbody>
    ${PL_BARIS.map(([k, l, naik, uang]) => { const f = v => (uang ? rp(v) : v), tebal = ['bersih', 'biaya', 'profit'].includes(k);
      if (k === 'refund') return `<tr class="pl-ket"><td colspan="4">${plKet(T, harga)}</td></tr>${plBaris(T, k, l, naik, uang, f, tebal)}`;
      return plBaris(T, k, l, naik, uang, f, tebal); }).join('')}
    <tr><td>Margin</td><td class="money">${plMargin(T.plan.profit, T.plan.bersih)}</td><td class="money">${plMargin(T.akt.profit, T.akt.bersih)}</td><td></td></tr></tbody></table></div>`;
  function plBaris(T, k, l, naik, uang, f, tebal) {
      return `<tr class="${tebal ? 'pl-strong' : ''}"><td>${l}</td><td class="money">${k === 'refund' ? '<span class="muted">-</span>' : f(T.plan[k])}</td><td class="money ${k === 'profit' && T.akt.profit < 0 ? 'neg' : ''}">${f(T.akt[k])}</td>
        <td class="money">${k === 'refund' ? '<span class="muted">-</span>' : uang ? plSel(T.akt[k] - T.plan[k], naik) : `<span class="${T.akt[k] - T.plan[k] < 0 ? 'neg' : 'muted'}">${T.akt[k] - T.plan[k] > 0 ? '+' : T.akt[k] - T.plan[k] < 0 ? '−' : ''}${Math.abs(T.akt[k] - T.plan[k])}</span>`}</td></tr>`;
  }

  const viewPl = () => {
    // Tanpa filter Master Program: laporan per Penjualan Program, Master Program hanya master (Q-PL-15). Tahun bawaan Semua (Q-PL-16).
    const all = plAll();
    const extra = ymFilter(all.map(x => x.tglMulai))
      + selectFilter('fpljenis', 'Filter jenis program', state.plJenis, [['all', 'Public & B2B'], ['public', 'Public'], ['b2b', 'B2B']])
      + selectFilter('fplhasil', 'Filter hasil', state.plHasil, [['all', 'Untung & rugi'], ['untung', 'Untung'], ['rugi', 'Rugi']]);
    return `${pageHead('Profit Loss Penjualan', 'Plan dan aktual untung/rugi per Penjualan Program yang sudah <b>Closed</b>. Angka ini <b>laba kotor program</b>, belum termasuk biaya manajemen. Pendapatan dari Invoice (sebelum PPN, tanpa biaya lain-lain) dikurangi Refund; biaya dari Expense Report Selesai dan Direct Payment Paid. Plan dari costing Penjualan Program Final.', 'PL-FR-01 – PL-FR-10',
      all.length ? '<button type="button" class="btn btn-accent" data-act="pl-xls">Export Excel</button>' : '')}
      <div class="card">${toolbar('Cari program atau customer…', false, extra)}<div id="list">${listPl()}</div></div>`;
  };
  function listPl() {
    if (!plAll().length) return `<div class="empty-state"><h2>Belum ada program Closed yang dapat Anda lihat</h2><p>Program masuk laporan setelah di-Close di <b>Manage Peserta</b>. Close hanya bisa dilakukan bila acara selesai, invoice dibayar, semua kasbon punya Expense Report Selesai, dan tidak ada pengajuan biaya yang menunggu.</p></div>`;
    const rows = plRows().filter(r => matches([r.pj.nomor, plJudul(r.pj), plCust(r.pj)]));
    const T = plTotal(rows), nGratis = rows.filter(r => pjGratis(r.pj)).length, nRugi = rows.filter(r => r.akt.profit < 0 && !pjGratis(r.pj)).length;
    // Empat kartu ringkasan (PL-FR-04): angka besar = aktual, baris kecil = plan dan selisih. Profit = titik fokus halaman.
    const kartu = (label, akt, plan, d, naik, extra, cls = '') => `<div class="kpi ${cls}"><div class="kpi-l">${label}</div><div class="kpi-v">${akt}</div>
      <div class="kpi-s">plan ${plan} · ${d}</div>${extra ? `<div class="kpi-s">${extra}</div>` : ''}</div>`;
    const dPs = T.akt.peserta - T.plan.peserta;
    const ringkas = `<div class="kpis pl-kpis">
      ${kartu('Peserta', T.akt.peserta, T.plan.peserta, `<span class="${dPs < 0 ? 'neg' : 'pos'}">${dPs > 0 ? '+' : dPs < 0 ? '−' : ''}${Math.abs(dPs)}</span>`, true, `${rows.length} program`)}
      ${kartu('Pendapatan Bersih', rp(T.akt.bersih), rp(T.plan.bersih), plSel(T.akt.bersih - T.plan.bersih), true, `setelah diskon ${rp(T.akt.diskon)} · refund ${rp(T.akt.refund)}`)}
      ${kartu('Total Biaya', rp(T.akt.biaya), rp(T.plan.biaya), plSel(T.akt.biaya - T.plan.biaya, false), false, `fixed ${rp(T.akt.fixed)} · variable ${rp(T.akt.variable)}`)}
      ${kartu('Profit (Rugi)', rp(T.akt.profit), rp(T.plan.profit), plSel(T.akt.profit - T.plan.profit), true, `margin ${plMargin(T.akt.profit, T.akt.bersih)} · ${rows.length - nRugi - nGratis} untung, ${nRugi} rugi${nGratis ? `, ${nGratis} gratis` : ''}`, T.akt.profit < 0 ? 'bad' : 'good')}
    </div>
    <details class="pl-det"><summary>Ringkasan Plan vs Aktual per komponen</summary>${plPva(T)}</details>`;
    // Sel angka: aktual tebal di atas, plan kecil di bawah; selisih profit di kolom sendiri.
    const sel = (akt, plan, bad) => `<b class="${bad ? 'neg' : ''}">${akt}</b><br><span class="muted">plan ${plan}</span>`;
    const tabel = listBlock(rows, [NO_COL,
      { label: 'Program', cls: 'pl-prog', render: r => `<button type="button" class="inv-link code" data-act="pl-view" data-id="${r.pj.id}">${esc(r.pj.nomor)}</button>
        <div class="pl-judul">${esc(plJudul(r.pj))}</div><div class="muted pl-meta">${jenisTag(r.pj.jenis)}${gratisTag(r.pj)} ${fmtRange(r.pj.tglMulai, r.pj.tglSelesai)} · ${esc(plCust(r.pj))}${pjGratis(r.pj) && alasanGratisTxt(r.pj) ? `<br>Gratis: ${esc(alasanGratisTxt(r.pj))}` : ''}</div>` },
      { label: 'Peserta', cls: 'money', render: r => sel(r.akt.peserta, r.plan.peserta) },
      { label: 'Pendapatan Bersih', cls: 'money', render: r => sel(rp(r.akt.bersih), rp(r.plan.bersih)) + (r.akt.diskon ? `<br><span class="muted">diskon ${rp(r.akt.diskon)}</span>` : '') },
      { label: 'Total Biaya', cls: 'money', render: r => sel(rp(r.akt.biaya), rp(r.plan.biaya)) },
      { label: 'Profit (Rugi)', cls: 'money', render: r => sel(rp(r.akt.profit), rp(r.plan.profit), r.akt.profit < 0) },
      { label: 'Selisih Profit', cls: 'money', render: r => plSel(r.akt.profit - r.plan.profit) },
      { label: 'Margin', cls: 'money', render: r => pjGratis(r.pj) ? '<span class="muted">gratis</span>' : `<span class="${r.akt.profit < 0 ? 'neg' : ''}">${plMargin(r.akt.profit, r.akt.bersih)}</span>` },
      // Aksi per program (permintaan BA 11-12-2026): Lihat Rincian dan Cetak.
      { label: 'Aksi', cls: 'act', render: r => gearMenu({ id: r.pj.id }, [['pl-view', 'Lihat Rincian'], ['pl-print', 'Cetak']]) }]);
    return `${ringkas}<p class="hint pl-cap">Angka tebal = aktual, angka kecil = plan. Klik nomor program untuk rincian invoice, refund, dan biaya per item.</p>${tabel}`;
  }

  // Rincian program (PL-FR-06): plan vs aktual, invoice, refund, biaya per item, dokumen biaya.
  function plView(pj) {
    const r = plCalc(pj), inv = plInvAll(pj), rf = plRf(pj), docs = plDocs(pj);
    const tbl = (head, body, empty) => body.length ? `<div class="table-wrap"><table class="table"><thead><tr>${head.map(h => `<th class="${h[1] || ''}">${h[0]}</th>`).join('')}</tr></thead><tbody>${body.join('')}</tbody></table></div>` : `<p class="muted">${empty}</p>`;
    const invRows = inv.map(i => `<tr class="${i.status === 'batal' ? 'is-off' : ''}"><td class="code">${esc(i.nomor)}${i.status === 'batal' ? ' <span class="badge off">Batal, tidak dihitung</span>' : ''}</td><td>${tglPanjang(i.tanggal)}</td>
      <td class="money">${i.peserta.length}</td><td class="money">${rp(i.penjualan)}</td><td class="money">${rp(i.ppn)}</td><td class="money">${rp(i.lain)}</td><td class="money">${rp(i.total)}</td><td>${i.bayar ? `Dibayar ${tglPanjang(i.bayar.tanggal)}` : 'Belum dibayar'}</td></tr>`);
    const rfRows = rf.map(x => `<tr><td class="code">${esc(x.nomor)}</td><td>${esc(rfSiapa(x))}</td><td class="code">${esc(x.inv)}</td><td class="money">${rp(rfNominal(x))}</td></tr>`);
    const items = ['fixed', 'variable'].flatMap(kat => pbItems(pj, kat).map(it => {
      const akt = docs.filter(d => d.p.kat === kat).reduce((t, d) => t + sumBy(d.rows.filter(x => x.key === it.key), 'total'), 0);
      return { kat, it, plan: it.est, akt };
    })).filter(x => x.plan || x.akt);
    const itRows = items.map(x => `<tr><td>${PB_KAT[x.kat]}</td><td>${esc(x.it.item)}${x.it.baru ? ' <span class="tag tag-ob">di luar costing</span>' : ''}</td><td class="money">${rp(x.plan)}</td><td class="money">${rp(x.akt)}</td><td class="money">${plSel(x.akt - x.plan, false)}</td></tr>`);
    const docRows = docs.map(d => `<tr><td class="code">${esc(d.p.nomor)}</td><td>${PB_JENIS[d.p.jenis]}</td><td>${PB_KAT[d.p.kat]}</td><td>${esc(d.p.desk)}</td><td class="money">${rp(d.p.total)}</td>
      <td>${d.p.jenis !== 'kasbon' ? '<span class="muted">Direct Payment, tanpa Expense Report</span>' : d.e ? `<span class="code">${esc(d.e.nomor)}</span><br>${erBadge(d.e)}` : '<span class="muted">Belum ada Expense Report</span>'}</td>
      <td class="money">${d.p.jenis === 'kasbon' && (!d.e || d.e.status !== 'selesai') ? '<span class="badge off">Tidak dihitung</span>' : `<b>${rp(sumBy(d.rows, 'total'))}</b>`}</td></tr>`);
    openModal({
      title: `Profit Loss ${esc(pj.nomor)}`, wide: 'x', cancelLabel: 'Tutup', saveLabel: 'Cetak',
      onSave: () => { setTimeout(() => plPrint(pj)); },
      body: `${pjGratis(pj) ? `<div class="notice gratis-note"><span><b>Program gratis</b>${alasanGratisTxt(pj) ? ` (${esc(alasanGratisTxt(pj))})` : ''}: tidak ada invoice dan pendapatan, jadi profit = minus total biaya. Bandingkan biaya aktual dengan plan.</span></div>` : ''}<p class="hint" style="margin-top:0">${esc(plJudul(pj))} · ${jenisTag(pj.jenis)}${gratisTag(pj)} ${fmtRange(pj.tglMulai, pj.tglSelesai)} · ${esc(plCust(pj))} · Closed oleh ${esc(pj.closed.by)}, ${plWaktu(pj.closed.at)}</p>
        <h3 class="pl-h">1. Plan vs Aktual</h3>${plPva(r, pjMulti(pj) ? 0 : Number(pj.hargaJual) || 0)}
        <h3 class="pl-h">2. Invoice</h3>${tbl([['No. Invoice'], ['Tanggal'], ['Peserta', 'money'], ['Penjualan', 'money'], ['PPN', 'money'], ['Biaya lain-lain', 'money'], ['Total Tagihan', 'money'], ['Pembayaran']], invRows, pjGratis(pj) ? 'Program gratis: tidak ada invoice.' : 'Belum ada invoice.')}
        <p class="hint">Pendapatan = kolom <b>Penjualan</b> (sebelum PPN). PPN dan biaya lain-lain tidak dihitung sebagai pendapatan.</p>
        <h3 class="pl-h">3. Refund selesai</h3>${tbl([['No. Refund'], ['Peserta / Company'], ['Invoice'], ['Nominal', 'money']], rfRows, 'Tidak ada Refund pada program ini.')}
        <h3 class="pl-h">4. Biaya per item</h3>${tbl([['Kategori'], ['Item'], ['Plan', 'money'], ['Aktual', 'money'], ['Selisih', 'money']], itRows, 'Belum ada item biaya.')}
        <h3 class="pl-h">5. Dokumen biaya</h3>${tbl([['No. Pengajuan'], ['Jenis'], ['Kategori'], ['Deskripsi'], ['Diajukan', 'money'], ['Expense Report'], ['Aktual', 'money']], docRows, 'Belum ada pengajuan biaya yang Paid.')}`
    });
  }

  // Cetak Profit Loss per program (PL-FR-14, permintaan BA 11-12-2026): format cetak Labmania (kop, pdf-tbl), dua halaman.
  // Hal. 1: identitas program, Plan vs Aktual, keterangan selisih, invoice, refund. Hal. 2: biaya per item dan dokumen biaya.
  function plPages(pj) {
    const r = plCalc(pj), P = r.plan, A = r.akt, inv = plInvAll(pj), rf = plRf(pj), docs = plDocs(pj), harga = pjMulti(pj) ? 0 : Number(pj.hargaJual) || 0; // [LTP] multi: selisih peserta per Master Program
    const sg = d => (d > 0 ? '+' : d < 0 ? '− ' : '') + rp(Math.abs(d)), sgN = d => (d > 0 ? '+' : d < 0 ? '− ' : '') + Math.abs(d);
    const foot = hal => `<div class="pdf-foot"><span>Profit Loss Penjualan</span><span><i>Halaman ${hal} dari 2</i></span><span>Dicetak ${tglPanjang(todayIso)} oleh ${esc(meName())}</span></div>`;
    const dPs = A.peserta - P.peserta;
    const baris = [['Peserta', P.peserta, A.peserta, sgN(dPs), false, false], ['Pendapatan (sebelum PPN)', rp(P.pendapatan), rp(A.pendapatan), sg(A.pendapatan - P.pendapatan)],
      ['Refund', '-', rp(A.refund), '-'], ['Pendapatan Bersih', rp(P.bersih), rp(A.bersih), sg(A.bersih - P.bersih), true], ['Biaya Fixed', rp(P.fixed), rp(A.fixed), sg(A.fixed - P.fixed)],
      ['Biaya Variable', rp(P.variable), rp(A.variable), sg(A.variable - P.variable)], ['Total Biaya', rp(P.biaya), rp(A.biaya), sg(A.biaya - P.biaya), true],
      ['Profit (Rugi)', rp(P.profit), rp(A.profit), sg(A.profit - P.profit), true], ['Margin', plMargin(P.profit, P.bersih), plMargin(A.profit, A.bersih), '']];
    const ket = `Selisih pendapatan ${sg(A.pendapatan - P.pendapatan)}: jumlah peserta${dPs ? ` (${sgN(dPs)} × ${rp(harga)})` : ''} ${sg(A.dPeserta)}; diskon quotation ${sg(A.dDiskon)}${A.dGratis ? `; peserta gratis ${A.nGratis} orang ${sg(A.dGratis)}` : ''}${A.dLain ? `; harga paket / lainnya ${sg(A.dLain)}` : ''}.`;
    const h1 = `<h3 class="pdf-title">LAPORAN PROFIT LOSS PROGRAM</h3>
      <div class="pdf-2col">
        <div class="pdf-box"><table class="pdf-kv"><tr><td>No. Program</td><td>: ${esc(pj.nomor)}</td></tr><tr><td>Program</td><td>: ${esc(plJudul(pj))}</td></tr>
          <tr><td>Jenis</td><td>: ${JENIS[pj.jenis]}</td></tr><tr><td>Customer</td><td>: ${esc(plCust(pj))}</td></tr></table></div>
        <div class="pdf-box"><table class="pdf-kv"><tr><td>Tanggal acara</td><td>: ${rangePanjang(pj.tglMulai, pj.tglSelesai)}</td></tr><tr><td>Lokasi</td><td>: ${esc(pj.lokasi || '-')}</td></tr>
          <tr><td>Closed</td><td>: ${plWaktu(pj.closed.at)}, ${esc(pj.closed.by)}</td></tr><tr><td>Harga jual / peserta</td><td>: ${pjGratis(pj) ? `Gratis${alasanGratisTxt(pj) ? ` (${esc(alasanGratisTxt(pj))})` : ''}` : `${rp(harga)} (sebelum PPN)`}</td></tr></table></div>
      </div>
      <table class="pdf-tbl"><thead><tr><th>Komponen</th><th class="r">Plan</th><th class="r">Aktual</th><th class="r">Selisih</th></tr></thead><tbody>
        ${baris.map(([l, p, a, d, b]) => `<tr${b ? ' class="pl-pdf-b"' : ''}><td>${l}</td><td class="r">${p}</td><td class="r">${a}</td><td class="r">${d}</td></tr>`).join('')}</tbody></table>
      <p class="pdf-mut pl-pdf-ket">${ket} Pendapatan = nilai Penjualan di invoice (sebelum PPN, tanpa biaya lain-lain). Biaya = Expense Report Selesai dan Direct Payment Paid. Laba kotor program, belum termasuk biaya manajemen.</p>
      <div class="pdf-lbl">Invoice</div>
      <table class="pdf-tbl"><thead><tr><th>No. Invoice</th><th>Tanggal</th><th class="r">Peserta</th><th class="r">Penjualan</th><th class="r">PPN</th><th class="r">Total Tagihan</th><th>Status</th></tr></thead><tbody>
        ${inv.length ? inv.map(i => `<tr><td>${esc(i.nomor)}</td><td>${tglPanjang(i.tanggal)}</td><td class="r">${i.peserta.length}</td><td class="r">${rp(i.penjualan)}</td><td class="r">${rp(i.ppn)}</td><td class="r">${rp(i.total)}</td>
          <td>${i.status === 'batal' ? 'Batal (tidak dihitung)' : i.bayar ? `Dibayar ${tglPanjang(i.bayar.tanggal)}` : 'Belum dibayar'}</td></tr>`).join('') : '<tr><td colspan="7">Tidak ada invoice.</td></tr>'}</tbody></table>
      <div class="pdf-lbl">Refund selesai</div>
      <table class="pdf-tbl"><thead><tr><th>No. Refund</th><th>Peserta / Company</th><th>Invoice</th><th class="r">Nominal</th></tr></thead><tbody>
        ${rf.length ? rf.map(z => `<tr><td>${esc(z.nomor)}</td><td>${esc(rfSiapa(z))}</td><td>${esc(z.inv)}</td><td class="r">${rp(rfNominal(z))}</td></tr>`).join('') : '<tr><td colspan="4">Tidak ada Refund.</td></tr>'}</tbody></table>`;
    const items = ['fixed', 'variable'].flatMap(kat => pbItems(pj, kat).map(it => ({ kat, it, plan: it.est,
      akt: docs.filter(d => d.p.kat === kat).reduce((t, d) => t + sumBy(d.rows.filter(z => z.key === it.key), 'total'), 0) }))).filter(z => z.plan || z.akt);
    const tot = k => ({ plan: sumBy(items.filter(z => z.kat === k), 'plan'), akt: sumBy(items.filter(z => z.kat === k), 'akt') });
    const h2 = `<div class="pdf-lbl">Biaya per item (${esc(pj.nomor)})</div>
      <table class="pdf-tbl"><thead><tr><th>Kategori</th><th>Item</th><th class="r">Plan</th><th class="r">Aktual</th><th class="r">Selisih</th></tr></thead><tbody>
        ${['fixed', 'variable'].map(k => items.filter(z => z.kat === k).map(z => `<tr><td>${PB_KAT[k]}</td><td>${esc(z.it.item)}${z.it.baru ? ' (di luar costing)' : ''}</td><td class="r">${rp(z.plan)}</td><td class="r">${rp(z.akt)}</td><td class="r">${sg(z.akt - z.plan)}</td></tr>`).join('')
          + `<tr class="pl-pdf-b"><td colspan="2">Total ${PB_KAT[k]}</td><td class="r">${rp(tot(k).plan)}</td><td class="r">${rp(tot(k).akt)}</td><td class="r">${sg(tot(k).akt - tot(k).plan)}</td></tr>`).join('')}</tbody></table>
      <div class="pdf-lbl">Dokumen biaya</div>
      <table class="pdf-tbl"><thead><tr><th>No. Pengajuan</th><th>Jenis</th><th>Kategori</th><th>Expense Report</th><th class="r">Diajukan</th><th class="r">Aktual</th></tr></thead><tbody>
        ${docs.length ? docs.map(d => `<tr><td>${esc(d.p.nomor)}</td><td>${PB_JENIS[d.p.jenis]}</td><td>${PB_KAT[d.p.kat]}</td><td>${d.p.jenis !== 'kasbon' ? '-' : d.e ? esc(d.e.nomor) : 'Belum ada'}</td><td class="r">${rp(d.p.total)}</td>
          <td class="r">${d.p.jenis === 'kasbon' && (!d.e || d.e.status !== 'selesai') ? 'Tidak dihitung' : rp(sumBy(d.rows, 'total'))}</td></tr>`).join('') : '<tr><td colspan="6">Belum ada pengajuan biaya yang Paid.</td></tr>'}</tbody></table>
      <div class="pdf-2col pdf-sign">
        <div>${tglPanjang(todayIso)}<br>Dibuat oleh,<div class="pdf-ttd"></div><b>${esc(meName())}</b></div>
        <div><br>Diketahui oleh,<div class="pdf-ttd"></div>Manajemen</div>
      </div>`;
    return `<section class="pdf-page">${KOP}<div class="pdf-body">${h1}</div>${foot(1)}</section><section class="pdf-page">${KOP}<div class="pdf-body">${h2}</div>${foot(2)}</section>`;
  }
  function plPrint(pj) {
    openModal({
      title: `Cetak Profit Loss ${esc(pj.nomor)}`, wide: 'x', cancelLabel: 'Tutup', saveLabel: 'Cetak / Simpan PDF',
      body: pdfWrap(plPages(pj), `PDF Profit Loss ${esc(pj.nomor)}: 2 halaman. Tata letak usulan.`),
      onMount: pdfMount,
      onSave: () => {
        logAct('Report', 'Profit Loss Penjualan', 'Cetak', pj.nomor, pj.id, `Cetak Profit Loss ${pj.nomor}`);
        window.print();
        return false;
      }
    });
  }

  // Export Excel (PL-FR-08, PL-FR-13): satu file, sheet Ringkasan, Per Program, Per Item Biaya. Mockup: XML Spreadsheet .xls; aplikasi: .xlsx.
  // Format (permintaan BA 10-12-2026): judul + info unduh + filter di atas, header berwarna dan dibekukan, angka ribuan,
  // margin persen, lebar kolom, baris total, filter kolom di tabel data.
  function plXls() {
    const x = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    // Sel: angka → tipe Number dengan style angka; teks → String. s = StyleID.
    const C = (v, s = 'txt') => v === '' || v == null ? `<Cell ss:StyleID="${s}"/>`
      : `<Cell ss:StyleID="${s}"><Data ss:Type="${typeof v === 'number' ? 'Number' : 'String'}">${typeof v === 'number' ? v : x(v)}</Data></Cell>`;
    const R = (cells, h) => `<Row${h ? ` ss:Height="${h}"` : ''}>${cells.join('')}</Row>`;
    const rows = plRows().filter(r => matches([r.pj.nomor, plJudul(r.pj), plCust(r.pj)])), T = plTotal(rows), nRugi = rows.filter(r => r.akt.profit < 0).length;
    const filt = `Periode acara: ${state.fThn === 'all' ? 'semua tahun' : state.fThn}${state.fBln === 'all' ? '' : `, bulan ${BULAN_F[+state.fBln - 1]}`} · Jenis: ${state.plJenis === 'all' ? 'Public & B2B' : JENIS[state.plJenis]} · Hasil: ${state.plHasil === 'all' ? 'untung & rugi' : state.plHasil}${state.q ? ` · Cari: "${state.q}"` : ''}`;
    // Kepala setiap sheet: judul, keterangan, filter, baris kosong; tabel mulai baris 5 (header dibekukan).
    const kepala = (judul, n) => [R([C(`Profit Loss Penjualan: ${judul}`, 'title')], 22), R([C(`Laba kotor program, belum termasuk biaya manajemen. Diunduh ${tglPanjang(todayIso)} oleh ${meName()}.`, 'sub')]),
      R([C(filt, 'sub')]), R([C('', 'Default')])].join('') + R(n.map(h => C(h, 'h')), 32);
    const opsi = (nCol, nRow) => `<WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><FreezePanes/><FrozenNoSplit/><SplitHorizontal>5</SplitHorizontal><TopRowBottomPane>5</TopRowBottomPane><ActivePane>2</ActivePane></WorksheetOptions>`
      + (nRow ? `<AutoFilter x:Range="R5C1:R${5 + nRow}C${nCol}" xmlns="urn:schemas-microsoft-com:office:excel"/>` : '');
    const sheet = (nama, lebar, isi, opt) => `<Worksheet ss:Name="${x(nama)}"><Table>${lebar.map(w => `<Column ss:Width="${w}"/>`).join('')}${isi}</Table>${opt}</Worksheet>`;
    const pct = (p, b) => b ? p / b : '';

    // Sheet Ringkasan: Plan / Aktual / Selisih per komponen, keterangan selisih pendapatan, jumlah program.
    const ring = PL_BARIS.map(([k, l]) => { const tebal = ['bersih', 'biaya', 'profit'].includes(k), n = k === 'peserta' ? 'int' : 'num', s = tebal ? `${n}B` : n;
      return R([C(l, tebal ? 'txtB' : 'txt'), C(k === 'refund' ? '' : T.plan[k], s), C(T.akt[k], s), C(k === 'refund' ? '' : T.akt[k] - T.plan[k], s)]); }).join('')
      + R([C('Margin'), C(pct(T.plan.profit, T.plan.bersih), 'pct'), C(pct(T.akt.profit, T.akt.bersih), 'pct'), C('')])
      + R([C('', 'Default')]) + R([C('Keterangan selisih pendapatan', 'h'), C('', 'h'), C('Aktual', 'h'), C('Selisih', 'h')])
      + R([C('Karena jumlah peserta'), C(''), C(''), C(T.akt.dPeserta, 'num')])
      + R([C('Karena diskon quotation'), C(''), C(T.akt.diskon, 'num'), C(T.akt.dDiskon, 'num')])
      + R([C('Karena peserta gratis'), C(''), C(T.akt.nGratis, 'int'), C(T.akt.dGratis, 'num')])
      + R([C('Harga paket / lainnya'), C(''), C(''), C(T.akt.dLain, 'num')])
      + R([C('Total selisih pendapatan', 'txtB'), C('', 'txtB'), C('', 'txtB'), C(T.akt.pendapatan - T.plan.pendapatan, 'numB')])
      + R([C('', 'Default')]) + R([C('Jumlah program', 'txtB'), C(rows.length, 'intB')]) + R([C('Untung'), C(rows.length - nRugi, 'int')]) + R([C('Rugi'), C(nRugi, 'int')]);

    // Sheet Per Program: satu baris per Penjualan Program + baris total.
    const PP = [['No', 34, r => [r.i, 'int']], ['No. Program', 110, r => [r.pj.nomor]], ['Program', 210, r => [plJudul(r.pj)]], ['Jenis', 55, r => [JENIS[r.pj.jenis]]], ['Customer', 190, r => [plCust(r.pj)]],
      ['Tanggal Acara', 150, r => [fmtRange(r.pj.tglMulai, r.pj.tglSelesai)]], ['Tanggal Closed', 85, r => [fmtTgl(String(r.pj.closed.at).slice(0, 10))]],
      ['Peserta Plan', 60, r => [r.plan.peserta, 'int'], 'peserta', 'plan'], ['Peserta Aktual', 60, r => [r.akt.peserta, 'int'], 'peserta', 'akt'],
      ['Pendapatan Plan', 95, r => [r.plan.pendapatan, 'num'], 'pendapatan', 'plan'], ['Pendapatan Aktual (sebelum PPN)', 105, r => [r.akt.pendapatan, 'num'], 'pendapatan', 'akt'],
      ['Diskon Quotation', 85, r => [r.akt.diskon, 'num'], 'diskon', 'akt'], ['Selisih karena Peserta', 95, r => [r.akt.dPeserta, 'num'], 'dPeserta', 'akt'], ['Selisih karena Diskon', 90, r => [r.akt.dDiskon, 'num'], 'dDiskon', 'akt'],
      ['Selisih Lainnya', 85, r => [r.akt.dLain, 'num'], 'dLain', 'akt'], ['Refund', 80, r => [r.akt.refund, 'num'], 'refund', 'akt'], ['Pendapatan Bersih Aktual', 100, r => [r.akt.bersih, 'num'], 'bersih', 'akt'],
      ['Biaya Fixed Plan', 90, r => [r.plan.fixed, 'num'], 'fixed', 'plan'], ['Biaya Fixed Aktual', 90, r => [r.akt.fixed, 'num'], 'fixed', 'akt'],
      ['Biaya Variable Plan', 90, r => [r.plan.variable, 'num'], 'variable', 'plan'], ['Biaya Variable Aktual', 90, r => [r.akt.variable, 'num'], 'variable', 'akt'],
      ['Total Biaya Plan', 95, r => [r.plan.biaya, 'num'], 'biaya', 'plan'], ['Total Biaya Aktual', 95, r => [r.akt.biaya, 'num'], 'biaya', 'akt'],
      ['Profit Plan', 95, r => [r.plan.profit, 'num'], 'profit', 'plan'], ['Profit Aktual', 95, r => [r.akt.profit, 'num'], 'profit', 'akt'],
      ['Selisih Profit', 95, r => [r.akt.profit - r.plan.profit, 'num'], 'dProfit'], ['Margin Aktual', 60, r => [pct(r.akt.profit, r.akt.bersih), 'pct'], 'margin']];
    const totalPP = PP.map(([, , , k, s], i) => i === 0 ? C('Total', 'txtB') : !k ? C('', 'txtB') : k === 'dProfit' ? C(T.akt.profit - T.plan.profit, 'numB')
      : k === 'margin' ? C(pct(T.akt.profit, T.akt.bersih), 'pctB') : C(T[s][k], k === 'peserta' ? 'intB' : 'numB'));
    const isiPP = kepala('Per Program', PP.map(c => c[0])) + rows.map((r, i) => R(PP.map(([, , f]) => { const [v, s] = f(Object.assign({ i: i + 1 }, r)); return C(v, s); }))).join('') + R(totalPP);

    // Sheet Per Item Biaya: plan (costing Final) vs aktual per item + baris total.
    const items = rows.flatMap(r => ['fixed', 'variable'].flatMap(kat => pbItems(r.pj, kat).map(it => {
      const akt = plDocs(r.pj).filter(d => d.p.kat === kat).reduce((t, d) => t + sumBy(d.rows.filter(z => z.key === it.key), 'total'), 0);
      return { no: r.pj.nomor, kat: PB_KAT[kat], item: it.item, luar: it.baru ? 'Ya' : '', plan: it.est, akt };
    }).filter(z => z.plan || z.akt)));
    const isiIt = kepala('Per Item Biaya', ['No. Program', 'Kategori', 'Item', 'Di luar costing', 'Plan', 'Aktual', 'Selisih'])
      + items.map(z => R([C(z.no), C(z.kat), C(z.item), C(z.luar), C(z.plan, 'num'), C(z.akt, 'num'), C(z.akt - z.plan, 'num')])).join('')
      + R([C('Total', 'txtB'), C('', 'txtB'), C('', 'txtB'), C('', 'txtB'), C(sumBy(items, 'plan'), 'numB'), C(sumBy(items, 'akt'), 'numB'), C(sumBy(items, 'akt') - sumBy(items, 'plan'), 'numB')]);

    const B = '<Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#D3DCE8"/></Borders>';
    const BT = '<Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#14304F"/><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#D3DCE8"/></Borders>';
    const NUM = '#,##0;-#,##0;0';
    const xml = `<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet" xmlns:x="urn:schemas-microsoft-com:office:excel"><Styles>
      <Style ss:ID="Default"><Font ss:FontName="Calibri" ss:Size="10"/><Alignment ss:Vertical="Center"/></Style>
      <Style ss:ID="title"><Font ss:FontName="Calibri" ss:Size="14" ss:Bold="1" ss:Color="#14304F"/></Style>
      <Style ss:ID="sub"><Font ss:FontName="Calibri" ss:Size="10" ss:Color="#3C4161"/></Style>
      <Style ss:ID="h"><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#14304F" ss:Pattern="Solid"/><Alignment ss:Vertical="Center" ss:WrapText="1"/></Style>
      <Style ss:ID="txt">${B}<Alignment ss:Vertical="Center"/></Style>
      <Style ss:ID="txtB"><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/>${BT}<Interior ss:Color="#E4EAF3" ss:Pattern="Solid"/></Style>
      <Style ss:ID="num">${B}<NumberFormat ss:Format="${NUM}"/></Style>
      <Style ss:ID="numB"><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/>${BT}<Interior ss:Color="#E4EAF3" ss:Pattern="Solid"/><NumberFormat ss:Format="${NUM}"/></Style>
      <Style ss:ID="int">${B}<NumberFormat ss:Format="0"/></Style>
      <Style ss:ID="intB"><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/>${BT}<Interior ss:Color="#E4EAF3" ss:Pattern="Solid"/><NumberFormat ss:Format="0"/></Style>
      <Style ss:ID="pct">${B}<NumberFormat ss:Format="0.0%"/></Style>
      <Style ss:ID="pctB"><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1"/>${BT}<Interior ss:Color="#E4EAF3" ss:Pattern="Solid"/><NumberFormat ss:Format="0.0%"/></Style></Styles>
      ${sheet('Ringkasan', [210, 110, 110, 110], kepala('Ringkasan', ['Komponen', 'Plan', 'Aktual', 'Selisih']) + ring, opsi(4, 0))}
      ${sheet('Per Program', PP.map(c => c[1]), isiPP, opsi(PP.length, rows.length))}
      ${sheet('Per Item Biaya', [110, 95, 260, 80, 100, 100, 100], isiIt, opsi(7, items.length))}</Workbook>`;
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([xml], { type: 'application/vnd.ms-excel' }));
    a.download = `Profit_Loss_Penjualan_${todayIso}.xls`;
    document.body.appendChild(a); a.click(); a.remove();
    logAct('Report', 'Profit Loss Penjualan', 'Export', 'Profit Loss Penjualan', null, `Export Excel profit loss penjualan (${rows.length} program)`);
    toast(`Excel Profit Loss Penjualan diunduh: ${rows.length} program`);
  }

  TOUR.pl = () => [
    tS(null, 'Profit Loss Penjualan', 'Plan dan aktual untung/rugi per program yang sudah Closed. Biaya manajemen belum termasuk.'),
    tS('#view .pl-kpis', 'Ringkasan', 'Angka besar = aktual; di bawahnya plan dan selisih. Plan dari costing Penjualan Program Final; aktual dari Invoice, Refund, Expense Report, dan Direct Payment.'),
    tS('#view .pl-det', 'Per komponen', 'Buka untuk melihat Plan vs Aktual per komponen: pendapatan, refund, biaya fixed dan variable, profit, margin.'),
    tS('[data-act="pl-view"]', 'Rincian program', 'Klik nomor program untuk melihat invoice, refund, biaya per item, dan dokumen biayanya.'),
    tS('[data-act="pl-xls"]', 'Export Excel', 'Mengunduh ringkasan, per program, dan per item biaya sesuai filter.')
  ];

  // ---------- Data contoh: dua program yang sudah Closed (dipanggil main.js setelah data contoh lain) ----------
  // Dibuat lengkap mengikuti syarat Close (MP-FR-03): acara selesai, quotation Deal, Sales Order siap, invoice dibayar,
  // kasbon dengan Expense Report Selesai, Direct Payment Paid, tidak ada pengajuan menunggu.
  function plSeed() {
    const mgr = db.user[0], fin = db.user.find(u => roleOf(u) === 'Keuangan') || mgr, sales = db.user[1];
    const psAktif = db.peserta.filter(p => p.nama && p.nama.startsWith('Contoh Peserta'));
    const buat = ({ mp, jenis, harga, target, mulai, selesai, lokasi, co, nPs, closedAt, biaya, disk = 0 }) => {
      const pj = seedQT(Object.assign(fromMP(mp, jenis), { status: 'final', hargaJual: harga, targetPeserta: target, tglMulai: mulai, tglSelesai: selesai, lokasi,
        company: jenis === 'b2b' ? co.id : '', trainer: (db.trainer[0] || {}).id || '', waktu: '09.00–15.15 WIB' }));
      const tgl = addHari(mulai, -20);
      const k = { id: uid(), nomor: qtnNo(tgl), sales: sales.id, sumber: 'Sales', ppn: true, diskon: disk, lain: 0, pj: pj.id, tanggal: tgl, berlaku: addHari(mulai, -1), tujuan: 'company', company: co.id, up: co.picNama || '',
        alamat: `${co.alamat || ''}, ${co.kota || ''}`, status: 'deal', kuota: nPs, peserta: psAktif.slice(0, nPs).map(p => ({ id: p.id, st: 'deal' })) };
      k.ket = ketDefault(jenis); k.kf = kfNew(kfDefaultFor(pj)); db.qtn.push(k);
      const tSo = addHari(mulai, -10), so = soCreate(k, tSo); Object.assign(so, { status: 'siap', siapBy: mgr.nama, siapAt: `${tSo} 09:00` });
      const pl = ivcPerlakuan(k), u = ivcNilaiUnit(k, 'satu'), h = ivcHitung(u.penjualan, u.lain, pl), tInv = addHari(mulai, -7), nomor = ivcNo(tInv), coa = coaSalesDefault(k);
      db.inv.push(Object.assign({ id: uid(), nomor, tanggal: tInv, qtn: k.id, prog: progNo(k), jenis, cara: 'satu', peserta: u.ps, perlakuan: pl, noFaktur: '04002600000190', coaPenjualan: coa, setor: null, status: 'invoiced',
        jurnal: ivcJurnal(h, pl, coa, nomor, k, tInv), bayar: { tanggal: addHari(tInv, 5), oleh: fin.nama, ket: 'Transfer BCA (contoh)' } }, h));
      // Biaya: { kat, jenis, n item costing pertama, f = realisasi ÷ harga costing (kasbon) }. Variable mengikuti peserta aktual.
      biaya.forEach(({ kat, jenis: jenis2, n, f = 1 }, bi) => {
        const items = pbItems(pj, kat).filter(i => !i.baru && i.harga > 0).slice(0, n).map(it => {
          const qty = kat === 'variable' ? Math.max(1, Math.round(it.qty * nPs / target)) : it.qty;
          return { key: it.key, item: it.item, qty, harga: it.harga, total: qty * it.harga, ob: 0 };
        });
        if (!items.length) return;
        const real = items.map(r => [r.qty, Math.round(r.harga * f / 1000) * 1000]);
        const tP = addHari(mulai, -5 + bi), p = { id: uid(), nomor: lmiNo(jenis2 === 'kasbon' ? 'KS' : 'DP', tP), pj: pj.id, kat, jenis: jenis2, tanggal: tP, desk: `${jenis2 === 'kasbon' ? 'Kasbon' : 'Pembayaran vendor'} ${items.map(i => i.item).join(', ')}`,
          items, total: sumBy(items, 'total'), ob: 0, obAlasan: '', files: [], bank: 'BCA', norek: '1234567890', nmRek: sales.nama, status: 'paid', by: sales.id, apprBy: mgr.id, apprAt: `${tP} 10:00`, alasanTolak: '',
          paidBy: mgr.id, paidAt: addHari(tP, 1), paidKet: 'Transfer BCA' };
        db.pb.push(p);
        if (jenis2 !== 'kasbon') return;
        const tE = addHari(selesai, 2), rows = items.map((r, i) => ({ key: r.key, item: r.item, kQty: r.qty, kHarga: r.harga, kTotal: r.total, qty: real[i][0], harga: real[i][1], total: real[i][0] * real[i][1], nota: [`nota-${p.nomor.slice(-3)}-${i + 1}.jpg`], ket: '' }));
        const e = { id: uid(), nomor: lmiNo('ER', tE), kas: p.id, tanggal: tE, ket: 'Realisasi kasbon', alasan: '', rows, kTotal: p.total, real: sumBy(rows, 'total'), status: 'selesai', by: p.by,
          apprBy: fin.id, apprAt: `${addHari(tE, 1)} 10:00`, alasanTolak: '', kembali: null, vNote: '', verBy: '', verAt: '', reimb: null,
          log: [{ role: 'Pemohon', aksi: 'Submit', oleh: p.by, at: `${tE} 09:00`, ket: '' }, { role: 'Finance', aksi: 'Approve', oleh: fin.id, at: `${addHari(tE, 1)} 10:00`, ket: '' }] };
        const sel = e.kTotal - e.real, tS2 = addHari(tE, 3);
        if (sel > 0) Object.assign(e, { kembali: { bank: 'BCA', tgl: tS2, files: ['bukti-pengembalian.jpg'], at: `${tS2} 11:00` }, verBy: fin.id, verAt: `${tS2} 15:00` });
        if (sel < 0) e.reimb = { tgl: tS2, ket: 'Transfer BCA', by: fin.id };
        db.er.push(e);
      });
      pj.closed = { by: mgr.nama, at: `${closedAt} 16:00:00` };
      return pj;
    };
    // B2B: semua item costing dibelanjakan, sedikit di bawah costing. Public: peserta jauh di bawah target, fixed cost tetap penuh dan lebih mahal.
    buat({ mp: mp2, jenis: 'b2b', harga: 2500000, target: 12, mulai: '2026-10-13', selesai: '2026-10-15', lokasi: 'In house, Cikarang', co: db.company[0], nPs: 12, closedAt: '2026-10-28',
      biaya: [{ kat: 'fixed', jenis: 'kasbon', n: 99, f: 0.95 }, { kat: 'variable', jenis: 'dp', n: 99 }] });
    buat({ mp: mp1, jenis: 'public', harga: 950000, target: 20, mulai: '2026-10-20', selesai: '2026-10-21', lokasi: 'Offline Bekasi', co: db.company[1] || db.company[0], nPs: 7, disk: 50000, closedAt: '2026-11-03',
      biaya: [{ kat: 'fixed', jenis: 'kasbon', n: 99, f: 1.1 }, { kat: 'variable', jenis: 'kasbon', n: 99, f: 1 }] });
  }
