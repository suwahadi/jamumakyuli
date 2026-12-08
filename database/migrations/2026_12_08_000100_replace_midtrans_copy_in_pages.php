<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const REPLACEMENTS = [
        'faq' => [
            'Setelah pesanan dibuat, Anda diarahkan ke halaman pembayaran Midtrans. Pilih metode pembayaran yang tersedia di sana.',
            'Setelah pesanan dibuat, transfer sesuai total yang tertera (termasuk kode unik) ke salah satu rekening di halaman pesanan, lalu unggah bukti transfer di halaman yang sama. Pesanan diproses setelah pembayaran kami verifikasi.',
        ],
        'privacy-policy' => [
            'Pembayaran diproses oleh Midtrans, sehingga data kartu atau rekening Anda tidak tersimpan di sistem kami.',
            'Pembayaran dilakukan lewat transfer bank. Bukti transfer yang Anda unggah hanya bisa dilihat oleh Anda dan admin, dan hanya dipakai untuk memverifikasi pembayaran.',
        ],
    ];

    public function up(): void
    {
        foreach (self::REPLACEMENTS as $slug => [$old, $new]) {
            $this->replaceSentence($slug, $old, $new);
        }
    }

    public function down(): void
    {
        foreach (self::REPLACEMENTS as $slug => [$old, $new]) {
            $this->replaceSentence($slug, $new, $old);
        }
    }

    private function replaceSentence(string $slug, string $from, string $to): void
    {
        $content = DB::table('pages')->where('slug', $slug)->value('content');

        if (! is_string($content) || ! str_contains($content, $from)) {
            return;
        }

        DB::table('pages')->where('slug', $slug)->update([
            'content' => str_replace($from, $to, $content),
            'updated_at' => now(),
        ]);
    }
};
