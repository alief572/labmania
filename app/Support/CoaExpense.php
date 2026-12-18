<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Master COA Expense: daftar nomor COA GL yang boleh dipilih per jenis pengeluaran (kolom coa = "no;no"). */
class CoaExpense
{
    public const JENIS = ['Expense', 'PR Department', 'Kasbon', 'Asset', 'Transport'];

    /** @return list<string> nomor COA untuk jenis itu; kosong bila jenis belum diatur. */
    public static function numbers(string $jenis): array
    {
        return self::split(DB::table('coa_expense')->where('jenis_pengeluaran', $jenis)->value('coa'));
    }

    /** @return list<string> */
    public static function split(?string $coa): array
    {
        return array_values(array_filter(array_map('trim', explode(';', (string) $coa)), fn ($n) => $n !== ''));
    }
}
