<?php

use App\Exceptions\BusinessRuleException;
use App\Exceptions\ImageProcessingException;
use App\Models\Product;
use App\Models\Review;
use App\Services\ReviewService;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads {
        _startUpload as protected startPhotoUpload;
    }

    public Product $product;

    public int $perPage = 5;

    public int $rating = 0;

    public string $body = '';

    public array $photos = [];

    public array $removeImageIds = [];

    public bool $autoOpen = false;

    public function mount(): void
    {
        $this->autoOpen = request()->query('review') === 'write' && ($this->ownReview !== null || $this->canWrite);
    }

    #[Computed]
    public function summary(): array
    {
        return app(ReviewService::class)->summary($this->product);
    }

    #[Computed]
    public function ownReview(): ?Review
    {
        $user = auth()->user();

        if ($user === null) {
            return null;
        }

        return Review::query()
            ->where('product_id', $this->product->id)
            ->where('user_id', $user->id)
            ->with(['user', 'images'])
            ->first();
    }

    #[Computed]
    public function reviews()
    {
        return Review::query()
            ->where('product_id', $this->product->id)
            ->visible()
            ->when(auth()->id(), fn ($query, $userId) => $query->where('user_id', '!=', $userId))
            ->with(['user', 'images'])
            ->latest()
            ->latest('id')
            ->take($this->perPage + 1)
            ->get();
    }

    #[Computed]
    public function canWrite(): bool
    {
        $user = auth()->user();

        return $user !== null
            && $this->ownReview === null
            && app(ReviewService::class)->canReview($user, $this->product);
    }

    public function loadMore(): void
    {
        $this->perPage += 5;
        unset($this->reviews);
    }

    #[Renderless]
    public function _startUpload($name, $fileInfo, $isMultiple): void
    {
        abort_unless($this->ownReview !== null || $this->canWrite, 403);

        $this->startPhotoUpload($name, $fileInfo, $isMultiple);
    }

    public function openForm(): void
    {
        $own = $this->ownReview;

        if ($own === null && ! $this->canWrite) {
            return;
        }

        $this->reset(['photos', 'removeImageIds', 'autoOpen']);
        $this->rating = $own?->rating ?? 0;
        $this->body = $own?->body ?? '';
        $this->resetValidation();
        Flux::modal('review-form')->show();
    }

    public function updatedPhotos(): void
    {
        $this->resetValidation('photos');
    }

    public function removeNewPhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
        $this->resetValidation(['photos', 'photos.*']);
    }

    public function toggleRemoveImage(int $imageId): void
    {
        $this->removeImageIds = in_array($imageId, $this->removeImageIds, true)
            ? array_values(array_diff($this->removeImageIds, [$imageId]))
            : [...$this->removeImageIds, $imageId];
        $this->resetValidation('photos');
    }

    public function save(ReviewService $service): void
    {
        $user = auth()->user();

        if ($user === null) {
            return;
        }

        $this->body = trim($this->body);

        $this->validate(
            [...Review::contentRules(), 'photos' => ['array'], 'photos.*' => Review::photoRules()],
            ['rating.required' => 'Pilih bintang 1 sampai 5.', 'rating.between' => 'Pilih bintang 1 sampai 5.'],
            ['rating' => 'bintang', 'body' => 'ulasan', 'photos.*' => 'foto'],
        );

        $own = $this->ownReview;
        $remaining = $own ? $own->images->whereNotIn('id', $this->removeImageIds)->count() : 0;

        if ($remaining + count($this->photos) > Review::MAX_PHOTOS) {
            $this->addError('photos', ReviewService::TOO_MANY_PHOTOS_MESSAGE);

            return;
        }

        $data = ['rating' => $this->rating, 'body' => $this->body];

        try {
            if ($own) {
                $service->updateByAuthor($own, $user, $data, $this->photos, $this->removeImageIds);
            } else {
                $service->create($user, $this->product, $data, $this->photos);
            }
        } catch (BusinessRuleException $exception) {
            $this->addError($exception->getMessage() === ReviewService::TOO_MANY_PHOTOS_MESSAGE ? 'photos' : 'review', $exception->getMessage());

            return;
        } catch (ImageProcessingException $exception) {
            $this->addError('photos', $exception->getMessage());

            return;
        }

        Flux::modal('review-form')->close();
        $this->reset(['rating', 'body', 'photos', 'removeImageIds']);
        unset($this->ownReview, $this->reviews, $this->summary, $this->canWrite);
        Flux::toast(variant: 'success', text: $own ? __('Ulasan diperbarui.') : __('Ulasan terkirim.'));
    }
}; ?>

@php
    $summary = $this->summary;
    $own = $this->ownReview;
    $visibleReviews = $this->reviews->take($perPage);
    $hasMore = $this->reviews->count() > $perPage;
@endphp

