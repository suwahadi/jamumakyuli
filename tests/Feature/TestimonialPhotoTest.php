<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\TestimonialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class TestimonialPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function adminPage(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => 'admin']))
            ->test('pages::admin.testimonials.index');
    }

    private function photo(string $name = 'testimoni.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 600, 800);
    }

    public function test_admin_uploads_multiple_photos(): void
    {
        $existing = Testimonial::query()->create(['image' => 'testimonials/lama.webp', 'sort_order' => 4]);

        $this->adminPage()
            ->set('photos', [$this->photo('a.jpg'), $this->photo('b.png'), $this->photo('c.jpg')])
            ->call('addPhotos')
            ->assertHasNoErrors();

        $created = Testimonial::query()->whereKeyNot($existing->id)->orderBy('id')->get();

        $this->assertCount(3, $created);
        $this->assertSame([5, 6, 7], $created->pluck('sort_order')->all());

        foreach ($created as $testimonial) {
            $this->assertTrue($testimonial->is_active);
            $this->assertNull($testimonial->name);
            $this->assertNull($testimonial->rating);
            $this->assertNull($testimonial->content);
            $this->assertStringEndsWith('.webp', $testimonial->image);
            Storage::disk('public')->assertExists($testimonial->image);
        }
    }

    public function test_bulk_upload_rejects_invalid_file(): void
    {
        $this->adminPage()
            ->set('photos', [$this->photo('a.jpg'), $this->photo('b.jpg'), UploadedFile::fake()->create('c.pdf', 20, 'application/pdf')])
            ->call('addPhotos')
            ->assertHasErrors('photos.2');

        $this->assertSame(0, Testimonial::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('testimonials'));
    }

    public function test_photo_required_on_create(): void
    {
        $this->adminPage()
            ->call('addPhotos')
            ->assertHasErrors('photos');

        $this->assertSame(0, Testimonial::query()->count());
    }

    public function test_admin_edits_text_status_and_order(): void
    {
        $testimonial = Testimonial::query()->create(['image' => 'testimonials/a.webp', 'rating' => 5, 'sort_order' => 1]);

        $this->adminPage()
            ->call('edit', $testimonial->id)
            ->set('name', 'Rina')
            ->set('role', '')
            ->set('rating', '')
            ->set('content', 'Alhamdulillah sudah hamil.')
            ->set('is_active', false)
            ->set('sort_order', 5)
            ->call('save')
            ->assertHasNoErrors();

        $testimonial->refresh();

        $this->assertSame('Rina', $testimonial->name);
        $this->assertNull($testimonial->role);
        $this->assertNull($testimonial->rating);
        $this->assertSame('Alhamdulillah sudah hamil.', $testimonial->content);
        $this->assertFalse($testimonial->is_active);
        $this->assertSame(5, $testimonial->sort_order);
        $this->assertSame('testimonials/a.webp', $testimonial->image);
    }

    public function test_admin_replaces_photo_on_edit(): void
    {
        Storage::disk('public')->put('testimonials/lama.webp', 'x');
        $testimonial = Testimonial::query()->create(['image' => 'testimonials/lama.webp', 'sort_order' => 1]);

        $this->adminPage()
            ->call('edit', $testimonial->id)
            ->set('photo', $this->photo('baru.jpg'))
            ->call('save')
            ->assertHasNoErrors();

        $image = $testimonial->fresh()->image;

        $this->assertNotSame('testimonials/lama.webp', $image);
        Storage::disk('public')->assertExists($image);
        Storage::disk('public')->assertMissing('testimonials/lama.webp');
    }

    public function test_editing_legacy_testimonial_without_photo(): void
    {
        $testimonial = Testimonial::query()->create(['name' => 'Siti', 'rating' => 5, 'content' => 'Lama.', 'sort_order' => 1]);

        $this->adminPage()
            ->call('edit', $testimonial->id)
            ->set('content', 'Baru.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Baru.', $testimonial->fresh()->content);
        $this->assertNull($testimonial->fresh()->image);
    }

    public function test_edit_rejects_invalid_rating_and_order(): void
    {
        $testimonial = Testimonial::query()->create(['image' => 'testimonials/a.webp', 'sort_order' => 1]);

        $this->adminPage()
            ->call('edit', $testimonial->id)
            ->set('rating', '7')
            ->set('sort_order', -1)
            ->call('save')
            ->assertHasErrors(['rating', 'sort_order']);
    }

    public function test_toggle_active(): void
    {
        $testimonial = Testimonial::query()->create(['image' => 'testimonials/a.webp', 'sort_order' => 1]);

        $page = $this->adminPage()->call('toggleActive', $testimonial->id);
        $this->assertFalse($testimonial->fresh()->is_active);

        $page->call('toggleActive', $testimonial->id);
        $this->assertTrue($testimonial->fresh()->is_active);
    }

    public function test_delete_removes_photo(): void
    {
        Storage::disk('public')->put('testimonials/a.webp', 'x');
        $testimonial = Testimonial::query()->create(['image' => 'testimonials/a.webp', 'sort_order' => 1]);

        $this->adminPage()
            ->call('confirmDelete', $testimonial->id)
            ->call('delete');

        $this->assertNull($testimonial->fresh());
        Storage::disk('public')->assertMissing('testimonials/a.webp');
    }

    private function seedTestimonials(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Testimonial::query()->create(['image' => "testimonials/{$i}.webp", 'sort_order' => $i]);
        }
    }

    public function test_upload_fills_remaining_slots_up_to_eighteen(): void
    {
        $this->seedTestimonials(16);

        $this->adminPage()
            ->set('photos', [$this->photo('a.jpg'), $this->photo('b.jpg')])
            ->call('addPhotos')
            ->assertHasNoErrors();

        $this->assertSame(18, Testimonial::query()->count());
    }

    public function test_upload_beyond_eighteen_is_rejected_entirely(): void
    {
        $this->seedTestimonials(17);

        $page = $this->adminPage()
            ->set('photos', [$this->photo('a.jpg'), $this->photo('b.jpg')])
            ->call('addPhotos')
            ->assertHasErrors('photos');

        $page->assertSee('Maksimal 18 testimoni. Sisa slot 1.');
        $this->assertSame(17, Testimonial::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('testimonials'));
    }

    public function test_upload_when_full_asks_to_delete_first(): void
    {
        $this->seedTestimonials(18);

        $this->adminPage()
            ->set('photos', [$this->photo()])
            ->call('addPhotos')
            ->assertHasErrors('photos')
            ->assertSee('Maksimal 18 testimoni. Hapus salah satu dahulu.');

        $this->assertSame(18, Testimonial::query()->count());
    }

    public function test_service_enforces_limit(): void
    {
        $this->seedTestimonials(18);

        $this->expectException(BusinessRuleException::class);

        app(TestimonialService::class)->createFromPhotos([$this->photo()]);
    }

    public function test_admin_badge_shows_count_against_limit(): void
    {
        $this->seedTestimonials(3);

        $this->adminPage()->assertSee('3 / 18');
    }

    public function test_upload_form_does_not_shadow_livewire_upload_api(): void
    {
        $this->adminPage()
            ->assertSeeHtml('wire:submit="addPhotos"')
            ->assertDontSeeHtml('wire:submit="upload"');
    }

    public function test_bulk_upload_error_is_shown_once_per_file(): void
    {
        $page = $this->adminPage()
            ->set('photos', [$this->photo('a.jpg'), UploadedFile::fake()->create('b.pdf', 20, 'application/pdf')])
            ->call('addPhotos')
            ->assertHasErrors('photos.1');

        $message = $page->errors()->first('photos.1');

        $this->assertSame(1, substr_count($page->html(), e($message)));
    }

    public function test_missing_photos_error_is_shown_once(): void
    {
        $page = $this->adminPage()
            ->call('addPhotos')
            ->assertHasErrors('photos');

        $this->assertSame(1, substr_count($page->html(), e($page->errors()->first('photos'))));
    }

    public function test_edit_shows_photo_error_inline(): void
    {
        $testimonial = Testimonial::query()->create(['image' => 'testimonials/a.webp', 'sort_order' => 1]);

        $page = $this->adminPage()
            ->call('edit', $testimonial->id)
            ->set('photo', UploadedFile::fake()->image('besar.jpg')->size(5000))
            ->call('save')
            ->assertHasErrors('photo');

        $page->assertSee($page->errors()->first('photo'));
        $this->assertSame('testimonials/a.webp', $testimonial->fresh()->image);
    }

    public function test_edit_with_non_image_file_shows_error_without_crashing(): void
    {
        $testimonial = Testimonial::query()->create(['image' => 'testimonials/a.webp', 'sort_order' => 1]);

        $page = $this->adminPage()
            ->call('edit', $testimonial->id)
            ->set('photo', UploadedFile::fake()->create('dokumen.pdf', 20, 'application/pdf'))
            ->call('save')
            ->assertHasErrors('photo');

        $page->assertSee($page->errors()->first('photo'));
    }

    public function test_save_waits_for_photo_upload(): void
    {
        $this->adminPage()
            ->assertSeeHtml('x-data="uploadGuard" x-bind:disabled="uploading"')
            ->assertDontSeeHtml('wire:target="photo, save"');
    }

    public function test_admin_list_shows_status_and_order(): void
    {
        Testimonial::query()->create(['name' => 'Rina', 'content' => 'Mantap.', 'image' => 'testimonials/a.webp', 'sort_order' => 3, 'is_active' => false]);

        $this->adminPage()
            ->assertSee('Rina')
            ->assertSee('Nonaktif')
            ->assertSeeHtml('wire:click="toggleActive(');
    }

    public function test_home_shows_only_active_in_sort_order(): void
    {
        Testimonial::query()->create(['content' => 'Testimoni kedua', 'sort_order' => 2]);
        Testimonial::query()->create(['content' => 'Testimoni pertama', 'sort_order' => 1]);
        Testimonial::query()->create(['content' => 'Testimoni tersembunyi', 'sort_order' => 0, 'is_active' => false]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder(['Testimoni pertama', 'Testimoni kedua'])
            ->assertDontSee('Testimoni tersembunyi');
    }

    public function test_home_shows_photo_only_testimonial(): void
    {
        $testimonial = Testimonial::query()->create(['image' => 'testimonials/foto.webp', 'sort_order' => 1]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('id="testimoni"', false)
            ->assertSee('src="'.$testimonial->image_url.'"', false)
            ->assertSee('Perbesar gambar testimoni')
            ->assertDontSee('data-testimonial-rating', false);
    }

    public function test_home_shows_stars_only_when_rated(): void
    {
        Testimonial::query()->create(['name' => 'Rina', 'content' => 'Mantap.', 'rating' => 4, 'sort_order' => 1]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-testimonial-rating="4"', false);
    }

    public function test_legacy_text_testimonial_still_renders(): void
    {
        Testimonial::query()->create(['name' => 'Siti Aminah', 'role' => 'Pelanggan', 'rating' => 5, 'content' => 'Jamunya manjur.', 'sort_order' => 1]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Jamunya manjur.')
            ->assertSee('Siti Aminah')
            ->assertDontSee('Perbesar gambar testimoni');
    }

    public function test_home_hides_testimonial_without_photo_and_text(): void
    {
        Testimonial::query()->create(['name' => 'Kosong', 'sort_order' => 1]);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('id="testimoni"', false);
    }
}
