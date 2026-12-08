<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PAGE_REPLACEMENTS = [
        ['lewat JNE atau J&amp;T', 'lewat J&amp;T'],
        ['(JNE atau J&amp;T)', '(J&amp;T)'],
        ['WhatsApp 087879865789', 'WhatsApp 082322436090'],
        ['wa.me/6287879865789', 'wa.me/6282322436090'],
        ['jamumakyulionline@gmail.com', 'rimpangjamumakyuli@gmail.com'],
    ];

    private const SLIDE_REPLACEMENTS = [
        ['Lewat JNE dan J&T, ongkir dihitung otomatis saat checkout.', 'Lewat J&T, ongkir dihitung otomatis saat checkout.'],
    ];

    public function up(): void
    {
        $this->replaceIn('pages', self::PAGE_REPLACEMENTS);
        $this->replaceIn('slides', self::SLIDE_REPLACEMENTS);
    }

    public function down(): void
    {
        $this->replaceIn('pages', $this->reversed(self::PAGE_REPLACEMENTS));
        $this->replaceIn('slides', $this->reversed(self::SLIDE_REPLACEMENTS));
    }

    private function reversed(array $pairs): array
    {
        return array_map(fn (array $pair): array => [$pair[1], $pair[0]], array_reverse($pairs));
    }

    private function replaceIn(string $table, array $pairs): void
    {
        foreach (DB::table($table)->whereNotNull('content')->get(['id', 'content']) as $row) {
            $content = $row->content;

            foreach ($pairs as [$from, $to]) {
                $content = str_replace($from, $to, $content);
            }

            if ($content !== $row->content) {
                DB::table($table)->where('id', $row->id)->update(['content' => $content, 'updated_at' => now()]);
            }
        }
    }
};
