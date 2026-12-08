<?php

declare(strict_types=1);

use App\Services\SettingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CONTACTS = [
        'site_whatsapp' => ['087879865789', '082322436090'],
        'site_phone' => ['087879865789', '082322436090'],
        'site_email' => ['jamumakyulionline@gmail.com', 'rimpangjamumakyuli@gmail.com'],
    ];

    public function up(): void
    {
        foreach (self::CONTACTS as $key => [$old, $new]) {
            $this->replaceSetting($key, $old, $new);
        }
    }

    public function down(): void
    {
        foreach (self::CONTACTS as $key => [$old, $new]) {
            $this->replaceSetting($key, $new, $old);
        }
    }

    private function replaceSetting(string $key, string $from, string $to): void
    {
        $updated = DB::table('settings')
            ->where('key', $key)
            ->where('value', $from)
            ->update(['value' => $to, 'updated_at' => now()]);

        if ($updated > 0) {
            SettingService::forget($key);
        }
    }
};
