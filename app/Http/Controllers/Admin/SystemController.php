<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class SystemController extends Controller
{
    /**
     * Memeriksa kesiapan aplikasi dan koneksi database secara ringan.
     */
    public function health(Request $request): JsonResponse
    {
        try {
            DB::select('SELECT 1');

            return response()->json([
                'status' => 'ok',
                'database' => true,
                'checked_at' => now()->format('H:i:s'),
                'user' => $request->user()?->name,
            ]);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'database' => false,
                'checked_at' => now()->format('H:i:s'),
            ], 503);
        }
    }

    /**
     * Menampilkan halaman uji cetak browser/thermal untuk kasir.
     */
    public function printTest(Request $request): View
    {
        return view('admin.system.print-test', [
            'operator' => $request->user(),
            'testedAt' => now(),
        ]);
    }
}
