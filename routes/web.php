<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ApprovalRequestPaymentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CoaExpenseController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ConfirmationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartemenController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\OverbudgetController;
use App\Http\Controllers\ExpenseReportController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ProfitLossController;
use App\Http\Controllers\KatalogController;
use App\Http\Controllers\MasterAtributController;
use App\Http\Controllers\MasterBankController;
use App\Http\Controllers\MasterProgramController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\MonitoringBudgetController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PesertaController;
use App\Http\Controllers\ApprovalAssetPlanningController;
use App\Http\Controllers\ApprovalPerubahanBudgetController;
use App\Http\Controllers\ApprovalPengajuanPeriodikController;
use App\Http\Controllers\ApprovalPrAssetController;
use App\Http\Controllers\AssetPlanningController;
use App\Http\Controllers\AlokasiController;
use App\Http\Controllers\AlokasiPenampungController;
use App\Http\Controllers\ApprovalExpenseLapController;
use App\Http\Controllers\HistoricalAlokasiController;
use App\Http\Controllers\IncomingAssetController;
use App\Http\Controllers\IncomingDepartemenController;
use App\Http\Controllers\IncomingStokController;
use App\Http\Controllers\JurnalAllController;
use App\Http\Controllers\PoInvoiceController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\ReportJurnalAllController;
use App\Http\Controllers\OutgoingStokAtkController;
use App\Http\Controllers\AdjustmentStockController;
use App\Http\Controllers\StokGudangBarangController;
use App\Http\Controllers\PenerimaanPiutangController;
use App\Http\Controllers\ApprovalPettyCashController;
use App\Http\Controllers\ExpensePettyCashController;
use App\Http\Controllers\PelaporanPettyCashController;
use App\Http\Controllers\ApprovalTransportController;
use App\Http\Controllers\ApprovalKasbonPrController;
use App\Http\Controllers\ExpenseLapController;
use App\Http\Controllers\ExpenseLapReturnController;
use App\Http\Controllers\TransportInputController;
use App\Http\Controllers\TransportPengajuanController;
use App\Http\Controllers\KasbonPrController;
use App\Http\Controllers\MasterSupplierController;
use App\Http\Controllers\MetodePembelianController;
use App\Http\Controllers\PengajuanPeriodikController;
use App\Http\Controllers\PrAssetController;
use App\Http\Controllers\BudgetPeriodikController;
use App\Http\Controllers\BudgetStockController;
use App\Http\Controllers\PettyCashController;
use App\Http\Controllers\PrDepartemenController;
use App\Http\Controllers\PrStokController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\PriceRefController;
use App\Http\Controllers\PriceSupController;
use App\Http\Controllers\PrivateDocumentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\RateController;
use App\Http\Controllers\ReconfirmationController;
use App\Http\Controllers\RecordPaymentController;
use App\Http\Controllers\RecordRequestPaymentController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\RequestPaymentController;
use App\Http\Controllers\RescheduleController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SatuanController;
use App\Http\Controllers\StockCategoryController;
use App\Http\Controllers\StockMasterController;
use App\Http\Controllers\SurveyController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TrainerController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WilayahController;
use App\Http\Middleware\ConfirmationHeaders;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/konfirmasi_kehadiran/{token}', fn (string $token) => redirect('/konfirmasi/'.$token))
    ->where('token', '[a-f0-9]{32}')->middleware(ConfirmationHeaders::class);

Route::middleware(ConfirmationHeaders::class)->prefix('konfirmasi/{token}')->where(['token' => '[a-f0-9]{32}'])->group(function () {
    Route::get('/ulang', [ReconfirmationController::class, 'show']);
    Route::post('/ulang/preview', [ReconfirmationController::class, 'preview'])->middleware('throttle:confirmation');
    Route::post('/ulang', [ReconfirmationController::class, 'store'])->middleware('throttle:confirmation');
    Route::get('/', [ConfirmationController::class, 'show']);
    Route::post('/preview', [ConfirmationController::class, 'preview'])->middleware('throttle:confirmation');
    Route::post('/', [ConfirmationController::class, 'store'])->middleware('throttle:confirmation');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => Inertia::render('Auth/Login'))->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});
