<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Slide;
use Database\Seeders\PageSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\SlideSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourierContactCopyMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_FAQ = '<p>Pesanan dikirim lewat JNE atau J&amp;T ke seluruh Indonesia.</p><p>Hubungi kami di <a href="https://wa.me/6287879865789?text=Halo">WhatsApp 087879865789</a>.</p>';

    private const OLD_PRIVACY = '<p>Alamat dibagikan ke kurir (JNE atau J&amp;T).</p><p>Hubungi kami lewat email jamumakyulionline@gmail.com atau WhatsApp 087879865789.</p>';

    private const OLD_SLIDE = 'Lewat JNE dan J&T, ongkir dihitung otomatis saat checkout.';

    private function migration(): object
    {
        return require database_path('migrations/2026_12_08_000300_replace_courier_and_contact_copy.php');
    }

    private function seedOldCopy(): void
    {
        Page::query()->create(['slug' => 'faq', 'title' => 'FAQ', 'content' => self::OLD_FAQ, 'is_active' => true]);
        Page::query()->create(['slug' => 'privacy-policy', 'title' => 'Privasi', 'content' => self::OLD_PRIVACY, 'is_active' => true]);
        Slide::query()->create(['title' => 'Kirim ke seluruh Indonesia', 'image' => 'slides/a.webp', 'content' => self::OLD_SLIDE]);
    }

    private function assertNoOldCopy(string $text): void
    {
        foreach (['JNE', '087879865789', '6287879865789', 'jamumakyulionline'] as $old) {
            $this->assertStringNotContainsString($old, $text);
        }
    }

    public function test_replaces_courier_and_contact_copy(): void
    {
        $this->seedOldCopy();

        $this->migration()->up();

        $faq = Page::query()->where('slug', 'faq')->value('content');
        $privacy = Page::query()->where('slug', 'privacy-policy')->value('content');
        $slide = Slide::query()->value('content');

        foreach ([$faq, $privacy, $slide] as $text) {
            $this->assertNoOldCopy($text);
        }

        $this->assertStringContainsString('lewat J&amp;T ke seluruh Indonesia', $faq);
        $this->assertStringContainsString('https://wa.me/6282322436090?text=Halo', $faq);
        $this->assertStringContainsString('WhatsApp 082322436090', $faq);
        $this->assertStringContainsString('kurir (J&amp;T)', $privacy);
        $this->assertStringContainsString('email rimpangjamumakyuli@gmail.com atau WhatsApp 082322436090', $privacy);
        $this->assertSame('Lewat J&T, ongkir dihitung otomatis saat checkout.', $slide);
    }

    public function test_keeps_edited_copy(): void
    {
        $edited = '<p>Kami kirim dengan kurir pilihan admin.</p>';
        Page::query()->create(['slug' => 'faq', 'title' => 'FAQ', 'content' => $edited, 'is_active' => true]);
        Slide::query()->create(['title' => 'Promo', 'image' => 'slides/a.webp', 'content' => 'Gratis ongkir minggu ini.']);

        $this->migration()->up();

        $this->assertSame($edited, Page::query()->where('slug', 'faq')->value('content'));
        $this->assertSame('Gratis ongkir minggu ini.', Slide::query()->value('content'));
    }

    public function test_down_restores_copy(): void
    {
        $this->seedOldCopy();

        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame(self::OLD_FAQ, Page::query()->where('slug', 'faq')->value('content'));
        $this->assertSame(self::OLD_PRIVACY, Page::query()->where('slug', 'privacy-policy')->value('content'));
        $this->assertSame(self::OLD_SLIDE, Slide::query()->value('content'));
    }

    public function test_seeders_use_new_copy(): void
    {
        Storage::fake('public');

        $this->seed([SettingSeeder::class, PageSeeder::class, SlideSeeder::class]);

        foreach (Page::query()->pluck('content') as $content) {
            $this->assertNoOldCopy($content);
        }

        foreach (Slide::query()->pluck('content') as $content) {
            $this->assertNoOldCopy((string) $content);
        }

        $this->assertStringContainsString('WhatsApp 082322436090', Page::query()->where('slug', 'faq')->value('content'));
        $this->assertStringContainsString('rimpangjamumakyuli@gmail.com', Page::query()->where('slug', 'privacy-policy')->value('content'));
    }
}
