<?php

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Master\MasterTestCase;

class Phase4Test extends MasterTestCase
{
    use Phase4Scenarios;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['quotation_peserta', 'quotation', 'penjualan_program'] as $t) {
            DB::statement('DROP TABLE '.$t);
        }
        DB::unprepared(file_get_contents(__DIR__.'/../../fixtures/sales_base.sql'));
        (require base_path('database/migrations/2026_11_13_130000_penjualan_quotation_to_be.php'))->up();
        (require base_path('database/migrations/2026_11_14_090000_sales_order_invoice.php'))->up();
        (require base_path('database/migrations/2026_11_14_100000_reschedule_refund.php'))->up();
        (require base_path('database/migrations/2026_11_17_090000_quotation_top.php'))->up();
        (require base_path('database/migrations/2026_11_18_100000_refund_approval.php'))->up();
        (require base_path('database/migrations/2026_11_19_090000_penjualan_batal_dampak.php'))->up();
        (require base_path('database/migrations/2026_11_19_100000_reschedule_deal_ulang.php'))->up();
        (require base_path('database/migrations/2026_11_19_110000_penjualan_multi_master.php'))->up();
        (require base_path('database/migrations/2027_01_25_090000_penjualan_lokasi_target_master.php'))->up();
        (require base_path('database/migrations/2027_01_25_100000_quotation_cakupan.php'))->up();
        (require base_path('database/migrations/2027_02_02_090000_program_quotation_gratis.php'))->up();
        (require base_path('database/migrations/2027_02_03_090000_sales_order_catatan.php'))->up();
        (require base_path('database/migrations/2027_01_14_090000_invoice_tgl_faktur.php'))->up();
        (require base_path('database/migrations/2027_01_15_090000_invoice_no_kuitansi.php'))->up();
        (require base_path('database/migrations/2027_01_17_090000_perlakuan_ppn_nonpkp.php'))->up();
        (require base_path('database/migrations/2027_02_01_090000_invoice_nomor_manual_jatuh_tempo.php'))->up();
        $this->seedPhase4();
    }
}