Route::middleware(ConfirmationHeaders::class)->prefix('survey/{token}')->where(['token' => '[A-Za-z0-9_-]{20}'])->group(function () {
    Route::get('/', [SurveyController::class, 'show']);
    Route::post('/', [SurveyController::class, 'store'])->middleware('throttle:confirmation');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::middleware(['auth', 'verified.account'])->group(function () {
    Route::get('/sales-order/program/{id}/data', [SalesOrderController::class, 'program'])->whereNumber('id')->defaults('datatable', true);
    Route::get('/quotation/batch/{id}/data', [QuotationController::class, 'batch'])->whereNumber('id')->defaults('datatable', true);
    Route::get('/pengaturan/menu/data', [MenuController::class, 'index'])->defaults('datatable', true);
    Route::get('/manage-peserta/{id}/data', [ParticipantController::class, 'show'])->defaults('datatable', true)->whereNumber('id');
    Route::get('/manage-peserta/monitoring/data', [ParticipantController::class, 'monitoring'])->defaults('datatable', true);
    Route::get('/pengajuan-biaya/approval/data', [ExpenseController::class, 'approval'])->defaults('datatable', true);
    Route::get('/expense-report/data', [ExpenseReportController::class, 'index'])->defaults('datatable', true);
    Route::get('/expense-report/create/data', [ExpenseReportController::class, 'create'])->defaults('datatable', true);
    Route::get('/expense-report/approval/data', [ExpenseReportController::class, 'approval'])->defaults('datatable', true);
    Route::get('/expense-report/verifikasi/data', [ExpenseReportController::class, 'verification'])->defaults('datatable', true);

    Route::get('/pengajuan-biaya/data', [ExpenseController::class, 'index'])->defaults('datatable', true);

    // Request Over Budget (dokumen terpisah dari pengajuan) dan approval-nya.
    Route::get('/pengajuan-biaya/program/{id}/overbudget/data', [OverbudgetController::class, 'program'])->whereNumber('id')->defaults('datatable', true);
    Route::post('/pengajuan-biaya/program/{id}/overbudget', [OverbudgetController::class, 'store'])->whereNumber('id');
    Route::get('/pengajuan-biaya/overbudget/{id}', [OverbudgetController::class, 'show'])->whereNumber('id');
    Route::post('/pengajuan-biaya/overbudget/{id}/{action}', [OverbudgetController::class, 'process'])->whereNumber('id')->where('action', 'setujui|tolak|batal');
    Route::get('/approval/overbudget/data', [OverbudgetController::class, 'approval'])->defaults('datatable', true);
    Route::get('/approval/overbudget', [OverbudgetController::class, 'approval']);

    Route::get('/manage-peserta/data', [ParticipantController::class, 'index'])->defaults('datatable', true);

    Route::get('/invoicing/data', [InvoiceController::class, 'index'])->defaults('datatable', true);

    Route::get('/refund/data', [RefundController::class, 'index'])->defaults('datatable', true);
    Route::get('/refund/approval/data', [RefundController::class, 'approval'])->defaults('datatable', true);

    Route::get('/sales-order/data', [SalesOrderController::class, 'index'])->defaults('datatable', true);

    Route::get('/quotation/data', [QuotationController::class, 'index'])->defaults('datatable', true);

    Route::get('/penjualan-program/data', [SalesController::class, 'index'])->defaults('datatable', true);

    Route::get('/program/data', [MasterProgramController::class, 'index'])->defaults('datatable', true);

    Route::prefix('manage-peserta')->group(function () {
        Route::get('/', [ParticipantController::class, 'index']);
        Route::get('/monitoring', [ParticipantController::class, 'monitoring']);
        Route::get('/monitoring/reschedule', [ParticipantController::class, 'reschedule']);
        Route::get('/{id}', [ParticipantController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/excel', [ParticipantController::class, 'excel'])->whereNumber('id');
        Route::get('/{id}/pdf/{kind}', [ParticipantController::class, 'pdf'])->whereNumber('id')->where('kind', 'hadir|name-table|draft');
        Route::post('/{id}/close', [ParticipantController::class, 'close'])->whereNumber('id');
        Route::post('/peserta/{id}/{action}', [ParticipantController::class, 'update'])->whereNumber('id')->where('action', 'nama|draft-kirim|bnsp|catatan|pengiriman|terbit');
        Route::post('/{id}/survey/{action}', [SurveyController::class, 'toggle'])->whereNumber('id')->where('action', 'buka|tutup');
        Route::get('/{id}/survey/excel', [SurveyController::class, 'excel'])->whereNumber('id');
    });
    Route::prefix('expense-report')->group(function () {
        Route::get('/', [ExpenseReportController::class, 'index']);
        Route::get('/create', [ExpenseReportController::class, 'create']);
        Route::get('/kasbon-terbuka', [ExpenseReportController::class, 'openKasbon']);
        Route::get('/program/{id}', [ExpenseReportController::class, 'program'])->whereNumber('id');
        Route::get('/approval', [ExpenseReportController::class, 'approval']);
        Route::get('/verifikasi', [ExpenseReportController::class, 'verification']);
        Route::get('/kasbon/{kasbonId}/buat', [ExpenseReportController::class, 'form'])->whereNumber('kasbonId');
        Route::post('/kasbon/{kasbonId}', [ExpenseReportController::class, 'store'])->whereNumber('kasbonId');
        Route::get('/{id}', [ExpenseReportController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/{action}', [ExpenseReportController::class, 'decide'])->whereNumber('id')->where('action', 'setujui|tolak');
        Route::get('/{id}/pengembalian', [ExpenseReportController::class, 'returnForm'])->whereNumber('id');
        Route::get('/verifikasi/{id}', [ExpenseReportController::class, 'verifyForm'])->whereNumber('id');
        Route::post('/{id}/pengembalian', [ExpenseReportController::class, 'sendReturn'])->whereNumber('id');
        Route::post('/{id}/verifikasi/{action}', [ExpenseReportController::class, 'verify'])->whereNumber('id')->where('action', 'verifikasi|tolak');
        Route::post('/{id}/reimburse', [ExpenseReportController::class, 'reimburse'])->whereNumber('id');
    });
    Route::prefix('budget-periodik')->group(function () {
        Route::get('/data', [BudgetPeriodikController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [BudgetPeriodikController::class, 'index']);
        Route::get('/coa', [BudgetPeriodikController::class, 'coa']);
        Route::post('/proses', [BudgetPeriodikController::class, 'proses']);
        Route::get('/{dept}', [BudgetPeriodikController::class, 'show'])->whereNumber('dept');
        Route::get('/{dept}/edit', [BudgetPeriodikController::class, 'edit'])->whereNumber('dept');
        Route::post('/{dept}', [BudgetPeriodikController::class, 'store'])->whereNumber('dept');
    });

    Route::prefix('approval/perubahan-budget')->group(function () {
        Route::get('/data', [ApprovalPerubahanBudgetController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ApprovalPerubahanBudgetController::class, 'index']);
        Route::get('/{no}', [ApprovalPerubahanBudgetController::class, 'show'])->where('no', 'BG-\d{4}-\d{3}');
        Route::get('/{no}/proses', [ApprovalPerubahanBudgetController::class, 'proses'])->where('no', 'BG-\d{4}-\d{3}');
        Route::post('/{no}', [ApprovalPerubahanBudgetController::class, 'decide'])->where('no', 'BG-\d{4}-\d{3}');
    });

    Route::prefix('asset-planning')->group(function () {
        Route::get('/data', [AssetPlanningController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [AssetPlanningController::class, 'index']);
        Route::get('/coa', [AssetPlanningController::class, 'coa']);
        Route::post('/', [AssetPlanningController::class, 'store']);
        Route::get('/{id}', [AssetPlanningController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [AssetPlanningController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [AssetPlanningController::class, 'destroy'])->whereNumber('id');
    });

    Route::prefix('approval/asset-planning/{level}')->where(['level' => 'finance|management'])->group(function () {
        Route::get('/data', [ApprovalAssetPlanningController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ApprovalAssetPlanningController::class, 'index']);
        Route::get('/{id}', [ApprovalAssetPlanningController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/{aksi}', [ApprovalAssetPlanningController::class, 'decide'])->whereNumber('id')->where('aksi', 'setuju|tolak');
    });

    Route::prefix('pr-asset')->group(function () {
        Route::get('/approval/data', [ApprovalPrAssetController::class, 'index'])->defaults('datatable', true);
        Route::get('/approval', [ApprovalPrAssetController::class, 'index']);
        Route::post('/approval/{id}/{aksi}', [ApprovalPrAssetController::class, 'decide'])->whereNumber('id')->where('aksi', 'setuju|tolak');
        Route::get('/data', [PrAssetController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [PrAssetController::class, 'index']);
        Route::get('/create', [PrAssetController::class, 'create']);
        Route::post('/', [PrAssetController::class, 'store']);
        Route::get('/{id}', [PrAssetController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/print', [PrAssetController::class, 'print'])->whereNumber('id');
        Route::post('/{id}/close', [PrAssetController::class, 'close'])->whereNumber('id');
    });

    Route::prefix('kasbon-pr')->group(function () {
        Route::get('/semua/data', [KasbonPrController::class, 'all'])->defaults('datatable', true);
        Route::get('/semua', [KasbonPrController::class, 'all']);
        Route::get('/data', [KasbonPrController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [KasbonPrController::class, 'index']);
        Route::get('/create', [KasbonPrController::class, 'create']);
        Route::get('/candidates', [KasbonPrController::class, 'candidates']);
        Route::get('/coa', [KasbonPrController::class, 'coa']);
        Route::get('/pr/{jenis}/{id}', [KasbonPrController::class, 'prDetail'])->where('jenis', 'departemen|stok|asset')->whereNumber('id');
        Route::post('/', [KasbonPrController::class, 'store']);
        Route::get('/{id}', [KasbonPrController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/edit', [KasbonPrController::class, 'edit'])->whereNumber('id');
        Route::post('/{id}', [KasbonPrController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/batal', [KasbonPrController::class, 'cancel'])->whereNumber('id');
        Route::get('/{id}/print', [KasbonPrController::class, 'print'])->whereNumber('id');
    });

    Route::prefix('approval/kasbon-pr/{level}')->where(['level' => 'finance|management'])->group(function () {
        Route::get('/data', [ApprovalKasbonPrController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ApprovalKasbonPrController::class, 'index']);
        Route::get('/coa', [ApprovalKasbonPrController::class, 'coa']);
        Route::post('/{id}/{aksi}', [ApprovalKasbonPrController::class, 'decide'])->whereNumber('id')->where('aksi', 'setuju|tolak');
    });

    // Laporan Expense (Direct Expense dan Expense Report dari Kasbon PR) + approval Finance/Management (USULAN menunggu BA).
    Route::prefix('expense')->group(function () {
        Route::get('/semua/data', [ExpenseLapController::class, 'all'])->defaults('datatable', true);
        Route::get('/semua', [ExpenseLapController::class, 'all']);
        Route::get('/data', [ExpenseLapController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ExpenseLapController::class, 'index']);
        Route::get('/create', [ExpenseLapController::class, 'create']);
        Route::get('/kasbon', [ExpenseLapController::class, 'kasbon']);
        Route::get('/kasbon/{id}', [ExpenseLapController::class, 'kasbonDetail'])->whereNumber('id');
        Route::get('/coa', [ExpenseLapController::class, 'coa']);
        Route::get('/selisih/data', [ExpenseLapController::class, 'selisih'])->defaults('datatable', true);
        Route::get('/pengembalian/data', [ExpenseLapReturnController::class, 'index'])->defaults('datatable', true);
        Route::get('/verifikasi/data', [ExpenseLapReturnController::class, 'queue'])->defaults('datatable', true);
        Route::get('/{id}/pengembalian', [ExpenseLapReturnController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/pengembalian', [ExpenseLapReturnController::class, 'send'])->whereNumber('id');
        Route::post('/{id}/pengembalian/{action}', [ExpenseLapReturnController::class, 'decide'])->whereNumber('id')->where('action', 'verifikasi|tolak');
        Route::post('/', [ExpenseLapController::class, 'store']);
        Route::get('/{id}', [ExpenseLapController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/edit', [ExpenseLapController::class, 'edit'])->whereNumber('id');
        Route::post('/{id}', [ExpenseLapController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/batal', [ExpenseLapController::class, 'cancel'])->whereNumber('id');
        Route::get('/{id}/print', [ExpenseLapController::class, 'print'])->whereNumber('id');
    });

    // Transportasi: Input, Pengajuan, List, dan Approval Finance (USULAN menunggu BA).
    Route::prefix('transport')->group(function () {
        Route::get('/data', [TransportInputController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [TransportInputController::class, 'index']);
        Route::get('/create', [TransportInputController::class, 'create']);
        Route::get('/coa', [TransportInputController::class, 'coa']);
        Route::post('/', [TransportInputController::class, 'store']);
        Route::get('/{id}', [TransportInputController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/edit', [TransportInputController::class, 'edit'])->whereNumber('id');
        Route::post('/{id}', [TransportInputController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/hapus', [TransportInputController::class, 'destroy'])->whereNumber('id');
    });

    Route::prefix('transport-pengajuan')->group(function () {
        Route::get('/semua/data', [TransportPengajuanController::class, 'all'])->defaults('datatable', true);
        Route::get('/semua', [TransportPengajuanController::class, 'all']);
        Route::get('/data', [TransportPengajuanController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [TransportPengajuanController::class, 'index']);
        Route::get('/create', [TransportPengajuanController::class, 'create']);
        Route::get('/kandidat', [TransportPengajuanController::class, 'kandidat']);
        Route::post('/', [TransportPengajuanController::class, 'store']);
        Route::get('/{id}', [TransportPengajuanController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/edit', [TransportPengajuanController::class, 'edit'])->whereNumber('id');
        Route::post('/{id}', [TransportPengajuanController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/batal', [TransportPengajuanController::class, 'cancel'])->whereNumber('id');
        Route::get('/{id}/print', [TransportPengajuanController::class, 'print'])->whereNumber('id');
    });

    // Pengajuan Pembayaran Periodik + Approval (USULAN menunggu BA).
    Route::prefix('pengajuan-periodik')->group(function () {
        Route::get('/data', [PengajuanPeriodikController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [PengajuanPeriodikController::class, 'index']);
        Route::get('/create', [PengajuanPeriodikController::class, 'create']);
        Route::post('/', [PengajuanPeriodikController::class, 'store']);
        Route::get('/{id}/detail', [PengajuanPeriodikController::class, 'detail'])->whereNumber('id');
        Route::get('/{id}/edit', [PengajuanPeriodikController::class, 'edit'])->whereNumber('id');
        Route::post('/{id}', [PengajuanPeriodikController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/batal', [PengajuanPeriodikController::class, 'cancel'])->whereNumber('id');
        Route::post('/item/{id}/tutup', [PengajuanPeriodikController::class, 'closeItem'])->whereNumber('id');
        Route::get('/item/{id}/print', [PengajuanPeriodikController::class, 'print'])->whereNumber('id');
    });

    Route::prefix('approval/pengajuan-periodik')->group(function () {
        Route::get('/data', [ApprovalPengajuanPeriodikController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ApprovalPengajuanPeriodikController::class, 'index']);
        Route::get('/{id}', [ApprovalPengajuanPeriodikController::class, 'proses'])->whereNumber('id');
        Route::post('/{id}', [ApprovalPengajuanPeriodikController::class, 'decide'])->whereNumber('id');
    });

    // Master Supplier, Purchase Order, Approval PO, dan Closed PO (USULAN menunggu BA).
    Route::prefix('master-supplier')->group(function () {
        Route::get('/data', [MasterSupplierController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [MasterSupplierController::class, 'index']);
        Route::post('/', [MasterSupplierController::class, 'store']);
        Route::post('/{id}', [MasterSupplierController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/status', [MasterSupplierController::class, 'status'])->whereNumber('id');
    });
    Route::prefix('purchase-order')->group(function () {
        Route::get('/data', [PurchaseOrderController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [PurchaseOrderController::class, 'index']);
        Route::get('/pilih-pr', [PurchaseOrderController::class, 'pick']);
        Route::get('/create', [PurchaseOrderController::class, 'create']);
        Route::post('/', [PurchaseOrderController::class, 'store']);
        Route::get('/{id}', [PurchaseOrderController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/edit', [PurchaseOrderController::class, 'edit'])->whereNumber('id');
        Route::post('/{id}', [PurchaseOrderController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/close', [PurchaseOrderController::class, 'close'])->whereNumber('id');
        Route::get('/{id}/print', [PurchaseOrderController::class, 'print'])->whereNumber('id');
    });
    Route::prefix('approval-po')->group(function () {
        Route::get('/data', [PurchaseOrderController::class, 'approvalIndex'])->defaults('datatable', true);
        Route::get('/', [PurchaseOrderController::class, 'approvalIndex']);
        Route::get('/{id}', [PurchaseOrderController::class, 'approvalShow'])->whereNumber('id');
        Route::post('/{id}', [PurchaseOrderController::class, 'decide'])->whereNumber('id');
    });
    Route::prefix('closed-po')->group(function () {
        Route::get('/data', [PurchaseOrderController::class, 'closedIndex'])->defaults('datatable', true);
        Route::get('/', [PurchaseOrderController::class, 'closedIndex']);
        Route::get('/{id}', [PurchaseOrderController::class, 'closedShow'])->whereNumber('id');
    });

    // Receive Invoice PO: tagihan supplier per termin TOP (USULAN menunggu BA).
    Route::prefix('receive-invoice')->group(function () {
        Route::get('/data', [PoInvoiceController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [PoInvoiceController::class, 'index']);
        Route::get('/create', [PoInvoiceController::class, 'create']);
        Route::post('/', [PoInvoiceController::class, 'store']);
        Route::get('/{id}', [PoInvoiceController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/print', [PoInvoiceController::class, 'print'])->whereNumber('id');
        Route::get('/{id}/file', [PoInvoiceController::class, 'file'])->whereNumber('id');
        Route::post('/{id}/batal', [PoInvoiceController::class, 'cancel'])->whereNumber('id');
    });

    // Incoming Departemen: tanda terima barang/jasa dari PO Departemen dan Kasbon PR Departemen (USULAN menunggu BA).
    Route::prefix('incoming-departemen')->group(function () {
        Route::get('/data', [IncomingDepartemenController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [IncomingDepartemenController::class, 'index']);
        Route::get('/create', [IncomingDepartemenController::class, 'create']);
        Route::get('/sumber/{supplier}', [IncomingDepartemenController::class, 'documents'])->where('supplier', 'non-po|[1-9]\d{0,9}');
        Route::get('/sumber/{supplier}/{id}', [IncomingDepartemenController::class, 'items'])->where('supplier', 'non-po|[1-9]\d{0,9}')->whereNumber('id');
        Route::post('/', [IncomingDepartemenController::class, 'store']);
        Route::get('/{kode}/print', [IncomingDepartemenController::class, 'print'])->where('kode', 'TRD\d{8}');
        Route::get('/{kode}/file', [IncomingDepartemenController::class, 'file'])->where('kode', 'TRD\d{8}');
        Route::get('/{kode}', [IncomingDepartemenController::class, 'show'])->where('kode', 'TRD\d{8}');
    });

    // Incoming Asset: tanda terima aset dari PO Asset (USULAN menunggu BA).
    Route::prefix('incoming-asset')->group(function () {
        Route::get('/data', [IncomingAssetController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [IncomingAssetController::class, 'index']);
        Route::get('/create', [IncomingAssetController::class, 'create']);
        Route::get('/sumber/{id}', [IncomingAssetController::class, 'items'])->whereNumber('id');
        Route::post('/', [IncomingAssetController::class, 'store']);
        Route::get('/{kode}/print', [IncomingAssetController::class, 'print'])->where('kode', 'TAS\d{8}');
        Route::get('/{kode}/file', [IncomingAssetController::class, 'file'])->where('kode', 'TAS\d{8}');
        Route::get('/{kode}', [IncomingAssetController::class, 'show'])->where('kode', 'TAS\d{8}');
    });

    // Incoming Stok: penerimaan barang stok dari Kasbon atau Pembelian Cash (PR stok) (USULAN menunggu BA).
    Route::prefix('incoming-stok')->group(function () {
        Route::get('/data', [IncomingStokController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [IncomingStokController::class, 'index']);
        Route::get('/create', [IncomingStokController::class, 'create']);
        Route::get('/sumber/{sumber}', [IncomingStokController::class, 'documents'])->where('sumber', 'kasbon|cash|po');
        Route::get('/sumber/{sumber}/{id}', [IncomingStokController::class, 'items'])->where('sumber', 'kasbon|cash|po')->whereNumber('id');
        Route::post('/', [IncomingStokController::class, 'store']);
        Route::get('/{kode}/print', [IncomingStokController::class, 'print'])->where('kode', 'TRA\d{8}');
        Route::get('/{kode}', [IncomingStokController::class, 'show'])->where('kode', 'TRA\d{8}');
    });

    // Adjustment Stock: koreksi stok PLUS/MINUS satu barang dengan No BA (USULAN menunggu BA).
    Route::prefix('adjustment-stock')->group(function () {
        Route::get('/data', [AdjustmentStockController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [AdjustmentStockController::class, 'index']);
        Route::get('/create', [AdjustmentStockController::class, 'create']);
        Route::post('/', [AdjustmentStockController::class, 'store']);
    });

    // Stock (Stok Gudang Barang): laporan stok per gudang, riwayat kartu stok, dan unduh Excel (USULAN menunggu BA).
    Route::prefix('stok-gudang-barang')->group(function () {
        Route::get('/data', [StokGudangBarangController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [StokGudangBarangController::class, 'index']);
        Route::get('/export', [StokGudangBarangController::class, 'export']);
        Route::get('/history/{gudang}/{material}', [StokGudangBarangController::class, 'history'])->whereNumber(['gudang', 'material']);
        Route::get('/history/{gudang}/{material}/export', [StokGudangBarangController::class, 'exportHistory'])->whereNumber(['gudang', 'material']);
    });

    // Outgoing ATK Household: pengeluaran barang stok untuk Department (USULAN menunggu BA).
    Route::prefix('outgoing-stok-atk')->group(function () {
        Route::get('/data', [OutgoingStokAtkController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [OutgoingStokAtkController::class, 'index']);
        Route::get('/create', [OutgoingStokAtkController::class, 'create']);
        Route::get('/barang', [OutgoingStokAtkController::class, 'barang'])->defaults('datatable', true);
        Route::get('/export', [OutgoingStokAtkController::class, 'export']);
        Route::post('/', [OutgoingStokAtkController::class, 'store']);
        Route::get('/{kode}/print', [OutgoingStokAtkController::class, 'print'])->where('kode', 'TRM\d{8}');
        Route::get('/{kode}', [OutgoingStokAtkController::class, 'show'])->where('kode', 'TRM\d{8}');
    });

    // Jurnal All dan Report Jurnal All: antrean posting jurnal ke DB GL dan laporan yang sudah diposting (USULAN menunggu BA).
    Route::prefix('jurnal-all')->group(function () {
        Route::get('/', [JurnalAllController::class, 'index']);
        Route::get('/data', [JurnalAllController::class, 'index'])->defaults('datatable', true);
        Route::get('/detail', [JurnalAllController::class, 'show']);
        Route::get('/export', [JurnalAllController::class, 'export']);
        Route::post('/post', [JurnalAllController::class, 'post']);
    });
    Route::prefix('report-jurnal-all')->group(function () {
        Route::get('/', [ReportJurnalAllController::class, 'index']);
        Route::get('/data', [ReportJurnalAllController::class, 'index'])->defaults('datatable', true);
        Route::get('/detail', [ReportJurnalAllController::class, 'show']);
        Route::get('/export', [ReportJurnalAllController::class, 'export']);
    });

    // Penerimaan Piutang: pelunasan Invoice dari split Alokasi jenis 1 dengan PPh 23, Biaya Admin, dan Sisa Piutang (USULAN menunggu BA).
    Route::prefix('penerimaan-piutang')->group(function () {
        Route::get('/', [PenerimaanPiutangController::class, 'index']);
        Route::get('/draft', [PenerimaanPiutangController::class, 'draft'])->defaults('datatable', true);
        Route::get('/report', [PenerimaanPiutangController::class, 'report'])->defaults('datatable', true);
        Route::get('/export', [PenerimaanPiutangController::class, 'export']);
        Route::get('/proses/{split}', [PenerimaanPiutangController::class, 'create'])->whereNumber('split');
        Route::get('/proses/{split}/invoice', [PenerimaanPiutangController::class, 'invoices'])->whereNumber('split');
        Route::post('/preview', [PenerimaanPiutangController::class, 'preview']);
        Route::post('/', [PenerimaanPiutangController::class, 'store']);
        Route::get('/{id}', [PenerimaanPiutangController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/rollback', [PenerimaanPiutangController::class, 'rollback'])->whereNumber('id');
    });

    // Alokasi rekening koran: daftar, unggah, manual, split, penampung, dan Historical (USULAN menunggu BA).
    Route::prefix('alokasi')->group(function () {
        Route::get('/data', [AlokasiController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [AlokasiController::class, 'index']);
        Route::post('/preview', [AlokasiController::class, 'preview']);
        Route::post('/', [AlokasiController::class, 'store']);
        Route::post('/manual', [AlokasiController::class, 'manual']);
        Route::get('/historical/data', [HistoricalAlokasiController::class, 'index'])->defaults('datatable', true);
        Route::get('/historical', [HistoricalAlokasiController::class, 'index']);
        foreach (['pengembalian-kasbon' => 3, 'mutasi' => 4, 'transaksi-bank' => 5, 'pembayaran' => 6, 'kalibrasi' => 7] as $slug => $jenis) {
            Route::get("/{$slug}/data", [AlokasiPenampungController::class, 'index'])->defaults('jenis', $jenis)->defaults('datatable', true);
            Route::get("/{$slug}", [AlokasiPenampungController::class, 'index'])->defaults('jenis', $jenis);
        }
        Route::get('/{id}/split', [AlokasiController::class, 'split'])->whereNumber('id');
        Route::post('/{id}/split', [AlokasiController::class, 'saveSplit'])->whereNumber('id');
        Route::get('/{id}', [AlokasiController::class, 'show'])->whereNumber('id');
    });

    // Petty Cash: Transaksi, Pelaporan, dan Approval Pelaporan (USULAN menunggu BA).
    Route::prefix('petty-cash')->group(function () {
        Route::get('/data', [ExpensePettyCashController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ExpensePettyCashController::class, 'index']);
        Route::get('/create', [ExpensePettyCashController::class, 'create']);
        Route::post('/', [ExpensePettyCashController::class, 'store']);
        Route::get('/{id}', [ExpensePettyCashController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/edit', [ExpensePettyCashController::class, 'edit'])->whereNumber('id');
        Route::post('/{id}', [ExpensePettyCashController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [ExpensePettyCashController::class, 'destroy'])->whereNumber('id');
    });

    Route::prefix('petty-cash-pelaporan')->group(function () {
        Route::get('/data', [PelaporanPettyCashController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [PelaporanPettyCashController::class, 'index']);
        Route::post('/', [PelaporanPettyCashController::class, 'store']);
        Route::get('/{id}', [PelaporanPettyCashController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/konfirmasi', [PelaporanPettyCashController::class, 'confirm'])->whereNumber('id');
        Route::post('/{id}/ajukan', [PelaporanPettyCashController::class, 'submit'])->whereNumber('id');
        Route::get('/{id}/print', [PelaporanPettyCashController::class, 'print'])->whereNumber('id');
    });

    Route::prefix('approval/petty-cash')->group(function () {
        Route::get('/data', [ApprovalPettyCashController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ApprovalPettyCashController::class, 'index']);
        Route::get('/{id}', [ApprovalPettyCashController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/setuju', [ApprovalPettyCashController::class, 'approve'])->whereNumber('id');
        Route::post('/{id}/tolak', [ApprovalPettyCashController::class, 'reject'])->whereNumber('id');
    });

    Route::prefix('approval/transport')->group(function () {
        Route::get('/data', [ApprovalTransportController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ApprovalTransportController::class, 'index']);
        Route::post('/{id}/{aksi}', [ApprovalTransportController::class, 'decide'])->whereNumber('id')->where('aksi', 'setuju|tolak');
    });

    Route::prefix('approval/expense/{level}')->where(['level' => 'finance|management'])->group(function () {
        Route::get('/data', [ApprovalExpenseLapController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ApprovalExpenseLapController::class, 'index']);
        Route::post('/{id}/{aksi}', [ApprovalExpenseLapController::class, 'decide'])->whereNumber('id')->where('aksi', 'setuju|tolak');
    });

    Route::prefix('metode-pembelian')->group(function () {
        Route::get('/data', [MetodePembelianController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [MetodePembelianController::class, 'index']);
        Route::get('/create', [MetodePembelianController::class, 'create']);
        Route::get('/candidates', [MetodePembelianController::class, 'candidates']);
        Route::post('/', [MetodePembelianController::class, 'store']);
        Route::get('/{jenis}/{id}', [MetodePembelianController::class, 'show'])->where('jenis', 'departemen|stok|asset')->whereNumber('id');
    });

    Route::prefix('budget-stock')->group(function () {
        Route::get('/data', [BudgetStockController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [BudgetStockController::class, 'index']);
        Route::get('/kompilasi', [BudgetStockController::class, 'kompilasi']);
        Route::get('/{warehouse}/edit', [BudgetStockController::class, 'edit'])->whereNumber('warehouse');
        Route::put('/{warehouse}', [BudgetStockController::class, 'update'])->whereNumber('warehouse');
        Route::get('/{warehouse}/excel', [BudgetStockController::class, 'excel'])->whereNumber('warehouse');
    });

    Route::prefix('pr-stok')->group(function () {
        Route::get('/data', [PrStokController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [PrStokController::class, 'index']);
        Route::get('/create', [PrStokController::class, 'create']);
        Route::get('/reorder/{category}', [PrStokController::class, 'reorder'])->whereNumber('category');
        Route::post('/', [PrStokController::class, 'store']);
        Route::get('/approval/data', [PrStokController::class, 'queue'])->defaults('datatable', true);
        Route::get('/approval', [PrStokController::class, 'queue']);
        Route::get('/{id}', [PrStokController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/edit', [PrStokController::class, 'edit'])->whereNumber('id');
        Route::get('/{id}/print', [PrStokController::class, 'print'])->whereNumber('id');
        Route::put('/{id}', [PrStokController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/close', [PrStokController::class, 'close'])->whereNumber('id');
        Route::post('/{id}/{aksi}', [PrStokController::class, 'decide'])->whereNumber('id')->where('aksi', 'setuju|tolak');
    });

    Route::prefix('pr-departemen')->group(function () {
        Route::get('/data', [PrDepartemenController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [PrDepartemenController::class, 'index']);
        Route::get('/create', [PrDepartemenController::class, 'create']);
        Route::post('/', [PrDepartemenController::class, 'store']);
        Route::get('/approval/{tahap}/data', [PrDepartemenController::class, 'queue'])->where('tahap', 'finance|management')->defaults('datatable', true);
        Route::get('/approval/{tahap}', [PrDepartemenController::class, 'queue'])->where('tahap', 'finance|management');
        Route::get('/{id}', [PrDepartemenController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/edit', [PrDepartemenController::class, 'edit'])->whereNumber('id');
        Route::get('/{id}/print', [PrDepartemenController::class, 'print'])->whereNumber('id');
        Route::post('/{id}', [PrDepartemenController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/close', [PrDepartemenController::class, 'close'])->whereNumber('id');
        Route::post('/{id}/{tahap}/{aksi}', [PrDepartemenController::class, 'decide'])->whereNumber('id')->where(['tahap' => 'finance|management', 'aksi' => 'setuju|tolak']);
    });
    Route::prefix('approval/request-payment')->group(function () {
        Route::get('/data', [ApprovalRequestPaymentController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [ApprovalRequestPaymentController::class, 'index']);
        Route::get('/{id}', [ApprovalRequestPaymentController::class, 'show'])->whereNumber('id');
        Route::post('/{id}', [ApprovalRequestPaymentController::class, 'decide'])->whereNumber('id');
    });
    Route::prefix('payment')->group(function () {
        Route::get('/data', [PaymentController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [PaymentController::class, 'index']);
        Route::get('/bayar/{id}', [PaymentController::class, 'bayar'])->whereNumber('id');
        Route::post('/bayar/{id}/preview', [PaymentController::class, 'preview'])->whereNumber('id');
        Route::post('/bayar/{id}', [PaymentController::class, 'store'])->whereNumber('id');
    });
    Route::prefix('record-payment')->group(function () {
        Route::get('/data', [RecordPaymentController::class, 'index'])->defaults('datatable', true);
        Route::get('/export', [RecordPaymentController::class, 'export']);
        Route::get('/', [RecordPaymentController::class, 'index']);
        Route::get('/{id}', [RecordPaymentController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/voucher', [RecordPaymentController::class, 'voucher'])->whereNumber('id');
    });
    Route::prefix('record-request-payment')->group(function () {
        Route::get('/export-item', [RecordRequestPaymentController::class, 'exportItems']);
        Route::get('/export-pgj/data', [RecordRequestPaymentController::class, 'exportPgjList']);
        Route::get('/export-pgj', [RecordRequestPaymentController::class, 'exportPgj']);
        Route::post('/dokumen', [RecordRequestPaymentController::class, 'dokumenPgj']);
        Route::get('/data', [RecordRequestPaymentController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [RecordRequestPaymentController::class, 'index']);
        Route::get('/{id}/export', [RecordRequestPaymentController::class, 'exportBatch'])->whereNumber('id');
        Route::get('/{id}/dokumen', [RecordRequestPaymentController::class, 'dokumen'])->whereNumber('id');
        Route::get('/{id}', [RecordRequestPaymentController::class, 'show'])->whereNumber('id');
    });
    Route::prefix('request-payment')->group(function () {
        Route::get('/data', [RequestPaymentController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [RequestPaymentController::class, 'index']);
        Route::post('/', [RequestPaymentController::class, 'store']);
        Route::get('/riwayat/{id}', [RequestPaymentController::class, 'history'])->whereNumber('id');
        Route::get('/atur', [RequestPaymentController::class, 'atur']);
        Route::get('/export', [RequestPaymentController::class, 'export']);
    });
    Route::prefix('report/profit-loss')->group(function () {
        Route::get('/', [ProfitLossController::class, 'index']);
        Route::get('/export', [ProfitLossController::class, 'export']);
        Route::get('/{id}', [ProfitLossController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/pdf', [ProfitLossController::class, 'print'])->whereNumber('id');
    });
    Route::prefix('pengajuan-biaya')->group(function () {
        Route::get('/monitoring', [MonitoringBudgetController::class, 'index']);
        Route::get('/monitoring/export', [MonitoringBudgetController::class, 'export']);
        Route::get('/', [ExpenseController::class, 'index']);
        Route::get('/approval', [ExpenseController::class, 'approval']);
        Route::get('/program/{id}/data', [ExpenseController::class, 'program'])->whereNumber('id')->defaults('datatable', true);
        Route::get('/program/{id}', [ExpenseController::class, 'program'])->whereNumber('id');
        Route::post('/program/{id}/pengajuan', [ExpenseController::class, 'store'])->whereNumber('id');
        Route::get('/pengajuan/{id}', [ExpenseController::class, 'show'])->whereNumber('id');
        Route::get('/pengajuan/{id}/print', [ExpenseController::class, 'print'])->whereNumber('id');
        Route::post('/pengajuan/{id}/ajukan-ulang', [ExpenseController::class, 'resubmit'])->whereNumber('id');
        Route::post('/pengajuan/{id}/{action}', [ExpenseController::class, 'process'])->whereNumber('id')->where('action', 'setujui|tolak|batal|paid');
    });
    Route::get('/', [DashboardController::class, 'index'])->name('home');
    Route::get('/dashboard/kpi/{kpi}/data', [DashboardController::class, 'data'])->where('kpi', 'final|pend|prof|draft')->defaults('datatable', true);
    Route::get('/dashboard/kpi/{kpi}', [DashboardController::class, 'detail'])->where('kpi', 'final|pend|prof|draft|so');
    Route::get('/activity-log/data', ActivityLogController::class)->defaults('datatable', true);
    Route::get('/activity-log', ActivityLogController::class)->name('activity-log');
    Route::prefix('pengaturan/menu')->group(function () {
        Route::get('/', [MenuController::class, 'index']);
        Route::post('/', [MenuController::class, 'store']);
        Route::put('/{id}', [MenuController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/toggle', [MenuController::class, 'toggle'])->whereNumber('id');
        Route::post('/{id}/pindah/{dir}', [MenuController::class, 'move'])->whereNumber('id')->where('dir', 'up|down');
    });
    Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions');
    Route::get('/permissions/data', [PermissionController::class, 'index'])->defaults('datatable', true);
    Route::get('/permissions/roles/{role}', [PermissionController::class, 'role'])->whereNumber('role');
    Route::put('/permissions/roles/{role}', [PermissionController::class, 'roleUpdate'])->whereNumber('role');
    Route::get('/permissions/users/{user}', [PermissionController::class, 'user'])->whereNumber('user');
    Route::put('/permissions/users/{user}', [PermissionController::class, 'userUpdate'])->whereNumber('user');
    Route::get('/documents/{source}/{id}', PrivateDocumentController::class)->whereNumber('id');

    Route::prefix('penjualan-program')->group(function () {
        Route::get('/{id}/reschedule', [RescheduleController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/reschedule', [RescheduleController::class, 'store'])->whereNumber('id');
        Route::get('/{id}/ubah-jadwal', [RescheduleController::class, 'directShow'])->whereNumber('id');
        Route::post('/{id}/ubah-jadwal', [RescheduleController::class, 'directStore'])->whereNumber('id');
        Route::get('/{id}/reschedule/{history}/pdf', [RescheduleController::class, 'historyPdf'])->whereNumber(['id', 'history']);
        Route::get('/', [SalesController::class, 'index']);
        Route::get('/mulai', [SalesController::class, 'start']);
        Route::get('/create', [SalesController::class, 'create']);
        Route::post('/', [SalesController::class, 'store']);
        Route::get('/{id}', [SalesController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/pdf', [SalesController::class, 'pdf'])->whereNumber('id');
        Route::get('/{id}/dampak-batal', [SalesController::class, 'cancelImpact'])->whereNumber('id');
        Route::put('/{id}', [SalesController::class, 'update'])->whereNumber('id');
        Route::post('/{id}/{action}', [SalesController::class, 'status'])->whereNumber('id')->whereIn('action', ['finalkan', 'batalkan']);
    });
    Route::prefix('quotation')->group(function () {
        Route::get('/{id}/revisi/{revision}/{kind}', [RescheduleController::class, 'revision'])->whereNumber(['id', 'revision'])->whereIn('kind', ['quotation', 'so']);
        Route::post('/peserta/{id}/konfirmasi-ulang', [ReconfirmationController::class, 'process'])->whereNumber('id');
        Route::get('/', [QuotationController::class, 'index']);
        Route::get('/create', [QuotationController::class, 'create']);
        Route::post('/preview', [QuotationController::class, 'preview']);
        Route::post('/company', [QuotationController::class, 'storeCompany']);
        Route::post('/', [QuotationController::class, 'store']);
        Route::get('/batch/{id}', [QuotationController::class, 'batch'])->whereNumber('id');
        Route::get('/batch/{id}/pdf', [QuotationController::class, 'batchPdf'])->whereNumber('id');
        Route::get('/{id}', [QuotationController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [QuotationController::class, 'update'])->whereNumber('id');
        Route::get('/{id}/pdf', [QuotationController::class, 'pdf'])->whereNumber('id');
        Route::get('/{id}/letters', [QuotationController::class, 'letters'])->whereNumber('id');
        Route::get('/{id}/excel', [QuotationController::class, 'excel'])->whereNumber('id');
        Route::post('/{id}/kirim', [QuotationController::class, 'send'])->whereNumber('id');
        Route::post('/{id}/batalkan', [QuotationController::class, 'cancel'])->whereNumber('id');
        Route::post('/{id}/kuota', [QuotationController::class, 'quota'])->whereNumber('id');
        Route::post('/{id}/deal', [QuotationController::class, 'deal'])->whereNumber('id');
        Route::post('/{id}/dokumen', [QuotationController::class, 'documents'])->whereNumber('id');
        Route::post('/peserta/{id}/surat', [QuotationController::class, 'replaceLetter'])->whereNumber('id');
    });

    Route::prefix('refund')->group(function () {
        Route::get('/', [RefundController::class, 'index']);
        Route::get('/approval', [RefundController::class, 'approval']);
        Route::get('/{id}', [RefundController::class, 'show'])->whereNumber('id');
        Route::post('/{id}', [RefundController::class, 'process'])->whereNumber('id');
        Route::post('/{id}/keputusan', [RefundController::class, 'decide'])->whereNumber('id');
        Route::post('/{id}/ajukan-ulang', [RefundController::class, 'resubmit'])->whereNumber('id');
    });

    Route::prefix('sales-order')->group(function () {
        // Tab Refund di Sales Order dihapus (RF-FR-01); alamat lama dialihkan agar tautan dan penanda buku tidak patah.
        Route::get('/refund', fn () => redirect('/refund', 301));
        Route::get('/refund/{id}', fn (int $id) => redirect('/refund/'.$id, 301))->whereNumber('id');
        Route::get('/', [SalesOrderController::class, 'index']);
        Route::get('/program/{id}', [SalesOrderController::class, 'program'])->whereNumber('id');
        Route::get('/{id}', [SalesOrderController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/pdf', [SalesOrderController::class, 'pdf'])->whereNumber('id');
        Route::get('/{id}/letters', [SalesOrderController::class, 'letters'])->whereNumber('id');
        Route::get('/{id}/documents/{source}/{documentId}', [PrivateDocumentController::class, 'salesOrder'])->whereNumber(['id', 'documentId']);
        Route::post('/{id}/catatan', [SalesOrderController::class, 'catatan'])->whereNumber('id');
        Route::post('/{id}/komentar', [SalesOrderController::class, 'komentar'])->whereNumber('id');
        Route::post('/{id}/siap-invoice', [SalesOrderController::class, 'ready'])->whereNumber('id');
    });
    Route::get('/surat-kerja-trainer/{id}', [SalesOrderController::class, 'assignment'])->whereNumber('id');
    Route::get('/surat-kerja-trainer/{id}/pdf', [SalesOrderController::class, 'assignmentPdf'])->whereNumber('id');
    Route::prefix('invoicing')->group(function () {
        Route::get('/', [InvoiceController::class, 'index']);
        Route::get('/create', [InvoiceController::class, 'create']);
        Route::get('/excel', [InvoiceController::class, 'excel']);
        Route::post('/', [InvoiceController::class, 'store']);
        Route::get('/{id}', [InvoiceController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('id');
        Route::get('/{id}/kuitansi', [InvoiceController::class, 'kuitansi'])->whereNumber('id');
        Route::post('/{id}/faktur', [InvoiceController::class, 'faktur'])->whereNumber('id');
        Route::post('/{id}/keterangan', [InvoiceController::class, 'keterangan'])->whereNumber('id');
        Route::post('/{id}/pembayaran', [InvoiceController::class, 'payment'])->whereNumber('id');
        Route::post('/{id}/bukti-setor', [InvoiceController::class, 'withholding'])->whereNumber('id');
    });

    Route::prefix('program')->group(function () {
        Route::get('/', [MasterProgramController::class, 'index'])->name('master-program.index');
        Route::get('/create', [MasterProgramController::class, 'create']);
        Route::post('/', [MasterProgramController::class, 'store']);
        Route::get('/{id}', [MasterProgramController::class, 'show'])->whereNumber('id')->name('master-program.show');
        Route::put('/{id}', [MasterProgramController::class, 'update'])->whereNumber('id');
        Route::get('/{id}/ringkasan', [MasterProgramController::class, 'ringkasan'])->whereNumber('id');
        Route::post('/{id}/finalkan', [MasterProgramController::class, 'finalkan'])->whereNumber('id');
        Route::post('/{id}/batalkan', [MasterProgramController::class, 'batalkan'])->whereNumber('id');
    });

    Route::prefix('approval/price-sup')->group(function () {
        Route::get('/data', [PriceRefController::class, 'index'])->defaults('datatable', true);
        Route::get('/', [PriceRefController::class, 'index']);
        Route::get('/{id}', [PriceRefController::class, 'show'])->whereNumber('id');
        Route::post('/{id}', [PriceRefController::class, 'decide'])->whereNumber('id');
    });

    Route::prefix('master')->group(function () {
        $atribut = 'jenis-produk|jenis-sertifikat|jenis-bidang|varian-pelaksanaan';
        Route::get('/{atribut}/data', [MasterAtributController::class, 'index'])->where('atribut', $atribut)->defaults('datatable', true);
        Route::get('/{atribut}', [MasterAtributController::class, 'index'])->where('atribut', $atribut);
        Route::post('/{atribut}', [MasterAtributController::class, 'store'])->where('atribut', $atribut);
        Route::put('/{atribut}/{id}', [MasterAtributController::class, 'update'])->where('atribut', $atribut)->whereNumber('id');
        Route::post('/{atribut}/{id}/toggle', [MasterAtributController::class, 'toggle'])->where('atribut', $atribut)->whereNumber('id');

        // Master Departemen (PRD-FR-17): controller sendiri karena punya divisi dan deskripsi, bukan atribut generik.
        Route::get('/departemen/data', [DepartemenController::class, 'index'])->defaults('datatable', true);
        Route::get('/departemen', [DepartemenController::class, 'index']);
        Route::post('/departemen', [DepartemenController::class, 'store']);
        Route::put('/departemen/{id}', [DepartemenController::class, 'update'])->whereNumber('id');
        Route::post('/departemen/{id}/toggle', [DepartemenController::class, 'toggle'])->whereNumber('id');

        Route::get('/coa-expense', [CoaExpenseController::class, 'index']);
        Route::get('/coa-expense/coa', [CoaExpenseController::class, 'coa']);
        Route::post('/coa-expense', [CoaExpenseController::class, 'store']);
        Route::put('/coa-expense/{id}', [CoaExpenseController::class, 'update'])->whereNumber('id');
        Route::delete('/coa-expense/{id}', [CoaExpenseController::class, 'destroy'])->whereNumber('id');

        Route::get('/stock-category/data', [StockCategoryController::class, 'index'])->defaults('datatable', true);
        Route::get('/stock-category', [StockCategoryController::class, 'index']);
        Route::post('/stock-category', [StockCategoryController::class, 'store']);
        Route::put('/stock-category/{id}', [StockCategoryController::class, 'update'])->whereNumber('id');
        Route::delete('/stock-category/{id}', [StockCategoryController::class, 'destroy'])->whereNumber('id');

        Route::get('/stock-master/data', [StockMasterController::class, 'index'])->defaults('datatable', true);
        Route::get('/stock-master/export', [StockMasterController::class, 'export']);
        Route::get('/stock-master/coa', [StockMasterController::class, 'coa']);
        Route::get('/stock-master/create', [StockMasterController::class, 'create']);
        Route::get('/stock-master', [StockMasterController::class, 'index']);
        Route::post('/stock-master', [StockMasterController::class, 'store']);
        Route::get('/stock-master/{id}', [StockMasterController::class, 'show'])->whereNumber('id');
        Route::get('/stock-master/{id}/edit', [StockMasterController::class, 'edit'])->whereNumber('id');
        Route::put('/stock-master/{id}', [StockMasterController::class, 'update'])->whereNumber('id');
        Route::delete('/stock-master/{id}', [StockMasterController::class, 'destroy'])->whereNumber('id');

        Route::get('/petty-cash/data', [PettyCashController::class, 'index'])->defaults('datatable', true);
        Route::get('/petty-cash', [PettyCashController::class, 'index']);
        Route::get('/petty-cash/coa', [PettyCashController::class, 'coa']);
        Route::get('/petty-cash/{id}', [PettyCashController::class, 'show'])->whereNumber('id');
        Route::post('/petty-cash', [PettyCashController::class, 'store']);
        Route::put('/petty-cash/{id}', [PettyCashController::class, 'update'])->whereNumber('id');
        Route::delete('/petty-cash/{id}', [PettyCashController::class, 'destroy'])->whereNumber('id');

        Route::get('/warehouse/data', [WarehouseController::class, 'index'])->defaults('datatable', true);
        Route::get('/warehouse', [WarehouseController::class, 'index']);
        Route::post('/warehouse', [WarehouseController::class, 'store']);
        Route::put('/warehouse/{id}', [WarehouseController::class, 'update'])->whereNumber('id');
        Route::delete('/warehouse/{id}', [WarehouseController::class, 'destroy'])->whereNumber('id');

        Route::get('/bank/data', [MasterBankController::class, 'index'])->defaults('datatable', true);
        Route::get('/bank', [MasterBankController::class, 'index']);
        Route::post('/bank', [MasterBankController::class, 'store']);
        Route::put('/bank/{id}', [MasterBankController::class, 'update'])->whereNumber('id');
        Route::delete('/bank/{id}', [MasterBankController::class, 'destroy'])->whereNumber('id');
        Route::post('/bank/list', [MasterBankController::class, 'storeBank']);
        Route::put('/bank/list/{id}', [MasterBankController::class, 'updateBank'])->whereNumber('id');

        Route::get('/price-sup/data', [PriceSupController::class, 'index'])->defaults('datatable', true);
        Route::get('/price-sup/history', [PriceSupController::class, 'history']);
        Route::get('/price-sup/history/data', [PriceSupController::class, 'historyData']);
        Route::get('/price-sup/create', [PriceSupController::class, 'create']);
        Route::get('/price-sup', [PriceSupController::class, 'index']);
        Route::post('/price-sup', [PriceSupController::class, 'store']);
        Route::get('/price-sup/{id}', [PriceSupController::class, 'show'])->whereNumber('id');
        Route::get('/price-sup/{id}/edit', [PriceSupController::class, 'edit'])->whereNumber('id');
        // POST (bukan PUT): form edit mengirim berkas multipart.
        Route::post('/price-sup/{id}', [PriceSupController::class, 'update'])->whereNumber('id');
        Route::delete('/price-sup/{id}', [PriceSupController::class, 'destroy'])->whereNumber('id');

        $satuan = 'unit|unit-packing';
        Route::get('/{jenis}/data', [SatuanController::class, 'index'])->where('jenis', $satuan)->defaults('datatable', true);
        Route::get('/{jenis}', [SatuanController::class, 'index'])->where('jenis', $satuan);
        Route::post('/{jenis}', [SatuanController::class, 'store'])->where('jenis', $satuan);
        Route::put('/{jenis}/{id}', [SatuanController::class, 'update'])->where('jenis', $satuan)->whereNumber('id');
        Route::delete('/{jenis}/{id}', [SatuanController::class, 'destroy'])->where('jenis', $satuan)->whereNumber('id');

        Route::get('/product/data', [ProductController::class, 'index'])->defaults('datatable', true);
        Route::get('/product', [ProductController::class, 'index']);
        Route::get('/product/create', [ProductController::class, 'create']);
        Route::post('/product', [ProductController::class, 'store']);
        Route::get('/product/{id}', [ProductController::class, 'detail'])->whereNumber('id');
        Route::put('/product/{id}', [ProductController::class, 'update'])->whereNumber('id');
        Route::post('/product/{id}/toggle', [ProductController::class, 'toggle'])->whereNumber('id');
        Route::put('/product/{id}/lingkup', [ProductController::class, 'lingkup'])->whereNumber('id');

        Route::prefix('rate/{tipe}')->where(['tipe' => 'fixed|variable'])->group(function () {
            Route::get('/data', [RateController::class, 'index'])->defaults('datatable', true);
            Route::get('/', [RateController::class, 'index']);
            Route::post('/', [RateController::class, 'store']);
            Route::put('/{id}', [RateController::class, 'update'])->whereNumber('id');
            Route::post('/{id}/toggle', [RateController::class, 'toggle'])->whereNumber('id');
        });

        Route::get('/template-keterangan/data', [TemplateController::class, 'keterangan'])->defaults('datatable', true);
        Route::get('/template-keterangan', [TemplateController::class, 'keterangan']);
        Route::post('/template-keterangan', [TemplateController::class, 'storeKeterangan']);
        Route::put('/template-keterangan/{id}', [TemplateController::class, 'updateKeterangan'])->whereNumber('id');
        Route::post('/template-keterangan/{id}/toggle', [TemplateController::class, 'toggleKeterangan'])->whereNumber('id');
        Route::get('/template-konfirmasi/data', [TemplateController::class, 'konfirmasi'])->defaults('datatable', true);
        Route::get('/template-konfirmasi', [TemplateController::class, 'konfirmasi']);
        Route::post('/template-konfirmasi', [TemplateController::class, 'storeKonfirmasi']);
        Route::get('/template-konfirmasi/{id}/contoh', [TemplateController::class, 'contoh'])->whereNumber('id');
        Route::put('/template-konfirmasi/{id}', [TemplateController::class, 'updateKonfirmasi'])->whereNumber('id');
        Route::post('/template-konfirmasi/{id}/toggle', [TemplateController::class, 'toggleKonfirmasi'])->whereNumber('id');

        Route::get('/user/data', [UserController::class, 'index'])->defaults('datatable', true);
        Route::get('/user', [UserController::class, 'index']);
        Route::post('/user', [UserController::class, 'store']);
        Route::put('/user/{id}', [UserController::class, 'update'])->whereNumber('id');
        Route::post('/user/{id}/toggle', [UserController::class, 'toggle'])->whereNumber('id');
        Route::post('/user/{id}/reset-password', [UserController::class, 'resetPassword'])->whereNumber('id');

        Route::get('/role/data', [RoleController::class, 'index'])->defaults('datatable', true);
        Route::get('/role', [RoleController::class, 'index']);
        Route::post('/role', [RoleController::class, 'store']);
        Route::put('/role/{id}', [RoleController::class, 'update'])->whereNumber('id');
        Route::delete('/role/{id}', [RoleController::class, 'destroy'])->whereNumber('id');

        Route::get('/trainer/data', [TrainerController::class, 'index'])->defaults('datatable', true);
        Route::get('/trainer', [TrainerController::class, 'index']);
        Route::post('/trainer', [TrainerController::class, 'store']);
        Route::get('/trainer/{id}', [TrainerController::class, 'show'])->whereNumber('id');
        Route::get('/trainer/{id}/cv.pdf', [TrainerController::class, 'cvPdf'])->whereNumber('id');
        Route::post('/trainer/{id}', [TrainerController::class, 'update'])->whereNumber('id');
        Route::post('/trainer/{id}/toggle', [TrainerController::class, 'toggle'])->whereNumber('id');

        Route::get('/peserta/data', [PesertaController::class, 'index'])->defaults('datatable', true);
        Route::get('/peserta', [PesertaController::class, 'index']);
        Route::post('/peserta', [PesertaController::class, 'store']);
        Route::put('/peserta/{id}', [PesertaController::class, 'update'])->whereNumber('id');
        Route::delete('/peserta/{id}', [PesertaController::class, 'destroy'])->whereNumber('id');

        Route::get('/company/data', [CompanyController::class, 'index'])->defaults('datatable', true);
        Route::get('/company', [CompanyController::class, 'index']);
        Route::post('/company', [CompanyController::class, 'store']);
        Route::put('/company/{id}', [CompanyController::class, 'update'])->where('id', 'CO-\d+');
        Route::post('/company/{id}/toggle', [CompanyController::class, 'toggle'])->where('id', 'CO-\d+');
        Route::delete('/company/{id}', [CompanyController::class, 'destroy'])->where('id', 'CO-\d+');

        Route::get('/wilayah/provinces', [WilayahController::class, 'provinces']);
        Route::get('/wilayah/regencies/{code}', [WilayahController::class, 'regencies']);

        Route::get('/katalog', [KatalogController::class, 'index']);
        Route::get('/katalog/pdf', [KatalogController::class, 'pdf']);
    });
});
