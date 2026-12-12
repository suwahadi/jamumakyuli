<div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
    <div class="flex items-center gap-0.5" data-review-rating="{{ $review->rating }}" role="img" aria-label="{{ __('Rating :nilai dari 5', ['nilai' => $review->rating]) }}">
        @for ($i = 1; $i <= 5; $i++)
            <svg class="h-4 w-4 {{ $i <= $review->rating ? 'text-brand-turmeric-ink' : 'text-gray-300 dark:text-zinc-700' }}" aria-hidden="true"><use href="#i-star"/></svg>
        @endfor
    </div>
    <span class="font-display text-sm font-semibold text-brand-dark dark:text-zinc-100">{{ $review->display_name }}</span>
    <span class="inline-flex items-center gap-1 text-xs font-medium text-brand-green dark:text-emerald-400">
        <flux:icon.check-badge variant="micro" class="size-4" />
        {{ __('Pembeli Terverifikasi') }}
    </span>
    <span class="text-xs text-gray-500 dark:text-zinc-400">{{ \App\Support\Format::tanggalSingkat($review->created_at) }}</span>
</div>
<p class="mt-2 break-words text-[15px] leading-relaxed text-gray-700 dark:text-zinc-300">{!! nl2br(e($review->body)) !!}</p>
@if ($review->images->isNotEmpty())
    <div class="mt-3 flex flex-wrap gap-2" x-data="productLightbox(@js($review->images->pluck('url')->values()->all()))">
        @foreach ($review->images as $image)
            <button type="button" @click="open({{ $loop->index }})" aria-label="{{ __('Perbesar foto ulasan :nomor', ['nomor' => $loop->iteration]) }}"
                    class="size-16 shrink-0 cursor-zoom-in overflow-hidden rounded-lg border border-line bg-gray-50 dark:border-zinc-700 dark:bg-zinc-800 sm:size-20">
                <img src="{{ $image->url }}" alt="" loading="lazy" decoding="async" class="size-full object-cover">
            </button>
        @endforeach
        <x-product-lightbox :label="__('Foto ulasan')" />
    </div>
@endif
