/* Labmania mockup — Dashboard halaman depan (FR-40 - FR-42).
   Bagian dari app.js yang dipecah per modul (05-11-2026). Semua file berbagi lingkup global;
   urutan muat ada di Labmania.html (core.js pertama, main.js terakhir). */
'use strict';
  // ---------- Dashboard halaman depan (FR-40 – FR-42, usulan analis: input/Master - Buat Program/2026-10-28-dashboard-depan/) ----------
  const todayIso = (d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`)(new Date());

  function viewDashboard() {
    const finals = db.quot.filter(x => x.status === 'final');
    const sum = (list, f) => list.reduce((s, x) => s + f(x), 0);
    const pend = sum(finals, x => calc(x).pendapatan), prof = sum(finals, x => calc(x).profit), pes = sum(finals, x => nPeserta(x));
    const margin = pend ? (prof / pend * 100).toFixed(1).replace('.', ',') : '0';
    const drafts = db.mprog.filter(x => x.status === 'draft').length + db.quot.filter(x => x.status === 'draft').length;
    const byJenis = j => finals.filter(x => x.jenis === j);
    const soAll = db.so.filter(s => s.status !== 'batal');
    const kpi = (k, cls, l, v, sub) => `<div class="kpi dash-link ${cls}" data-act="dash-kpi" data-k="${k}" role="button" tabindex="0" title="Klik untuk melihat rincian">
      <div class="kpi-l">${l} <span class="kpi-more">rincian ›</span></div><div class="kpi-v">${v}</div><div class="kpi-s">${sub}</div></div>`;
    const kpis = `<div class="kpis">
      ${kpi('final', '', 'Total Penjualan Program Final', finals.length, `Public ${byJenis('public').length} · B2B ${byJenis('b2b').length}`)}
      ${kpi('pend', '', 'Total pendapatan', rp(pend), `Angka rencana: ${pes} target peserta dari ${finals.length} Penjualan Final`)}
      ${kpi('prof', prof < 0 ? 'bad' : 'good', 'Total profit', rp(prof), `Angka rencana: pendapatan − biaya (HPP) · margin ${margin}%`)}
      ${kpi('draft', drafts ? 'kwarn' : '', 'Total masih Draft', drafts, 'Master Program + Penjualan Program belum Final')}
      ${kpi('so', '', 'Total Sales Order', soAll.length, dashSoSt(soAll))}
    </div>`;

    // Jadwal pelaksanaan terdekat: hanya Penjualan Program Final yang belum lewat (input/Master - Buat Program/2026-10-28-dashboard-jadwal-final/).
    const upcoming = db.quot.filter(x => x.status === 'final' && x.tglSelesai && x.tglSelesai >= todayIso)
      .sort((a, b) => a.tglMulai.localeCompare(b.tglMulai)).slice(0, 5);
    const jadwal = upcoming.length ? `<div class="table-wrap"><table class="table"><thead><tr><th>Tanggal</th><th>Program</th><th>Jenis</th><th class="money">Peserta</th></tr></thead><tbody>
      ${upcoming.map(x => `<tr class="dash-link" data-act="qt-open" data-id="${x.id}">
        <td class="nowrap">${fmtRange(x.tglMulai, x.tglSelesai)}</td>
        <td class="title">${esc(paketOf(mpOf(x)).judul)}<br><span class="muted">${esc(x.nomor)} · ${esc(x.jenis === 'b2b' && companyOf(x) ? companyOf(x).nama : x.lokasi || '—')}</span></td>
        <td>${jenisTag(x.jenis)}</td><td class="money">${nPeserta(x)}</td></tr>`).join('')}
      </tbody></table></div>` : '<p class="dash-empty">Belum ada Penjualan Program Final yang akan dilaksanakan.</p>';

    // Perlu tindakan: Draft yang belum Final, dan penjualan yang rugi / titik impas di atas rencana.
    const todo = [];
    db.mprog.filter(x => x.status === 'draft').forEach(x => todo.push(['mp-open', x.id, x.nomor, paketOf(x).judul, 'Master Program masih Draft — finalkan agar bisa dijual']));
    db.quot.filter(x => x.status !== 'batal').forEach(x => {
      const c = calc(x), judul = paketOf(mpOf(x)).judul;
      if (x.status === 'draft') todo.push(['qt-open', x.id, x.nomor, judul, 'Penjualan Program masih Draft']);
      if (c.pendapatan && c.profit < 0) todo.push(['qt-open', x.id, x.nomor, judul, `Rugi ${rp(c.profit)}`, true]);
      else if (c.bepPeserta === null || c.bepPeserta > c.target) todo.push(['qt-open', x.id, x.nomor, judul, c.bepPeserta === null ? 'Titik impas tidak tercapai' : `Titik impas ${c.bepPeserta} peserta, rencana ${c.target}`, true]);
    });
    const tindakan = todo.length ? `<ul class="dash-list">${todo.slice(0, 8).map(([act, id, no, judul, msg, warn]) =>
      `<li class="dash-link" data-act="${act}" data-id="${id}"><span class="code">${esc(no)}</span> ${esc(judul)}<br><span class="${warn ? 'neg' : 'muted'}">${esc(msg)}</span></li>`).join('')}</ul>
      ${todo.length > 8 ? `<p class="dash-empty">+${todo.length - 8} lainnya</p>` : ''}` : '<p class="dash-empty">Tidak ada yang perlu ditindaklanjuti.</p>';

    const card = (title, body, sub = '') => `<section class="card dash-card"><h2>${title}${sub ? ` <span class="muted">${sub}</span>` : ''}</h2>${body}</section>`;
    return `${pageHead('Dashboard', 'Ringkasan Master Program dan Penjualan Program. Angka adalah total seluruh Penjualan Program Final (rencana).', 'FR-40 – FR-42')}
      ${kpis}
      <div class="dash-grid">
        ${card('Jadwal pelaksanaan terdekat', jadwal, 'Penjualan Program Final · klik baris untuk membuka')}
        ${card('Perlu tindakan', tindakan)}
      </div>`;
  }

  // Jumlah SO per status tampil (sama dengan menu Sales Order), agar SO yang ditandai Siap invoice langsung terlihat
  // (input/Master - Buat Program/2026-12-14-dashboard-status-so/).
  const DASH_SO_ST = ['open', 'siap', 'invoiced'];
  const dashSoN = (l, st) => l.filter(s => soStatus(s) === st).length;
  const dashSoSt = l => DASH_SO_ST.map(st => `${SO_ST[st]} ${dashSoN(l, st)}`).join(' · ');

  // Sales yang punya quotation beserta SO berlaku dari quotation-nya; SO batal (reschedule/program batal) tidak dihitung.
  function dashSoSales() {
    const ids = [...new Set(db.qtn.map(k => k.sales).filter(Boolean))];
    return ids.map(id => ({ u: db.user.find(u => u.id === id), so: db.so.filter(s => s.status !== 'batal' && (qtnOfSo(s) || {}).sales === id) }))
      .filter(x => x.u).sort((a, b) => b.so.length - a.so.length || a.u.nama.localeCompare(b.u.nama));
  }
  function dashSo(uid) {
    const x = dashSoSales().find(r => r.u.id === uid); if (!x) return;
    const rows = x.so.map(s => { const k = qtnOfSo(s), pj = pjOfQtn(k);
      return `<tr class="dash-link" data-act="so-view" data-id="${s.id}"><td><span class="code">${esc(soNomor(s))}</span><br><span class="muted">${fmtTgl(s.tanggal)}</span></td>
        <td>${esc(paketOf(mpOf(pj)).judul)}<br><span class="muted">${esc(pj.nomor)} · ${esc(k.nomor)}</span></td><td>${soBadge(s)}</td><td class="money">${rp(soNilai(s).dpp)}</td></tr>`; });
    const body = `<p class="dash-src"><b>Sumber data:</b> menu <b>Sales Order</b>, SO yang berlaku dari quotation dengan Sales <b>${esc(x.u.nama)}</b>. SO batal karena reschedule atau program batal tidak dihitung.</p>`
      + (rows.length ? `<div class="table-wrap"><table class="table dash-prev"><thead><tr><th>Nomor SO</th><th>Program / Quotation</th><th>Status</th><th class="money">Nilai (sebelum PPN)</th></tr></thead><tbody>${rows.join('')}</tbody>
        <tfoot><tr><td colspan="3"><b>Total ${rows.length} SO</b></td><td class="money"><b>${rp(x.so.reduce((t, s) => t + soNilai(s).dpp, 0))}</b></td></tr></tfoot></table></div>
        <p class="dash-src muted">Klik baris untuk membuka detail SO.</p>` : '<p class="dash-empty">Sales ini belum punya Sales Order. SO terbentuk saat quotation-nya Deal.</p>');
    openModal({ title: `Sales Order: ${x.u.nama}`, body, wide: 'x', info: true });
  }

  // Rincian kartu Dashboard: dari mana angkanya, per data, dengan baris total (FR-41).
  function dashKpi(k) {
    const finals = db.quot.filter(x => x.status === 'final');
    const sum = (list, f) => list.reduce((t, x) => t + f(x), 0);
    const pj = x => `<span class="code">${esc(x.nomor)}</span> ${esc(paketOf(mpOf(x)).judul)}<br><span class="muted">${jenisTag(x.jenis)} ${esc(x.jenis === 'b2b' && companyOf(x) ? companyOf(x).nama : x.lokasi || '—')} · ${fmtRange(x.tglMulai, x.tglSelesai)}</span>`;
    const row = (act, id, cells) => `<tr class="dash-link" data-act="dash-open" data-to="${act}" data-id="${id}">${cells}</tr>`;
    const tbl = (head, rows, foot = '') => rows.length
      ? `<div class="table-wrap"><table class="table dash-prev"><thead><tr>${head}</tr></thead><tbody>${rows.join('')}</tbody>${foot ? `<tfoot><tr>${foot}</tr></tfoot>` : ''}</table></div>`
      : '<p class="dash-empty">Belum ada data.</p>';
    const src = t => `<p class="dash-src"><b>Sumber data:</b> ${t}</p>`;
    const FINAL_SRC = 'menu <b>Daftar Penjualan Program</b>, hanya yang berstatus <b>Final</b> (Draft dan Batal tidak dihitung). Angka rencana = isian Penjualan Program saat difinalkan.';
    // Aktual memakai hitungan Report Profit Loss (plCalc): peserta dan pendapatan dari invoice (sebelum PPN), refund selesai,
    // biaya dari Pengajuan Biaya yang sudah terealisasi. Program yang belum Close aktualnya masih berjalan.
    const AKT_SRC = '<p class="dash-src"><b>Aktual:</b> sama dengan Report Profit Loss. Peserta dan pendapatan dari invoice (sebelum PPN), dikurangi refund yang selesai; biaya dari Pengajuan Biaya yang sudah Paid dan terealisasi. Program berstatus <b>Berjalan</b> (belum Close) aktualnya belum lengkap.</p>';
    const T = finals.map(x => ({ x, c: calc(x), r: plCalc(x) }));
    const tot = f => sum(T, f);
    const st = x => x.closed ? '<span class="badge st-final">Closed</span>' : '<span class="badge st-draft">Berjalan</span>';
    const selN = (d, naik = true) => !d ? '<span class="muted">0</span>' : `<span class="${(d > 0) === naik ? 'pos' : 'neg'}">${d > 0 ? '+' : '−'}${Math.abs(d)}</span>`;
    const V = {
      final: () => ['Total Penjualan Program Final', src(FINAL_SRC) + AKT_SRC + tbl('<th>Penjualan Program</th><th>Status</th><th class="money">Peserta rencana</th><th class="money">Peserta aktual</th><th class="money">Selisih</th>',
        T.map(({ x, c, r }) => row('qt', x.id, `<td>${pj(x)}</td><td>${st(x)}</td><td class="money">${c.target}</td><td class="money">${r.akt.peserta}</td><td class="money">${selN(r.akt.peserta - c.target)}</td>`)),
        `<td colspan="2"><b>Total ${finals.length} penjualan</b> <span class="muted">(Public ${finals.filter(x => x.jenis === 'public').length} · B2B ${finals.filter(x => x.jenis === 'b2b').length})</span></td><td class="money"><b>${tot(t => t.c.target)}</b></td><td class="money"><b>${tot(t => t.r.akt.peserta)}</b></td><td class="money"><b>${selN(tot(t => t.r.akt.peserta - t.c.target))}</b></td>`)],
      pend: () => ['Total pendapatan', src(FINAL_SRC) + '<p class="dash-src"><b>Rumus rencana:</b> harga jual / peserta × target peserta, lalu dijumlah semua penjualan.</p>' + AKT_SRC + tbl(
        '<th>Penjualan Program</th><th>Status</th><th class="money">Rencana</th><th class="money">Aktual (bersih)</th><th class="money">Selisih</th>',
        T.map(({ x, c, r }) => row('qt', x.id, `<td>${pj(x)}</td><td>${st(x)}</td><td class="money">${rp(c.pendapatan)}<br><span class="muted">${rp(c.harga)} × ${c.target}</span></td>
          <td class="money">${rp(r.akt.bersih)}${r.akt.refund ? `<br><span class="muted">invoice ${rp(r.akt.pendapatan)} − refund ${rp(r.akt.refund)}</span>` : ''}</td><td class="money">${plSel(r.akt.bersih - c.pendapatan)}</td>`)),
        `<td colspan="2"><b>Total</b></td><td class="money"><b>${rp(tot(t => t.c.pendapatan))}</b></td><td class="money"><b>${rp(tot(t => t.r.akt.bersih))}</b></td><td class="money"><b>${plSel(tot(t => t.r.akt.bersih - t.c.pendapatan))}</b></td>`)],
      prof: () => ['Total profit', src(FINAL_SRC) + '<p class="dash-src"><b>Rumus:</b> profit = pendapatan − biaya. Biaya rencana = HPP (Fixed Cost + Variable Cost di form Penjualan Program).</p>' + AKT_SRC + tbl(
        '<th>Penjualan Program</th><th>Status</th><th class="money">Biaya rencana</th><th class="money">Biaya aktual</th><th class="money">Profit rencana</th><th class="money">Profit aktual</th><th class="money">Selisih profit</th>',
        T.map(({ x, c, r }) => row('qt', x.id, `<td>${pj(x)}</td><td>${st(x)}</td><td class="money">${rp(c.hpp)}</td><td class="money">${rp(r.akt.biaya)}</td>
          <td class="money ${c.profit < 0 ? 'neg' : ''}">${rp(c.profit)}<br><span class="muted">margin ${plMargin(c.profit, c.pendapatan)}</span></td>
          <td class="money ${r.akt.profit < 0 ? 'neg' : ''}">${rp(r.akt.profit)}<br><span class="muted">margin ${plMargin(r.akt.profit, r.akt.bersih)}</span></td><td class="money">${plSel(r.akt.profit - c.profit)}</td>`)),
        `<td colspan="2"><b>Total</b></td><td class="money"><b>${rp(tot(t => t.c.hpp))}</b></td><td class="money"><b>${rp(tot(t => t.r.akt.biaya))}</b></td>
         <td class="money"><b>${rp(tot(t => t.c.profit))}</b></td><td class="money"><b>${rp(tot(t => t.r.akt.profit))}</b></td><td class="money"><b>${plSel(tot(t => t.r.akt.profit - t.c.profit))}</b></td>`)],
      draft: () => { const mp = db.mprog.filter(x => x.status === 'draft'), qt = db.quot.filter(x => x.status === 'draft');
        return ['Total masih Draft', src('menu <b>Daftar Master Program</b> dan <b>Daftar Penjualan Program</b> yang berstatus <b>Draft</b> (belum difinalkan). Klik baris untuk melanjutkan.')
          + '<p class="dash-src">Tidak ada perbandingan rencana dan aktual: data Draft belum dijual, jadi belum punya angka aktual.</p>' + tbl(
          '<th>Data</th><th>Jenis data</th>',
          mp.map(x => row('mp', x.id, `<td><span class="code">${esc(x.nomor)}</span> ${esc(paketOf(x).judul)}</td><td>Master Program</td>`))
            .concat(qt.map(x => row('qt', x.id, `<td>${pj(x)}</td><td>Penjualan Program</td>`))),
          `<td><b>Total ${mp.length + qt.length}</b></td><td class="muted">Master Program ${mp.length} · Penjualan Program ${qt.length}</td>`)]; },
      // Per sales: quotation yang dibuat (penawaran) dibanding SO yang terbentuk (Deal). input/Master - Buat Program/2026-12-14-dashboard-so-per-sales/
      so: () => { const ps = dashSoSales(), q = id => db.qtn.filter(k => k.sales === id).length, nilai = l => l.reduce((t, s) => t + soNilai(s).dpp, 0);
        return ['Total Sales Order', src('menu <b>Sales Order</b>, SO yang berlaku. SO batal karena reschedule atau program batal tidak dihitung. Sales = Sales pada quotation sumber SO.')
          + '<p class="dash-src"><b>Perbandingan:</b> quotation yang dibuat sales dibanding SO yang terbentuk (quotation Deal). Nilai SO sebelum PPN. Kolom status mengikuti status terbaru di menu Sales Order (Invoiced = semua peserta Deal sudah ditagih). Klik baris untuk daftar SO sales itu.</p>' + tbl(
          `<th>Sales</th><th class="money">Quotation</th><th class="money">SO</th><th class="money">Jadi SO</th>${DASH_SO_ST.map(st => `<th class="money">${SO_ST[st]}</th>`).join('')}<th class="money">Nilai SO</th>`,
          ps.map(x => `<tr class="dash-link" data-act="dash-so" data-id="${x.u.id}" tabindex="0" role="button" aria-label="Lihat Sales Order ${esc(x.u.nama)}">
            <td>${esc(x.u.nama)}${x.so.length ? '' : '<br><span class="muted">Belum ada SO</span>'}</td>
            <td class="money">${q(x.u.id)}</td><td class="money"><b>${x.so.length}</b></td><td class="money">${q(x.u.id) ? Math.round(x.so.length / q(x.u.id) * 100) + '%' : '-'}</td>${DASH_SO_ST.map(st => `<td class="money">${dashSoN(x.so, st)}</td>`).join('')}<td class="money">${rp(nilai(x.so))}</td></tr>`),
          `<td><b>Total ${ps.length} sales</b></td><td class="money"><b>${db.qtn.filter(k => k.sales).length}</b></td><td class="money"><b>${ps.reduce((t, x) => t + x.so.length, 0)}</b></td><td></td>${DASH_SO_ST.map(st => `<td class="money"><b>${ps.reduce((t, x) => t + dashSoN(x.so, st), 0)}</b></td>`).join('')}<td class="money"><b>${rp(ps.reduce((t, x) => t + nilai(x.so), 0))}</b></td>`)]; }
    };
    const [title, body] = V[k]();
    openModal({ title: `Rincian — ${title}`, body: body + '<p class="dash-src muted">Klik baris untuk membuka datanya.</p>', wide: 'x', info: true });
  }

  // ---------- Tutorial Dashboard: pengenalan menu sidebar (input/Master - Buat Program/2026-11-26-tutorial-dashboard-sidebar/) ----------
  // Langkahnya hanya menu yang boleh dibuka user "Login sebagai" (can(v)), sama dengan isi sidebar, jadi otomatis per role.
  // "Masuk ke <menu>" membuka menu itu lalu meneruskan ke tutorial di dalam menu tersebut (TOUR.<kunci> di file modulnya).
  const DASH_TOUR_DESC = {
    dashboard: 'Ringkasan Penjualan Program Final: jumlah program, pendapatan dan profit rencana, jadwal terdekat, dan data yang perlu ditindaklanjuti.',
    jenisProduk: 'Jenis produk yang dijual, mis. Pelatihan atau Sertifikasi. Dipakai saat menyusun Product.',
    jenisSertifikasi: 'Jenis sertifikat yang diberikan program. Dipakai saat menyusun Product.',
    jenisBidang: 'Bidang keahlian program. Dipakai menyusun Product dan menyaring Katalog Produk.',
    varian: 'Cara pelaksanaan program, mis. offline atau online. Dipakai saat menyusun Product.',
    paket: 'Product adalah gabungan jenis produk, bidang, varian, dan sertifikat. Hanya Product aktif yang bisa dipilih di Master Program.',
    katalog: 'Katalog promosi dari Product aktif: lingkup materi dan harga mulai dari, bisa dicetak PDF.',
    rate: 'Item biaya Fixed dan Variable beserta Default Cost. Menjadi pilihan costing di Master Program dan Penjualan Program.',
    user: 'Data karyawan, role, dan akun login. Hak khusus satu user diberikan lewat Override Permission.',
    role: 'Daftar role user. Hak tiap role diatur di Role & Permission.',
    akses: 'Atur menu yang bisa dibuka tiap role dan aksinya: View, Add, Manage, Delete, Approve.',
    peserta: 'Database peserta. Terisi otomatis saat quotation Deal dan bisa dilengkapi manual.',
    company: 'Data customer perusahaan: NPWP, alamat, PIC, perlakuan PPN. Dipakai untuk penjualan B2B, quotation, dan invoice.',
    trainer: 'Data trainer dalam format CV beserta lampirannya. Trainer dipilih di Penjualan Program.',
    ketQtn: 'Teks keterangan quotation per kategori: syarat, termasuk, tidak termasuk, dokumen. Butir Default langsung tercentang di quotation baru.',
    kfTpl: 'Isian dan kalimat pernyataan yang diminta di link Konfirmasi Kehadiran, per jenis produk.',
    mprog: 'Program siap jual dengan costing dasar: HPP, harga jual, target profit. Disimpan Draft, lalu Finalkan agar bisa dijual.',
    quot: 'Jadwal penjualan Public atau B2B dari Master Program Final: tanggal, lokasi, trainer, harga, costing. Setelah Final bisa dibuatkan quotation dan di-reschedule.',
    qtn: 'Penawaran ke customer per Penjualan Program. Calon peserta mengisi link Konfirmasi Kehadiran, lalu quotation ditandai Deal.',
    so: 'Sales Order terbentuk otomatis saat quotation Deal. Di sini SO ditandai siap invoice, dan Surat Kerja Trainer dicetak.',
    ivc: 'Buat invoice dari Sales Order yang siap, catat pembayaran, dan terima bukti setor WAPU.',
    refund: 'Refund terbentuk otomatis bila peserta sudah membayar lalu tidak ikut. Diproses sampai transfer selesai.',
    rfAppr: 'Finance menyetujui atau menolak refund sebelum ditransfer.',
    mpst: 'Peserta Deal per program: daftar hadir, name table, sertifikat, survei, dan Close Program.',
    mon: 'Pantau peserta Deal lintas program: status invoice, sertifikat, dan catatan.',
    pb: 'Tim program mengajukan Kasbon atau Direct Payment dari budget costing program; kelebihan budget ditandai Overbudget.',
    er: 'Laporan realisasi kasbon yang sudah Paid: selisih dikembalikan atau di-reimburse.',
    pbAppr: 'Manajemen menyetujui atau menolak pengajuan biaya, termasuk yang overbudget.',
    mb: 'Pengajuan vs laporan per program: budget, diajukan, realisasi, sisa, dan Export Excel.',
    erAppr: 'Finance menyetujui atau menolak Expense Report kasbon.',
    erVerif: 'Finance memverifikasi bukti pengembalian lebih kasbon dengan mutasi rekening.',
    actlog: 'Jejak semua perubahan data: siapa, kapan, modul apa, serta isi sebelum dan sesudah.'
  };
  // Menu yang tampil di sidebar user ini, urut seperti sidebar: [kunci, label, nama modul].
  const dashTourMenus = () => (can('dashboard') ? [['dashboard', 'Dashboard', '']] : [])
    .concat(MODULES.filter(m => m.name !== 'Activity Log' || canLog())
      .flatMap(m => m.groups.flatMap(g => g.items.filter(([v]) => can(v)).map(([v, l]) => [v, l, m.name]))));

  // Buka semua modul dan sub menu agar tiap menu bisa disorot; layar sempit: buka drawer sidebar.
  // Mengembalikan true bila sidebar baru dibuka dan perlu ditunggu transisinya sebelum disorot.
  function dashTourPrep() {
    state.navQ = ''; $('#nav-q').value = '';
    MODULES.forEach(m => { state.navOpen[m.name] = true; if (m.sub) m.groups.forEach(g => { state.navSub[g.group] = true; }); });
    renderNav();
    if (wideNav()) { document.body.classList.remove('nav-hidden'); return false; }
    const closed = !document.body.classList.contains('nav-open');
    document.body.classList.add('nav-open');
    return closed;
  }
  function dashTour() {
    const wait = dashTourPrep();
    setTimeout(() => tourStart('dashboard'), wait ? 260 : 0);
  }

  // Tambahan di popover tiap menu: daftar "Pilih menu lain" dan tombol "Masuk ke <menu>".
  function dashTourExtras(pop, opts, v, label) {
    const menus = dashTourMenus(), steps = opts.config.steps;
    const jump = document.createElement('label');
    jump.className = 'lm-tour-jump';
    jump.textContent = 'Pilih menu lain';
    const sel = document.createElement('select');
    let grp = null, lastMod = null;
    menus.forEach(([key, l, mod]) => {
      if (mod !== lastMod) { lastMod = mod; grp = mod ? document.createElement('optgroup') : null; if (grp) { grp.label = mod; sel.appendChild(grp); } }
      const o = new Option(l, key, false, key === v);
      (grp || sel).appendChild(o);
    });
    // Panah kiri/kanan di daftar tidak boleh ikut memindah langkah driver.js (driver mendengar keyup di window).
    sel.addEventListener('keyup', e => e.stopPropagation());
    sel.addEventListener('change', () => { const i = steps.findIndex(s => s.view === sel.value); if (i >= 0) tourDrv.moveTo(i); });
    jump.appendChild(sel);
    pop.description.appendChild(jump);
    if (v === state.view) return; // sudah di Dashboard, tidak perlu tombol Masuk
    const row = document.createElement('div');
    row.className = 'lm-tour-enter';
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = `Masuk ke ${label} →`;
    btn.addEventListener('click', () => {
      tourDrv.destroy();
      go(v);
      setTimeout(() => { const k = tourKeyOf(); if (k && TOUR[k]) tourStart(k); else toast(`Menu ${label} belum punya tutorial.`, 'warn'); }, 200);
    });
    row.appendChild(btn);
    pop.wrapper.appendChild(row);
  }

  TOUR.dashboard = () => {
    const menus = dashTourMenus();
    const intro = tS('#me-box', 'Tutorial menu sesuai role Anda',
      menus.length
        ? `Anda masuk sebagai <b>${esc(meName())}</b>, role <b>${esc(meRole() || '-')}</b>. Tutorial ini mengenalkan ${menus.length} menu yang bisa Anda buka di sidebar. Ganti pilihan Login sebagai untuk melihat menu role lain (mockup).`
        : `Role <b>${esc(meRole() || '-')}</b> belum punya hak membuka menu apa pun. Atur haknya di Master Data › Role & Permission.`);
    // nextBtnText per langkah menimpa doneBtnText, jadi langkah terakhir dibiarkan memakai "Selesai" bawaan tourStart.
    return [intro].concat(menus.map(([v, l, mod], i) => ({
      element: `#nav [data-view="${v}"]`, view: v,
      popover: Object.assign({ title: mod ? `${mod} › ${l}` : l, description: esc(DASH_TOUR_DESC[v] || ''),
        onPopoverRender: (pop, opts) => dashTourExtras(pop, opts, v, l) }, i < menus.length - 1 ? { nextBtnText: 'Berikutnya' } : {})
    })));
  };
  TOUR.dashboard.onEnd = () => { if (!wideNav()) document.body.classList.remove('nav-open'); };