<section id="reviews" class="mt-12 scroll-mt-24">
    @if ($autoOpen)
        <div data-review-autoopen x-data x-init="$nextTick(() => { $root.closest('#reviews')?.scrollIntoView({ behavior: 'smooth' }); $wire.openForm() })"></div>
    @endif
    <h2 class="sec-tick mb-5 font-display text-[16px] font-semibold tracking-tight text-brand-dark dark:text-zinc-100 md:text-[19px]">{{ __('ULASAN PEMBELI') }}</h2>
    <div class="rounded-xl border border-line bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex flex-col gap-5 md:flex-row md:items-start md:justify-between md:gap-10">
            @if ($summary['count'] > 0)
                <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:gap-8">
                    <div class="shrink-0">
                        <p class="font-display text-[40px] font-bold leading-none text-brand-dark dark:text-zinc-100">{{ number_format($summary['average'], 1, ',', '.') }}</p>
                        <div class="mt-2 flex items-center gap-0.5" role="img" aria-label="{{ __('Rata-rata :nilai dari 5', ['nilai' => number_format($summary['average'], 1, ',', '.')]) }}">
                            @for ($i = 1; $i <= 5; $i++)
                                <svg class="h-5 w-5 {{ $i <= (int) round($summary['average']) ? 'text-brand-turmeric-ink' : 'text-gray-300 dark:text-zinc-700' }}" aria-hidden="true"><use href="#i-star"/></svg>
                            @endfor
                        </div>
                        <p class="mt-1.5 text-sm text-gray-500 dark:text-zinc-400">{{ __('dari :jumlah ulasan', ['jumlah' => $summary['count']]) }}</p>
                    </div>
                    <dl class="w-full space-y-1.5 sm:w-60">
                        @foreach ($summary['distribution'] as $star => $total)
                            <div class="flex items-center gap-2.5 text-xs text-gray-600 dark:text-zinc-400">
                                <dt class="flex w-6 shrink-0 items-center gap-0.5 font-medium">{{ $star }}<svg class="h-3 w-3 text-brand-turmeric-ink" aria-hidden="true"><use href="#i-star"/></svg></dt>
                                <dd class="flex flex-1 items-center gap-2.5">
                                    <span class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-zinc-800">
                                        <span class="block h-full rounded-full bg-brand-turmeric" style="width: {{ $summary['count'] > 0 ? round($total / $summary['count'] * 100) : 0 }}%"></span>
                                    </span>
                                    <span class="w-6 shrink-0 text-right tabular-nums">{{ $total }}</span>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @else
                <p class="text-[15px] leading-relaxed text-gray-700 dark:text-zinc-300">{{ __('Belum ada ulasan untuk produk ini.') }}</p>
            @endif

            <div class="md:max-w-xs md:shrink-0 md:text-right">
                @guest
                    <x-btn variant="outline" :href="route('products.reviews.login', $product->slug)" class="w-full md:w-auto">{{ __('Masuk untuk menulis ulasan') }}</x-btn>
                @else
                    @if ($this->canWrite)
                        <x-btn variant="primary" wire:click="openForm" class="w-full md:w-auto">
                            <svg class="h-4 w-4" aria-hidden="true"><use href="#i-star"/></svg>
                            {{ __('Tulis Ulasan') }}
                        </x-btn>
                    @elseif ($own === null)
                        <p class="text-sm leading-relaxed text-gray-500 dark:text-zinc-400">{{ __('Ulasan bisa ditulis setelah pesanan produk ini diterima.') }}</p>
                    @endif
                @endguest
            </div>
        </div>

        @if ($own)
            <div class="mt-6 rounded-lg border border-brand-green/25 bg-brand-green/5 p-4 dark:border-emerald-400/20 dark:bg-emerald-400/5 sm:p-5" wire:key="own-review-{{ $own->id }}">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-display text-xs font-bold uppercase tracking-wide text-brand-green dark:text-emerald-400">{{ __('Ulasan Anda') }}</span>
                        @unless ($own->is_visible)
                            <span class="inline-flex items-center gap-1 rounded-md bg-gray-200 px-2 py-0.5 text-xs font-semibold text-gray-700 dark:bg-zinc-700 dark:text-zinc-200">
                                <flux:icon.eye-slash variant="micro" class="size-3.5" />
                                {{ __('Disembunyikan admin') }}
                            </span>
                        @endunless
                    </div>
                    <x-btn variant="ghost" wire:click="openForm" class="min-h-9 px-3">
                        <flux:icon.pencil-square variant="micro" class="size-4" />
                        {{ __('Ubah') }}
                    </x-btn>
                </div>
                @include('partials.storefront.review-item', ['review' => $own])
            </div>
        @endif

        @if ($visibleReviews->isNotEmpty())
            <div class="mt-6 divide-y divide-line border-t border-line dark:divide-zinc-800 dark:border-zinc-800">
                @foreach ($visibleReviews as $review)
                    <article class="py-5 last:pb-0" wire:key="review-{{ $review->id }}">
                        @include('partials.storefront.review-item', ['review' => $review])
                    </article>
                @endforeach
            </div>
        @endif

        @if ($hasMore)
            <div class="mt-6 text-center">
                <x-btn variant="dark" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore" class="w-full sm:w-auto">
                    <span wire:loading.remove wire:target="loadMore">{{ __('Tampilkan lebih banyak') }}</span>
                    <span wire:loading wire:target="loadMore">{{ __('Memproses...') }}</span>
                </x-btn>
            </div>
        @endif
    </div>

    @if ($own || $this->canWrite)
        <flux:modal name="review-form" class="w-full md:w-[32rem]">
            <form wire:submit="save" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ $own ? __('Ubah Ulasan') : __('Tulis Ulasan') }}</flux:heading>
                    <flux:subheading>{{ $product->name }}</flux:subheading>
                </div>

                <flux:error name="review" />

                <div>
                    <flux:label>{{ __('Bintang') }}</flux:label>
                    <div class="mt-1.5 flex items-center gap-1" role="radiogroup" aria-label="{{ __('Bintang') }}" wire:ignore x-data>
                        @for ($n = 1; $n <= 5; $n++)
                            <button type="button" role="radio" x-on:click="$wire.rating = {{ $n }}" aria-label="{{ __(':n bintang', ['n' => $n]) }}"
                                    x-bind:aria-checked="Number($wire.rating) === {{ $n }} ? 'true' : 'false'"
                                    class="grid size-11 cursor-pointer place-items-center rounded-md transition hover:bg-gray-100 dark:hover:bg-zinc-800">
                                <svg class="size-8" x-bind:class="Number($wire.rating) >= {{ $n }} ? 'text-brand-turmeric' : 'text-gray-300 dark:text-zinc-600'" aria-hidden="true"><use href="#i-star"/></svg>
                            </button>
                        @endfor
                    </div>
                    <flux:error name="rating" />
                </div>

                <div>
                    <flux:textarea wire:model="body" :label="__('Ulasan')" :placeholder="__('Ceritakan pengalaman Anda dengan produk ini')" rows="4" maxlength="1000" />
                    <p class="mt-1 text-right text-xs tabular-nums text-gray-500 dark:text-zinc-400"><span wire:ignore x-data x-text="String($wire.body ?? '').length">0</span>/1000</p>
                </div>

                <div>
                    <flux:label>{{ __('Foto (maksimal 3)') }}</flux:label>
                    @php $existingImages = $own?->images ?? collect(); @endphp
                    @if ($existingImages->isNotEmpty() || $photos)
                        <div class="mt-2 grid grid-cols-3 gap-2">
                            @foreach ($existingImages as $image)
                                @php $marked = in_array($image->id, $removeImageIds, true); @endphp
                                <div class="relative" wire:key="existing-photo-{{ $image->id }}">
                                    <img src="{{ $image->url }}" alt="{{ __('Foto ulasan :nomor', ['nomor' => $loop->iteration]) }}" @class(['aspect-square w-full rounded-lg border border-line object-cover dark:border-zinc-700', 'opacity-40' => $marked]) />
                                    <button type="button" wire:click="toggleRemoveImage({{ $image->id }})" aria-pressed="{{ $marked ? 'true' : 'false' }}"
                                            class="absolute inset-x-1 bottom-1 min-h-8 cursor-pointer rounded-md px-2 text-xs font-semibold {{ $marked ? 'bg-white/90 text-gray-700' : 'bg-red-700/90 text-white' }}">
                                        {{ $marked ? __('Batal hapus') : __('Hapus') }}
                                    </button>
                                </div>
                            @endforeach
                            @foreach ($photos as $index => $upload)
                                <div class="relative" wire:key="new-photo-{{ $index }}-{{ $upload->getFilename() }}">
                                    @if ($upload->isPreviewable())
                                        <img src="{{ $upload->temporaryUrl() }}" alt="{{ __('Pratinjau foto :nomor', ['nomor' => $index + 1]) }}" class="aspect-square w-full rounded-lg border border-line object-cover dark:border-zinc-700" />
                                    @else
                                        <div class="grid aspect-square w-full place-items-center rounded-lg bg-red-50 text-xs font-medium text-red-700 dark:bg-red-500/10 dark:text-red-400">{{ __('Bukan gambar') }}</div>
                                    @endif
                                    <button type="button" wire:click="removeNewPhoto({{ $index }})" aria-label="{{ __('Batalkan foto :nomor', ['nomor' => $index + 1]) }}"
                                            class="absolute right-1 top-1 grid size-8 cursor-pointer place-items-center rounded-full bg-black/60 text-white transition hover:bg-black/80">
                                        <flux:icon.x-mark variant="micro" class="size-4" />
                                    </button>
                                    <flux:error name="photos.{{ $index }}" />
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div class="mt-2">
                        <flux:input type="file" wire:model="photos" multiple accept="image/jpeg,image/png,image/webp" />
                        <x-admin.upload-progress />
                    </div>
                    <flux:error name="photos" />
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <flux:modal.close><flux:button type="button" variant="outline" class="w-full cursor-pointer">{{ __('Batal') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" class="w-full cursor-pointer" :loading="false" x-data="uploadGuard" x-bind:disabled="uploading"><span wire:loading.remove wire:target="save">{{ $own ? __('Simpan') : __('Kirim Ulasan') }}</span><span wire:loading wire:target="save">{{ __('Memproses...') }}</span></flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</section>
