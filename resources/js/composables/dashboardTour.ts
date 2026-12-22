// Tutorial Dashboard (mockup mod-dashboard.js TOUR.dashboard): satu langkah per menu sidebar yang boleh dibuka user,
// urut seperti sidebar, dengan daftar "Pilih menu lain" dan tombol "Masuk ke <menu>" yang membuka tutorial halaman tujuan.
import type { DriveStep, PopoverDOM } from 'driver.js';
import { router } from '@inertiajs/vue3';
import { nextTick } from 'vue';
import { stripBase } from './appUrl';
import { activeTutorial, stopTutorial } from './tutorial';

type NavItem = { label: string; url: string; group: string | null };

// Deskripsi menu disalin dari mockup DASH_TOUR_DESC, dipetakan ke URL menu aplikasi.
export const MENU_DESC: Record<string, string> = {
    '/': 'Ringkasan Penjualan Program Final: jumlah program, pendapatan dan profit rencana, jadwal terdekat, dan data yang perlu ditindaklanjuti.',
    '/master/jenis-produk': 'Jenis produk yang dijual, mis. Pelatihan atau Sertifikasi. Dipakai saat menyusun Product.',
    '/master/jenis-sertifikat': 'Jenis sertifikat yang diberikan program. Dipakai saat menyusun Product.',
    '/master/jenis-bidang': 'Bidang keahlian program. Dipakai menyusun Product dan menyaring Katalog Produk.',
    '/master/varian-pelaksanaan': 'Cara pelaksanaan program, mis. offline atau online. Dipakai saat menyusun Product.',
    '/master/product': 'Product adalah gabungan jenis produk, bidang, varian, dan sertifikat. Hanya Product aktif yang bisa dipilih di Master Program.',
    '/master/katalog': 'Katalog promosi dari Product aktif: lingkup materi dan harga mulai dari, bisa dicetak PDF.',
    '/master/rate/fixed': 'Item biaya Fixed dan Variable beserta Default Cost. Menjadi pilihan costing di Master Program dan Penjualan Program.',
    '/master/user': 'Data karyawan, role, dan akun login. Hak khusus satu user diberikan lewat Override Permission.',
    '/master/role': 'Daftar role user. Hak tiap role diatur di Role & Permission.',
    '/permissions': 'Atur menu yang bisa dibuka tiap role dan aksinya: View, Add, Manage, Delete, Approve.',
    '/master/peserta': 'Database peserta. Terisi otomatis saat quotation Deal dan bisa dilengkapi manual.',
    '/master/company': 'Data customer perusahaan: NPWP, alamat, PIC, perlakuan PPN. Dipakai untuk penjualan B2B, quotation, dan invoice.',
    '/master/trainer': 'Data trainer dalam format CV beserta lampirannya. Trainer dipilih di Penjualan Program.',
    '/master/template-keterangan': 'Teks keterangan quotation per kategori: syarat, termasuk, tidak termasuk, dokumen. Butir Default langsung tercentang di quotation baru.',
    '/master/template-konfirmasi': 'Isian dan kalimat pernyataan yang diminta di link Konfirmasi Kehadiran, per jenis produk.',
    '/program': 'Program siap jual dengan costing dasar: HPP, harga jual, target profit. Disimpan Draft, lalu Finalkan agar bisa dijual.',
    '/penjualan-program': 'Jadwal penjualan Public atau B2B dari Master Program Final: tanggal, lokasi, trainer, harga, costing. Setelah Final bisa dibuatkan quotation dan di-reschedule.',
    '/quotation': 'Penawaran ke customer per Penjualan Program. Calon peserta mengisi link Konfirmasi Kehadiran, lalu quotation ditandai Deal.',
    '/sales-order': 'Sales Order terbentuk otomatis saat quotation Deal. Di sini SO ditandai siap invoice, dan Surat Kerja Trainer dicetak.',
    '/invoicing': 'Buat invoice dari Sales Order yang siap, catat pembayaran, dan terima bukti setor WAPU.',
    '/refund': 'Refund terbentuk otomatis bila peserta sudah membayar lalu tidak ikut. Diproses sampai transfer selesai.',
    '/refund/approval': 'Finance menyetujui atau menolak refund sebelum ditransfer.',
    '/manage-peserta': 'Peserta Deal per program: daftar hadir, name table, sertifikat, survei, dan Close Program.',
    '/manage-peserta/monitoring': 'Pantau peserta Deal lintas program: status invoice, sertifikat, dan catatan.',
    '/pengajuan-biaya': 'Tim program mengajukan Kasbon atau Direct Payment dari budget costing program; kelebihan budget diajukan dulu lewat Request Over Budget.',
    '/expense-report': 'Laporan realisasi kasbon yang sudah Paid: selisih dikembalikan atau di-reimburse.',
    '/pengajuan-biaya/approval': 'Manajemen menyetujui atau menolak pengajuan biaya.',
    '/approval/overbudget': 'Manajemen menyetujui atau menolak Request Over Budget; budget program bertambah setelah disetujui.',
    '/pengajuan-biaya/monitoring': 'Pengajuan vs laporan per program: budget, diajukan, realisasi, sisa, dan Export Excel.',
    '/expense-report/approval': 'Finance menyetujui atau menolak Expense Report kasbon.',
    '/expense-report/verifikasi': 'Finance memverifikasi bukti pengembalian lebih kasbon dengan mutasi rekening.',
    '/activity-log': 'Jejak semua perubahan data: siapa, kapan, modul apa, serta isi sebelum dan sesudah.',
};

