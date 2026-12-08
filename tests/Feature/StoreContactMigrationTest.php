<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\SettingService;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreContactMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = [
        'site_whatsapp' => '087879865789',
        'site_phone' => '087879865789',
        'site_email' => 'jamumakyulionline@gmail.com',
    ];

    private const NEW = [
        'site_whatsapp' => '082322436090',
        'site_phone' => '082322436090',
        'site_email' => 'rimpangjamumakyuli@gmail.com',
    ];

    private function migration(): object
    {
        return require database_path('migrations/2026_12_08_000200_update_store_contacts.php');
    }

    private function seedOldContacts(): void
    {
        foreach (self::OLD as $key => $value) {
            SettingService::set($key, $value);
        }
    }

    public function test_updates_old_contacts(): void
    {
        $this->seedOldContacts();

        $this->migration()->up();

        foreach (self::NEW as $key => $value) {
            $this->assertSame($value, setting($key));
            $this->assertSame($value, Setting::query()->where('key', $key)->value('value'));
        }
    }

    public function test_keeps_edited_contacts(): void
    {
        $this->seedOldContacts();
        SettingService::set('site_whatsapp', '081111111111');

        $this->migration()->up();

        $this->assertSame('081111111111', setting('site_whatsapp'));
        $this->assertSame('082322436090', setting('site_phone'));
    }

    public function test_down_restores_contacts(): void
    {
        $this->seedOldContacts();

        $this->migration()->up();
        $this->migration()->down();

        foreach (self::OLD as $key => $value) {
            $this->assertSame($value, setting($key));
        }
    }

    public function test_defaults_use_new_contacts(): void
    {
        $this->seed(SettingSeeder::class);

        foreach (self::NEW as $key => $value) {
            $this->assertSame($value, Setting::query()->where('key', $key)->value('value'));
        }

        $this->assertStringContainsString(
            "env('BREVO_ADMIN_EMAIL', 'rimpangjamumakyuli@gmail.com')",
            (string) file_get_contents(config_path('services.php')),
        );
    }
}
