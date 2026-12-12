<?php

use App\Models\Product;
use App\Models\Review;
use App\Services\ReviewService;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Product $product;

    public int $perPage = 5;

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
}; ?>

@php
    $summary = $this->summary;
    $own = $this->ownReview;
    $visibleReviews = $this->reviews->take($perPage);
    $hasMore = $this->reviews->count() > $perPage;
@endphp

<section id="reviews" class="mt-12 scroll-mt-24">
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
</section>
