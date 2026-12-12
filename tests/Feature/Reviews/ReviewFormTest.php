<?php

declare(strict_types=1);

namespace Tests\Feature\Reviews;

use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReviewFormTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->product = Product::factory()->inStock()->create();
    }

    private function buyer(): User
    {
        $buyer = User::factory()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $buyer->id, 'customer_email' => $buyer->email]);
        $order->items()->create(['product_id' => $this->product->id, 'variant_id' => null, 'price' => 85_000, 'quantity' => 1, 'total' => 85_000]);

        return $buyer;
    }

    private function form(User $user): Testable
    {
        return Livewire::actingAs($user)->test('pages::storefront.product-reviews', ['product' => $this->product]);
    }

    private function photo(string $name = 'a.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 800, 600);
    }

    private function existingReview(User $buyer, int $photos): Review
    {
        return app(ReviewService::class)->create(
            $buyer,
            $this->product,
            ['rating' => 4, 'body' => 'Ulasan awal yang cukup panjang.'],
            array_map(fn (int $index) => $this->photo("awal-{$index}.jpg"), $photos > 0 ? range(1, $photos) : []),
        );
    }

    public function test_eligible_buyer_creates_review_with_photos(): void
    {
        $this->form($this->buyer())
            ->call('openForm')
            ->set('rating', 5)
            ->set('body', '  Rasanya enak dan segar sekali  ')
            ->set('photos', [$this->photo('a.jpg'), $this->photo('b.jpg')])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('photos', [])
            ->assertSee('Rasanya enak dan segar sekali')
            ->assertSee('Ulasan Anda');

        $review = Review::query()->sole();
        $this->assertSame(5, $review->rating);
        $this->assertSame('Rasanya enak dan segar sekali', $review->body);
        $this->assertSame(2, $review->images()->count());
        $this->assertCount(2, Storage::disk('public')->allFiles('reviews'));
    }

    #[DataProvider('invalidContent')]
    public function test_validation_errors(int $rating, string $body, string $field): void
    {
        $this->form($this->buyer())
            ->call('openForm')
            ->set('rating', $rating)
            ->set('body', $body)
            ->call('save')
            ->assertHasErrors($field);

        $this->assertSame(0, Review::query()->count());
    }

    public static function invalidContent(): array
    {
        return [
            'tanpa bintang' => [0, 'Rasanya enak dan segar sekali', 'rating'],
            'bintang enam' => [6, 'Rasanya enak dan segar sekali', 'rating'],
            'teks pendek' => [5, 'pendek', 'body'],
            'teks kepanjangan' => [5, str_repeat('a', 1001), 'body'],
        ];
    }

    public function test_fourth_photo_is_rejected(): void
    {
        $this->form($this->buyer())
            ->call('openForm')
            ->set('rating', 5)
            ->set('body', 'Rasanya enak dan segar sekali')
            ->set('photos', [$this->photo('a.jpg'), $this->photo('b.jpg'), $this->photo('c.jpg'), $this->photo('d.jpg')])
            ->call('save')
            ->assertHasErrors('photos')
            ->assertSee('Maksimal 3 foto per ulasan.');

        $this->assertSame(0, Review::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('reviews'));
    }

    public function test_non_image_shows_placeholder_and_error(): void
    {
        $this->form($this->buyer())
            ->call('openForm')
            ->set('rating', 5)
            ->set('body', 'Rasanya enak dan segar sekali')
            ->set('photos', [UploadedFile::fake()->create('dokumen.pdf', 20, 'application/pdf')])
            ->assertSee('Bukan gambar')
            ->call('save')
            ->assertHasErrors('photos.0');

        $this->assertSame(0, Review::query()->count());
    }

    public function test_unsupported_format_shows_inline_error(): void
    {
        $this->form($this->buyer())
            ->call('openForm')
            ->set('rating', 5)
            ->set('body', 'Rasanya enak dan segar sekali')
            ->set('photos', [UploadedFile::fake()->image('gambar.bmp', 50, 50)])
            ->call('save')
            ->assertHasErrors('photos.0');

        $this->assertSame(0, Review::query()->count());
    }

    public function test_removing_new_photo_before_saving(): void
    {
        $this->form($this->buyer())
            ->call('openForm')
            ->set('photos', [$this->photo('a.jpg'), $this->photo('b.jpg')])
            ->call('removeNewPhoto', 0)
            ->assertCount('photos', 1);
    }

    public function test_author_edits_review_and_swaps_photos(): void
    {
        $buyer = $this->buyer();
        $review = $this->existingReview($buyer, 2);
        [$removed, $kept] = $review->images->all();

        $this->form($buyer)
            ->call('openForm')
            ->assertSet('rating', 4)
            ->assertSet('body', 'Ulasan awal yang cukup panjang.')
            ->call('toggleRemoveImage', $removed->id)
            ->set('body', 'Ulasan sudah saya perbarui.')
            ->set('photos', [$this->photo('c.jpg'), $this->photo('d.jpg')])
            ->call('save')
            ->assertHasNoErrors();

        $review->refresh();
        $this->assertSame('Ulasan sudah saya perbarui.', $review->body);
        $this->assertSame(3, $review->images()->count());
        $this->assertContains($kept->id, $review->images()->pluck('id')->all());
        Storage::disk('public')->assertMissing($removed->path);
    }

    public function test_author_edit_rejects_fourth_photo(): void
    {
        $buyer = $this->buyer();
        $review = $this->existingReview($buyer, 2);

        $this->form($buyer)
            ->call('openForm')
            ->set('photos', [$this->photo('c.jpg'), $this->photo('d.jpg')])
            ->call('save')
            ->assertHasErrors('photos');

        $this->assertSame(2, $review->images()->count());
        $this->assertCount(2, Storage::disk('public')->allFiles('reviews'));
    }

    public function test_hidden_review_stays_hidden_after_author_edit(): void
    {
        $buyer = $this->buyer();
        $review = $this->existingReview($buyer, 0);
        $review->update(['is_visible' => false]);

        $this->form($buyer)
            ->call('openForm')
            ->set('body', 'Ulasan sudah saya perbarui.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Disembunyikan admin');

        $this->assertFalse($review->fresh()->is_visible);
    }

    public function test_forced_save_by_ineligible_user_is_rejected(): void
    {
        $this->form(User::factory()->create())
            ->set('rating', 5)
            ->set('body', 'Rasanya enak dan segar sekali')
            ->call('save')
            ->assertHasErrors('review');

        $this->assertSame(0, Review::query()->count());
    }

    public function test_guest_cannot_start_photo_upload(): void
    {
        Livewire::test('pages::storefront.product-reviews', ['product' => $this->product])
            ->call('_startUpload', 'photos', [['name' => 'a.jpg', 'size' => 2048, 'type' => 'image/jpeg']], true)
            ->assertForbidden()
            ->assertNotDispatched('upload:generatedSignedUrl');
    }

    public function test_ineligible_user_cannot_start_photo_upload(): void
    {
        $this->form(User::factory()->create())
            ->call('_startUpload', 'photos', [['name' => 'a.jpg', 'size' => 2048, 'type' => 'image/jpeg']], true)
            ->assertForbidden()
            ->assertNotDispatched('upload:generatedSignedUrl');
    }

    public function test_eligible_buyer_can_start_photo_upload(): void
    {
        $this->form($this->buyer())
            ->call('_startUpload', 'photos', [['name' => 'a.jpg', 'size' => 2048, 'type' => 'image/jpeg']], true)
            ->assertDispatched('upload:generatedSignedUrl');
    }

    public function test_database_error_is_not_shown_as_photo_error(): void
    {
        Review::creating(function (): void {
            throw new QueryException('mysql', 'insert into reviews', [], new \Exception('SQLSTATE[HY000]: koneksi putus'));
        });

        $this->expectException(QueryException::class);

        $this->form($this->buyer())
            ->set('rating', 5)
            ->set('body', 'Rasanya enak dan segar sekali')
            ->set('photos', [$this->photo('a.jpg')])
            ->call('save');
    }

    public function test_unreadable_image_shows_inline_photo_error(): void
    {
        $corrupt = UploadedFile::fake()->createWithContent('rusak.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat("\x00", 256));

        $this->form($this->buyer())
            ->set('rating', 5)
            ->set('body', 'Rasanya enak dan segar sekali')
            ->set('photos', [$corrupt])
            ->call('save')
            ->assertHasErrors('photos');

        $this->assertSame(0, Review::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('reviews'));
    }

    public function test_form_locks_submit_while_uploading(): void
    {
        $html = $this->form($this->buyer())->html();

        $this->assertMatchesRegularExpression('/<form[^>]*wire:submit="save".*?type="file".*?data-upload-progress.*?x-data="uploadGuard" x-bind:disabled="uploading".*?<\/form>/s', $html);
        $this->assertStringContainsString('Memproses...', $html);
    }
}
