<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Slide;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminImageUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function nonImage(): UploadedFile
    {
        return UploadedFile::fake()->create('dokumen.pdf', 20, 'application/pdf');
    }

    private function uploadForms(string $html): array
    {
        preg_match_all('/<form\b.*?<\/form>/s', $html, $matches);

        return array_values(array_filter($matches[0], fn (string $form): bool => str_contains($form, 'type="file"')));
    }

    public static function uploadPages(): array
    {
        return [
            'sekilas tentang' => ['admin.about-images.index', 1],
            'slide hero' => ['admin.slides.index', 1],
            'kategori' => ['admin.categories.index', 1],
            'testimoni' => ['admin.testimonials.index', 2],
            'produk baru' => ['admin.products.create', 1],
        ];
    }

    #[DataProvider('uploadPages')]
    public function test_upload_forms_lock_submit_and_show_progress_while_uploading(string $route, int $expectedForms): void
    {
        $html = $this->actingAs($this->admin())->get(route($route))->assertOk()->getContent();

        $forms = $this->uploadForms($html);
        $this->assertCount($expectedForms, $forms);

        foreach ($forms as $form) {
            $this->assertMatchesRegularExpression('/type="file".*?data-upload-progress/s', $form);

            preg_match_all('/<button\b[^>]*type="submit"[^>]*>/s', $form, $buttons);
            $this->assertNotEmpty($buttons[0]);

            foreach ($buttons[0] as $button) {
                $this->assertStringContainsString('x-data="uploadGuard"', $button);
                $this->assertStringContainsString('x-bind:disabled="uploading"', $button);
            }
        }
    }

    public function test_about_image_form_previews_finished_upload(): void
    {
        Livewire::actingAs($this->admin())
            ->test('pages::admin.about-images.index')
            ->assertDontSeeHtml('alt="Pratinjau gambar"')
            ->set('photo', UploadedFile::fake()->image('sekilas.jpg', 600, 600))
            ->assertSeeHtml('alt="Pratinjau gambar"');
    }

    public static function previewComponents(): array
    {
        return [
            'sekilas tentang' => ['pages::admin.about-images.index', 'photo', false],
            'slide hero' => ['pages::admin.slides.index', 'photo', false],
            'kategori' => ['pages::admin.categories.index', 'thumbnail', false],
            'produk' => ['pages::admin.products.form', 'photos', true],
        ];
    }

    #[DataProvider('previewComponents')]
    public function test_non_image_upload_shows_placeholder_instead_of_crashing(string $component, string $property, bool $multiple): void
    {
        $file = $this->nonImage();

        Livewire::actingAs($this->admin())
            ->test($component)
            ->set($property, $multiple ? [$file] : $file)
            ->assertSee('Bukan gambar');
    }

    public static function singleUploadComponents(): array
    {
        return [
            'sekilas tentang' => ['pages::admin.about-images.index', 'photo', false],
            'slide hero' => ['pages::admin.slides.index', 'photo', false],
            'kategori' => ['pages::admin.categories.index', 'thumbnail', false],
            'ubah testimoni' => ['pages::admin.testimonials.index', 'photo', true],
        ];
    }

    #[DataProvider('singleUploadComponents')]
    public function test_finished_upload_clears_previous_image_error(string $component, string $property, bool $editTestimonial): void
    {
        $page = Livewire::actingAs($this->admin())->test($component);

        if ($editTestimonial) {
            $testimonial = Testimonial::query()->create(['image' => 'testimonials/a.webp', 'sort_order' => 1]);
            $page->call('edit', $testimonial->id);
        }

        $page->set($property, $this->nonImage())
            ->call('save')
            ->assertHasErrors($property)
            ->set($property, UploadedFile::fake()->image('benar.jpg', 600, 600))
            ->assertHasNoErrors($property);
    }

    public static function multiUploadComponents(): array
    {
        return [
            'produk' => ['pages::admin.products.form', 'save'],
            'testimoni baru' => ['pages::admin.testimonials.index', 'addPhotos'],
        ];
    }

    #[DataProvider('multiUploadComponents')]
    public function test_new_upload_keeps_errors_of_files_still_listed(string $component, string $action): void
    {
        Livewire::actingAs($this->admin())
            ->test($component)
            ->set('photos', [$this->nonImage()])
            ->call($action)
            ->assertHasErrors('photos.0')
            ->set('photos', [UploadedFile::fake()->image('benar.jpg', 600, 600)])
            ->assertCount('photos', 2)
            ->assertHasErrors('photos.0');
    }

    public function test_finished_upload_clears_missing_photos_error(): void
    {
        Livewire::actingAs($this->admin())
            ->test('pages::admin.testimonials.index')
            ->call('addPhotos')
            ->assertHasErrors('photos')
            ->set('photos', [UploadedFile::fake()->image('benar.jpg', 600, 600)])
            ->assertHasNoErrors('photos');
    }

    public function test_removing_new_product_photo_clears_its_error(): void
    {
        $page = Livewire::actingAs($this->admin())
            ->test('pages::admin.products.form')
            ->set('photos', [$this->nonImage()])
            ->call('save')
            ->assertHasErrors('photos.0');

        $page->call('removeNewPhoto', $page->get('photos')[0]->getFilename())
            ->assertCount('photos', 0)
            ->assertHasNoErrors(['photos', 'photos.0']);
    }

    public function test_slide_modal_opens_without_previous_errors(): void
    {
        $slide = Slide::query()->create(['title' => 'Promo', 'image' => 'slides/a.webp', 'is_active' => false, 'sort_order' => 1]);

        Livewire::actingAs($this->admin())
            ->test('pages::admin.slides.index')
            ->call('create')
            ->call('save')
            ->assertHasErrors('photo')
            ->call('edit', $slide->id)
            ->assertHasNoErrors()
            ->call('save')
            ->call('create')
            ->call('save')
            ->assertHasErrors('photo')
            ->call('create')
            ->assertHasNoErrors();
    }

    public function test_testimonial_edit_shows_placeholder_for_non_image(): void
    {
        $testimonial = Testimonial::query()->create(['image' => 'testimonials/a.webp', 'sort_order' => 1]);

        Livewire::actingAs($this->admin())
            ->test('pages::admin.testimonials.index')
            ->call('edit', $testimonial->id)
            ->set('photo', $this->nonImage())
            ->assertSee('Bukan gambar')
            ->assertDontSeeHtml('alt="Pratinjau foto testimoni"');
    }

    private function categoryWithThumbnail(): Category
    {
        Storage::disk('public')->put('categories/lama.webp', 'isi');

        return Category::query()->create(['name' => 'Jamu Uji', 'slug' => 'jamu-uji', 'is_active' => true, 'thumbnail' => 'categories/lama.webp']);
    }

    public function test_discarding_pending_thumbnail_keeps_existing_one(): void
    {
        $category = $this->categoryWithThumbnail();

        Livewire::actingAs($this->admin())
            ->test('pages::admin.categories.index')
            ->call('edit', $category->id)
            ->set('thumbnail', $this->nonImage())
            ->call('clearThumbnail')
            ->assertSet('thumbnail', null)
            ->assertSet('removeThumbnail', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('categories/lama.webp', $category->fresh()->thumbnail);
        Storage::disk('public')->assertExists('categories/lama.webp');
    }

    public function test_clearing_without_pending_thumbnail_removes_existing_one(): void
    {
        $category = $this->categoryWithThumbnail();

        Livewire::actingAs($this->admin())
            ->test('pages::admin.categories.index')
            ->call('edit', $category->id)
            ->call('clearThumbnail')
            ->assertSet('removeThumbnail', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($category->fresh()->thumbnail);
    }

    public static function webpConversionComponents(): array
    {
        return [
            'sekilas tentang' => ['pages::admin.about-images.index'],
            'slide hero' => ['pages::admin.slides.index'],
        ];
    }

    #[DataProvider('webpConversionComponents')]
    public function test_unsupported_image_format_shows_error_instead_of_crashing(string $component): void
    {
        Livewire::actingAs($this->admin())
            ->test($component)
            ->set('photo', UploadedFile::fake()->image('gambar.bmp', 50, 50))
            ->call('save')
            ->assertHasErrors('photo');
    }

    public function test_upload_guard_component_is_registered(): void
    {
        $this->assertStringContainsString("Alpine.data('uploadGuard'", file_get_contents(resource_path('js/app.js')));
    }

    public function test_slide_form_shows_missing_image_error(): void
    {
        Livewire::actingAs($this->admin())
            ->test('pages::admin.slides.index')
            ->call('create')
            ->call('save')
            ->assertHasErrors(['photo' => 'required'])
            ->assertSee('Gambar wajib diisi.');
    }

    public function test_file_inputs_use_indonesian_labels(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.about-images.index'))
            ->assertOk()
            ->assertSee('Pilih berkas')
            ->assertSee('Belum ada berkas dipilih')
            ->assertDontSee('Choose file')
            ->assertDontSee('No file chosen');
    }
}