const esc = (s: string) => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c] as string);
const pathOf = (a: HTMLAnchorElement) => stripBase(new URL(a.href, location.href).pathname);

/** Kosongkan pencarian menu, buka semua modul/sub menu, dan tampilkan sidebar yang tersembunyi agar tiap menu bisa disorot. */
export async function prepareSidebar(): Promise<void> {
    const side = document.getElementById('sidebar');
    if (!side) return;
    const search = side.querySelector<HTMLInputElement>('.nav-search input');
    if (search?.value) { search.value = ''; search.dispatchEvent(new Event('input')); await nextTick(); }
    side.querySelectorAll('details').forEach(d => { d.open = true; });
    const toggle = document.querySelector<HTMLButtonElement>('.menu-toggle');
    if (toggle?.getAttribute('aria-expanded') === 'false') { toggle.click(); await new Promise(r => setTimeout(r, 260)); }
}

export function dashboardSteps(items: NavItem[], name: string, current: string): DriveStep[] {
    const links = Array.from(document.querySelectorAll<HTMLAnchorElement>('#sidebar nav a[href]'));
    const menus = items.map(item => ({ ...item, el: links.find(a => pathOf(a) === item.url) })).filter(m => m.el);
    const intro: DriveStep = { element: document.querySelector<HTMLElement>('#sidebar .me-box') ?? undefined, popover: {
        title: 'Tutorial menu sesuai role Anda',
        description: menus.length ? `Anda masuk sebagai <b>${esc(name || '-')}</b>. Tutorial ini mengenalkan ${menus.length} menu yang bisa Anda buka di sidebar, sesuai hak akses role Anda.`
            : 'Role Anda belum punya hak membuka menu apa pun. Atur haknya di Master Data › Role & Permission.',
    } };
    const extras = (pop: PopoverDOM, url: string, label: string) => {
        const jump = document.createElement('label');
        jump.className = 'lm-tour-jump';
        jump.textContent = 'Pilih menu lain';
        const sel = document.createElement('select');
        let group: HTMLOptGroupElement | null = null, last: string | null = null;
        menus.forEach(m => {
            const mod = m.group || '';
            if (mod !== last) { last = mod; group = mod ? Object.assign(document.createElement('optgroup'), { label: mod }) : null; if (group) sel.appendChild(group); }
            (group || sel).appendChild(new Option(m.label, m.url, false, m.url === url));
        });
        // Panah di daftar tidak boleh ikut memindah langkah driver.js (driver mendengar keyup di window).
        sel.addEventListener('keyup', e => e.stopPropagation());
        sel.addEventListener('change', () => { const i = menus.findIndex(m => m.url === sel.value); if (i >= 0) activeTutorial()?.moveTo(i + 1); });
        jump.appendChild(sel);
        pop.description.appendChild(jump);
        if (url === current) return;
        const row = document.createElement('div');
        row.className = 'lm-tour-enter';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = `Masuk ke ${label} →`;
        btn.addEventListener('click', () => {
            const href = menus.find(m => m.url === url)?.el?.href;
            stopTutorial();
            if (href) router.visit(href, { onSuccess: async () => { await nextTick(); document.querySelector<HTMLElement>('[data-tutorial-key]')?.click(); } });
        });
        row.appendChild(btn);
        pop.wrapper.appendChild(row);
    };
    return [intro, ...menus.map(m => ({ element: m.el, popover: {
        title: m.group ? `${m.group} › ${m.label}` : m.label,
        description: esc(MENU_DESC[m.url] || `Buka menu ${m.label} dari sidebar.`),
        onPopoverRender: (pop: PopoverDOM) => extras(pop, m.url, m.label),
    } }))];
}
