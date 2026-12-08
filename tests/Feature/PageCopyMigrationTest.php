<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use Database\Seeders\PageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageCopyMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const FAQ_OLD = 'Setelah pesanan dibuat, Anda diarahkan ke halaman pembayaran Midtrans. Pilih metode pembayaran yang tersedia di sana.';

    private const FAQ_NEW = 'Setelah pesanan dibuat, transfer sesuai total yang tertera (termasuk kode unik) ke salah satu rekening di halaman pesanan, lalu unggah bukti transfer di halaman yang sama. Pesanan diproses setelah pembayaran kami verifikasi.';

    private const PRIVACY_OLD = 'Pembayaran diproses oleh Midtrans, sehingga data kartu atau rekening Anda tidak tersimpan di sistem kami.';

    private const PRIVACY_NEW = 'Pembayaran dilakukan lewat transfer bank. Bukti transfer yang Anda unggah hanya bisa dilihat oleh Anda dan admin, dan hanya dipakai untuk memverifikasi pembayaran.';

    private function migration(): object
    {
        return require database_path('migrations/2026_12_08_000100_replace_midtrans_copy_in_pages.php');
    }

    private function page(string $slug, string $sentence): Page
    {
        return Page::factory()->create([
            'slug' => $slug,
            'content' => '<p><strong>Judul</strong><br>'.$sentence.'</p><p>Paragraf lain.</p>',
        ]);
    }

    public function test_migration_replaces_untouched_copy(): void
    {
        $faq = $this->page('faq', self::FAQ_OLD);
        $privacy = $this->page('privacy-policy', 'Nama Anda kami serahkan ke kurir. '.self::PRIVACY_OLD);

        $this->migration()->up();

        $this->assertStringContainsString(self::FAQ_NEW, $faq->fresh()->content);
        $this->assertStringContainsString(self::PRIVACY_NEW, $privacy->fresh()->content);
        $this->assertStringContainsString('Nama Anda kami serahkan ke kurir.', $privacy->fresh()->content);
        $this->assertStringNotContainsString('Midtrans', $faq->fresh()->content);
        $this->assertStringNotContainsString('Midtrans', $privacy->fresh()->content);
    }

    public function test_migration_keeps_edited_copy(): void
    {
        $faq = $this->page('faq', 'Bayar lewat Midtrans atau hubungi admin.');
        $before = $faq->content;

        $this->migration()->up();

        $this->assertSame($before, $faq->fresh()->content);
    }

    public function test_migration_down_restores_copy(): void
    {
        $faq = $this->page('faq', self::FAQ_OLD);
        $privacy = $this->page('privacy-policy', self::PRIVACY_OLD);
        $faqBefore = $faq->content;
        $privacyBefore = $privacy->content;

        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame($faqBefore, $faq->fresh()->content);
        $this->assertSame($privacyBefore, $privacy->fresh()->content);
    }

    public function test_seeded_pages_do_not_mention_midtrans(): void
    {
        $this->seed(PageSeeder::class);

        $this->assertSame(0, Page::query()->where('content', 'like', '%Midtrans%')->count());
        $this->assertStringContainsString(self::FAQ_NEW, Page::query()->where('slug', 'faq')->value('content'));
    }
}
