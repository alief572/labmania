<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Request Payment irisan Approval (specs/docs-to-be/fr-nfr-request-payment.md RP-FR-07 – RP-FR-10, RP-FR-15, USULAN menunggu BA).
 * Hanya menu: approval_request_payment (lihat, approve) di header Pembayaran. Tabel sudah dibuat 2026_12_14_090000_request_payment.
 * Hak menu TIDAK diberikan otomatis; administrator mengaturnya lewat Role & Permission.
 * Setelah menu ini ada, Tandai Paid manual di Pengajuan Biaya (PB-FR-23) ditutup: Paid hanya lewat keputusan Setuju (App\Support\Expenses::paidViaRequestPayment).
 */
return new class extends Migration
{
    private const MENU = 'approval_request_payment';

    public function up(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $parent = (int) (DB::table('ms_menu')->where('kode', 'm_pembayaran')->value('id') ?? 0);
        if (! DB::table('ms_menu')->where('kode', self::MENU)->exists()) {
            DB::table('ms_menu')->insert(['kode' => self::MENU, 'judul' => 'Approval Request Payment', 'link' => '/approval/request-payment', 'parent_id' => $parent, 'kelompok' => 1,
                'urutan' => (int) DB::table('ms_menu')->where('parent_id', $parent)->max('urutan') + 10, 'aktif' => 1, 'sistem' => 0]);
        }
        $id = (int) DB::table('ms_menu')->where('kode', self::MENU)->value('id');
        foreach (['lihat', 'approve'] as $action) {
            DB::table('ms_menu_aksi')->insertOrIgnore(['id_menu' => $id, 'aksi' => $action]);
        }
    }

    /** Menu dan haknya dihapus; Tandai Paid manual aktif kembali karena menu penanda tidak ada. */
    public function down(): void
    {
        abort_if(DB::getDatabaseName() === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1', 500, 'db_labmania hanya boleh dimigrasi dengan ALLOW_DB_LABMANIA_MIGRATION=1.');
        $ids = DB::table('ms_menu')->where('kode', self::MENU)->pluck('id');
        DB::table('ms_group_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_user_akses')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu_aksi')->whereIn('id_menu', $ids)->delete();
        DB::table('ms_menu')->whereIn('id', $ids)->delete();
    }
};
