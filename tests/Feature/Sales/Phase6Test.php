<?php

namespace Tests\Feature\Sales;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Master\MasterTestCase;

class Phase6Test extends MasterTestCase
{
    use OperationalDataTableScenarios;
    use Phase6Scenarios;
    use ExpenseOverbudgetScenarios;
    use ExpenseReportScenarios;
    use MonitoringBudgetScenarios;
    use ProfitLossScenarios;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['quotation_peserta', 'quotation', 'penjualan_program'] as $t) {
            DB::statement('DROP TABLE '.$t);
        }
        DB::unprepared(file_get_contents(__DIR__.'/../../fixtures/sales_base.sql'));
        foreach (['2026_11_13_130000_penjualan_quotation_to_be.php', '2026_11_14_090000_sales_order_invoice.php', '2026_11_14_100000_reschedule_refund.php', '2026_11_14_110000_operasional_biaya.php', '2026_12_04_100000_pengajuan_overbudget_menyatu.php', '2026_12_04_110000_expense_report.php', '2026_12_04_120000_monitoring_budget.php', '2026_11_17_090000_quotation_top.php', '2026_11_18_100000_refund_approval.php', '2026_11_19_090000_penjualan_batal_dampak.php', '2026_11_19_100000_reschedule_deal_ulang.php', '2026_11_19_110000_penjualan_multi_master.php', '2027_01_25_090000_penjualan_lokasi_target_master.php', '2027_01_25_100000_quotation_cakupan.php', '2027_02_02_090000_program_quotation_gratis.php', '2027_02_03_090000_sales_order_catatan.php', '2027_01_16_090000_report_profit_loss.php', '2027_01_18_090000_pengajuan_biaya_tgl_dibutuhkan.php', '2027_01_19_090000_request_overbudget.php', '2027_01_24_090000_expense_report_pajak.php'] as $f) {
            (require base_path('database/migrations/'.$f))->up();
        }
        $this->seedPhase6();
    }
}
