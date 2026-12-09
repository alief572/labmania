<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Master Bank: rekening bank perusahaan (ms_bank) dan COA bank GL (akun 1101-02-% level 5, BR-MB-02). */
class MasterBank
{
    public const MENU = 'master_data.bank';

    public const COA_PREFIX = '1101-02-';

    /** @return array<string,string> no_perkiraan => nama; melempar QueryException bila GL tidak terjangkau. */
    public static function coaOptions(): array
    {
        return Coa::query()->where('no_perkiraan', 'like', self::COA_PREFIX.'%')->orderBy('no_perkiraan')->pluck('nama', 'no_perkiraan')->all();
    }

    /** Rekening aktif beserta nama bank; untuk dipakai modul lain (pembayaran, pengembalian kasbon). */
    public static function active(): array
    {
        return DB::table('ms_bank as b')->leftJoin('list_bank as l', 'l.id', '=', 'b.bank')
            ->where('b.deleted', '0')->orderBy('b.id')
            ->get(['b.id', 'l.nama_bank', 'b.rekening', 'b.nama', 'b.coa_bank'])->map(fn ($r) => (array) $r)->all();
    }
}
