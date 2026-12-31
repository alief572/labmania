/* Labmania mockup — Pengajuan Biaya.
   Bagian dari app.js yang dipecah per modul (05-11-2026). Semua file berbagi lingkup global;
   urutan muat ada di Labmania.html (core.js pertama, main.js terakhir). */
'use strict';
  // ---------- Pengajuan Biaya (PB-FR-01 – PB-FR-20, draf 2; input/Invoice & Pengajuan/2026-11-04-jawaban-pengajuan-biaya/) ----------
  // Tim program (user yang tercatat di Penjualan Program dan quotation, ditambah Manajemen) mengajukan biaya ke Manajemen; cakupan pengajuan + approval (pencairan Finance menyusul).
  const QPB = (n, t) => q(`Q-PB-${String(n).padStart(2, '0')}`, t);
  const PB_ST = { menunggu: 'Menunggu Approval', disetujui: 'Disetujui', ditolak: 'Ditolak', batal: 'Batal' };
  const PB_JENIS = { kasbon: 'Kasbon', dp: 'Direct Payment' };
  const PB_KODE = { kasbon: 'KS', dp: 'DP' };
  const PB_KAT = { fixed: 'Fixed Cost', variable: 'Variable Cost' };
  // Progres pengajuan Kasbon / Direct Payment (input/Invoice & Pengajuan/2026-11-05-tab-pengajuan-progress/):
  // Waiting Approval → (Setujui) Waiting Payment → (Tandai Paid) Paid. Overbudget tetap memakai PB_ST (tidak ada pembayaran).
  const PB_PROG = { menunggu: 'Waiting Approval', disetujui: 'Waiting Payment', paid: 'Paid', ditolak: 'Ditolak', batal: 'Batal' };
  const PB_STEPS = ['menunggu', 'disetujui', 'paid'];
  const PB_AKTIF = ['menunggu', 'disetujui', 'paid'];
  const pbBadge = (s, ob = false) => `<span class="badge st-pb-${s}">${(ob ? PB_ST : PB_PROG)[s]}</span>`;
  // Stepper progres: langkah selesai ✓, langkah sekarang menyala; Ditolak / Batal menghentikan progres di langkah approval.
  const pbProgress = r => {
    const stop = r.status === 'ditolak' || r.status === 'batal', at = stop ? 0 : PB_STEPS.indexOf(r.status);
    return `<ol class="pb-prog ${stop ? 'stop' : ''}">${PB_STEPS.map((k, i) => `<li class="${i < at || r.status === 'paid' ? 'done' : i === at ? (stop ? 'x' : 'on') : ''}"><i></i><span>${i === 0 && stop ? PB_PROG[r.status] : PB_PROG[k]}</span></li>`).join('')}</ol>`;
  };
  const canPay = () => isSuper() || isAdmin() || can('pb', 'm');
  const pbJenisTag = j => `<span class="tag tag-pb-${j}">${PB_JENIS[j]}</span>`;
  const userName = id => (db.user.find(u => u.id === id) || {}).nama || '—';
  const fmtQty = n => (Number(n) || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
  const sumBy = (list, f) => list.reduce((t, x) => t + (Number(x[f]) || 0), 0);
  const pjById = id => db.quot.find(x => x.id === id);

  // Akun login trainer (usulan Q-PB-13): contoh trainer Ivan punya akun; dipakai sebagai trainer di program B2B Final.
  db.user.push({ id: uid(), kode: 'EMP-006', nama: 'Ivan Sarifudin, S.T.', nik: '', tmpLahir: '', tglLahir: '', role: roleIdOf('Trainer'), gender: 'Laki-laki', agama: '',
    telp: '+6281200000001', email: 'ivan@contoh.id', alamat: '', npwp: '', tglMasuk: '2023-05-02', tipe: 'Freelance', jobdesc: 'Trainer', aktif: true,
    akun: true, username: 'ivan.trainer' });
  db.trainer.forEach(t => { if (t.user === undefined) t.user = ''; });
  if (db.trainer[0]) db.trainer[0].user = db.user[db.user.length - 1].id;
  { const pj = db.quot.find(x => x.status === 'final' && x.jenis === 'b2b'); if (pj && db.trainer[0]) pj.trainer = db.trainer[0].id; }

  // Tim program (PB-FR-19; input/Master - Buat Program/2026-12-30-alasan-gratis-teks-pengaju-tercatat/ [ATP-2]): semua user yang
  // tercatat di Penjualan Program dan quotationnya, yaitu pembuat Penjualan Program, trainer (akun login) dan asisten setiap
  // Master Program, Sales setiap quotation selain Batal; ditambah Manajemen seperti sebelumnya.
  const timOf = pj => {
    const sales = [...new Set(db.qtn.filter(k => k.pj === pj.id && k.status !== 'batal').map(k => k.sales).filter(Boolean))];
    const mps = pjMps(pj), trainers = [...new Set(mps.map(m => m.trainer || pj.trainer).filter(Boolean))].map(trainerById).filter(Boolean);
    const tr = trainers[0] || trainerById(pj.trainer);
    const asisten = [...new Set(mps.map(m => m.asisten || pj.asisten).filter(Boolean))];
    const pembuat = (db.user.find(u => u.nama === pj.createdBy) || {}).id || '';
    const users = [...new Set([...sales, ...trainers.map(t => t.user), ...asisten, pembuat].filter(Boolean))];
    return { sales, trainer: tr, trainers, trainerUser: tr && tr.user ? tr.user : '', asisten, pembuat, users };
  };
  const inTim = pj => isMgmt() || timOf(pj).users.includes(state.me);
  const pbProgs = () => db.quot.filter(x => x.status === 'final');
  const pbVisible = () => pbProgs().filter(x => seeAllData() || inTim(x));
  const canAjukan = pj => !pj.closed && (isSuper() || (can('pb', 'a') && (inTim(pj) || isAdmin()))); // program Closed tidak dapat diajukan (PB-FR-20)
  const canApprove = () => can('pbAppr', 'p'); // hak Approve (Q-33)

  // db.ob tidak dipakai lagi sejak 01-12-2026: overbudget menyatu dengan pengajuan (PB-FR-12). Dibiarkan kosong karena modul lain masih membacanya.
  db.pb = []; db.ob = []; db.er = [];
  // Aktual per item: kasbon yang Expense Report-nya sudah disetujui dihitung dari realisasi, bukan nominal kasbon (ER-FR-10).
  function pbUsedRows(p) { const e = p.jenis === 'kasbon' && db.er.find(x => x.kas === p.id && ['kembali', 'verif', 'reimburse', 'selesai'].includes(x.status)); return e ? e.rows : p.items; }
  // [LTP] item biaya Master Program (b.mpi) memakai durasi dan target Master Program-nya.
  const pbQtyEst = (pj, b) => { const m = pjMulti(pj) && b.mpi != null ? pj.mps[b.mpi] : null, d = Number(m ? m.durasi : pj.durasi) || 0, n = m ? mpTarget(pj, m) : nPeserta(pj);
    return b.satuan === 'Event' ? 1 : b.satuan === 'Day' ? d : b.satuan === 'Peserta/Event' ? n : n * d; };
  // Item = item costing (key c<index>) + item di luar costing dari pengajuan (key n<id>). Budget item bertambah sebesar bagian
  // overbudget (field ob per baris) dari pengajuan yang sudah disetujui (PB-FR-12, keputusan 01-12-2026).
  const PB_OK = ['disetujui', 'paid'];
  function pbItems(pj, kat) {
    const aktif = db.pb.filter(p => p.pj === pj.id && p.kat === kat && PB_AKTIF.includes(p.status));
    const obOk = aktif.filter(p => PB_OK.includes(p.status)).flatMap(p => p.items).filter(d => d.ob > 0);
    // Overbudget yang masih menunggu approval tidak dihitung Terpakai (dicatat terpisah), supaya sisa tidak minus karena overbudget (keputusan 01-12-2026).
    const used = aktif.flatMap(p => p.status === 'menunggu' ? p.items.map(d => Object.assign({}, d, { total: d.total - (d.ob || 0), qty: d.baru ? 0 : d.qty })) : pbUsedRows(p));
    const mk = (key, item, satuan, qty, harga, baru) => {
      const ob = obOk.filter(d => d.key === key), us = used.filter(d => d.key === key);
      const est = qty * harga, obTot = sumBy(ob, 'ob'), obQty = baru ? sumBy(ob, 'qty') : 0, usedQty = sumBy(us, 'qty'), usedTot = sumBy(us, 'total'), budget = est + obTot;
      return { key, item, satuan, baru, qty, harga, est, obQty, obTot, usedQty, usedTot, budget, sisa: budget - usedTot, sisaQty: Math.max(0, qty + obQty - usedQty) };
    };
    const costing = pj.biaya.map((b, bi) => ({ b, bi })).filter(x => x.b.tipe === kat && Number(x.b.harga) > 0)
      .map(({ b, bi }) => mk('c' + bi, b.item, b.satuan, pbQtyEst(pj, b), Number(b.harga) || 0, false));
    const baru = aktif.flatMap(p => p.items).filter(d => d.baru).map(d => mk(d.key, d.item, 'di luar costing', 0, d.harga, true));
    return costing.concat(baru);
  }
  const pbSum = (pj, kat) => { const it = kat ? pbItems(pj, kat) : pbItems(pj, 'fixed').concat(pbItems(pj, 'variable'));
    const kats = kat ? [kat] : ['fixed', 'variable'], list = db.pb.filter(p => p.pj === pj.id && kats.includes(p.kat));
    // Lebih expense (realisasi kasbon > kasbon, Expense Report disetujui) berbeda dengan overbudget: aktual di tempat, ditandai sendiri.
    const lebihExp = list.filter(p => p.jenis === 'kasbon').reduce((t, p) => { const r = pbUsedRows(p); return r === p.items ? t : t + Math.max(0, sumBy(r, 'total') - p.total); }, 0);
    return { budget: sumBy(it, 'budget'), used: sumBy(it, 'usedTot'), sisa: sumBy(it, 'sisa'), ob: sumBy(it, 'obTot'), obWait: sumBy(list.filter(p => p.status === 'menunggu'), 'ob'), lebihExp }; };
  const pbOf = pj => db.pb.filter(p => p.pj === pj.id);
  const pbWaiting = pj => pbOf(pj).filter(x => x.status === 'menunggu').length;
  const pbObTag = r => r.ob > 0 ? ' <span class="tag tag-ob">Overbudget</span>' : '';
  const pbTotCell = r => `${rp(r.total)}${r.ob > 0 ? `<br><span class="pb-obnom">overbudget ${rp(r.ob)}</span>` : ''}`;
  // Overbudget satu pengajuan (PB-FR-12): kelebihan item costing atas sisa kategori + seluruh item di luar costing.
  // Kelebihan dibagi ke baris yang melebihi sisa item-nya, berurutan, supaya budget per item ikut bertambah setelah disetujui.
  function pbObCalc(items, d) {
    const rows = items.map(it => Object.assign({ it }, pbRowCalc(it, d.rows[it.key] || {}))).filter(r => r.total > 0);
    const cost = sumBy(rows, 'total'), ex = Math.min(cost, Math.max(0, cost - Math.max(0, sumBy(items, 'sisa'))));
    let sisa = ex;
    rows.forEach(r => { const o = Math.min(sisa, Math.max(0, r.total - Math.max(0, r.it.sisa))); r.ob = o; sisa -= o; });
    rows.forEach(r => { const o = Math.min(sisa, r.total - r.ob); r.ob += o; sisa -= o; });
    const nb = (d.nb || []).map(n => { const qty = Number(n.qty) || 0, harga = Number(n.harga) || 0; return { nama: (n.nama || '').trim(), qty, harga, total: Math.round(qty * harga) }; });
    const nbTot = sumBy(nb, 'total');
    return { rows, nb, cost, ex, nbTot, total: cost + nbTot, ob: ex + nbTot };
  }
  const pbObDet = c => c.ob ? `(${[c.ex ? `melebihi sisa ${rp(c.ex)}` : '', c.nbTot ? `di luar costing ${rp(c.nbTot)}` : ''].filter(Boolean).join(' + ')})` : '';

  // Data contoh: program B2B Final. Direct Payment dengan item di luar costing (overbudget disetujui, Paid), kasbon disetujui,
  // direct payment menunggu, dan kasbon overbudget menunggu approval.
  {
    const pj = db.quot.find(x => x.status === 'final' && x.jenis === 'b2b');
    if (pj) {
      const mgr = db.user[0].id, t = timOf(pj), by = t.sales[0] || t.trainerUser || mgr;
      const it = (kat, name, qty) => { const x = pbItems(pj, kat).find(i => i.item === name); return { key: x.key, item: x.item, qty, harga: x.harga, total: qty * x.harga, ob: 0 }; };
      const nb = (item, qty, harga) => ({ key: 'n' + uid(), item, baru: true, qty, harga, total: qty * harga, ob: qty * harga });
      const mkPb = (o, items) => db.pb.push(Object.assign({ id: uid(), pj: pj.id, butuh: addDays(o.tanggal, 5), items, total: sumBy(items, 'total'), ob: sumBy(items, 'ob'), obAlasan: '', files: [], apprBy: '', apprAt: '', alasanTolak: '' }, o));
      mkPb({ nomor: lmiNo('DP', '2026-11-02'), kat: 'variable', jenis: 'dp', tanggal: '2026-11-02', desk: 'Coffee break tambahan 5 peserta observer dari client (3 hari) dan name tag peserta',
        bank: 'Mandiri', norek: '1310099988877', nmRek: 'CV Contoh Katering', files: ['invoice-tambahan-observer.pdf'], status: 'paid', by, apprBy: mgr, apprAt: '2026-11-02 14:10',
        paidBy: mgr, paidAt: '2026-11-03', paidKet: 'Transfer Mandiri', obAlasan: 'Client menambah 5 peserta observer selama 3 hari; name tag & lanyard tidak ada di costing.' },
        [it('variable', 'Coffee Break', 15), nb('Name tag & lanyard peserta', 25, 12000)]);
      mkPb({ nomor: lmiNo('KS', '2026-11-03'), kat: 'fixed', jenis: 'kasbon', tanggal: '2026-11-03', desk: 'Akomodasi & transport trainer in house Bekasi 17–19 November 2026',
        bank: 'BCA', norek: '1234567890', nmRek: userName(by), status: 'disetujui', by, apprBy: mgr, apprAt: '2026-11-03 10:05' },
        [it('fixed', 'Hotel Trainer **', 3), it('fixed', 'Konsumsi Trainer, di luar konsumsi selama training', 3), it('fixed', 'Transport Trainer Luar Kota PP', 1)]);
      mkPb({ nomor: lmiNo('DP', '2026-11-04'), kat: 'variable', jenis: 'dp', tanggal: '2026-11-04', desk: 'Pelunasan katering makan siang peserta 3 hari (vendor)',
        bank: 'Mandiri', norek: '1310099988877', nmRek: 'CV Contoh Katering', files: ['invoice-katering.pdf'], status: 'menunggu', by },
        [it('variable', 'Makan Siang Training', 60)]);
      mkPb({ nomor: lmiNo('DP', '2026-11-04'), kat: 'variable', jenis: 'dp', tanggal: '2026-11-04', desk: 'DP katering coffee break peserta (vendor)',
        bank: 'Mandiri', norek: '1310099988877', nmRek: 'CV Contoh Katering', files: ['invoice-coffee-break.pdf'], status: 'paid', by, apprBy: mgr, apprAt: '2026-11-04 09:30',
        paidBy: mgr, paidAt: '2026-11-04', paidKet: 'Transfer Mandiri' },
        [it('variable', 'Coffee Break', 30)]);
      mkPb({ nomor: lmiNo('KS', '2026-11-05'), kat: 'fixed', jenis: 'kasbon', tanggal: '2026-11-05', desk: 'Sewa proyektor cadangan selama training',
        bank: 'BCA', norek: '1234567890', nmRek: userName(by), status: 'menunggu', by, obAlasan: 'Proyektor ruang training client rusak; perlu sewa cadangan 3 hari.' },
        [nb('Sewa proyektor cadangan', 3, 250000)]);
    }
  }

  // Daftar Pengajuan Biaya (PB-FR-02): program Final yang terkait dengan user login; Admin semua.
  state.pbPj = null; state.pbf = null; state.pbTab = 'ajukan'; state.pbJ = 'all'; state.pbS = 'all';
  const pbProgStatus = pj => { const w = pbWaiting(pj), n = pbOf(pj).filter(x => x.status !== 'batal').length;
    return w ? `<span class="badge st-pb-menunggu">${w} Waiting Approval</span>` : n ? '<span class="badge st-pb-berjalan">Berjalan</span>' : '<span class="badge st-draft">Belum ada pengajuan</span>'; };
  const timCell = pj => { const t = timOf(pj);
    return `<b>Sales:</b> ${t.sales.length ? esc(t.sales.map(userName).join(', ')) : '<span class="muted">—</span>'}<br><span class="muted">Trainer: ${esc(t.trainers.map(x => x.nama).join(', ') || '—')} · Asisten: ${esc(t.asisten.map(userName).join(', ') || '—')}</span>`; };
  const viewPb = () => `${pageHead('Pengajuan Biaya', 'Tim program (semua user yang tercatat di Penjualan Program dan quotationnya: pembuat, trainer, asisten, Sales; ditambah Manajemen) mengajukan biaya program (Kasbon / Direct Payment) ke Manajemen. Satu baris = satu Penjualan Program <b>Final</b>; budget = costing Penjualan Program Final. Hanya program yang terkait dengan Anda yang tampil; Admin melihat semua.', 'PB-FR-01 – PB-FR-04 · PB-FR-21 – PB-FR-24')}
    <div class="notice"><span>Login sebagai <b>${esc(meUser().nama || '—')}</b> (${esc(meRole() || '—')}): ${isSuper() ? 'Superadmin — semua program' : isAdmin() ? 'Admin — semua program' : isMgmt() ? 'Manajemen — termasuk tim semua program' : 'program tempat Anda menjadi Sales di quotation Deal atau Trainer'}.</span></div>
    <div class="card"><div class="tabs">${[['ajukan', 'Ajukan Biaya', pbVisible().length], ['diajukan', 'Sudah Diajukan', pbSent().length]].map(([t, l, n]) =>
      `<button class="tab ${state.pbTab === t ? 'active' : ''}" data-act="pb-tab" data-tab="${t}">${l}<span class="nav-count">${n}</span></button>`).join('')}</div>
      ${state.pbTab === 'diajukan'
        ? toolbar('Cari nomor pengajuan, program, deskripsi, pengaju…', false,
          selectFilter('fpbj', 'Filter jenis pengajuan', state.pbJ, [['all', 'Kasbon & Direct Payment'], ['kasbon', 'Kasbon'], ['dp', 'Direct Payment']])
          + selectFilter('fpbs', 'Filter progres', state.pbS, [['all', 'Semua progres'], ...Object.entries(PB_PROG)]))
        : toolbar('Cari nomor program, judul, customer, sales, trainer…', false,
          selectFilter('fjenis', 'Filter jenis program', state.jenis, [['all', 'Public & B2B'], ['public', 'Program Public'], ['b2b', 'Program B2B']]))}
      <div id="list">${state.pbTab === 'diajukan' ? listPbSent() : listPbProg()}</div></div>`;

  // Tab Sudah Diajukan: semua pengajuan Kasbon / Direct Payment pada program yang dapat dilihat user, beserta progresnya.
  // Tanggal dibutuhkan (request BA 21-12-2026, input/Invoice & Pengajuan/2026-12-21-pph23-informasi-tanggal-dibutuhkan/ [PIT-2]): diisi pengaju,
  // ikut tampil di approval, Lihat, Print Pengajuan, dan Tandai Paid (pengganti sementara Request Payment). Waiting Payment yang lewat tanggal ditandai.
  const pbButuhTxt = r => (r.butuh ? `<br><span class="${r.status === 'disetujui' && r.butuh < todayIso ? 'neg' : 'muted'}">dibutuhkan ${tglPanjang(r.butuh)}${r.status === 'disetujui' && r.butuh < todayIso ? ' (lewat)' : ''}</span>` : '');
  const pbSent = () => { const ids = pbVisible().map(pj => pj.id); return db.pb.filter(p => ids.includes(p.pj)); };
  function listPbSent() {
    const rows = pbSent().filter(r => (state.pbJ === 'all' || r.jenis === state.pbJ) && (state.pbS === 'all' || r.status === state.pbS)
      && matches([r.nomor, pjById(r.pj).nomor, paketOf(mpOf(pjById(r.pj))).judul, r.desk, userName(r.by)]))
      .sort((a, b) => b.tanggal.localeCompare(a.tanggal) || b.id - a.id);
    return listBlock(rows, [
      NO_COL,
      { label: 'No. Pengajuan', cls: 'nowrap', render: r => `<span class="code">${esc(r.nomor)}</span><br>${pbJenisTag(r.jenis)}${pbObTag(r)}<br><span class="muted">${tglPanjang(r.tanggal)}</span>${pbButuhTxt(r)}` },
      { label: 'Program', render: r => { const pj = pjById(r.pj); return `<button class="btn btn-ghost sm" data-act="pb-open" data-id="${pj.id}">${esc(pj.nomor)}</button><br><span class="muted">${esc(paketOf(mpOf(pj)).judul)}</span>`; } },
      { label: 'Kategori / Deskripsi', render: r => `<b>${PB_KAT[r.kat]}</b><br>${esc(r.desk)}` },
      { label: 'Total', cls: 'money', render: pbTotCell },
      { label: 'Request By', render: r => esc(userName(r.by)) },
      { label: 'Progres', cls: 'pb-prog-col', render: r => pbProgress(r) + erKasNote(r) },
      { label: 'Action', cls: 'act', render: r => gearMenu(r, [['pb-view', 'Lihat']]
        .concat(r.status === 'menunggu' && r.by === state.me ? [['pb-cancel', 'Batalkan', true]] : [])
        .concat(pbCanPrint(r) ? [['pb-print', 'Print Pengajuan']] : [])
        .concat(r.status === 'disetujui' && canPay() ? [['pb-paid', 'Tandai Paid']] : [])
        .concat(canBuatEr(r) ? [['er-buat', 'Buat Expense Report']] : erOfKas(r) ? [['er-view-kas', 'Lihat Expense Report']] : [])) }
    ]);
  }

  // Tandai Paid (usulan, Q-PB-17): sementara sebelum modul pencairan Finance dibuat.
  function pbPaid(r) {
    if (!canPay()) return toast('Anda tidak punya hak Manage di Pengajuan Biaya (Role & Permission)', 'warn');
    openModal({ title: `Tandai Paid — ${esc(r.nomor)}`, saveLabel: 'Tandai Paid',
      body: `<p class="hint top">${PB_JENIS[r.jenis]} ${rp(r.total)} ke ${esc(r.bank)} · ${esc(r.norek)} a.n. ${esc(r.nmRek)}${r.butuh ? `, dibutuhkan <b>${tglPanjang(r.butuh)}</b>` : ''}. Setelah ditandai, progres menjadi <b>Paid</b> dan tidak dapat diubah.${QPB(17, 'Siapa yang menandai Paid (Finance / Admin)? Perlu bukti transfer wajib? Sementara: user dengan hak Manage Pengajuan Biaya, tanggal bayar wajib, keterangan opsional.')}</p>
        ${field(`Tanggal bayar${req}`, `<input class="input" type="date" name="tgl" value="${todayIso}" max="${todayIso}">`)}
        ${field('Keterangan / bukti transfer', '<input class="input" name="ket" maxlength="150" placeholder="mis. Transfer BCA, no. referensi">')}`,
      onSave: f => {
        if (!f.tgl.value) return invalid(f.tgl, 'Tanggal bayar wajib diisi');
        if (f.tgl.value < r.tanggal) return invalid(f.tgl, 'Tanggal bayar tidak boleh sebelum tanggal pengajuan');
        Object.assign(r, { status: 'paid', paidBy: state.me, paidAt: f.tgl.value, paidKet: f.ket.value.trim() });
        toast(`${r.nomor} Paid`);
      } });
  }

  function listPbProg() {
    const rows = pbVisible().filter(pj => (state.jenis === 'all' || pj.jenis === state.jenis)
      && matches([pj.nomor, paketOf(mpOf(pj)).judul, (companyOf(pj) || {}).nama, pj.lokasi, ...timOf(pj).sales.map(userName), (timOf(pj).trainer || {}).nama]))
      .sort((a, b) => (a.tglMulai || '').localeCompare(b.tglMulai || ''));
    return listBlock(rows, [
      NO_COL,
      // Tabel ringkas (12-11-2026): nomor, judul, tanggal, dan customer dalam satu kolom; Budget memuat terpakai dan sisa.
      { label: 'Program', cls: 'title', render: pj => `${jenisTag(pj.jenis)} <button class="btn btn-ghost sm" data-act="pb-open" data-id="${pj.id}">${esc(pj.nomor)}</button><br>${esc(paketOf(mpOf(pj)).judul)}<br><span class="muted">${fmtRange(pj.tglMulai, pj.tglSelesai)} · ${pj.jenis === 'b2b' ? esc((companyOf(pj) || {}).nama || '—') : 'Public'}</span>` },
      { label: 'Tim', render: timCell },
      { label: 'Budget', cls: 'money', render: pj => { const s = pbSum(pj); return `${rp(s.budget)}<br><span class="muted">terpakai ${rp(s.used)}</span><br><b class="${s.sisa <= 0 ? 'neg' : ''}">sisa ${rp(s.sisa)}</b>`; } },
      { label: 'Status', render: pbProgStatus },
      { label: 'Action', cls: 'act', render: pj => gearMenu(pj, [['pb-open', 'Lihat Pengajuan']]) }
    ]);
  }

  // Halaman per program (PB-FR-03, PB-FR-04).
  const pbHead = pj => { const c = companyOf(pj), t = timOf(pj);
    const r = (l, v) => `<div class="pb-kv"><span>${l}</span><b>${v}</b></div>`;
    const trU = t.trainerUser ? (db.user.find(u => u.id === t.trainerUser) || {}).username : '';
    return `<section class="card pad pb-head"><div class="pb-kvs">
      ${r('No. Program', `<span class="code">${esc(pj.nomor)}</span> ${jenisTag(pj.jenis)}`)}${r('Sales (quotation selain Batal)', t.sales.length ? esc(t.sales.map(userName).join(', ')) : '<span class="muted">Belum ada quotation</span>')}
      ${r('Customer', pj.jenis === 'b2b' ? esc((c || {}).nama || '—') : 'Public')}${r('Trainer', t.trainer ? `${esc(t.trainer.nama)} <span class="muted">· ${trU ? `akun ${esc(trU)}` : 'belum punya akun login'}${QPB(13, 'Trainer perlu akun login (field Akun login di Master Trainer, usulan) agar dapat mengajukan.')}</span>` : '—')}
      ${r('Asisten', t.asisten.length ? esc(t.asisten.map(userName).join(', ')) : '—')}${t.pembuat ? r('Dibuat oleh', esc(userName(t.pembuat))) : ''}
      ${r('Program', esc(paketOf(mpOf(pj)).judul))}${r('Waktu', `${fmtRange(pj.tglMulai, pj.tglSelesai)}${pj.waktu ? ` · ${esc(pj.waktu)}` : ''}`)}
      ${r('Lokasi', esc(pj.lokasi || '—'))}${r('Durasi · Target peserta', `${pj.durasi} hari · ${pjMulti(pj) ? pj.mps.map(m => `${esc(mprogById(m.mp).nomor)} ${mpTarget(pj, m)}`).join(' / ') : pj.targetPeserta} peserta`)}</div></section>`; };
  const kpi3 = s => `<div class="kpis pb-kpis"><div class="kpi"><div class="kpi-l">Budget</div><div class="kpi-v">${rp(s.budget)}</div>${s.ob ? `<div class="kpi-s">termasuk overbudget disetujui ${rp(s.ob)}</div>` : ''}</div>
    <div class="kpi"><div class="kpi-l">Aktual</div><div class="kpi-v">${rp(s.used)}</div><div class="kpi-s">waiting approval + waiting payment + paid${s.lebihExp ? ` · termasuk <span class="er-sel exp">Lebih Expense</span> ${rp(s.lebihExp)}` : ''}</div></div>
    <div class="kpi ${s.sisa <= 0 ? 'bad' : 'good'}"><div class="kpi-l">Sisa Budget</div><div class="kpi-v">${rp(s.sisa)}</div>${s.obWait ? `<div class="kpi-s"><span class="tag tag-ob">Overbudget</span> menunggu approval ${rp(s.obWait)}</div>` : ''}</div></div>`;
  const rowGear = (r, view, cancel) => gearMenu(r, [[view, 'Lihat']].concat(view === 'pb-view' && pbCanPrint(r) ? [['pb-print', 'Print Pengajuan']] : [])
    .concat(r.status === 'menunggu' && r.by === state.me ? [[cancel, 'Batalkan', true]] : []));
  const viewPbProg = () => {
    const pj = pjById(state.pbPj); if (!pj) { state.view = 'pb'; return viewPb(); }
    if (!seeAllData() && !inTim(pj)) return `${pageHead('Pengajuan Biaya', 'Program ini bukan program terkait Anda.', 'PB-FR-20')}<div class="notice"><span>Anda tidak termasuk tim program ${esc(pj.nomor)}.</span><button class="btn btn-ghost sm" data-act="pb-back">Kembali</button></div>`;
    const can2 = canAjukan(pj);
    const blok = kat => {
      const s = pbSum(pj, kat), list = pbOf(pj).filter(p => p.kat === kat);
      const btn = (act, l, cls) => can2 ? `<button class="btn ${cls} sm" data-act="${act}" data-id="${pj.id}" data-kat="${kat}">${l}</button>` : '';
      return `<section class="card pad ivc-sec"><div class="pb-blok-h"><p class="ivc-sec-h">Pengajuan ${PB_KAT[kat]}</p>${kpi3(s)}</div>
        <div class="pb-btns">${btn('pb-add', '+ Add Pengajuan', 'btn-accent')}${can2 ? '<span class="hint">Jenis Kasbon / Direct Payment dipilih di form</span>' : (pj.closed ? '<span class="hint">Program sudah Closed — tidak dapat diajukan lagi.</span>' : '<span class="hint">Anda tidak punya hak Add Pengajuan Biaya (Role & Permission).</span>')}</div>
        <div class="table-wrap"><table class="table"><thead><tr><th class="num">No</th><th>No. Pengajuan</th><th>Deskripsi</th><th class="money">Total</th><th>Jenis</th><th>Request By</th><th>Status</th><th>Tanggal</th><th class="act">Option</th></tr></thead><tbody>
          ${list.length ? list.map((p, i) => `<tr class="${p.status === 'batal' || p.status === 'ditolak' ? 'is-off' : ''}"><td class="num">${i + 1}</td><td class="nowrap"><span class="code">${esc(p.nomor)}</span>${p.ob > 0 ? '<br>' + pbObTag(p) : ''}</td><td>${esc(p.desk)}</td><td class="money">${pbTotCell(p)}</td>
            <td>${pbJenisTag(p.jenis)}</td><td>${esc(userName(p.by))}</td><td class="nowrap">${pbBadge(p.status)}</td><td class="nowrap">${tglPanjang(p.tanggal)}${pbButuhTxt(p)}</td><td class="act">${rowGear(p, 'pb-view', 'pb-cancel')}</td></tr>`).join('')
            : '<tr><td colspan="9" class="empty">Belum ada pengajuan.</td></tr>'}</tbody></table></div></section>`;
    };
    return `<div class="pf-formbar"><button type="button" class="btn btn-ghost sm" data-act="pb-back">← Kembali</button><h2>Pengajuan ${esc(pj.nomor)}</h2><span class="ref">PB-FR-03, PB-FR-04</span></div>
      ${pbHead(pj)}${pj.closed ? `<div class="notice"><span>Program ini sudah <b>Closed</b> (Manage Peserta) — tidak dapat diajukan biaya lagi; pengajuan yang ada tetap dapat dilihat.</span></div>` : ''}${blok('fixed')}${blok('variable')}
      <p class="hint">Menyusul: pencairan oleh Finance, pelaporan realisasi, jurnal. Program yang sudah <b>Closed</b> (Manage Peserta) tidak dapat diajukan lagi.</p>`;
  };

  // Form Add Pengajuan (PB-FR-05 – PB-FR-11): satu tombol, jenis dipilih di form.
  function pbForm(pj, kat) {
    if (!canAjukan(pj)) return toast('Anda tidak punya hak mengajukan untuk program ini', 'warn');
    state.pbf = { pj: pj.id, kat, jenis: '', d: { desk: '', butuh: '', bank: '', norek: '', nmRek: '', rows: {}, files: [], nb: [], obAlasan: '' } };
    state.view = 'pbForm'; render(); window.scrollTo(0, 0);
  }
  function pbSetJenis(j) {
    const F = state.pbf, d = F.d; F.jenis = j;
    if (j === 'kasbon' && !d.bank && !d.norek) {
      const last = db.pb.filter(p => p.by === state.me && p.jenis === 'kasbon').slice(-1)[0];
      Object.assign(d, last ? { bank: last.bank, norek: last.norek, nmRek: last.nmRek } : { nmRek: meUser().nama || '' });
    }
    render();
  }
  const pbRowCalc = (it, r) => { const qty = Number(r.qty) || 0, harga = r.harga === undefined ? it.harga : Number(r.harga) || 0; return { qty, harga, total: Math.round(qty * harga) }; };
  const viewPbForm = () => {
    if (!state.pbf) { state.view = 'pb'; return viewPb(); }
    const F = state.pbf, pj = pjById(F.pj), d = F.d, items = pbItems(pj, F.kat), me = meUser(), katSisa = sumBy(items, 'sisa');
    // Item di luar costing yang pernah diajukan tidak dapat dipilih lagi; kebutuhan berikutnya diinput ulang (keputusan 02-12-2026).
    const pilih = items.filter(it => !it.baru);
    const sec = (n, title, hint, body) => `<section class="card pad ivc-sec"><p class="ivc-sec-h"><span class="ivc-no">${n}</span>${title}${hint ? ` <span class="muted">${hint}</span>` : ''}</p>${body}</section>`;
    const jenisPick = Object.keys(PB_JENIS).map(j => `<label class="pb-radio ${F.jenis === j ? 'on' : ''}"><input type="radio" name="jenis" value="${j}" ${F.jenis === j ? 'checked' : ''}> <b>${PB_JENIS[j]}</b><small>${j === 'kasbon' ? 'uang muka ke rekening pengaju' : 'bayar langsung ke rekening vendor / penerima'}</small></label>`).join('');
    const s1 = sec(1, 'Data Pengajuan', 'Request By dan tanggal dari sistem', `<div class="grid3">
      ${field('Jenis Pengajuan' + req, `<div class="pb-radios">${jenisPick}</div><span class="hint">Pengajuan PO tidak ada</span>`, '', 'span2')}
      ${field('Kategori', `<div class="static">${PB_KAT[F.kat]}</div>`)}
      ${field('Request By', `<div class="static">${esc(me.nama || '—')}</div>${inTim(pj) ? '' : `<span class="warn"><i>!</i>${esc(me.nama || 'User')} bukan tim program ini</span>`}`)}
      ${field('Tanggal', `<input class="input" value="${tglPanjang(todayIso)}" readonly>`)}
      ${field('Tanggal dibutuhkan' + req, `<input class="input" type="date" name="butuh" value="${esc(d.butuh)}" min="${todayIso}"><span class="hint">Kapan dana dibutuhkan; ikut tampil sampai pembayaran</span>`)}
      ${field('Deskripsi / Keterangan' + req, `<textarea class="input" name="desk" rows="2" placeholder="Deskripsi / Keterangan">${esc(d.desk)}</textarea>`, '', 'span3')}</div>`);
    const s2 = sec(2, 'Informasi Pengajuan', 'posisi budget per item', `<div class="table-wrap"><table class="table pb-info"><thead>
      <tr><th rowspan="2">No.</th><th rowspan="2">Item</th><th colspan="3" class="grp">Estimasi</th><th colspan="2" class="grp">Terpakai</th><th rowspan="2" class="money">Overbudget<br>disetujui</th><th rowspan="2" class="money">Sisa</th></tr>
      <tr><th class="money">Qty</th><th class="money">Price / Unit</th><th class="money">Total Budget</th><th class="money">Qty</th><th class="money">Total Terpakai</th></tr></thead><tbody>
      ${items.map((it, i) => `<tr><td>${i + 1}</td><td>${esc(it.item)}${it.baru ? ' <span class="tag tag-ob">di luar costing</span>' : `<br><span class="muted">${esc(it.satuan)}</span>`}</td><td class="money">${it.baru ? '—' : fmtQty(it.qty)}</td><td class="money">${rp(it.harga)}</td><td class="money">${it.baru ? '—' : rp(it.est)}</td>
        <td class="money">${fmtQty(it.usedQty)}</td><td class="money">${it.usedTot ? rp(it.usedTot) : '—'}</td><td class="money">${it.obTot ? rp(it.obTot) : '—'}</td><td class="money"><b class="${it.sisa <= 0 ? 'neg' : ''}">${rp(it.sisa)}</b></td></tr>`).join('')}</tbody>
      <tfoot><tr><td colspan="4"><b>Total</b></td><td class="money"><b>${rp(sumBy(items, 'est'))}</b></td><td></td><td class="money"><b>${rp(sumBy(items, 'usedTot'))}</b></td><td class="money"><b>${rp(sumBy(items, 'obTot'))}</b></td><td class="money"><b>${rp(sumBy(items, 'sisa'))}</b></td></tr></tfoot></table></div>
      <span class="hint">Budget dari Penjualan Program Final — Event = 1, Day = durasi, Peserta/Event = target peserta, Peserta/Day = peserta × durasi; program dengan beberapa Master Program memakai durasi dan target Master Program pemilik item. Terpakai = pengajuan Menunggu Approval + Disetujui. Overbudget disetujui menambah budget item.</span>`);
    const calc = pbObCalc(items, d);
    const s3 = sec(3, 'Pengajuan', `isi Qty; Price / Unit boleh berbeda. Sisa ${PB_KAT[F.kat]} ${rp(katSisa)}`, `<div class="table-wrap"><table class="table pb-in"><thead><tr><th>No.</th><th>Item</th><th class="money">Sisa</th><th class="money">Qty</th><th class="money">Price / Unit</th><th class="money">Total Pengajuan</th></tr></thead><tbody>
      ${pilih.map((it, i) => { const r = d.rows[it.key] || {}, c = pbRowCalc(it, r);
        return `<tr><td>${i + 1}</td><td>${esc(it.item)}<br><span class="muted">${it.baru ? 'di luar costing' : `${esc(it.satuan)} · sisa qty ${fmtQty(it.sisaQty)}`}</span></td><td class="money">${rp(it.sisa)}</td>
          <td class="money"><div class="field"><input class="input sm" type="number" min="0" step="0.5" name="q-${it.key}" value="${r.qty || ''}" placeholder="0"></div></td>
          <td class="money"><div class="field">${moneyIn(`name="h-${it.key}"`, c.harga)}</div></td>
          <td class="money"><b id="pbt-${it.key}">${c.total ? rp(c.total) : '—'}</b><br><span class="pb-over" id="pbo-${it.key}" ${c.total > it.sisa ? '' : 'hidden'}>melebihi sisa item</span></td></tr>`; }).join('')}
      ${d.nb.map((n, i) => `<tr class="pb-nb"><td>${pilih.length + i + 1}</td><td><div class="field"><input class="input sm" name="nbn-${i}" value="${esc(n.nama || '')}" maxlength="100" placeholder="Nama item di luar costing"></div><span class="tag tag-ob">di luar costing</span> <button type="button" class="btn btn-ghost sm" data-nbdel="${i}">Hapus</button></td><td class="money muted">-</td>
          <td class="money"><div class="field"><input class="input sm" type="number" min="0" step="0.5" name="nbq-${i}" value="${n.qty || ''}" placeholder="0"></div></td>
          <td class="money"><div class="field">${moneyIn(`name="nbh-${i}"`, n.harga || '')}</div></td><td class="money"><b id="nbt-${i}">${calc.nb[i].total ? rp(calc.nb[i].total) : '—'}</b></td></tr>`).join('')}</tbody>
      <tfoot><tr><td colspan="6"><button type="button" class="btn btn-outline sm" id="pb-nb-add">+ Item di luar costing</button> <span class="hint">nilainya seluruhnya dihitung sebagai overbudget; item di luar costing diinput ulang setiap kali dibutuhkan</span></td></tr>
        <tr><td colspan="5"><b>Grand Total</b></td><td class="money"><b id="pb-grand">${rp(calc.total)}</b></td></tr>
        <tr><td colspan="5">Sisa ${PB_KAT[F.kat]} <span class="muted">· setelah pengajuan ini</span></td><td class="money">${rp(katSisa)}<br><b id="pb-after">${rp(katSisa - (calc.total - calc.ob))}</b></td></tr></tfoot></table></div>
      <div class="pb-obbox" id="pb-obbox" ${calc.ob > 0 ? '' : 'hidden'}><p class="pb-obbox-h"><span class="tag tag-ob">Overbudget</span> <b id="pb-obnom">${rp(calc.ob)}</b> <span class="muted" id="pb-obdet">${pbObDet(calc)}</span></p>
        ${field('Alasan overbudget' + req, `<textarea class="input" name="obAlasan" rows="2" maxlength="300" placeholder="Mengapa biaya ini melebihi budget">${esc(d.obAlasan)}</textarea>`)}
        <span class="hint">Disetujui sekali bersama pengajuan ini. Selama menunggu, nominal overbudget dicatat terpisah (sisa tidak minus); setelah disetujui, budget ${PB_KAT[F.kat]} bertambah sebesar nominal overbudget.</span></div>
      <span class="hint">Grand Total boleh melebihi sisa ${PB_KAT[F.kat]}. Kelebihannya menjadi <b>overbudget</b> dan wajib diberi alasan.</span><div class="field" id="pb-err"></div>`);
    const dp = F.jenis === 'dp';
    const s4 = sec(4, dp ? 'Rekening Penerima & Bukti Tagihan' : 'Rekening Tujuan & Bukti', !F.jenis ? 'pilih jenis pengajuan dahulu' : dp ? 'rekening vendor / penerima; bukti tagihan wajib' : 'rekening pengaju; bukti opsional', `<div class="grid2">
      <div>${field('Bank' + req, `<input class="input" name="bank" value="${esc(d.bank)}" placeholder="mis. BCA">`)}
        ${field('No. Rekening' + req, `<input class="input" name="norek" value="${esc(d.norek)}" inputmode="numeric" placeholder="Nomor rekening">`)}
        ${field('Nama Rekening' + req, `<input class="input" name="nmRek" value="${esc(d.nmRek)}" placeholder="Atas nama">`)}</div>
      <div>${field('Bukti Penggunaan' + (dp ? req : ' <span class="muted">(opsional untuk Kasbon)</span>'), `<label class="pb-drop"><input type="file" name="files" multiple accept=".pdf,.jpg,.jpeg,.png" hidden><b>Tarik &amp; letakkan file di sini</b> atau klik untuk memilih file<span class="hint">PDF, JPG, PNG · maks. 5 MB per file</span></label>
        <div class="hint" id="pb-files">${d.files.length ? esc(d.files.join(', ')) : 'Belum ada file'}</div>`)}</div></div>`);
    return `<div class="pf-formbar"><button type="button" class="btn btn-ghost sm" data-act="pbf-back">← Kembali</button><h2>Add Pengajuan — ${PB_KAT[F.kat]}</h2><span class="ref">PB-FR-05 – PB-FR-11</span></div>
      ${pbHead(pj)}<form id="pb-page" novalidate>${s1}${s2}${s3}${s4}
      <div class="form-actions"><button type="button" class="btn btn-ghost" data-act="pbf-back">Back</button><button type="submit" class="btn btn-primary">Save</button></div></form>`;
  };
  function pbBind() {
    const form = $('#pb-page'); if (!form) return;
    const F = state.pbf, d = F.d, pj = pjById(F.pj), items = pbItems(pj, F.kat);
    const refresh = () => { const c = pbObCalc(items, d);
      items.forEach(it => { const t = pbRowCalc(it, d.rows[it.key] || {}).total, el = $('#pbt-' + it.key), o = $('#pbo-' + it.key);
        if (el) el.textContent = t ? rp(t) : '—'; if (o) o.hidden = !(t > it.sisa); });
      c.nb.forEach((n, i) => { const el = $('#nbt-' + i); if (el) el.textContent = n.total ? rp(n.total) : '—'; });
      $('#pb-grand').textContent = rp(c.total); const katSisa = sumBy(items, 'sisa'), af = $('#pb-after'); af.textContent = rp(katSisa - (c.total - c.ob));
      $('#pb-obbox').hidden = !(c.ob > 0); $('#pb-obnom').textContent = rp(c.ob); $('#pb-obdet').textContent = pbObDet(c); };
    form.addEventListener('input', e => {
      const t = e.target, n = t.name || '', m = n.match(/^nb([nqh])-(\d+)$/);
      if (n.startsWith('q-') || n.startsWith('h-')) { const k = n.slice(2), r = d.rows[k] = d.rows[k] || {};
        if (n[0] === 'q') r.qty = t.value; else r.harga = num(digits(t.value)); refresh(); }
      else if (m) { const x = d.nb[+m[2]]; if (m[1] === 'n') x.nama = t.value; else if (m[1] === 'q') x.qty = t.value; else x.harga = num(digits(t.value)); refresh(); }
      else if (['desk', 'butuh', 'bank', 'norek', 'nmRek', 'obAlasan'].includes(n)) d[n] = t.value;
    });
    form.addEventListener('click', e => {
      if (e.target.id === 'pb-nb-add') { d.nb.push({ nama: '', qty: '', harga: '' }); render(); const el = $(`[name="nbn-${d.nb.length - 1}"]`); if (el) el.focus(); }
      const del = e.target.closest('[data-nbdel]'); if (del) { d.nb.splice(+del.dataset.nbdel, 1); render(); }
    });
    form.addEventListener('change', e => {
      if (e.target.name === 'jenis') pbSetJenis(e.target.value);
      else if (e.target.name === 'files') { d.files = fileSimpan([...e.target.files]).map(f => f.name); $('#pb-files').textContent = d.files.join(', ') || 'Belum ada file'; }
    });
    form.addEventListener('submit', e => {
      e.preventDefault();
      form.querySelectorAll('.has-err').forEach(el => el.classList.remove('has-err'));
      form.querySelectorAll('.err').forEach(el => el.remove());
      const f = form.elements; let ok = true;
      if (!F.jenis) ok = invalid(form.querySelector('.pb-radios'), 'Pilih jenis pengajuan: Kasbon atau Direct Payment');
      if (!d.desk.trim()) ok = invalid(f.desk, 'Deskripsi wajib diisi');
      if (!d.butuh) ok = invalid(f.butuh, 'Tanggal dibutuhkan wajib diisi');
      else if (d.butuh < todayIso) ok = invalid(f.butuh, 'Tanggal dibutuhkan tidak boleh sebelum hari ini');
      const its = pbItems(pj, F.kat), calc = pbObCalc(its, d);
      its.forEach(it => { if (pbRowCalc(it, d.rows[it.key] || {}).qty < 0) ok = invalid(f[`q-${it.key}`], 'Qty tidak boleh minus'); });
      const rows = calc.rows.map(r => ({ key: r.it.key, item: r.it.item, qty: r.qty, harga: r.harga, total: r.total, ob: r.ob }));
      calc.nb.forEach((x, i) => { if (!x.nama && !x.qty && !x.harga) return;
        if (!x.nama) { ok = invalid(f[`nbn-${i}`], 'Nama item wajib diisi'); return; }
        if (!(x.qty > 0 && x.harga > 0)) { ok = invalid(f[`nbq-${i}`], 'Isi Qty dan Price / Unit'); return; }
        rows.push({ key: 'n' + uid(), item: x.nama, baru: true, qty: x.qty, harga: x.harga, total: x.total, ob: x.total }); });
      const obNom = sumBy(rows, 'ob');
      if (!rows.length) { ok = false; $('#pb-err').innerHTML = '<div class="err"><i>!</i>Isi Qty minimal satu item.</div>'; }
      if (obNom > 0 && !d.obAlasan.trim()) ok = invalid(f.obAlasan, 'Alasan overbudget wajib diisi');
      if (!d.bank.trim()) ok = invalid(f.bank, 'Bank wajib diisi');
      if (!d.norek.trim()) ok = invalid(f.norek, 'No. Rekening wajib diisi');
      if (!d.nmRek.trim()) ok = invalid(f.nmRek, 'Nama Rekening wajib diisi');
      if (F.jenis === 'dp' && !d.files.length) ok = invalid(f.files, 'Bukti tagihan wajib untuk Direct Payment');
      if (!ok) { toast('Lengkapi isian yang wajib', 'warn'); return; }
      const rec = { id: uid(), nomor: lmiNo(PB_KODE[F.jenis], todayIso), pj: pj.id, kat: F.kat, jenis: F.jenis, tanggal: todayIso, butuh: d.butuh, desk: d.desk.trim(), items: rows, total: sumBy(rows, 'total'),
        bank: d.bank.trim(), norek: d.norek.trim(), nmRek: d.nmRek.trim(), files: d.files, status: 'menunggu', by: state.me, apprBy: '', apprAt: '', alasanTolak: '', ob: obNom, obAlasan: obNom > 0 ? d.obAlasan.trim() : '' };
      db.pb.push(rec); toast(`${PB_JENIS[F.jenis]} ${rec.nomor} diajukan: ${rp(rec.total)}${obNom ? ` (overbudget ${rp(obNom)})` : ''}, menunggu approval Manajemen`);
      state.pbf = null; state.pbPj = pj.id; go('pbProg');
    });
  }

  // Lihat / proses approval (PB-FR-14, PB-FR-15, PB-FR-18).
  const pbRiwayat = r => {
    const li = [`Diajukan <b>${esc(userName(r.by))}</b> · ${tglPanjang(r.tanggal)}${r.ob > 0 ? ` · termasuk overbudget <b>${rp(r.ob)}</b>` : ''}`];
    if (PB_OK.includes(r.status)) li.push(`Disetujui <b>${esc(userName(r.apprBy))}</b> · ${esc(r.apprAt)} · Waiting Payment${r.ob > 0 ? ` · budget ${PB_KAT[r.kat]} bertambah ${rp(r.ob)}` : ''}`);
    if (r.status === 'paid') li.push(`Paid, ditandai <b>${esc(userName(r.paidBy))}</b> · tanggal bayar ${tglPanjang(r.paidAt)}${r.paidKet ? ` · ${esc(r.paidKet)}` : ''}`);
    if (r.status === 'ditolak') li.push(`Ditolak <b>${esc(userName(r.apprBy))}</b> · ${esc(r.apprAt)} · alasan: ${esc(r.alasanTolak)}`);
    if (r.status === 'batal') li.push(r.alasanBatal || 'Dibatalkan pengaju');
    return `<ol class="pb-hist">${li.map(x => `<li>${x}</li>`).join('')}</ol>`; };
  function pbDetailBody(r) {
    const pj = pjById(r.pj), s = pbSum(pj, r.kat), ob = r.ob > 0;
    return `<div class="summary">${sumRow('No. Program', `${jenisTag(pj.jenis)} <span class="code">${esc(pj.nomor)}</span> · ${esc(paketOf(mpOf(pj)).judul)}`)}
      ${sumRow('No. Pengajuan', `<span class="code">${esc(r.nomor)}</span> ${pbJenisTag(r.jenis)}${pbObTag(r)} · ${PB_KAT[r.kat]}`)}${sumRow('Status', pbBadge(r.status))}${sumRow('Progres', pbProgress(r))}
      ${sumRow('Deskripsi', esc(r.desk))}${sumRow('Tanggal dibutuhkan', r.butuh ? tglPanjang(r.butuh) : '<span class="muted">tidak diisi</span>')}${sumRow('Request By', esc(userName(r.by)))}
      ${ob ? sumRow('Overbudget', `<b class="pb-obnom">${rp(r.ob)}</b> <span class="muted">· dalam budget ${rp(r.total - r.ob)}</span><br>Alasan: ${esc(r.obAlasan)}`) : ''}
      ${sumRow('Rekening tujuan', `${esc(r.bank)} · ${esc(r.norek)} · a.n. ${esc(r.nmRek)}`)}${sumRow('Bukti', fileLinks(r.files))}
      ${sumRow(`Posisi budget ${PB_KAT[r.kat]}`, `Budget ${rp(s.budget)}${s.ob ? ` (termasuk overbudget disetujui ${rp(s.ob)})` : ''} · Aktual ${rp(s.used)} · Sisa ${rp(s.sisa)}`)}</div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Item</th><th class="money">Qty</th><th class="money">Price / Unit</th><th class="money">Total</th>${ob ? '<th class="money">Overbudget</th>' : ''}</tr></thead><tbody>
      ${r.items.map(d => `<tr><td>${esc(d.item)}${d.baru ? ' <span class="tag tag-ob">di luar costing</span>' : ''}</td><td class="money">${fmtQty(d.qty)}</td><td class="money">${rp(d.harga)}</td><td class="money">${rp(d.total)}</td>${ob ? `<td class="money">${d.ob ? `<span class="pb-obnom">${rp(d.ob)}</span>` : '—'}</td>` : ''}</tr>`).join('')}</tbody>
      <tfoot><tr><td colspan="3"><b>Total</b></td><td class="money"><b>${rp(r.total)}</b></td>${ob ? `<td class="money"><b class="pb-obnom">${rp(r.ob)}</b></td>` : ''}</tr></tfoot></table></div>
      <p class="qtn-h">Riwayat status</p>${pbRiwayat(r)}`;
  }
  const pbView = r => openModal({ title: `${PB_JENIS[r.jenis]} ${esc(r.nomor)}`, wide: true, info: true,
    body: pbDetailBody(r) + (pbCanPrint(r) ? `<p class="hint"><button type="button" class="btn btn-outline sm" data-act="pb-print" data-id="${r.id}">Print Pengajuan</button> Cetak rincian pengajuan beserta budget, aktual, dan sisa budget.</p>` : '') });
  function pbProcess(r) {
    if (!canApprove()) return toast('Anda tidak punya hak Manage di Approval Pengajuan (Role & Permission)', 'warn');
    if (r.by === state.me) return toast('Pengaju tidak dapat memproses pengajuannya sendiri', 'warn');
    openModal({ title: `Approval ${PB_JENIS[r.jenis]} ${esc(r.nomor)}`, wide: true, saveLabel: 'Simpan Keputusan',
      body: `${r.ob > 0 ? `<div class="notice"><span><span class="tag tag-ob">Overbudget</span> Pengajuan ini melebihi budget <b>${rp(r.ob)}</b> (dalam budget ${rp(r.total - r.ob)}). Bila disetujui, budget ${PB_KAT[r.kat]} bertambah ${rp(r.ob)}. Bila ditolak, seluruh pengajuan ditolak.</span></div>` : ''}${pbDetailBody(r)}<div class="grid2">${field('Keputusan' + req, '<select class="input" name="kep"><option value="setuju">Setujui</option><option value="tolak">Tolak</option></select>')}
        ${field('Alasan tolak', '<textarea class="input" name="alasan" rows="2" placeholder="Wajib bila ditolak"></textarea>')}</div>`,
      onSave: f => {
        if (f.kep.value === 'tolak' && !f.alasan.value.trim()) return invalid(f.alasan, 'Alasan wajib bila ditolak');
        Object.assign(r, { status: f.kep.value === 'setuju' ? 'disetujui' : 'ditolak', apprBy: state.me, apprAt: isoNow().slice(0, 16), alasanTolak: f.kep.value === 'tolak' ? f.alasan.value.trim() : '' });
        toast(`${r.nomor} ${r.status === 'disetujui' ? `disetujui${r.ob > 0 ? `; budget ${PB_KAT[r.kat]} bertambah ${rp(r.ob)}` : ''}` : 'ditolak'}`);
      } });
  }
  function pbCancel(r) {
    openModal({ title: 'Batalkan pengajuan', danger: true, saveLabel: 'Batalkan', cancelLabel: 'Kembali',
      body: `<p style="margin:0 0 14px">Batalkan <b>${esc(r.nomor)}</b> (${rp(r.total)})? Budget yang dipesan kembali tersedia. Tindakan ini tidak dapat diurungkan.</p>`,
      onSave: () => { r.status = 'batal'; toast(`${r.nomor} dibatalkan`); } });
  }

  // Print Pengajuan (PB-FR-24): cukup sudah disetujui (Waiting Payment / Paid), sambil menunggu menu payment.
  // Format mengikuti input/Contoh print out.pdf (input/Invoice & Pengajuan/2026-11-30-format-print-pengajuan/): halaman 1 rincian
  // pengajuan, halaman berikutnya lampiran pengajuan. Angka budget dihitung pada tanggal cetak (Q-PB-18).
  const pbCanPrint = r => r.status === 'disetujui' || r.status === 'paid';
  const QPBPRINT = QPB(18, 'Format mengikuti Contoh print out. Lampiran = unggahan pengaju saja, bukan dari SO / quotation; tanda tangan apa adanya dulu (jawaban 30-11-2026). Masih perlu dikonfirmasi: posisi budget dihitung per tanggal cetak atau dibekukan saat disetujui. Overbudget ikut tercetak sebagai bagian pengajuan (01-12-2026).');
  const pbNum = n => (Math.round(Number(n) || 0)).toLocaleString('id-ID');
  const pbPrinted = r => { const d = new Date(), p = x => String(x).padStart(2, '0');
    return `Printed by : ${esc(meName())}, ${d.toLocaleDateString('id-ID', { weekday: 'long' })}, ${tglPanjang(isoNow().slice(0, 10))} [${p(d.getHours())}:${p(d.getMinutes())}:${p(d.getSeconds())}] / ${esc(r.nomor)}`; };
  // Lampiran = berkas Upload Bukti dari pengaju (bukan dokumen SO / quotation). Gambar (JPG/PNG) tampil di halamannya sendiri; PDF digabung ke hasil cetak oleh server (di mockup diwakili halaman penanda).
  const pbLampPage = (r, nama, i, n) => {
    const blob = typeof FILE_BLOB !== 'undefined' && FILE_BLOB.get(nama), img = /\.(jpe?g|png)$/i.test(nama) && blob;
    return `<section class="pdf-page pbp"><p class="pbp-sub">Lampiran ${i} dari ${n}: <b>${esc(nama)}</b></p>
      <div class="pbp-lamp">${img ? `<img src="${URL.createObjectURL(blob)}" alt="Lampiran ${esc(nama)}">`
        : `<div class="pbp-lamp-ph">Isi berkas <b>${esc(nama)}</b> dicetak di halaman ini.<br>Berkas PDF digabung halaman per halaman ke hasil cetak.</div>`}</div>
      <div class="pbp-foot">${pbPrinted(r)}</div></section>`;
  };
  function pagePengajuan(r) {
    const pj = pjById(r.pj), t = timOf(pj), c = pj.jenis === 'b2b' ? companyOf(pj) : null;
    const s = pbSum(pj, r.kat), items = pbItems(pj, r.kat), kat = PB_KAT[r.kat], jenis = PB_JENIS[r.jenis];
    const cust = pj.jenis === 'b2b' ? (c || {}).nama || '-' : 'Public';
    const appr = r.apprAt ? `${tglPanjang(r.apprAt.slice(0, 10))} ${r.apprAt.slice(11, 16)}` : '';
    const apprRole = (typeof roleOf === 'function' && roleOf(db.user.find(u => u.id === r.apprBy) || {})) || 'Manajemen';
    const rows = r.items.map((d, i) => {
      const x = items.find(it => it.key === d.key) || { qty: 0, harga: d.harga, budget: 0, sisa: -d.total, sisaQty: 0 };
      return `<tr><td class="c">${i + 1}</td><td>${esc(d.item)}${d.baru ? ' (di luar costing)' : ''}${d.ob ? ` <b>[Overbudget ${pbNum(d.ob)}]</b>` : ''}</td><td class="r">${fmtQty(x.qty + (x.obQty || 0))}</td><td class="r">${pbNum(x.harga)}</td><td class="r">${pbNum(x.budget)}</td>
        <td class="r">${fmtQty(d.qty)}</td><td class="r">${pbNum(d.harga)}</td><td class="r">${pbNum(d.total)}</td><td class="r">${fmtQty(x.sisaQty)}</td><td class="r">${pbNum(x.sisa)}</td></tr>`;
    }).join('');
    const kv = list => `<table>${list.map(([k, v]) => `<tr><th>${k}</th><td>${v}</td></tr>`).join('')}</table>`;
    const ttd = (lbl, nama, tgl) => `<div><b>${lbl}</b><u>${nama ? esc(nama) : '&nbsp;'.repeat(28)}</u><br>${tgl || '&nbsp;'}</div>`;
    const lamp = r.files || [];
    return `<section class="pdf-page pbp">
      <h1>Print ${jenis} - ${esc(r.nomor)}</h1>
      <div class="pbp-head">${kv([['No. Program', esc(pj.nomor)], ['Customer', esc(cust)], ['Address', esc((c || {}).alamat || '-')], ['Program', esc(paketOf(mpOf(pj)).judul)], ['Keterangan', esc(r.desk)], ['Dibutuhkan', r.butuh ? tglPanjang(r.butuh) : '-']])}
        ${kv([['Trainer', esc((t.trainer || {}).nama || '-')], ['Sales', t.sales.length ? esc(t.sales.map(userName).join(', ')) : '-'], ['Waktu', `(${tglPanjang(pj.tglMulai)}) - (${tglPanjang(pj.tglSelesai)})`], ['Lokasi', esc(pj.lokasi || '-')], ['Keperluan', `${esc(cust)}, ${esc(pj.nomor)}, ${jenis} ${kat}`]])}</div>
      <p class="pbp-sub">List Item ${kat}</p>
      <table class="pbp-tbl"><thead><tr><th rowspan="2">No.</th><th rowspan="2">Item</th><th colspan="2">Estimasi</th><th rowspan="2">Total Budget</th><th colspan="3">Pengajuan</th><th rowspan="2">Sisa Qty</th><th rowspan="2">Sisa Budget</th></tr>
        <tr><th>Qty</th><th>Price / Unit</th><th>Qty</th><th>Price / Unit</th><th>Total Pengajuan</th></tr></thead>
        <tbody>${rows}<tr><td colspan="2" class="r">Total</td><td></td><td></td><td></td><td class="r">${fmtQty(sumBy(r.items, 'qty'))}</td><td></td><td class="r">${pbNum(r.total)}</td><td></td><td></td></tr></tbody></table>
      <table class="pbp-tbl pbp-pos"><tr><th>Budget ${kat}</th><th>Aktual ${kat} (termasuk pengajuan ini)</th><th>Nominal pengajuan ini</th><th>Sisa Budget ${kat}</th></tr>
        <tr><td class="r">${pbNum(s.budget)}</td><td class="r">${pbNum(s.used)}</td><td class="r">${pbNum(r.total)}</td><td class="r">${pbNum(s.sisa)}</td></tr></table>
      ${r.ob > 0 ? `<p class="pbp-ob"><b>OVERBUDGET ${pbNum(r.ob)}</b> (dalam budget ${pbNum(r.total - r.ob)}). Alasan: ${esc(r.obAlasan)}</p>` : ''}
      <div class="pbp-bawah"><table class="pbp-bank"><tr><th>Bank</th><td>: ${esc(r.bank)}</td></tr><tr><th>Bank Number</th><td>: ${esc(r.norek)}</td></tr><tr><th>Account Name</th><td>: ${esc(r.nmRek)}</td></tr></table>
        <div class="pbp-sign">${ttd('Mengajukan', userName(r.by), tglPanjang(r.tanggal))}${ttd('Mengetahui', userName(r.apprBy), tglPanjang(r.apprAt.slice(0, 10)))}${ttd('Mengetahui', '', '')}</div></div>
      <table class="pbp-appr"><tr><th>Tgl Approve ${jenis} oleh ${esc(apprRole)}</th><td>:</td><th>${appr}</th></tr></table>
      <p class="pbp-note">Posisi budget per ${tglPanjang(todayIso)}. Lampiran: ${lamp.length ? `${lamp.length} berkas, dicetak di halaman berikutnya` : 'tidak ada'}.</p>
      <div class="pbp-foot">${pbPrinted(r)}</div></section>${lamp.map((f, i) => pbLampPage(r, f, i + 1, lamp.length)).join('')}`;
  }
  function pbPrint(r) {
    if (!pbCanPrint(r)) return toast('Hanya pengajuan yang sudah disetujui yang dapat dicetak', 'warn');
    openModal({ title: `Print ${PB_JENIS[r.jenis]} ${esc(r.nomor)}`, wide: 'x', cancelLabel: 'Tutup', saveLabel: 'Cetak',
      body: pdfWrap(pagePengajuan(r), `${PB_JENIS[r.jenis]} ${esc(r.nomor)} · format mengikuti Contoh print out · lampiran ${(r.files || []).length}${QPBPRINT}`),
      onMount: pdfMount,
      onSave: () => { logAct('Pengajuan Biaya', 'Pengajuan', 'Cetak', r.nomor, r.id, `Cetak ${PB_JENIS[r.jenis]} ${r.nomor}`); toast(`${r.nomor} dicetak (mockup)`); } });
  }

  // Approval Pengajuan (PB-FR-14): 1 level, hak Manage di menu ini (default Manajemen).
  const viewPbAppr = () => `${pageHead('Approval Pengajuan Biaya', 'Pengajuan Kasbon / Direct Payment yang <b>Menunggu Approval</b>, termasuk yang <b>overbudget</b>. Approval 1 level oleh Manajemen; alasan wajib bila ditolak. Overbudget yang disetujui menambah budget kategori. Pencairan oleh Finance menyusul.', 'PB-FR-12, PB-FR-14, PB-FR-15')}
      ${canApprove() ? '' : '<div class="notice"><span>Anda dapat melihat daftar, tetapi tidak punya hak <b>Manage</b> (proses approval) di Role & Permission.</span></div>'}
      <div class="card">${toolbar('Cari nomor pengajuan, program, pengaju…', false)}<div id="list">${listPbAppr()}</div></div>`;
  function listPbAppr() {
    const rows = db.pb.filter(r => r.status === 'menunggu' && matches([r.nomor, pjById(r.pj).nomor, userName(r.by), r.desk, r.obAlasan]));
    return listBlock(rows, [
      NO_COL,
      { label: 'No. Pengajuan', cls: 'nowrap', render: r => `<span class="code">${esc(r.nomor)}</span>${pbObTag(r)}<br><span class="muted">${tglPanjang(r.tanggal)}</span>${pbButuhTxt(r)}` },
      { label: 'No. Program', cls: 'nowrap', render: r => { const pj = pjById(r.pj); return `${jenisTag(pj.jenis)} <span class="code">${esc(pj.nomor)}</span><br><span class="muted">${esc(paketOf(mpOf(pj)).judul)}</span>`; } },
      { label: 'Kategori / Jenis', render: r => `${PB_KAT[r.kat]}<br>${pbJenisTag(r.jenis)}` },
      { label: 'Deskripsi', render: r => `${esc(r.desk)}${r.ob > 0 ? `<br><span class="muted">Alasan overbudget: ${esc(r.obAlasan)}</span>` : ''}` },
      { label: 'Total', cls: 'money', render: pbTotCell },
      { label: 'Request By', render: r => esc(userName(r.by)) },
      { label: 'Action', cls: 'act', render: r => gearMenu(r, [['pb-view', 'Lihat']].concat(canApprove() && r.by !== state.me ? [['pb-proc', 'Proses (Setujui / Tolak)']] : [])) }
    ]);
  }
  // ---------- Expense Report (ER-FR-01 – ER-FR-16) ----------
  // Sumber: input/Invoice & Pengajuan/2026-11-30-expense-report/ dan 2026-12-01-expense-report-sama-acuan/, acuan input/Expense Report.html.
  // Halaman mengikuti acuan: Expense Report (tab Laporan Expense / Pengembalian Kasbon / Lebih Expense) → Tambah Expense Report:
  // pilih program → detail program per kategori → form. Approval 1 tingkat oleh Finance dan Verifikasi Pengembalian Kasbon ada di
  // menu utama Approval. Hanya Kasbon Paid; Direct Payment tidak memakai Expense Report.
  const QER = (n, t) => q(`Q-ER-${String(n).padStart(2, '0')}`, t);
  const ER_ST = { menunggu: 'Menunggu Approval Finance', ditolak: 'Ditolak', kembali: 'Menunggu Pengembalian', verif: 'Menunggu Verifikasi', reimburse: 'Disetujui', selesai: 'Disetujui' };
  const ER_CLS = { menunggu: 'menunggu', ditolak: 'ditolak', kembali: 'disetujui', verif: 'disetujui', reimburse: 'paid', selesai: 'paid' };
  const ER_OK = ['kembali', 'verif', 'reimburse', 'selesai'];
  const erBadge = e => `<span class="badge st-pb-${ER_CLS[e.status]}">${ER_ST[e.status]}</span>`;
  const erSel = e => e.kTotal - e.real - (e.ppn || 0); // > 0 lebih kasbon, < 0 lebih expense; PPN hanya ada pada Kasbon PR
  const erTipe = e => { const d = erSel(e); return d > 0 ? `Lebih Kasbon ${rp(d)}` : d < 0 ? `Lebih Expense ${rp(-d)}` : 'Balance'; };
  const erSelTag = d => `<span class="er-sel ${d > 0 ? 'kas' : d < 0 ? 'exp' : 'bal'}">${d > 0 ? `Lebih Kasbon ${rp(d)}` : d < 0 ? `Lebih Expense ${rp(-d)}` : 'Balance'}</span>`;
  const erOfKas = p => db.er.find(e => e.kas === p.id);
  const kasOf = e => (e.jenis === 'kasbon' ? db.kpr : db.pb).find(p => p.id === e.kas);
  const erById = id => db.er.find(e => e.id === id);
  const erMine = e => e.by === state.me;
  // Pengembalian kasbon dan verifikasinya dipakai bersama: laporan program (db.er) dan Expense Report Kasbon PR (db.xl, jenis 'kasbon'; ESP-FR-21 sampai ESP-FR-23).
  const erKb = id => erById(id) || xlById(id);
  // Nominal transfer Kasbon PR diisi pemohon (ESP-12); laporan program tetap sebesar sisa kasbon (ER-FR-09).
  const erNilai = e => (e.kembali && e.kembali.nominal) || erSel(e);
  const erBeda = (e, n) => { const d = n - erSel(e); return d ? `${d < 0 ? 'Kurang' : 'Lebih'} ${rp(Math.abs(d))} dari sisa kasbon ${rp(erSel(e))}` : 'Sama dengan sisa kasbon'; };
  const erBolehUp = e => e.status === 'kembali' && (e.jenis ? xlMine(e) : erMine(e));
  const erBolehVf = e => e.status === 'verif' && canErVerif() && !(e.jenis && erMine(e) && !isSuper()); // Superadmin boleh (ESP-18)
  const erAsal = e => (e.jenis ? ['No. PR', kasOf(e).pr] : ['Nomor Program', pjById(kasOf(e).pj).nomor]);
  const erKbBadge = e => e.status === 'kembali' ? '<span class="badge st-pb-menunggu">Menunggu Pengembalian</span>' : e.status === 'verif' ? '<span class="badge st-pb-disetujui">Menunggu Verifikasi</span>' : '<span class="badge st-pb-paid">Selesai</span>';
  const erKbAct = (e, txt) => logAct(e.jenis ? 'Expense & Kasbon' : 'Pengajuan Biaya', e.jenis ? 'Input Expense' : 'Expense Report', 'Ubah', e.nomor, e.id, txt);
  const canErAppr = () => can('erAppr', 'p');
  const canErVerif = () => can('erVerif', 'm');
  const canErPay = () => isSuper() || isAdmin() || can('er', 'm');
  const erSeeAll = () => seeAllData() || isMgmt() || canErAppr() || canErVerif() || canErPay();
  // Finance, Manajemen, Admin melihat semua laporan; pemohon hanya laporannya sendiri pada program yang dapat dilihatnya.
  const erVisible = () => { if (erSeeAll()) return db.er.slice(); const ids = pbVisible().map(pj => pj.id); return db.er.filter(e => ids.includes(kasOf(e).pj) && erMine(e)); };
  const kasPaidOf = (pj, kat) => db.pb.filter(p => p.pj === pj.id && p.jenis === 'kasbon' && p.status === 'paid' && (!kat || p.kat === kat) && (erSeeAll() || p.by === state.me));
  const kasBelum = () => { const ids = pbVisible().map(pj => pj.id); return db.pb.filter(p => p.jenis === 'kasbon' && p.status === 'paid' && ids.includes(p.pj) && !erOfKas(p) && (erSeeAll() || p.by === state.me)); };
  const canBuatEr = p => p.jenis === 'kasbon' && p.status === 'paid' && !erOfKas(p) && (p.by === state.me || isSuper()) && can('er', 'a');
  const erLog = (e, role, aksi, ket = '') => e.log.push({ role, aksi, oleh: state.me, at: isoNow().slice(0, 16), ket });
  const erCycle = e => { let i = -1; e.log.forEach((l, k) => { if (l.role === 'Pemohon') i = k; }); return e.log.slice(i + 1); };
  const erKasNote = r => { if (r.jenis !== 'kasbon' || r.status !== 'paid') return ''; const e = erOfKas(r);
    return `<div class="muted er-note">Expense Report: ${e ? ER_ST[e.status] : 'belum dibuat'}</div>`; };
  // Status kasbon di halaman program, seperti acuan: New / Waiting Approval / Approved / Rejected.
  const kasStatus = p => { const e = erOfKas(p); if (!e) return '<span class="badge st-draft">New</span>';
    return e.status === 'menunggu' ? '<span class="badge st-pb-menunggu">Waiting Approval</span>' : e.status === 'ditolak' ? '<span class="badge st-pb-ditolak">Rejected</span>' : '<span class="badge st-pb-paid">Approved</span>'; };

  // Jurnal (preview / posted). COA placeholder sampai daftar COA Labmania tersedia (Q-ER-06).
  const ER_CO = 'PT LabMania Indonesia Jaya';
  const ER_COA = { fixed: ['5xxx-01-xx', 'Biaya Program (Fixed Cost)'], variable: ['5xxx-02-xx', 'Biaya Program (Variable Cost)'],
    piutang: ['1103-xx-01', 'Piutang Kelebihan Kasbon'], uangMuka: ['1103-xx-02', 'Uang Muka Kasbon'], hutang: ['2xxx-xx-01', 'Hutang Reimburse Expense'] };
  const ER_BANK = { bca: ['1101-xx-01', 'Bank BCA PT LabMania'], mandiri: ['1101-xx-02', 'Bank Mandiri PT LabMania'] };
  // pajak = { ppn, pph, pphJenis } (ESP-FR-32): PPh menambah biaya dan menjadi hutang PPh, PPN ikut memakai kasbon.
  const erJrows = (kTotal, real, kat, kasNo, pajak = {}) => { const ppn = pajak.ppn || 0, pph = pajak.pph || 0, d = kTotal - real - ppn, c = ER_COA[kat], out = [];
    if (real > 0) out.push({ coa: c[0], acc: c[1], desc: `${c[1]} (${kasNo})`, d: real + pph, k: 0 });
    if (ppn) out.push({ coa: XL_PAJAK.ppn[0], acc: XL_PAJAK.ppn[1], desc: 'PPN', d: ppn, k: 0 });
    if (pph) out.push({ coa: XL_PAJAK[pajak.pphJenis][0], acc: XL_PAJAK[pajak.pphJenis][1], desc: `PPh ${pajak.pphJenis} (dipotong)`, d: 0, k: pph });
    if (d > 0) out.push({ coa: ER_COA.piutang[0], acc: ER_COA.piutang[1], desc: 'Piutang kelebihan kasbon (menunggu pengembalian)', d, k: 0, cls: 'g' });
    out.push({ coa: ER_COA.uangMuka[0], acc: ER_COA.uangMuka[1], desc: `Penutupan uang muka ${kasNo}`, d: 0, k: kTotal });
    if (d < 0) out.push({ coa: ER_COA.hutang[0], acc: ER_COA.hutang[1], desc: 'Lebih expense (reimburse ke pemohon)', d: 0, k: -d, cls: 'r' });
    return out; };
  // Kasbon PR memakai Master Bank; laporan program tetap daftar rekening ER.
  const erBank = e => (e.jenis ? XL_BANK : ER_BANK);
  const erJkembali = (e, bank, kasNo, n = erNilai(e)) => { const b = erBank(e)[bank] || ['-', '(pilih bank)'];
    return [{ coa: b[0], acc: b[1], desc: `Pengembalian kelebihan kasbon ${kasNo}`, d: n, k: 0, cls: 'g' }, e.jenis ? { coa: xlCoaKas(kasOf(e))[0], acc: xlCoaKas(kasOf(e))[1], desc: `Pelunasan sisa kasbon ${kasNo}`, d: 0, k: n } // Kasbon PR: sisa masih di akun kasbon (ESP-FR-19)
      : { coa: ER_COA.piutang[0], acc: ER_COA.piutang[1], desc: `Pelunasan piutang kelebihan kasbon (${kasNo})`, d: 0, k: n }]; };
  const ER_JHINT = `Nomor COA masih placeholder.${QER(6, 'Terjawab 01-12-2026: jurnal ditampilkan seperti acuan dengan COA placeholder. Daftar COA Labmania untuk biaya program, uang muka kasbon, piutang kelebihan kasbon, hutang reimburse, dan rekening bank menyusul.')}`;
  // satu = alokasi COA tanpa debit dan kredit (Direct Expense).
  const erJtable = (rows, tgl, { hint = ER_JHINT, satu = false } = {}) => { let D = 0, K = 0;
    const b = rows.map(x => { D += x.d; K += x.k; return `<tr class="${x.cls ? `er-j-${x.cls}` : ''}"><td class="nowrap">${tglPanjang(tgl)}</td><td class="code">${esc(x.coa)}</td><td>${ER_CO}</td><td>${esc(x.acc)}</td><td>${esc(x.desc)}</td><td class="money">${rp(x.d)}</td>${satu ? '' : `<td class="money">${rp(x.k)}</td>`}</tr>`; }).join('');
    return `<div class="table-wrap"><table class="table er-jt"><thead><tr><th>${satu ? 'Tanggal' : 'Tanggal Jurnal'}</th><th>COA</th><th>Nama Company</th><th>Nama Account</th><th>Deskripsi</th>${satu ? '<th class="money">Nominal Alokasi</th>' : '<th class="money">Debit</th><th class="money">Kredit</th>'}</tr></thead><tbody>${b}</tbody>
      <tfoot><tr><td colspan="5"><b>${satu ? 'Total Alokasi Biaya' : 'Total Balancing Jurnal'}</b></td><td class="money"><b>${rp(D)}</b></td>${satu ? '' : `<td class="money"><b>${rp(K)}</b></td>`}</tr></tfoot></table></div>
      <p class="hint">${hint}</p>`; };

  // User contoh role Keuangan untuk mencoba Approval Expense Report dan Verifikasi Pengembalian (keduanya oleh Finance).
  if (!db.user.some(u => roleOf(u) === 'Keuangan')) db.user.push({ id: uid(), kode: 'EMP-007', nama: 'Contoh Finance', nik: '', tmpLahir: '', tglLahir: '', role: roleIdOf('Keuangan'), gender: 'Perempuan', agama: '',
    telp: '+6281300000007', email: 'finance@contoh.id', alamat: '', npwp: '', tglMasuk: '2024-03-01', tipe: 'Tetap', jobdesc: 'Finance', aktif: true, akun: true, username: 'finance' });
  // Data contoh: tiga kasbon Paid di program B2B Final. Satu laporan sudah disetujui Finance (lebih kasbon, menunggu pengembalian),
  // satu menunggu approval Finance (lebih expense), satu kasbon belum dilaporkan.
  {
    const pj = db.quot.find(x => x.status === 'final' && x.jenis === 'b2b');
    if (pj) {
      const mgr = db.user[0].id, fin = (db.user.find(u => roleOf(u) === 'Keuangan') || db.user[0]).id, by = timOf(pj).sales[0] || mgr;
      const it = (kat, name, qty) => { const x = pbItems(pj, kat).find(i => i.item === name); return x && { key: x.key, item: x.item, qty, harga: x.harga, total: qty * x.harga }; };
      const kas = (tgl, kat, desk, items, paidAt) => { const rows = items.filter(Boolean);
        const p = { id: uid(), nomor: lmiNo('KS', tgl), pj: pj.id, kat, jenis: 'kasbon', tanggal: tgl, butuh: addDays(tgl, 3), desk, items: rows, total: sumBy(rows, 'total'), bank: 'BCA', norek: '1234567890',
          nmRek: userName(by), files: [], status: 'paid', by, apprBy: mgr, apprAt: `${tgl} 11:00`, alasanTolak: '', paidBy: mgr, paidAt, paidKet: 'Transfer BCA' };
        db.pb.push(p); return p; };
      const er = (p, tgl, ket, real, status, alasan = '') => {
        const rows = p.items.map((r, i) => ({ key: r.key, item: r.item, kQty: r.qty, kHarga: r.harga, kTotal: r.total, qty: real[i][0], harga: real[i][1], total: real[i][0] * real[i][1],
          nota: real[i][0] * real[i][1] > 0 ? [`nota-${p.nomor.slice(-3)}-${i + 1}.jpg`] : [], ket: '' }));
        const e = { id: uid(), nomor: lmiNo('ER', tgl), kas: p.id, tanggal: tgl, ket, alasan, rows, kTotal: p.total, real: sumBy(rows, 'total'), status, by: p.by,
          apprBy: '', apprAt: '', alasanTolak: '', kembali: null, vNote: '', verBy: '', verAt: '', reimb: null, log: [{ role: 'Pemohon', aksi: 'Submit', oleh: p.by, at: `${tgl} 09:00`, ket: '' }] };
        db.er.push(e); return e;
      };
      const k1 = kas('2026-11-05', 'fixed', 'Sewa alat peraga dan banner in house Bekasi', [it('fixed', 'Sewa alat peraga', 1), it('fixed', 'Banner/Promosi', 1)], '2026-11-06');
      const k2 = kas('2026-11-06', 'variable', 'Cetak modul dan sertifikat peserta', [it('variable', 'Modul', 20), it('variable', 'Sertifikat', 20)], '2026-11-07');
      kas('2026-11-08', 'fixed', 'Honor trainer in house Bekasi 17-19 November 2026', [it('fixed', 'Honor Trainer', 1)], '2026-11-09');
      const e1 = er(k1, '2026-11-20', 'Realisasi sewa alat peraga dan banner; sewa alat lebih murah dari estimasi', [[1, 1300000], [1, 100000]], 'kembali');
      Object.assign(e1, { apprBy: fin, apprAt: '2026-11-21 10:15' }); e1.log.push({ role: 'Finance', aksi: 'Approve', oleh: fin, at: '2026-11-21 10:15', ket: '' });
      er(k2, '2026-11-22', 'Realisasi cetak modul dan sertifikat', [[22, 50000], [20, 5000]], 'menunggu', 'Tambah 2 modul untuk peserta observer dari client');
    }
  }

  // ---- Halaman Expense Report (ER-FR-01): tab Laporan Expense / Pengembalian Kasbon / Lebih Expense
  state.erTab = 'ls'; state.erPk = 'kembali'; state.erRb = 'reimburse'; state.erPj = null; state.erf = null; state.erSel = null; state.erVf = 'all';
  const erPills = (list, cur, act) => `<div class="er-pills" role="group">${list.map(([k, l, n]) => `<button type="button" class="er-pill ${cur === k ? 'on' : ''}" data-act="${act}" data-k="${k}" aria-pressed="${cur === k}">${l} <span class="nav-count">${n}</span></button>`).join('')}</div>`;
  const erPk = () => erVisible().filter(e => erSel(e) > 0 && ['kembali', 'verif', 'selesai'].includes(e.status));
  const erRb = () => erVisible().filter(e => erSel(e) < 0 && ['reimburse', 'selesai'].includes(e.status));
  const erLastAppr = e => { const c = erCycle(e); return c.length ? c[c.length - 1] : null; };
  const viewEr = () => {
    const pk = erPk(), rb = erRb(), t = (k, l, n) => `<button class="tab ${state.erTab === k ? 'active' : ''}" data-act="er-tab" data-tab="${k}">${l}${n ? `<span class="nav-count">${n}</span>` : ''}</button>`;
    const head = state.erTab === 'ls' ? `<div class="er-card-h"><b>Daftar Laporan &amp; Pertanggungjawaban Expense</b>${can('er', 'a') ? '<button type="button" class="btn btn-accent" data-act="er-tambah">+ Tambah Expense Report</button>' : ''}</div>`
      : state.erTab === 'pk' ? `<div class="er-card-h"><b>Daftar Piutang Kelebihan Kasbon</b></div>${erPills([['kembali', 'Perlu Upload', pk.filter(e => e.status === 'kembali').length], ['verif', 'Menunggu Verifikasi', pk.filter(e => e.status === 'verif').length], ['selesai', 'Selesai', pk.filter(e => e.status === 'selesai').length]], state.erPk, 'er-pk')}`
        : `<div class="er-card-h"><b>Monitoring Lebih Expense (Reimburse ke Pemohon)</b></div>${erPills([['reimburse', 'Menunggu Dibayar', rb.filter(e => e.status === 'reimburse').length], ['selesai', 'Dibayar', rb.filter(e => e.status === 'selesai').length]], state.erRb, 'er-rb')}`;
    const foot = state.erTab === 'pk' ? '<p class="hint er-foot">Piutang muncul setelah laporan lebih kasbon disetujui Finance. Pemohon hanya melihat laporannya sendiri.</p>'
      : state.erTab === 'rb' ? `<p class="hint er-foot">Lebih expense dibayar ke rekening kasbon pemohon. Sementara ditandai dibayar oleh Finance sampai menu payment dibuat.${QER(4, 'Terjawab 01-12-2026: tab memantau, Finance menandai reimburse dibayar sampai menu payment ada.')}</p>` : '';
    return `${pageHead('Expense Report', 'Laporan dan pertanggungjawaban <b>Kasbon</b> yang sudah Paid. Direct Payment tidak memakai Expense Report.', 'ER-FR-01 – ER-FR-16')}
      <div class="card"><div class="tabs">${t('ls', 'Laporan Expense', 0)}${t('pk', 'Pengembalian Kasbon', pk.filter(e => e.status === 'kembali').length)}${t('rb', 'Lebih Expense (Reimburse ke Pemohon)', rb.filter(e => e.status === 'reimburse').length)}</div>
      ${head}${toolbar('Cari nomor expense, kasbon, program, pemohon…', false)}<div id="list">${listEr()}</div>${foot}</div>`;
  };
  function listEr() {
    // Tabel ringkas (pola Labmania 12-11-2026): kolom acuan yang berkaitan digabung dalam satu sel agar muat tanpa scroll horizontal.
    const cari = e => matches([e.nomor, kasOf(e).nomor, pjById(kasOf(e).pj).nomor, userName(e.by), e.ket, kasOf(e).desk]);
    const noKas = e => `<span class="code"><b>${esc(e.nomor)}</b></span><br><span class="er-tag">${esc(kasOf(e).nomor)}</span>`;
    const prog = e => { const pj = pjById(kasOf(e).pj); return `<span class="code">${esc(pj.nomor)}</span><br><span class="muted">${esc(paketOf(mpOf(pj)).judul)}</span>`; };
    const aksi = (act, id, label, utama) => `<button type="button" class="btn ${utama ? 'btn-accent' : 'btn-outline'} sm" data-act="${act}" data-id="${id}">${label}</button>`;
    if (state.erTab === 'pk') {
      const rows = erPk().filter(e => e.status === state.erPk && cari(e));
      return listBlock(rows, [NO_COL,
        { label: 'No. Expense / No. Kasbon', render: noKas },
        { label: 'Nomor Program', render: prog },
        { label: 'Keperluan / Keterangan', render: e => `<div class="er-ket">${esc(kasOf(e).desk)}${e.status === 'kembali' && e.vNote ? `<br><span class="neg">Ditolak Finance: ${esc(e.vNote)}</span>` : ''}</div>` },
        { label: 'Tanggal Approval', render: e => fmtTgl(e.apprAt.slice(0, 10)) },
        { label: 'Kelebihan Kasbon', cls: 'money', render: e => rp(erSel(e)) },
        { label: 'Status', render: e => e.status === 'kembali' ? '<span class="badge st-pb-menunggu">Menunggu Pengembalian</span>' : e.status === 'verif' ? '<span class="badge st-pb-disetujui">Menunggu Verifikasi</span>' : '<span class="badge st-pb-paid">Selesai</span>' },
        { label: 'Aksi', cls: 'er-act', render: e => e.status === 'kembali' && erMine(e) ? aksi('er-up', e.id, 'Upload Bukti', true) : aksi('er-up', e.id, 'Lihat') }]);
    }
    if (state.erTab === 'rb') {
      const rows = erRb().filter(e => e.status === state.erRb && cari(e));
      return listBlock(rows, [NO_COL,
        { label: 'No. Expense / No. Kasbon', render: noKas },
        { label: 'Nomor Program', render: prog },
        { label: 'Keperluan / Pemohon', render: e => `<div class="er-ket">${esc(kasOf(e).desk)}<br><span class="muted">${esc(userName(e.by))}</span></div>` },
        { label: 'Tanggal Approval', render: e => fmtTgl(e.apprAt.slice(0, 10)) },
        { label: 'Hutang Expense', cls: 'money', render: e => rp(-erSel(e)) },
        { label: 'Status', render: e => e.status === 'reimburse' ? '<span class="badge st-pb-menunggu">Menunggu Dibayar</span>' : `<span class="badge st-pb-paid">Dibayar</span><br><span class="muted">${fmtTgl(e.reimb.tgl)}${e.reimb.ket ? ` · ${esc(e.reimb.ket)}` : ''}</span>` },
        { label: 'Aksi', cls: 'er-act', render: e => e.status === 'reimburse' && canErPay() ? aksi('er-reimb', e.id, 'Tandai Dibayar', true) : aksi('er-view', e.id, 'Lihat') }]);
    }
    const rows = erVisible().filter(cari).sort((a, b) => b.nomor.localeCompare(a.nomor));
    return listBlock(rows, [NO_COL,
      { label: 'No Expense / Tanggal', render: e => `<span class="code"><b>${esc(e.nomor)}</b></span><br><span class="muted">${fmtTgl(e.tanggal)}</span>` },
      { label: 'Nomor Program / No Kasbon', render: e => `<span class="code">${esc(pjById(kasOf(e).pj).nomor)}</span><br><span class="er-tag">${esc(kasOf(e).nomor)}</span>` },
      { label: 'Nama Pemohon', render: e => esc(userName(e.by)) },
      { label: 'Total Realisasi', cls: 'money', render: e => rp(e.real) },
      { label: 'Approval / Date', render: e => { const l = erLastAppr(e); return l ? `${esc(l.role)}<br><span class="muted">${fmtTgl(l.at.slice(0, 10))} ${esc(l.at.slice(11, 16))}</span>` : '<span class="muted">-</span>'; } },
      { label: 'Keterangan', render: e => `<div class="er-ket">${esc(e.ket)}${e.status === 'ditolak' ? `<br><span class="neg">Ditolak Finance: ${esc(e.alasanTolak)}</span>` : ''}${e.status === 'reimburse' ? `<br><span class="muted">Hutang expense ${rp(-erSel(e))} menunggu dibayar</span>` : ''}</div>` },
      { label: 'Status', render: erBadge },
      { label: 'Aksi', cls: 'er-act', render: e => e.status === 'ditolak' && erMine(e) ? aksi('er-rev', e.id, 'Revisi', true) : aksi('er-view', e.id, 'Lihat') }]);
  }

  // ---- Tambah Expense Report: pilih program → detail program per kategori (ER-FR-03)
  const erProgs = () => pbVisible().filter(pj => kasPaidOf(pj).length);
  const viewErPilih = () => {
    const rows = erProgs().filter(pj => matches([pj.nomor, paketOf(mpOf(pj)).judul, pj.jenis === 'b2b' ? (companyOf(pj) || {}).nama : 'Public']));
    return `${pageHead('Expense Report', 'Pilih program yang kasbonnya akan dilaporkan.', 'ER-FR-03')}
      <div class="card"><div class="er-card-h"><b>Pilih Program</b><button type="button" class="btn btn-ghost" data-act="er-home">← Kembali</button></div>
      ${toolbar('Cari nomor program, paket, customer…', false)}<div id="list">${listBlock(rows, [NO_COL,
        { label: 'Nomor Program &amp; Paket', render: pj => `<b>${esc(pj.nomor)}</b><br><span class="muted">${esc(paketOf(mpOf(pj)).judul)}</span>` },
        { label: 'Customer', render: pj => pj.jenis === 'b2b' ? esc((companyOf(pj) || {}).nama || '-') : 'Public' },
        { label: 'Tim / PIC', render: pj => { const t = timOf(pj); return `Trainer: ${esc((t.trainer || {}).nama || '-')}<br><span class="muted">Sales: ${t.sales.length ? esc(t.sales.map(userName).join(', ')) : '-'}</span>`; } },
        { label: 'Waktu Pelaksanaan', cls: 'nowrap', render: pj => fmtRange(pj.tglMulai, pj.tglSelesai) },
        { label: 'Kasbon', cls: 'nowrap', render: pj => { const n = kasPaidOf(pj).filter(p => !erOfKas(p)).length; return n ? `<span class="badge st-pb-menunggu">${n} kasbon baru</span>` : '<span class="badge st-draft">Tidak ada</span>'; } },
        { label: 'Option', cls: 'er-act', render: pj => `<button type="button" class="btn btn-outline sm" data-act="er-pilih" data-id="${pj.id}">Pilih Program</button>` }])}</div></div>`;
  };
  const erInfo = pj => { const t = timOf(pj), c = pj.jenis === 'b2b' ? companyOf(pj) : null;
    return `<div class="er-info"><div><span>Nomor Program</span><b>${esc(pj.nomor)}</b></div><div><span>Trainer</span>${esc((t.trainer || {}).nama || '-')}</div>
      <div><span>Customer</span>${pj.jenis === 'b2b' ? esc((c || {}).nama || '-') : 'Public'}</div><div><span>Sales</span>${t.sales.length ? esc(t.sales.map(userName).join(', ')) : '-'}</div>
      <div><span>Program</span>${esc(paketOf(mpOf(pj)).judul)}</div><div><span>Periode Pelaksanaan</span>${fmtRange(pj.tglMulai, pj.tglSelesai)}</div>
      <div class="wide"><span>Lokasi / Alamat</span>${esc(pj.lokasi || '-')}${c && c.alamat ? ` · ${esc(c.alamat)}` : ''}</div></div>`; };
  const viewErProg = () => {
    const pj = pjById(state.erPj); if (!pj) { state.view = 'er'; return viewEr(); }
    const blok = kat => { const list = kasPaidOf(pj, kat), onp = list.filter(p => (erOfKas(p) || {}).status === 'menunggu').reduce((s, p) => s + p.total, 0);
      const opt = p => { const e = erOfKas(p); return gearMenu(p, !e ? (canBuatEr(p) ? [['er-buat', 'Buat Expense Report']] : [['pb-view', 'Lihat Kasbon']])
        : e.status === 'ditolak' && erMine(e) ? [['er-rev-kas', 'Revisi Expense Report']] : [['er-view-kas', `Lihat Expense (${e.nomor})`]]); };
      return `<section class="card er-gap"><div class="er-card-h"><b>${PB_KAT[kat]}</b><div class="er-catbox"><div><small>Budget</small><b>${rp(pbSum(pj, kat).budget)}</b></div><div class="op"><small>On Process</small><b>${rp(onp)}</b></div></div></div>
        <div class="table-wrap"><table class="table er-kas"><colgroup><col class="c-no"><col class="c-req"><col><col class="c-date"><col class="c-tot"><col class="c-st"><col class="c-opt"></colgroup><thead><tr><th class="num">No</th><th>Req. Number</th><th>Description</th><th>Date</th><th class="money">Total</th><th>Status</th><th class="act">Option</th></tr></thead><tbody>
        ${list.length ? list.map((p, i) => `<tr><td class="num">${i + 1}</td><td class="nowrap"><span class="code">${esc(p.nomor)}</span></td><td>${esc(p.desk)}</td><td class="nowrap">${tglPanjang(p.tanggal)}</td><td class="money">${rp(p.total)}</td><td class="nowrap">${kasStatus(p)}</td><td class="act">${opt(p)}</td></tr>`).join('')
          : '<tr><td colspan="7" class="empty">Belum ada kasbon Paid di kategori ini.</td></tr>'}</tbody></table></div></section>`; };
    return `${pageHead('Expense Report', 'Kasbon Paid program ini per kategori. Kasbon <b>New</b> dibuatkan Expense Report lewat Option.', 'ER-FR-03')}
      <section class="card er-gap"><div class="er-card-h"><b>Detail Program Kasbon: ${esc(pj.nomor)}</b><button type="button" class="btn btn-ghost" data-act="er-tambah">← Kembali ke Daftar Program</button></div>${erInfo(pj)}</section>
      ${blok('fixed')}${blok('variable')}
      <p class="hint">Arti status kasbon: <b>New</b> = belum dilaporkan, <b>Waiting Approval</b> = laporan menunggu approval Finance, <b>Approved</b> = laporan disetujui, <b>Rejected</b> = ditolak dan perlu revisi.</p>`;
  };

  // ---- Form Expense Report (ER-FR-04 – ER-FR-06)
  function erForm(p, e = null) {
    if (!p) return;
    if (e && (e.ppn || e.pph)) return xlPbForm(p, e); // laporan berpajak hanya bisa direvisi di form yang punya isian PPN/PPh
    const src = e ? e.rows : p.items.map(r => ({ key: r.key, item: r.item, kQty: r.qty, kHarga: r.harga, kTotal: r.total, qty: r.qty, harga: r.harga, total: r.total, nota: [], ket: '' }));
    state.erf = { kas: p.id, edit: e ? e.id : null, ket: e ? e.ket : '', alasan: e ? e.alasan : '', rows: JSON.parse(JSON.stringify(src)) };
    state.erPj = p.pj; go('erForm');
  }
  const erSelBox = (k, r) => { const d = k - r;
    return `<small>Status Selisih ${erSelTag(d)}</small><div class="er-big">${rp(Math.abs(d))}</div><div class="muted">${d > 0 ? 'Sisa kasbon yang harus dikembalikan pemohon' : d < 0 ? 'Kekurangan yang diganti perusahaan (reimburse)' : 'Pengeluaran aktual sama dengan kasbon'}</div>`; };
  const erNotaTxt = r => r.nota.length ? esc(r.nota.join(', ')) : r.total > 0 ? 'Bukti nota wajib diisi' : '-';
  const erItemHead = (edit, kat) => `<thead><tr><th rowspan="2">No.</th><th rowspan="2">Nama Item</th><th colspan="3" class="grp">Kasbon (Pagu Awal)</th><th colspan="3" class="grp">Expense Report (Realisasi Aktual)</th><th rowspan="2">Bukti Nota${edit ? req : ''}</th><th rowspan="2">Keterangan</th></tr>
    <tr><th class="money">Qty</th><th class="money">Nominal</th><th class="money">Total</th><th class="money">Qty</th><th class="money">Nominal</th><th class="money">Total</th></tr></thead>`;
  const erFoot = (k, r) => `<tfoot><tr><td colspan="4" class="money">Total Pagu Kasbon</td><td class="money"><b>${rp(k)}</b></td><td colspan="2" class="money">Total Realisasi Expense</td><td class="money"><b>${rp(r)}</b></td><td class="money">Selisih Netto</td><td class="money"><b>${rp(k - r)}</b></td></tr></tfoot>`;
  const viewErForm = () => {
    const F = state.erf; if (!F) { state.view = 'er'; return viewEr(); }
    const p = db.pb.find(x => x.id === F.kas), pj = pjById(p.pj), e = F.edit && erById(F.edit), real = sumBy(F.rows, 'total');
    const rows = F.rows.map((r, i) => `<tr><td>${i + 1}</td><td>${esc(r.item)}</td><td class="money">${fmtQty(r.kQty)}</td><td class="money">${rp(r.kHarga)}</td><td class="money">${rp(r.kTotal)}</td>
        <td class="money"><div class="field"><input class="input sm" type="number" min="0" step="0.5" name="q-${i}" value="${r.qty}" aria-label="Qty realisasi ${esc(r.item)}"></div></td>
        <td class="money"><div class="field">${moneyIn(`name="h-${i}" aria-label="Nominal realisasi ${esc(r.item)}"`, r.harga)}</div></td>
        <td class="money"><b id="ert-${i}">${rp(r.total)}</b></td>
        <td><label class="btn btn-outline sm">Unggah Nota<input type="file" name="n-${i}" multiple accept=".pdf,.jpg,.jpeg,.png" hidden></label><div class="hint" id="ern-${i}">${erNotaTxt(r)}</div><span class="hint">JPG, PNG, PDF (maks. 2 MB)</span></td>
        <td><textarea class="input sm" name="k-${i}" rows="2" maxlength="300" placeholder="Catatan pengeluaran…" aria-label="Keterangan ${esc(r.item)}">${esc(r.ket)}</textarea></td></tr>`).join('');
    return `${pageHead('Expense Report', `${e ? 'Revisi' : 'Tambah'} laporan realisasi kasbon ${esc(p.nomor)}.`, 'ER-FR-04 – ER-FR-06')}
      ${e && e.alasanTolak ? `<div class="notice er-rev"><span><b>Ditolak Finance.</b> Catatan: ${esc(e.alasanTolak)}. Perbaiki laporan lalu simpan ulang untuk masuk approval dari awal.</span></div>` : ''}
      <form id="er-page" novalidate>
      <section class="card er-gap"><div class="er-card-h"><b>Program: ${esc(pj.nomor)}</b><button type="button" class="btn btn-ghost" data-act="erf-back">← Kembali ke Kategori Program</button></div>${erInfo(pj)}
        <div class="grid3 er-pad">${field('No. Expense', `<input class="input" value="${e ? esc(e.nomor) : 'Otomatis saat disimpan'}" readonly>`)}${field('Tanggal', `<input class="input" value="${tglPanjang(todayIso)}" readonly>`)}
          ${field('No. Kasbon', `<div class="static"><span class="er-tag">${esc(p.nomor)}</span> <span class="tag">${PB_KAT[p.kat]}</span></div>`)}
          ${field('Keterangan Laporan' + req, `<textarea class="input" name="ket" rows="2" placeholder="Tuliskan keterangan laporan expense…">${esc(F.ket)}</textarea>`, '', 'span3')}</div></section>
      <div class="er-sum"><div><small>Total Kasbon Awal</small><div class="er-big">${rp(p.total)}</div><div class="muted">Kasbon yang telah dicairkan</div></div>
        <div><small>Total Realisasi Aktual</small><div class="er-big" id="er-real">${rp(real)}</div><div class="muted">Rincian pengeluaran yang dilaporkan</div></div>
        <div class="er-selbox" id="er-sel">${erSelBox(p.total, real)}</div></div>
      <section class="card er-gap"><div class="er-card-h"><b>Rincian Item Realisasi: ${PB_KAT[p.kat]}</b><span class="muted">Isi Qty dan Nominal pada kolom Realisasi Aktual</span></div>
        <div class="table-wrap"><table class="table er-in">${erItemHead(true)}<tbody>${rows}</tbody><tfoot id="er-foot">${erFoot(p.total, real).replace(/^<tfoot>|<\/tfoot>$/g, '')}</tfoot></table></div>
        <div class="field er-pad" id="er-err"></div>
        <div class="er-two er-pad"><div class="er-rule"><b>Ketentuan Penyelesaian Selisih Kasbon</b><br>Jika timbul <b>Kelebihan Kasbon</b>, laporan dicatat sebagai piutang. Setelah laporan disetujui Finance, pemohon mengembalikan sisa uang lewat tab <i>Pengembalian Kasbon</i> dan Finance memverifikasi bukti transfernya.<br>Jika timbul <b>Kekurangan Kasbon (Reimburse)</b>, kekurangan dibayar perusahaan ke pemohon setelah laporan disetujui Finance (tab <i>Lebih Expense</i>).${QER(2, 'Lebih expense boleh membuat Aktual melebihi budget kategori? Usulan: boleh, karena uang sudah keluar; sisa budget tampil minus.')}</div>
          ${field('Keterangan Kurang Bayar / Alasan Selisih', `<textarea class="input" name="alasan" rows="4" placeholder="Opsional: tuliskan penjelasan bila pengeluaran berbeda dari kasbon">${esc(F.alasan)}</textarea>`)}</div></section>
      <section class="card er-gap"><div class="er-card-h"><b>Preview Jurnal Akuntansi Expense</b><span class="badge st-draft">Preview: jurnal terbentuk setelah approval Finance</span></div><div class="er-pad" id="er-jr">${erJtable(erJrows(p.total, real, p.kat, p.nomor), todayIso)}</div></section>
      <div class="form-actions"><button type="button" class="btn btn-ghost" data-act="erf-back">← Kembali ke Kategori Program</button><button type="submit" class="btn btn-primary">Simpan Laporan Expense</button></div></form>`;
  };
  // Dipakai form ini dan form di Input Expense (mod-expense-non-op.js); F = { edit, ket, alasan, rows }, ditambah pajak dan rekening dari Input Expense.
  function erSimpan(F, p, real) {
    const rows = F.rows.map(r => Object.assign({}, r));
    let e;
    if (F.edit) { e = erById(F.edit); Object.assign(e, { tanggal: todayIso, ket: F.ket.trim(), alasan: F.alasan.trim(), rows, real, status: 'menunggu', alasanTolak: '', apprBy: '', apprAt: '' }); erLog(e, 'Pemohon', 'Submit ulang (revisi)'); }
    else { e = { id: uid(), nomor: lmiNo('ER', todayIso), kas: p.id, tanggal: todayIso, ket: F.ket.trim(), alasan: F.alasan.trim(), rows, kTotal: p.total, real, status: 'menunggu', by: state.me,
      apprBy: '', apprAt: '', alasanTolak: '', kembali: null, vNote: '', verBy: '', verAt: '', reimb: null, log: [] }; db.er.push(e); erLog(e, 'Pemohon', 'Submit'); }
    Object.assign(e, { ppn: F.ppn || 0, pph: F.pph || 0, pphJenis: F.pphJenis || '23', bank: F.bank || e.bank || '', norek: F.norek || e.norek || '', anrek: F.anrek || e.anrek || '' });
    logAct('Pengajuan Biaya', 'Expense Report', F.edit ? 'Ubah' : 'Tambah', e.nomor, e.id, `Expense Report ${e.nomor} atas ${p.nomor}: realisasi ${rp(real)} (${erTipe(e)})`);
    toast('Laporan tersimpan dan masuk antrean Approval Expense Report (Finance)');
    state.erf = null; state.erTab = 'ls'; const asal = state.erFrom; go(asal || 'er'); if (asal === 'xl') { state.xlBaru = e.id; render(); }
  }
  function erBind() {
    const form = $('#er-page'); if (!form) return;
    const F = state.erf, p = db.pb.find(x => x.id === F.kas);
    const refresh = () => {
      F.rows.forEach((r, i) => { r.total = Math.round((Number(r.qty) || 0) * (Number(r.harga) || 0)); $('#ert-' + i).textContent = rp(r.total); $('#ern-' + i).textContent = erNotaTxt(r); });
      const real = sumBy(F.rows, 'total'); $('#er-real').textContent = rp(real); $('#er-sel').innerHTML = erSelBox(p.total, real);
      $('#er-foot').innerHTML = erFoot(p.total, real).replace(/^<tfoot>|<\/tfoot>$/g, ''); $('#er-jr').innerHTML = erJtable(erJrows(p.total, real, p.kat, p.nomor), todayIso); };
    form.addEventListener('input', ev => { const t = ev.target, n = t.name || '', i = +n.slice(2);
      if (n.startsWith('q-')) { F.rows[i].qty = Number(t.value) || 0; refresh(); }
      else if (n.startsWith('h-')) { F.rows[i].harga = Number(digits(t.value)) || 0; refresh(); }
      else if (n.startsWith('k-')) F.rows[i].ket = t.value;
      else if (n === 'ket' || n === 'alasan') F[n] = t.value; });
    form.addEventListener('change', ev => { const t = ev.target, n = t.name || '';
      if (n.startsWith('n-')) { const i = +n.slice(2), files = [...t.files], big = files.find(x => x.size > 2 * 1024 * 1024);
        if (big) { toast(`${big.name} lebih dari 2 MB`, 'warn'); t.value = ''; return; }
        F.rows[i].nota = F.rows[i].nota.concat(fileSimpan(files).map(x => x.name)); $('#ern-' + i).textContent = erNotaTxt(F.rows[i]); t.closest('tr').classList.remove('er-miss'); } });
    form.addEventListener('submit', ev => {
      ev.preventDefault();
      form.querySelectorAll('.has-err').forEach(el => el.classList.remove('has-err')); form.querySelectorAll('.err').forEach(el => el.remove()); form.querySelectorAll('.er-miss').forEach(el => el.classList.remove('er-miss'));
      let ok = true; const f = form.elements, real = sumBy(F.rows, 'total');
      if (!F.ket.trim()) ok = invalid(f.ket, 'Keterangan laporan wajib diisi');
      const miss = F.rows.filter(r => r.total > 0 && !r.nota.length);
      if (!(real > 0)) { ok = false; $('#er-err').innerHTML = '<div class="err"><i>!</i>Total realisasi harus lebih dari 0.</div>'; }
      else if (miss.length) { ok = false; miss.forEach(r => form.querySelector(`[name="n-${F.rows.indexOf(r)}"]`).closest('tr').classList.add('er-miss'));
        $('#er-err').innerHTML = `<div class="err"><i>!</i>Bukti nota wajib diisi untuk setiap item. Belum ada bukti: ${esc(miss.map(r => r.item).join(', '))}.</div>`; }
      if (!ok) { toast('Lengkapi isian yang wajib', 'warn'); return; }
      erSimpan(F, p, real);
    });
  }

  // ---- Lihat / Review approval (ER-FR-07, ER-FR-08): halaman penuh seperti acuan
  const erTotbox = e => { const d = erSel(e);
    const pajak = e.ppn || e.pph ? `<div>PPN <b>${rp(e.ppn)}</b></div><div>PPh ${e.pphJenis} <b>${rp(e.pph)}</b></div><div>Total Dibayar ke Vendor <b>${rp(e.real + e.ppn)}</b></div>` : '';
    return `<div class="er-totbox">${pajak}<div>Total Kasbon <b>${rp(e.kTotal)}</b></div><div>Kelebihan Kasbon <b>${rp(d > 0 ? d : 0)}</b></div><div>Total Expense Report <b>${rp(e.real)}</b></div>
      <div>Kelebihan Expense <b>${rp(d < 0 ? -d : 0)}</b></div><div>Selisih <b>${rp(d)}</b></div><div>Kontrol <b>${rp(e.kTotal - e.real - (e.ppn || 0) - d)}</b></div></div>`; };
  const viewErApd = () => {
    const e = erById(state.erSel); if (!e) { state.view = 'er'; return viewEr(); }
    const p = kasOf(e), pj = pjById(p.pj), appr = state.view === 'erApd' && e.status === 'menunggu' && canErAppr() && !erMine(e), cyc = erCycle(e);
    const st = (s, pool) => { let lg = null; pool.forEach(l => { if (l.role === s) lg = l; });
      const cls = lg ? (lg.aksi === 'Reject' ? 'rej' : 'ok') : s === 'Finance' && e.status === 'menunggu' ? 'cur' : '';
      const txt = lg ? `${esc(lg.aksi)} · ${esc(lg.at)}${lg.ket ? `<br><i>${esc(lg.ket)}</i>` : ''}` : s === 'Finance' && e.status === 'menunggu' ? 'Menunggu keputusan' : '-';
      return `<li class="${cls}"><b>${s === 'Pemohon' ? 'Pemohon' : 'Finance'}</b><span>${txt}</span></li>`; };
    const posted = ER_OK.includes(e.status), noBon = e.rows.filter(r => r.total > 0 && !r.nota.length).length, d = erSel(e);
    const after = appr ? `<div class="notice"><span>${d > 0 ? `Jika disetujui, jurnal disimpan final dan piutang <b>${rp(d)}</b> muncul di tab <b>Pengembalian Kasbon</b> milik pemohon (Perlu Upload).` : d < 0 ? `Jika disetujui, jurnal disimpan final dan hutang expense <b>${rp(-d)}</b> masuk tab <b>Lebih Expense</b> untuk dibayar ke pemohon.` : 'Jika disetujui, jurnal disimpan final dan laporan selesai.'}</span></div>` : '';
    const rows = e.rows.map((r, i) => `<tr><td>${i + 1}</td><td>${esc(r.item)}</td><td class="money">${fmtQty(r.kQty)}</td><td class="money">${rp(r.kHarga)}</td><td class="money">${rp(r.kTotal)}</td><td class="money">${fmtQty(r.qty)}</td><td class="money">${rp(r.harga)}</td><td class="money">${rp(r.total)}</td>
      <td>${r.nota.length ? fileLinks(r.nota) : r.total > 0 ? '<span class="neg">Belum ada bukti</span>' : '-'}</td><td>${r.ket ? esc(r.ket) : '<span class="muted">-</span>'}</td></tr>`).join('');
    const back = state.view === 'erApd' ? 'erAppr' : 'er';
    return `${pageHead(`${appr ? 'Approval ' : ''}Expense Report: ${esc(e.nomor)}`, `${esc(kasOf(e).desk)}`, 'ER-FR-07, ER-FR-08')}
      <section class="card er-gap"><div class="er-card-h"><b>Alur Approval</b>${erBadge(e)}</div><ol class="er-tl">${st('Pemohon', e.log)}${st('Finance', cyc)}</ol></section>
      <section class="card er-gap"><div class="er-card-h"><b>Program: ${esc(pj.nomor)}</b></div>${erInfo(pj)}
        <div class="grid3 er-pad">${field('No. Expense', `<input class="input" value="${esc(e.nomor)}" readonly>`)}${field('Nomor Pengajuan (Kasbon)', `<div class="static"><span class="er-tag">${esc(p.nomor)}</span> <span class="tag">${PB_KAT[p.kat]}</span></div>`)}${field('Pemohon', `<input class="input" value="${esc(userName(e.by))}" readonly>`)}
          ${field('Keterangan Laporan', `<div class="static">${esc(e.ket)}</div>`, '', 'span3')}${e.alasan ? field('Alasan Selisih', `<div class="static">${esc(e.alasan)}</div>`, '', 'span3') : ''}</div></section>
      <section class="card er-gap"><div class="er-card-h"><b>Rincian Item Realisasi: ${PB_KAT[p.kat]}</b></div>
        ${noBon ? `<div class="notice er-rev er-pad"><span><b>${noBon} item belum punya bukti nota.</b> Pertimbangkan reject dan minta pemohon melengkapi bukti.</span></div>` : ''}
        <div class="table-wrap"><table class="table er-in">${erItemHead(false)}<tbody>${rows}</tbody></table></div>${erTotbox(e)}</section>
      <section class="card er-gap"><div class="er-card-h"><b>Jurnal</b><span class="badge ${posted ? 'st-pb-paid' : 'st-draft'}">${posted ? `Posted ${tglPanjang(e.apprAt.slice(0, 10))}` : 'Preview: disimpan setelah approval Finance'}</span></div>
        <div class="er-pad">${erJtable(erJrows(e.kTotal, e.real, p.kat, p.nomor, e), posted ? e.apprAt.slice(0, 10) : todayIso)}</div></section>
      ${after}
      ${appr ? `<section class="card er-pad er-gap">${field('Reject Reason', '<textarea class="input" id="er-note" rows="3" placeholder="Wajib diisi bila Reject"></textarea>')}</section>
        <div class="form-actions"><button type="button" class="btn btn-ghost" data-act="er-back" data-to="${back}">← Back</button><button type="button" class="btn btn-outline" data-act="erapd-no" data-id="${e.id}">Reject</button><button type="button" class="btn btn-primary" data-act="erapd-ok" data-id="${e.id}">Approve</button></div>`
        : `<div class="form-actions"><button type="button" class="btn btn-ghost" data-act="er-back" data-to="${back}">← Back</button></div>`}`;
  };
  function erDecide(e, ok) {
    if (e.status !== 'menunggu') { toast('Laporan ini sudah tidak menunggu keputusan Finance', 'warn'); return go('erAppr'); }
    if (!canErAppr()) return toast('Anda tidak punya hak Approve di Approval Expense Report (Role & Permission)', 'warn');
    if (erMine(e)) return toast('Pemohon tidak dapat menyetujui laporannya sendiri', 'warn');
    const note = ($('#er-note') || {}).value || '', now = isoNow().slice(0, 16);
    if (!ok) {
      if (!note.trim()) { invalid($('#er-note'), 'Alasan reject wajib diisi'); $('#er-note').focus(); return; }
      Object.assign(e, { status: 'ditolak', apprBy: state.me, apprAt: now, alasanTolak: note.trim() }); erLog(e, 'Finance', 'Reject', note.trim());
      toast('Ditolak Finance. Laporan kembali ke pemohon untuk direvisi.');
    } else {
      const d = erSel(e); Object.assign(e, { status: d > 0 ? 'kembali' : d < 0 ? 'reimburse' : 'selesai', apprBy: state.me, apprAt: now, alasanTolak: '' }); erLog(e, 'Finance', 'Approve', note.trim());
      toast(d > 0 ? `Disetujui Finance. Jurnal disimpan. Piutang ${rp(d)} masuk tab Pengembalian Kasbon pemohon.` : d < 0 ? `Disetujui Finance. Hutang expense ${rp(-d)} masuk tab Lebih Expense.` : 'Disetujui Finance. Jurnal disimpan. Laporan selesai.');
    }
    logAct('Pengajuan Biaya', 'Expense Report', ok ? 'Setujui' : 'Tolak', e.nomor, e.id, `Expense Report ${e.nomor} ${ok ? 'disetujui' : 'ditolak'} Finance`);
    go('erAppr');
  }

  // ---- Pengembalian kasbon oleh pemohon (ER-FR-09): halaman seperti acuan
  state.erUpD = {};
  const viewErUp = () => {
    const e = erKb(state.erSel); if (!e) { state.view = 'er'; return viewEr(); }
    const p = kasOf(e), asal = erAsal(e), ro = !erBolehUp(e), n = erSel(e);
    const D = state.erUpD[e.id] || (state.erUpD[e.id] = { bank: (e.kembali || {}).bank || '', tgl: (e.kembali || {}).tgl || todayIso, nominal: erNilai(e), files: ((e.kembali || {}).files || []).slice() });
    const done = e.status === 'selesai';
    return `${pageHead(`Pengembalian Kasbon: ${esc(e.nomor)}`, 'Transfer sisa kasbon ke rekening perusahaan, lalu unggah buktinya.', e.jenis ? 'ESP-FR-22' : 'ER-FR-09')}
      ${e.status === 'kembali' && e.vNote ? `<div class="notice er-rev"><span><b>Bukti sebelumnya ditolak Finance.</b> Catatan: ${esc(e.vNote)}. Silakan upload ulang bukti yang sesuai.</span></div>` : ''}
      <form id="er-up" novalidate>
      <section class="card er-gap"><div class="er-card-h"><b>Informasi Laporan</b>${erKbBadge(e)}</div>
        <div class="grid3 er-pad">${field('No. Expense', `<input class="input" value="${esc(e.nomor)}" readonly>`)}${field(asal[0], `<input class="input" value="${esc(asal[1])}" readonly>`)}${field('No. Kasbon', `<div class="static"><span class="er-tag">${esc(p.nomor)}</span></div>`)}
          ${field('Total Kasbon', `<input class="input money-ro" value="${rp(e.kTotal)}" readonly>`)}${field('Total Realisasi', `<input class="input money-ro" value="${rp(e.real)}" readonly>`)}${field('Harus Dikembalikan', `<input class="input money-ro er-strong" value="${rp(n)}" readonly>`)}</div></section>
      <section class="card er-gap"><div class="er-card-h"><b>Pengembalian Kelebihan Kasbon (Transfer ke Rekening Perusahaan)</b></div>
        <div class="grid3 er-pad">
          ${field('Bank Pengembalian (Tujuan Transfer)' + req, `<select class="input" name="bank" ${ro ? 'disabled' : ''}><option value="">- Pilih Bank -</option>${Object.entries(erBank(e)).map(([k, v]) => `<option value="${k}" ${D.bank === k ? 'selected' : ''}>${v[1]}</option>`).join('')}</select><span class="hint">${e.jenis ? 'Rekening diambil dari Master Bank. Bila rekening tujuan belum ada, minta Finance menambahkannya.' : `Daftar rekening perusahaan contoh${QER(3, 'Rekening perusahaan tujuan pengembalian: daftar rekening dari Labmania menyusul; sementara contoh BCA dan Mandiri seperti acuan.')}`}</span>`)}
          ${field('Tanggal Transfer' + req, `<input class="input" type="date" name="tgl" value="${esc(D.tgl)}" max="${todayIso}" ${ro ? 'disabled' : ''}>`)}
          ${e.jenis ? field('Nominal Transfer' + req, `${moneyIn(`name="nominal" aria-describedby="er-up-beda" ${ro ? 'disabled' : ''}`, D.nominal)}<span class="hint" id="er-up-beda" aria-live="polite">${erBeda(e, D.nominal)}</span>`)
            : field('Nominal Transfer', `<input class="input money-ro er-strong" value="${rp(n)}" readonly><span class="hint">Harus sama dengan jumlah yang harus dikembalikan.</span>`)}
          ${field('Upload Bukti Transfer Balik' + req, `${ro ? '' : '<input class="input" type="file" name="bukti" multiple accept=".pdf,.jpg,.jpeg,.png"><span class="hint">JPG, PNG, PDF (maks. 2 MB)</span>'}<div class="hint" id="er-up-files">${D.files.length ? fileLinks(D.files, ', ') : 'Belum ada file'}</div>`, '', 'span3')}</div></section>
      <section class="card er-gap"><div class="er-card-h"><b>Preview Jurnal Pengembalian Kasbon</b><span class="badge ${done ? 'st-pb-paid' : 'st-draft'}">${done ? `Posted ${tglPanjang((e.verAt || todayIso).slice(0, 10))}` : 'Draft: disimpan setelah verifikasi Finance'}</span></div>
        <div class="er-pad" id="er-up-jr">${erJtable(erJkembali(e, D.bank, p.nomor, D.nominal), done ? (e.verAt || todayIso).slice(0, 10) : todayIso)}</div><p class="hint er-pad">Jurnal pengembalian terbentuk saat bukti dikirim (draft) dan disimpan final setelah Finance memverifikasi.</p></section>
      <div class="form-actions"><button type="button" class="btn btn-ghost" data-act="er-back" data-to="er">← Kembali</button>${ro ? '' : '<button type="submit" class="btn btn-primary">Kirim Bukti Transfer</button>'}</div></form>`;
  };
  function erUpBind() {
    const form = $('#er-up'); if (!form) return;
    const e = erKb(state.erSel), D = state.erUpD[e.id], p = kasOf(e);
    const jurnal = () => { $('#er-up-jr').innerHTML = erJtable(erJkembali(e, D.bank, p.nomor, D.nominal), todayIso); };
    form.addEventListener('input', ev => { if (ev.target.name !== 'nominal') return;
      D.nominal = +digits(ev.target.value) || 0; $('#er-up-beda').textContent = D.nominal ? erBeda(e, D.nominal) : 'Isi nominal lebih dari 0'; jurnal(); });
    form.addEventListener('change', ev => { const t = ev.target;
      if (t.name === 'bank') { D.bank = t.value; jurnal(); }
      if (t.name === 'tgl') D.tgl = t.value;
      if (t.name === 'bukti') { const big = [...t.files].find(x => x.size > 2 * 1024 * 1024); if (big) { toast(`${big.name} lebih dari 2 MB`, 'warn'); t.value = ''; return; }
        D.files = D.files.concat(fileSimpan([...t.files]).map(x => x.name)); $('#er-up-files').innerHTML = fileLinks(D.files, ', '); } });
    form.addEventListener('submit', ev => { ev.preventDefault();
      form.querySelectorAll('.has-err').forEach(el => el.classList.remove('has-err')); form.querySelectorAll('.err').forEach(el => el.remove());
      const f = form.elements; let ok = true;
      if (!D.bank) ok = invalid(f.bank, 'Pilih bank tujuan transfer');
      if (!D.tgl) ok = invalid(f.tgl, 'Isi tanggal transfer');
      if (e.jenis && !(D.nominal > 0)) ok = invalid(f.nominal, 'Nominal transfer harus lebih dari 0');
      if (!D.files.length) ok = invalid(f.bukti, 'Upload minimal satu bukti transfer');
      if (!ok) { toast('Lengkapi data yang wajib diisi', 'warn'); return; }
      e.kembali = { bank: D.bank, tgl: D.tgl, nominal: D.nominal, files: D.files.slice(), at: isoNow().slice(0, 16) }; e.status = 'verif'; e.vNote = ''; delete state.erUpD[e.id];
      erLog(e, 'Pemohon', 'Kirim bukti pengembalian', rp(erNilai(e)));
      erKbAct(e, `Bukti pengembalian kasbon ${e.nomor} dikirim: ${rp(erNilai(e))}`);
      toast('Bukti terkirim. Jurnal pengembalian terbentuk (draft) dan menunggu verifikasi Finance.');
      state.erTab = 'pk'; state.erPk = 'verif'; go(state.erFrom || 'er'); });
  }

  // ---- Verifikasi Pengembalian Kasbon (Finance; menu Approval) ER-FR-10
  const erVfAll = () => db.er.concat(db.xl).filter(e => e.kembali && (e.status === 'verif' || e.status === 'selesai'));
  const viewErVerif = () => `${pageHead('Verifikasi Pengembalian Kasbon', 'Periksa bukti dan mutasi rekening sebelum menutup piutang kasbon.', 'ER-FR-10')}
    <div class="card">${toolbar('No. dokumen, pemohon, atau keperluan', false, selectFilter('fervf', 'Status pengembalian', state.erVf, [['all', 'Semua status'], ['verif', 'Menunggu Verifikasi'], ['selesai', 'Terverifikasi']]))}<div id="list">${listErVerif()}</div></div>`;
  function listErVerif() {
    const rows = erVfAll().filter(e => (state.erVf === 'all' || e.status === state.erVf) && matches([e.nomor, kasOf(e).nomor, userName(e.by), kasOf(e).desk]));
    if (!rows.length && !state.q && state.erVf === 'all') return '<div class="dash-empty"><b>Belum ada pengembalian yang diperiksa.</b> Laporan muncul di sini setelah pemohon mengirim bukti transfer.</div>';
    return listBlock(rows, [
      { label: 'Expense / Kasbon', cls: 'nowrap', render: e => `<b>${esc(e.nomor)}</b><br><span class="er-tag">${esc(kasOf(e).nomor)}</span>` },
      { label: 'Sisa kasbon', cls: 'money', render: e => `${rp(erSel(e))}${erNilai(e) !== erSel(e) ? `<br><span class="neg">Ditransfer ${rp(erNilai(e))}</span>` : ''}` },
      { label: 'Status', cls: 'nowrap', render: e => e.status === 'verif' ? '<span class="badge st-pb-disetujui">Menunggu Verifikasi</span>' : '<span class="badge st-pb-paid">Terverifikasi</span>' },
      { label: 'Pemohon', render: e => esc(userName(e.by)) },
      { label: 'Keperluan', render: e => `<div class="er-ket">${esc(kasOf(e).desk)}</div>` },
      { label: 'Bukti dikirim', cls: 'nowrap', render: e => `${e.kembali.files.length} file<br><span class="muted">${esc(e.kembali.at || '')}</span>` },
      { label: 'Catatan Finance', render: e => e.vNote ? esc(e.vNote) : '-' },
      { label: 'Tindak lanjut', cls: 'er-act', render: e => `<button type="button" class="btn ${erBolehVf(e) ? 'btn-accent' : 'btn-outline'} sm" data-act="er-vfd" data-id="${e.id}">${erBolehVf(e) ? 'Verifikasi' : 'Lihat'}</button>` }]);
  }
  const ER_CEK = e => [e.jenis ? `Dana masuk (${rp(erNilai(e))}) sesuai dengan sisa kasbon (${rp(erSel(e))})` : `Nominal bukti transfer sama dengan piutang (${rp(erSel(e))})`, 'Tanggal transfer sesuai dengan yang diinput pemohon', `Dana sudah masuk di mutasi rekening ${(erBank(e)[e.kembali.bank] || [, '-'])[1]}`];
  const viewErVfd = () => {
    const e = erKb(state.erSel); if (!e || !e.kembali) { state.view = 'erVerif'; return viewErVerif(); }
    const p = kasOf(e), asal = erAsal(e), ro = !erBolehVf(e), k = e.kembali, bank = (erBank(e)[k.bank] || [, '-'])[1];
    return `${pageHead(`Verifikasi Pengembalian Kasbon: ${esc(e.nomor)}`, 'Cocokkan bukti dari pemohon dengan mutasi rekening.', e.jenis ? 'ESP-FR-23' : 'ER-FR-10')}
      ${e.jenis && e.status === 'verif' && canErVerif() && erMine(e) && !isSuper() ? '<div class="notice"><span>Anda tidak dapat memverifikasi pengembalian untuk laporan sendiri.</span></div>' : ''}
      <form id="er-vfd" novalidate><div class="er-two">
      <section class="card er-gap"><div class="er-card-h"><b>Bukti dari Pemohon</b></div><div class="summary er-pad">${sumRow('Pemohon', esc(userName(e.by)))}${sumRow(asal[0], esc(asal[1]))}${sumRow('No. Kasbon', `<span class="er-tag">${esc(p.nomor)}</span>`)}
        ${sumRow('Bank tujuan', esc(bank))}${sumRow('Tanggal transfer', tglPanjang(k.tgl))}${e.jenis ? sumRow('Sisa kasbon', rp(erSel(e))) : ''}${sumRow(e.jenis ? 'Nominal ditransfer' : 'Nominal', `<b>${rp(erNilai(e))}</b>${erNilai(e) !== erSel(e) ? `<br><span class="neg">${erBeda(e, erNilai(e))}</span>` : ''}`)}${sumRow('Bukti', fileLinks(k.files, '<br>'))}</div></section>
      <section class="card er-gap"><div class="er-card-h"><b>Pencocokan Mutasi Rekening</b></div>
        <div class="table-wrap er-pad"><table class="table"><thead><tr><th>Tanggal</th><th>Rekening</th><th>Keterangan</th><th class="money">Kredit</th></tr></thead><tbody><tr><td class="nowrap">${tglPanjang(k.tgl)}</td><td>${esc(bank)}</td><td>TRF masuk ${esc(userName(e.by))}</td><td class="money">${rp(erNilai(e))}</td></tr></tbody></table></div>
        <p class="hint er-pad">Baris mutasi di atas contoh. Pencocokan masih manual; otomatis dengan mutasi bank menyusul.</p>
        <fieldset class="er-chk er-pad"><legend>Checklist verifikasi</legend>${ER_CEK(e).map((t, i) => `<label><input type="checkbox" class="er-vchk" name="c${i}" ${ro ? 'checked disabled' : ''}> ${esc(t)}</label>`).join('')}</fieldset>
        ${ro ? '' : `<div class="er-pad">${field('Catatan Finance (wajib bila ditolak)', '<textarea class="input" name="note" rows="2" placeholder="Contoh: nominal pada bukti tidak sesuai mutasi…"></textarea>')}</div>`}</section></div>
      <section class="card er-gap"><div class="er-card-h"><b>Preview Jurnal Pengembalian Kasbon</b><span class="badge ${ro && e.status === 'selesai' ? 'st-pb-paid' : 'st-draft'}">${e.status === 'selesai' ? `Posted ${tglPanjang((e.verAt || todayIso).slice(0, 10))}` : 'Draft: disimpan saat diverifikasi'}</span></div>
        <div class="er-pad">${erJtable(erJkembali(e, k.bank, p.nomor), e.status === 'selesai' ? (e.verAt || todayIso).slice(0, 10) : todayIso)}</div></section>
      <div class="form-actions">${ro ? '' : `<button type="button" class="btn btn-primary" id="er-vok" data-act="ervfd-ok" data-id="${e.id}" disabled>Verifikasi &amp; Simpan Jurnal</button><button type="button" class="btn btn-outline" data-act="ervfd-no" data-id="${e.id}">Tolak, Minta Upload Ulang</button>`}<button type="button" class="btn btn-ghost" data-act="er-back" data-to="erVerif">← Kembali</button></div></form>`;
  };
  function erVfdBind() {
    const form = $('#er-vfd'); if (!form) return;
    form.addEventListener('change', ev => { if (ev.target.classList.contains('er-vchk')) { const b = $('#er-vok'); if (b) b.disabled = ![...form.querySelectorAll('.er-vchk')].every(x => x.checked); } });
  }
  function erVerifDecide(e, ok) {
    if (!erBolehVf(e)) return toast('Anda tidak dapat memverifikasi pengembalian ini', 'warn');
    if (ok) {
      Object.assign(e, { status: 'selesai', verBy: state.me, verAt: isoNow().slice(0, 16) }); erLog(e, 'Finance', 'Verifikasi pengembalian', rp(erNilai(e)));
      toast(`Terverifikasi. Jurnal pengembalian disimpan final dan ${e.jenis ? 'sisa kasbon' : 'piutang'} ditutup.`);
    } else {
      const n = (($('#er-vfd') || {}).elements || {}).note; if (!n || !n.value.trim()) { if (n) { invalid(n, 'Isi catatan penolakan'); n.focus(); } return; }
      Object.assign(e, { status: 'kembali', vNote: n.value.trim(), kembali: null }); erLog(e, 'Finance', 'Tolak bukti pengembalian', e.vNote);
      toast('Ditolak. Pemohon diminta upload ulang bukti transfer.');
    }
    erKbAct(e, `Verifikasi pengembalian ${e.nomor}: ${ok ? 'terverifikasi' : 'ditolak'}`);
    state.erVf = 'all'; go('erVerif');
  }
  // ---- Tandai reimburse dibayar (ER-FR-11; sementara sampai menu payment ada)
  function erReimb(e) {
    if (!canErPay() || e.status !== 'reimburse') return toast('Anda tidak dapat menandai reimburse ini', 'warn');
    const d = -erSel(e), p = kasOf(e);
    openModal({ title: `Tandai Dibayar ${esc(e.nomor)}`, saveLabel: 'Tandai Dibayar',
      body: `<p class="hint top">Lebih expense <b>${rp(d)}</b> dibayar ke ${esc(userName(e.by))} (${esc(p.bank)} · ${esc(p.norek)} a.n. ${esc(p.nmRek)}). Sementara, sampai menu payment dibuat.</p>
        <div class="grid2">${field('Tanggal bayar' + req, `<input class="input" type="date" name="tgl" value="${todayIso}" max="${todayIso}">`)}${field('Keterangan', '<input class="input" name="ket" maxlength="150" placeholder="mis. Transfer BCA">')}</div>`,
      onSave: f => {
        if (!f.tgl.value) return invalid(f.tgl, 'Tanggal bayar wajib diisi');
        e.reimb = { tgl: f.tgl.value, ket: f.ket.value.trim(), by: state.me }; e.status = 'selesai'; erLog(e, 'Finance', 'Reimburse dibayar', rp(d));
        logAct('Pengajuan Biaya', 'Expense Report', 'Ubah', e.nomor, e.id, `Reimburse ${e.nomor} dibayar: ${rp(d)}`); toast(`${e.nomor}: reimburse ditandai dibayar`);
        state.erRb = 'selesai'; state.xlRb = 'selesai';
      } });
  }
  // ---- Approval Expense Report (menu Approval; ER-FR-07)
  const viewErAppr = () => `${pageHead('Approval Expense Report', 'Laporan Expense Report kasbon yang menunggu persetujuan <b>Finance</b> (1 tingkat). Reject mengembalikan laporan ke pemohon untuk direvisi.', 'ER-FR-07')}
    ${canErAppr() ? '' : '<div class="notice"><span>Anda dapat melihat daftar, tetapi tidak punya hak <b>Approve</b> di Approval Expense Report (Role &amp; Permission).</span></div>'}
    <div class="card">${toolbar('Cari nomor expense, kasbon, program, pemohon…', false)}<div id="list">${listErAppr()}</div></div>`;
  function listErAppr() {
    const rows = db.er.filter(e => e.status === 'menunggu' && matches([e.nomor, kasOf(e).nomor, pjById(kasOf(e).pj).nomor, userName(e.by), e.ket]));
    // Kolom acuan (Nomor SPK, Nomor Expense, Nomor Pengajuan, Customer, Sales, PL, Package, Keterangan, Tahap, Tipe, Selisih) digabung per kelompok.
    return listBlock(rows, [NO_COL,
      { label: 'Nomor Expense / Pengajuan', render: e => `<span class="code"><b>${esc(e.nomor)}</b></span><br><span class="er-tag">${esc(kasOf(e).nomor)}</span><br><span class="muted">Pengajuan ${PB_KAT[kasOf(e).kat]}</span>` },
      { label: 'Program / Customer', render: e => { const pj = pjById(kasOf(e).pj); return `<span class="code">${esc(pj.nomor)}</span><br>${esc(paketOf(mpOf(pj)).judul)}<br><span class="muted">${pj.jenis === 'b2b' ? esc((companyOf(pj) || {}).nama || '-') : 'Public'}</span>`; } },
      { label: 'Sales / Trainer', render: e => { const t = timOf(pjById(kasOf(e).pj)); return `${t.sales.length ? esc(t.sales.map(userName).join(', ')) : '-'}<br><span class="muted">${esc((t.trainer || {}).nama || '-')}</span>`; } },
      { label: 'Keterangan', render: e => `<div class="er-ket">${esc(e.ket)}<br><span class="muted">${esc(userName(e.by))}</span></div>` },
      { label: 'Tahap', render: () => '<span class="badge st-pb-menunggu">Menunggu Finance</span>' },
      { label: 'Selisih', render: e => erSelTag(erSel(e)) },
      { label: 'Action', cls: 'er-act', render: e => `<button type="button" class="btn btn-outline sm" data-act="er-review" data-id="${e.id}">Review</button>` }]);
  }
  TOUR.er = () => [
    tS(null, 'Expense Report', 'Laporan dan pertanggungjawaban <b>Kasbon</b> yang sudah Paid. Direct Payment tidak memakai Expense Report.'),
    tS('#view .card .tabs', 'Tab', '<b>Laporan Expense</b>: semua laporan. <b>Pengembalian Kasbon</b>: piutang lebih kasbon. <b>Lebih Expense</b>: reimburse ke pemohon.'),
    tS('[data-act="er-tambah"]', '+ Tambah Expense Report', 'Pilih program, lalu kasbon berstatus New, lalu isi realisasi per item dengan bukti nota.')
  ];
  TOUR.erAppr = () => [tS(null, 'Approval Expense Report', 'Laporan kasbon yang menunggu persetujuan <b>Finance</b>. Klik <b>Review</b> untuk memeriksa rincian, bukti nota, dan jurnal.')];
  TOUR.erVerif = () => [tS(null, 'Verifikasi Pengembalian Kasbon', 'Bukti transfer pengembalian lebih kasbon dari pemohon. Cocokkan dengan mutasi rekening, centang checklist, lalu verifikasi.')];

  // ---------- Monitoring Budget (MB-FR-01 – MB-FR-08; input/Invoice & Pengajuan/2026-12-01-monitoring-budget/) ----------
  // Laporan pengajuan vs realisasi: tab Per Program, Per Kasbon (kasbon vs realisasi Expense Report), Riwayat Overbudget, dengan Export Excel.
  // Tab Per Item dihapus 10-12-2026 (input/Invoice & Pengajuan/2026-12-10-monitoring-budget-tanpa-per-item/).
  // Tidak ada tabel baru: semua dihitung dari pengajuan (termasuk overbudget) dan Expense Report. Istilah: Diajukan = nominal pengajuan
  // (Waiting Approval / Waiting Payment / Paid); Realisasi = kasbon yang Expense Report-nya disetujui + Direct Payment yang Paid.
  const MB_TELAT = 7; // kasbon belum dilaporkan > 7 hari setelah acara selesai = terlambat (usulan, Q-ER-05)
  state.mbTab = 'prog'; state.mbKat = 'all'; state.mbPj = 'all'; state.mbSt = 'all'; state.mbObSt = 'all';
  // Filter status Riwayat Overbudget (02-12-2026): Disetujui = Waiting Payment + Paid.
  const MB_OB_ST = [['all', 'Semua status'], ['menunggu', 'Menunggu Approval'], ['ok', 'Disetujui (Waiting Payment / Paid)'], ['ditolak', 'Ditolak'], ['batal', 'Batal']];
  const mbObStOk = p => state.mbObSt === 'all' || (state.mbObSt === 'ok' ? PB_OK.includes(p.status) : p.status === state.mbObSt);
  const mbSeeAll = () => erSeeAll();
  const mbProgs = () => (mbSeeAll() ? db.quot.filter(x => x.status === 'final') : pbVisible()).filter(pj => ymOk(pj.tglMulai) && (state.mbPj === 'all' || pj.id === +state.mbPj));
  const mbKatOk = k => state.mbKat === 'all' || k === state.mbKat;
  const mbPbOf = pj => db.pb.filter(p => p.pj === pj.id && PB_AKTIF.includes(p.status) && mbKatOk(p.kat));
  const erOk = p => { const e = erOfKas(p); return e && ER_OK.includes(e.status) ? e : null; };
  const kasReal = p => { const e = erOk(p); return e ? e.real : 0; };
  // Status kasbon untuk laporan: belum dilaporkan / status Expense Report.
  const MB_ST = { belum: 'Belum dilaporkan', menunggu: 'Menunggu Approval Finance', ditolak: 'Ditolak (revisi)', kembali: 'Menunggu Pengembalian', verif: 'Menunggu Verifikasi', reimburse: 'Menunggu Dibayar', selesai: 'Selesai' };
  const mbStOf = p => { const e = erOfKas(p); return e ? e.status : 'belum'; };
  const mbUmur = p => Math.max(0, Math.round((Date.parse(todayIso) - Date.parse(p.paidAt || p.tanggal)) / 864e5));
  // Selisih bertumpuk (label di atas, nominal di bawah) agar kolom tidak melebar.
  const mbSel = d => d > 0 ? `<span class="er-sel kas">Lebih Kasbon</span><br>${rp(d)}` : d < 0 ? `<span class="er-sel exp">Lebih Expense</span><br>${rp(-d)}` : '<span class="er-sel bal">Balance</span>';
  const mbTelat = p => { const pj = pjById(p.pj); return mbStOf(p) === 'belum' && !!pj.tglSelesai && todayIso > addDays(pj.tglSelesai, MB_TELAT); };
  function mbProgRow(pj) {
    const list = mbPbOf(pj), kas = list.filter(p => p.jenis === 'kasbon'), dp = list.filter(p => p.jenis === 'dp');
    const s = state.mbKat === 'all' ? pbSum(pj) : pbSum(pj, state.mbKat);
    const paid = list.filter(p => p.status === 'paid');
    const kasPaid = kas.filter(p => p.status === 'paid'), dpPaid = dp.filter(p => p.status === 'paid');
    const obAll = db.pb.filter(p => p.pj === pj.id && p.ob > 0 && mbKatOk(p.kat));
    const sel = kasPaid.map(erOk).filter(Boolean).map(erSel);
    return { pj, budget: s.budget, ob: s.ob, obWait: sumBy(obAll.filter(p => p.status === 'menunggu'), 'ob'), nOb: obAll.filter(p => PB_AKTIF.includes(p.status)).length, diajukan: sumBy(list, 'total'), kasbon: sumBy(kas, 'total'), dp: sumBy(dp, 'total'), dibayar: sumBy(paid, 'total'),
      realisasi: kasPaid.reduce((t, p) => t + kasReal(p), 0) + sumBy(dpPaid, 'total'), belumLapor: sumBy(kasPaid.filter(p => !erOk(p)), 'total'),
      nBelum: kasPaid.filter(p => !erOk(p)).length, lebihKas: sel.filter(d => d > 0).reduce((t, d) => t + d, 0), lebihExp: -sel.filter(d => d < 0).reduce((t, d) => t + d, 0),
      terpakai: s.used, sisa: s.sisa, lebihExpBudget: s.lebihExp, serap: s.budget ? Math.round(s.used / s.budget * 100) : 0 };
  }
  const mbKasRows = () => { const ids = mbProgs().map(pj => pj.id);
    return db.pb.filter(p => p.jenis === 'kasbon' && p.status === 'paid' && ids.includes(p.pj) && mbKatOk(p.kat) && (state.mbSt === 'all' || mbStOf(p) === state.mbSt || (state.mbSt === 'telat' && mbTelat(p))))
      .filter(p => matches([p.nomor, pjById(p.pj).nomor, p.desk, userName(p.by), (erOfKas(p) || {}).nomor])).sort((a, b) => (b.paidAt || '').localeCompare(a.paidAt || '')); };
  // Riwayat overbudget (keputusan 01-12-2026): setiap pengajuan yang mengandung overbudget, semua status, terbaru di atas.
  const mbObRows = () => { const ids = mbProgs().map(pj => pj.id);
    return db.pb.filter(p => p.ob > 0 && ids.includes(p.pj) && mbKatOk(p.kat) && mbObStOk(p) && matches([p.nomor, pjById(p.pj).nomor, p.desk, p.obAlasan, userName(p.by)]))
      .sort((a, b) => b.tanggal.localeCompare(a.tanggal) || b.id - a.id); };
  const mbObKep = p => PB_OK.includes(p.status) ? `oleh ${esc(userName(p.apprBy))}<br>${esc(p.apprAt)}` : p.status === 'ditolak' ? `oleh ${esc(userName(p.apprBy))}, ${esc(p.apprAt)}<br>alasan: ${esc(p.alasanTolak)}` : p.status === 'batal' ? 'dibatalkan pengaju' : 'menunggu Manajemen';
  const mbObKepX = p => PB_OK.includes(p.status) ? `Disetujui ${userName(p.apprBy)} ${p.apprAt}` : p.status === 'ditolak' ? `Ditolak ${userName(p.apprBy)} ${p.apprAt}: ${p.alasanTolak}` : p.status === 'batal' ? 'Dibatalkan pengaju' : 'Menunggu approval';
  const viewMb = () => {
    const pjOpts = (mbSeeAll() ? db.quot.filter(x => x.status === 'final') : pbVisible()).map(pj => [String(pj.id), `${pj.nomor} · ${paketOf(mpOf(pj)).judul}`]);
    const tab = (k, l) => `<button class="tab ${state.mbTab === k ? 'active' : ''}" data-act="mb-tab" data-tab="${k}">${l}</button>`;
    const extra = ymFilter(db.quot.filter(x => x.status === 'final').map(x => x.tglMulai))
      + selectFilter('fmbpj', 'Filter program', state.mbPj, [['all', 'Semua program'], ...pjOpts])
      + selectFilter('fmbkat', 'Filter kategori', state.mbKat, [['all', 'Fixed & Variable Cost'], ['fixed', 'Fixed Cost'], ['variable', 'Variable Cost']])
      + (state.mbTab === 'kas' ? selectFilter('fmbst', 'Filter status laporan', state.mbSt, [['all', 'Semua status laporan'], ['telat', 'Terlambat dilaporkan'], ...Object.entries(MB_ST)]) : '')
      + (state.mbTab === 'ob' ? selectFilter('fmbob', 'Filter status overbudget', state.mbObSt, MB_OB_ST) : '');
    return `${pageHead('Monitoring Budget', 'Pengajuan vs laporan per program: budget, yang <b>diajukan</b>, yang sudah <b>dibayar</b>, dan <b>realisasi</b> dari Expense Report (kasbon) serta Direct Payment yang Paid. <b>Overbudget</b> (diajukan dan disetujui sebelum belanja) dan <b>Lebih Expense</b> (aktual di tempat, dari Expense Report) ditandai terpisah. Data mengikuti filter dan dapat diunduh ke Excel.', 'MB-FR-01 – MB-FR-09',
      '<button type="button" class="btn btn-accent" data-act="mb-xls">Export Excel</button>')}
      <div class="card"><div class="tabs">${tab('prog', 'Per Program')}${tab('kas', 'Per Kasbon')}${tab('ob', 'Riwayat Overbudget')}</div>
      ${toolbar(state.mbTab === 'ob' ? 'Cari nomor pengajuan, program, alasan, pengaju…' : 'Cari nomor program, kasbon, deskripsi, pemohon…', false, extra)}<div id="list">${listMb()}</div></div>`;
  };
  const mbKpi = rows => { const t = f => rows.reduce((s, r) => s + r[f], 0), budget = t('budget'), terpakai = t('terpakai');
    const nTelat = mbProgs().flatMap(pj => db.pb.filter(p => p.pj === pj.id && p.jenis === 'kasbon' && p.status === 'paid' && mbKatOk(p.kat))).filter(mbTelat).length;
    return `<div class="kpis mb-kpis"><div class="kpi"><div class="kpi-l">Budget</div><div class="kpi-v">${rp(budget)}</div><div class="kpi-s">${rows.length} program${t('ob') ? ` · termasuk overbudget ${rp(t('ob'))}` : ''}</div></div>
      <div class="kpi"><div class="kpi-l">Diajukan</div><div class="kpi-v">${rp(t('diajukan'))}</div><div class="kpi-s">Kasbon ${rp(t('kasbon'))} · DP ${rp(t('dp'))}</div></div>
      <div class="kpi"><div class="kpi-l">Realisasi</div><div class="kpi-v">${rp(t('realisasi'))}</div><div class="kpi-s">Dibayar ${rp(t('dibayar'))}</div></div>
      <div class="kpi ${t('belumLapor') ? 'bad' : ''}"><div class="kpi-l">Kasbon belum dilaporkan</div><div class="kpi-v">${rp(t('belumLapor'))}</div><div class="kpi-s">${t('nBelum')} kasbon${nTelat ? ` · <b>${nTelat} terlambat</b>` : ''}</div></div>
      <div class="kpi ${budget - terpakai < 0 ? 'bad' : 'good'}"><div class="kpi-l">Sisa Budget</div><div class="kpi-v">${rp(budget - terpakai)}</div><div class="kpi-s">serapan ${budget ? Math.round(terpakai / budget * 100) : 0}%</div></div></div>`; };
  function listMb() {
    const progRows = mbProgs().map(mbProgRow).filter(r => matches([r.pj.nomor, paketOf(mpOf(r.pj)).judul, r.pj.jenis === 'b2b' ? (companyOf(r.pj) || {}).nama : 'Public']));
    const kpi = mbKpi(progRows);
    if (state.mbTab === 'kas') {
      const rows = mbKasRows();
      return kpi + listBlock(rows, [NO_COL,
        { label: 'No. Kasbon / Pemohon', render: p => `<span class="code"><b>${esc(p.nomor)}</b></span><br>${esc(userName(p.by))}<br><span class="muted">Paid ${fmtTgl(p.paidAt)}</span>` },
        { label: 'Program / Kategori', render: p => `<div class="er-ket"><span class="code">${esc(pjById(p.pj).nomor)}</span><br><span class="muted">${PB_KAT[p.kat]} · ${esc(p.desk)}</span></div>` },
        { label: 'Kasbon', cls: 'money', render: p => rp(p.total) },
        { label: 'Realisasi', cls: 'money', render: p => erOk(p) ? rp(erOk(p).real) : '<span class="muted">-</span>' },
        { label: 'Selisih', cls: 'money', render: p => erOk(p) ? mbSel(erSel(erOk(p))) : '<span class="muted">-</span>' },
        { label: 'Expense Report', render: p => { const e = erOfKas(p); return e ? `<span class="code">${esc(e.nomor)}</span><br>${erBadge(e)}` : '<span class="badge st-draft">Belum dilaporkan</span>'; } },
        { label: 'Umur', render: p => `${mbUmur(p)} hari${mbTelat(p) ? '<br><span class="badge st-pb-ditolak">Terlambat</span>' : ''}` }]);
    }
    if (state.mbTab === 'ob') {
      const rows = mbObRows();
      return kpi + listBlock(rows, [NO_COL,
        { label: 'Tanggal / No. Pengajuan', cls: 'nowrap', render: p => `${tglPanjang(p.tanggal)}<br><span class="code">${esc(p.nomor)}</span><br>${pbJenisTag(p.jenis)}` },
        { label: 'Program / Kategori', render: p => `<span class="code">${esc(pjById(p.pj).nomor)}</span><br><span class="muted">${PB_KAT[p.kat]}</span>` },
        { label: 'Pengaju', render: p => esc(userName(p.by)) },
        { label: 'Pengajuan / Overbudget', cls: 'money', render: p => `${rp(p.total)}<br><span class="tag tag-ob">Overbudget</span><br><b class="pb-obnom">${rp(p.ob)}</b>` },
        { label: 'Alasan', render: p => `<div class="er-ket">${esc(p.obAlasan)}</div>` },
        { label: 'Keputusan', render: p => `${pbBadge(p.status)}<br><span class="muted">${mbObKep(p)}</span>` }]);
    }
    return kpi + listBlock(progRows, [NO_COL,
      { label: 'Program', render: r => `<button type="button" class="btn btn-ghost sm" data-act="mb-prog" data-id="${r.pj.id}">${esc(r.pj.nomor)}</button><br>${esc(paketOf(mpOf(r.pj)).judul)}<br><span class="muted">${fmtRange(r.pj.tglMulai, r.pj.tglSelesai)} · ${r.pj.jenis === 'b2b' ? esc((companyOf(r.pj) || {}).nama || '-') : 'Public'}</span>` },
      { label: 'Budget', cls: 'money', render: r => `${rp(r.budget)}${r.ob ? `<br><span class="tag tag-ob">Overbudget</span><br><span class="pb-obnom">${rp(r.ob)}</span>` : ''}${r.obWait ? `<br><span class="muted">menunggu ${rp(r.obWait)}</span>` : ''}` },
      { label: 'Diajukan', cls: 'money', render: r => `${rp(r.diajukan)}<br><span class="muted">Kasbon ${rp(r.kasbon)}</span><br><span class="muted">DP ${rp(r.dp)}</span>` },
      { label: 'Dibayar', cls: 'money', render: r => rp(r.dibayar) },
      { label: 'Realisasi', cls: 'money', render: r => `${rp(r.realisasi)}${r.belumLapor ? `<br><span class="neg">belum dilaporkan ${rp(r.belumLapor)}</span>` : ''}` },
      { label: 'Selisih Kasbon', cls: 'money', render: r => [r.lebihKas ? mbSel(r.lebihKas) : '', r.lebihExp ? mbSel(-r.lebihExp) : ''].filter(Boolean).join('<br>') || '<span class="muted">-</span>' },
      { label: 'Sisa Budget', cls: 'money', render: r => `<b class="${r.sisa < 0 ? 'neg' : ''}">${rp(r.sisa)}</b>${r.sisa < 0 && r.lebihExpBudget ? '<br><span class="er-sel exp">karena Lebih Expense</span>' : ''}<br><span class="mb-bar" aria-hidden="true"><i style="width:${Math.min(100, Math.max(0, r.serap))}%"></i></span><span class="muted">serapan ${r.serap}%</span>` }]);
  }
  // Export Excel (MB-FR-07): satu file, beberapa sheet (XML Spreadsheet; aplikasi: PhpSpreadsheet .xlsx). Mengikuti filter aktif.
  function mbXls() {
    const x = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const c = v => typeof v === 'number' ? `<Cell><Data ss:Type="Number">${v}</Data></Cell>` : `<Cell><Data ss:Type="String">${x(v)}</Data></Cell>`;
    const sheet = (nama, head, rows) => `<Worksheet ss:Name="${x(nama)}"><Table><Row>${head.map(h => `<Cell ss:StyleID="h"><Data ss:Type="String">${x(h)}</Data></Cell>`).join('')}</Row>${rows.map(r => `<Row>${r.map(c).join('')}</Row>`).join('')}</Table></Worksheet>`;
    const tanpaCari = fn => { const keep = state.q; state.q = ''; const r = fn(); state.q = keep; return r; };
    const pr = mbProgs().map(mbProgRow), kas = tanpaCari(mbKasRows), obr = tanpaCari(mbObRows);
    const t = f => pr.reduce((s, r) => s + r[f], 0);
    const filt = `Periode: ${state.fThn === 'all' ? 'semua tahun' : state.fThn}${state.fBln === 'all' ? '' : `-${state.fBln}`} · Program: ${state.mbPj === 'all' ? 'semua' : (pjById(+state.mbPj) || {}).nomor} · Kategori: ${state.mbKat === 'all' ? 'Fixed & Variable Cost' : PB_KAT[state.mbKat]}`;
    const xml = `<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Styles><Style ss:ID="h"><Font ss:Bold="1"/><Interior ss:Color="#E4E9F2" ss:Pattern="Solid"/></Style></Styles>
      ${sheet('Ringkasan', ['Keterangan', 'Nilai'], [['Monitoring Budget', `diunduh ${tglPanjang(todayIso)} oleh ${meName()}`], ['Filter', filt], ['Jumlah program', pr.length], ['Budget', t('budget')], ['Overbudget disetujui (termasuk dalam Budget)', t('ob')], ['Overbudget menunggu approval', t('obWait')], ['Diajukan', t('diajukan')], ['Diajukan Kasbon', t('kasbon')], ['Diajukan Direct Payment', t('dp')], ['Dibayar', t('dibayar')], ['Realisasi', t('realisasi')], ['Kasbon belum dilaporkan', t('belumLapor')], ['Lebih kasbon', t('lebihKas')], ['Lebih expense', t('lebihExp')], ['Terpakai', t('terpakai')], ['Sisa budget', t('sisa')]])}
      ${sheet('Per Program', ['No', 'No. Program', 'Program', 'Customer', 'Tanggal', 'Budget', 'Overbudget disetujui', 'Overbudget menunggu', 'Diajukan', 'Diajukan Kasbon', 'Diajukan Direct Payment', 'Dibayar', 'Realisasi', 'Kasbon belum dilaporkan', 'Lebih Kasbon', 'Lebih Expense', 'Terpakai', 'Sisa Budget', 'Serapan %'],
        pr.map((r, i) => [i + 1, r.pj.nomor, paketOf(mpOf(r.pj)).judul, r.pj.jenis === 'b2b' ? (companyOf(r.pj) || {}).nama || '' : 'Public', fmtRange(r.pj.tglMulai, r.pj.tglSelesai), r.budget, r.ob, r.obWait, r.diajukan, r.kasbon, r.dp, r.dibayar, r.realisasi, r.belumLapor, r.lebihKas, r.lebihExp, r.terpakai, r.sisa, r.serap]))}
      ${sheet('Per Kasbon', ['No', 'No. Kasbon', 'Tanggal Paid', 'No. Program', 'Kategori', 'Deskripsi', 'Pemohon', 'Kasbon', 'Realisasi', 'Selisih (+ lebih kasbon / - lebih expense)', 'No. Expense Report', 'Status Laporan', 'Umur (hari)', 'Terlambat'],
        kas.map((p, i) => { const e = erOfKas(p), ok = erOk(p); return [i + 1, p.nomor, p.paidAt || '', pjById(p.pj).nomor, PB_KAT[p.kat], p.desk, userName(p.by), p.total, ok ? ok.real : '', ok ? erSel(ok) : '', e ? e.nomor : '', MB_ST[mbStOf(p)], mbUmur(p), mbTelat(p) ? 'Ya' : '']; }))}
      ${sheet('Riwayat Overbudget', ['No', 'Tanggal Pengajuan', 'No. Pengajuan', 'Jenis', 'No. Program', 'Kategori', 'Pengaju', 'Total Pengajuan', 'Overbudget', 'Dalam Budget', 'Alasan Overbudget', 'Status', 'Keputusan'],
        obr.map((p, i) => [i + 1, p.tanggal, p.nomor, PB_JENIS[p.jenis], pjById(p.pj).nomor, PB_KAT[p.kat], userName(p.by), p.total, p.ob, p.total - p.ob, p.obAlasan, PB_PROG[p.status], mbObKepX(p)]))}</Workbook>`;
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([xml], { type: 'application/vnd.ms-excel' }));
    a.download = `Monitoring_Budget_${todayIso}.xls`;
    document.body.appendChild(a); a.click(); a.remove();
    logAct('Pengajuan Biaya', 'Monitoring Budget', 'Export', 'Monitoring Budget', null, `Export Excel monitoring budget (${pr.length} program, ${kas.length} kasbon)`);
    toast(`Excel Monitoring Budget diunduh: ${pr.length} program, ${kas.length} kasbon, ${obr.length} riwayat overbudget`);
  }
  TOUR.mb = () => [
    tS(null, 'Monitoring Budget', 'Pengajuan vs laporan: budget, diajukan, dibayar, realisasi, dan sisa per program.'),
    tS('#view .card .tabs', 'Tab', '<b>Per Program</b>: ringkasan, termasuk overbudget. <b>Per Kasbon</b>: kasbon vs realisasi Expense Report, termasuk yang terlambat dilaporkan. <b>Riwayat Overbudget</b>: kapan diajukan, oleh siapa, alasan, dan keputusannya.'),
    tS('[data-act="mb-xls"]', 'Export Excel', 'Mengunduh semua tab dalam satu file Excel, sesuai filter.')
  ];

  // ---------- Tutorial highlight driver.js (permintaan BA 12-11-2026; menggantikan callout Panduan) ----------
  // Dimulai dari tombol Tutorial di atas kartu tabel. Helper tS/tRows/tKol/tGear/tAdd ada di core.js; langkah yang elemennya tidak ada dilewati.

  TOUR.pb = () => [
    tS(null, 'Pengajuan Biaya', 'Tim program (Sales, Trainer, Manajemen) mengajukan <b>Kasbon / Direct Payment</b> dari budget costing Penjualan Program Final.'),
    tS('#view .card .tabs', 'Ajukan Biaya / Sudah Diajukan', '<b>Ajukan Biaya</b>: program yang Anda tangani. <b>Sudah Diajukan</b>: semua pengajuan Anda dan statusnya. Pengajuan yang sudah disetujui dapat dicetak lewat <b>Print Pengajuan</b>.'),
    tS('.toolbar', 'Cari dan saring', 'Cari program.'),
    // Program yang belum Closed, supaya rantai tutorial bisa lanjut ke form pengajuan.
    (() => { const b = [...document.querySelectorAll('#list [data-act="pb-open"]')].find(x => { const pj = pjById(+x.dataset.id); return pj && !pj.closed; }) || document.querySelector('[data-act="pb-open"]');
      return b && tS(b, 'Mulai: buka program', 'Membuka budget dan pengajuan satu program.', { lanjut: { label: 'Buka program', run: () => b.click(), ke: 'pbProg' } }); })()
  ];
  TOUR.pbProg = () => [
    tS('#view .pb-head', 'Program & budget', 'Budget = costing Penjualan Program Final; terpakai dan sisa per kategori.'),
    tS('#view .pb-kpis', 'Ringkasan', 'Total budget, terpakai, dan sisa.'),
    tS('[data-act="pb-add"]', '+ Add Pengajuan', 'Ajukan Kasbon atau Direct Payment. Bila melebihi sisa budget, kelebihannya ditandai <b>Overbudget</b> dan disetujui sekali bersama pengajuan.'),
    (() => { const b = document.querySelector('[data-act="pb-add"]:not([disabled])'); return b && { popover: { title: 'Buat pengajuan', description: 'Lanjut ke form pengajuan.' }, lanjut: { label: 'Buka form', run: () => b.click(), ke: 'pbForm' } }; })()
  ];
  TOUR.pbForm = () => [
    tS('.pf-formbar', 'Form pengajuan', 'Satu pengajuan untuk satu kategori budget.'),
    tS('#view .pb-radios', 'Jenis', '<b>Kasbon</b> (uang muka) atau <b>Direct Payment</b> (dibayar langsung).'),
    tS('#view .table.pb-in', 'Item', 'Isi item yang diajukan; estimasi, terpakai, dan sisa per item tampil sebagai acuan.'),
    tS('#pb-nb-add', 'Item di luar costing', 'Tambah kebutuhan yang tidak ada di costing; nilainya dihitung sebagai overbudget.'),
    tS('#pb-grand', 'Total', 'Total boleh melebihi sisa budget kategori; kelebihannya menjadi <b>overbudget</b> dengan alasan wajib.'),
    tS('#view .form-actions [type=submit]', 'Save', 'Pengajuan tersimpan dengan status Menunggu Approval.'),
    { popover: { title: 'Langkah berikutnya', description: 'Manajemen menyetujui di <b>Approval Pengajuan</b>; Finance <b>Tandai Paid</b> setelah dibayar.' }, lanjut: { label: 'Ke Approval', run: () => go('pbAppr'), ke: 'pbAppr' } }
  ];
  TOUR.pbAppr = () => [
    tS(null, 'Approval Pengajuan', 'Pengajuan biaya yang menunggu persetujuan <b>Manajemen</b>. Pengajuan yang melebihi budget bertanda <b>Overbudget</b>.'),
    tS(tGear(), 'Aksi', '<b>Lihat</b>: detail. <b>Proses</b>: setujui, atau tolak dengan alasan. Pengaju tidak dapat menyetujui pengajuannya sendiri.')
  ];
