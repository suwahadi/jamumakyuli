<?php

use App\Models\Review;
use App\Services\ReviewService;
use App\Support\Format;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Ulasan')] #[Layout('layouts::admin')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(as: 'rating', history: true)]
    public string $rating = '';

    #[Url(as: 'status', history: true)]
    public string $status = '';

    #[Url(as: 'review')]
    public ?int $reviewId = null;

    public ?int $editingId = null;

    public int $editRating = 5;

    public string $editBody = '';

    public array $removeImageIds = [];

    public ?int $deletingId = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRating(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function showAll(): void
    {
        $this->reviewId = null;
        $this->resetPage();
    }

    #[Computed]
    public function reviews()
    {
        $search = trim($this->search);

        return Review::query()
            ->with(['product', 'user', 'images'])
            ->when($this->reviewId !== null, fn ($query) => $query->whereKey($this->reviewId))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('body', 'like', "%{$search}%")
                ->orWhereHas('product', fn ($product) => $product->where('name', 'like', "%{$search}%"))
                ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->when(in_array($this->rating, ['1', '2', '3', '4', '5'], true), fn ($query) => $query->where('rating', (int) $this->rating))
            ->when($this->status === 'visible', fn ($query) => $query->where('is_visible', true))
            ->when($this->status === 'hidden', fn ($query) => $query->where('is_visible', false))
            ->latest()
            ->latest('id')
            ->paginate(15);
    }

    #[Computed]
    public function totalCount(): int
    {
        return Review::query()->count();
    }

    #[Computed]
    public function visibleCount(): int
    {
        return Review::query()->visible()->count();
    }

    #[Computed]
    public function editingReview(): ?Review
    {
        return $this->editingId ? Review::query()->with(['images', 'product', 'user'])->find($this->editingId) : null;
    }

    public function hasFilters(): bool
    {
        return trim($this->search) !== '' || $this->rating !== '' || $this->status !== '' || $this->reviewId !== null;
    }

    public function toggleVisible(int $id, ReviewService $service): void
    {
        $review = Review::query()->findOrFail($id);
        $service->setVisible($review, ! $review->is_visible);
        unset($this->reviews, $this->visibleCount);
        Flux::toast(variant: 'success', text: $review->is_visible ? 'Ulasan ditampilkan.' : 'Ulasan disembunyikan.');
    }

    public function edit(int $id): void
    {
        $review = Review::query()->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $review->id;
        $this->editRating = $review->rating;
        $this->editBody = $review->body;
        $this->removeImageIds = [];
        unset($this->editingReview);
        Flux::modal('review-form')->show();
    }

    public function toggleRemoveImage(int $imageId): void
    {
        $this->removeImageIds = in_array($imageId, $this->removeImageIds, true)
            ? array_values(array_diff($this->removeImageIds, [$imageId]))
            : [...$this->removeImageIds, $imageId];
    }

    public function save(ReviewService $service): void
    {
        if ($this->editingId === null) {
            return;
        }

        $review = Review::query()->findOrFail($this->editingId);
        $this->editBody = trim($this->editBody);
        $rules = Review::contentRules();

        $validated = $this->validate(
            ['editRating' => $rules['rating'], 'editBody' => $rules['body']],
            attributes: ['editRating' => 'bintang', 'editBody' => 'ulasan'],
        );

        $service->updateByAdmin($review, ['rating' => $validated['editRating'], 'body' => $validated['editBody']], $this->removeImageIds);

        unset($this->reviews);
        Flux::modal('review-form')->close();
        $this->reset(['editingId', 'editRating', 'editBody', 'removeImageIds']);
        Flux::toast(variant: 'success', text: 'Ulasan diperbarui.');
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $id;
        Flux::modal('review-delete')->show();
    }

    public function delete(ReviewService $service): void
    {
        if ($this->deletingId) {
            $review = Review::query()->find($this->deletingId);

            if ($review) {
                $service->delete($review);
                Flux::toast(variant: 'success', text: 'Ulasan dihapus.');
            }

            unset($this->reviews, $this->totalCount, $this->visibleCount);
        }

        Flux::modal('review-delete')->close();
        $this->reset('deletingId');
    }
}; ?>

<div>
    <div class="mb-6 flex flex-wrap items-center gap-3">
        <h1 class="font-display text-2xl font-bold tracking-tight text-brand-dark dark:text-zinc-100 sm:text-[28px]">Ulasan</h1>
        <span class="inline-flex items-center gap-1.5 rounded-md bg-brand-green/10 px-2.5 py-1 text-xs font-semibold text-brand-green">{{ $this->totalCount }}</span>
        <span class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $this->visibleCount }} tampil</span>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex flex-wrap items-center gap-3 p-5 sm:p-6">
            <label class="min-w-0 basis-full sm:basis-auto sm:flex-1">
                <span class="sr-only">Cari</span>
                <input type="search" wire:model.live.debounce.400ms="search" placeholder="Cari produk, pembeli, atau isi..." class="field">
            </label>
            <select wire:model.live="rating" aria-label="Saring ulasan menurut bintang" class="field min-w-0 flex-1 sm:w-auto sm:flex-none">
                <option value="">Semua Bintang</option>
                @foreach (range(5, 1) as $star)
                    <option value="{{ $star }}">{{ $star }} Bintang</option>
                @endforeach
            </select>
            <select wire:model.live="status" aria-label="Saring ulasan menurut status" class="field min-w-0 flex-1 sm:w-auto sm:flex-none">
                <option value="">Semua Status</option>
                <option value="visible">Tampil</option>
                <option value="hidden">Disembunyikan</option>
            </select>
        </div>

        @if ($reviewId !== null)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 bg-brand-green/5 px-5 py-3 text-sm text-gray-700 dark:border-zinc-800 dark:bg-zinc-800/40 dark:text-zinc-300 sm:px-6">
                <span>Menampilkan satu ulasan dari notifikasi.</span>
                <button type="button" wire:click="showAll" class="cursor-pointer font-semibold text-brand-green hover:underline">Tampilkan semua</button>
            </div>
        @endif

        <ul class="divide-y divide-gray-100 border-t border-gray-100 dark:divide-zinc-800 dark:border-zinc-800 sm:hidden">
            @forelse ($this->reviews as $review)
                <li class="px-5 py-4" wire:key="review-mobile-{{ $review->id }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('products.show', $review->product->slug) }}" target="_blank" rel="noopener" class="block truncate text-sm font-semibold text-brand-dark hover:underline dark:text-zinc-100">{{ $review->product->name }}</a>
                            <p class="mt-0.5 truncate text-xs text-gray-500 dark:text-zinc-400">{{ $review->user->name }} · {{ Format::tanggalSingkat($review->created_at) }}</p>
                        </div>
                        <button type="button" wire:click="toggleVisible({{ $review->id }})" class="shrink-0 cursor-pointer">
                            @include('partials.admin.review-status', ['visible' => $review->is_visible])
                        </button>
                    </div>
                    <p class="mt-2 text-sm font-bold tracking-wide text-brand-green" aria-label="{{ $review->rating }} dari 5 bintang">{{ str_repeat('★', $review->rating).str_repeat('☆', 5 - $review->rating) }}</p>
                    <p class="mt-1 line-clamp-3 text-sm text-gray-600 dark:text-zinc-300">{{ $review->body }}</p>
                    <div class="mt-3 flex items-center justify-between gap-3">
                        <div class="flex gap-1.5">
                            @foreach ($review->images as $image)
                                <img src="{{ $image->url }}" alt="Foto ulasan {{ $loop->iteration }}" class="size-10 rounded-md border border-gray-200 object-cover dark:border-zinc-700" loading="lazy" />
                            @endforeach
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <flux:button wire:click="edit({{ $review->id }})" size="sm" variant="ghost" icon="pencil-square" aria-label="Ubah ulasan" class="cursor-pointer" />
                            <flux:button wire:click="confirmDelete({{ $review->id }})" size="sm" variant="ghost" icon="trash" aria-label="Hapus ulasan" class="cursor-pointer" />
                        </div>
                    </div>
                </li>
            @empty
                <li class="px-5 py-12 text-center text-sm text-gray-500 dark:text-zinc-400">{{ $this->hasFilters() ? 'Tidak ada ulasan yang cocok.' : 'Belum ada ulasan.' }}</li>
            @endforelse
        </ul>

        <div class="hidden overflow-x-auto sm:block">
            <table class="w-full min-w-[880px] text-sm">
                <thead>
                    <tr class="border-y border-gray-100 bg-gray-50/60 text-left font-display text-xs font-bold uppercase tracking-wide text-gray-400 dark:border-zinc-800 dark:bg-zinc-800/40 dark:text-zinc-400">
                        <th class="px-5 py-3.5 sm:px-6">Produk</th>
                        <th class="px-3 py-3.5">Pembeli</th>
                        <th class="px-3 py-3.5">Bintang</th>
                        <th class="px-3 py-3.5">Ulasan</th>
                        <th class="px-3 py-3.5">Status</th>
                        <th class="px-3 py-3.5 text-right sm:px-6">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-zinc-800">
                    @forelse ($this->reviews as $review)
                        <tr class="align-top transition hover:bg-gray-50/70 dark:hover:bg-zinc-800/50" wire:key="review-{{ $review->id }}">
                            <td class="max-w-[200px] px-5 py-3.5 sm:px-6">
                                <a href="{{ route('products.show', $review->product->slug) }}" target="_blank" rel="noopener" class="font-semibold text-brand-dark hover:underline dark:text-zinc-100">{{ $review->product->name }}</a>
                            </td>
                            <td class="px-3 py-3.5">
                                <p class="text-[13px] font-semibold leading-tight text-gray-800 dark:text-zinc-100">{{ $review->user->name }}</p>
                                <p class="mt-0.5 text-[11px] leading-tight text-gray-500 dark:text-zinc-400">{{ $review->user->email }}</p>
                                <p class="mt-0.5 text-[11px] leading-tight text-gray-500 dark:text-zinc-400">{{ Format::tanggalSingkat($review->created_at) }}</p>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="font-bold tracking-wide text-brand-green" aria-label="{{ $review->rating }} dari 5 bintang">{{ str_repeat('★', $review->rating).str_repeat('☆', 5 - $review->rating) }}</span>
                            </td>
                            <td class="max-w-md px-3 py-3.5">
                                <p class="line-clamp-2 text-gray-600 dark:text-zinc-300">{{ $review->body }}</p>
                                @if ($review->images->isNotEmpty())
                                    <div class="mt-2 flex gap-1.5">
                                        @foreach ($review->images as $image)
                                            <img src="{{ $image->url }}" alt="Foto ulasan {{ $loop->iteration }}" class="size-10 rounded-md border border-gray-200 object-cover dark:border-zinc-700" loading="lazy" />
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-3 py-3.5">
                                <button type="button" wire:click="toggleVisible({{ $review->id }})" class="cursor-pointer">
                                    @include('partials.admin.review-status', ['visible' => $review->is_visible])
                                </button>
                            </td>
                            <td class="px-3 py-3.5 sm:px-6">
                                <div class="flex items-center justify-end gap-2">
                                    <flux:button wire:click="edit({{ $review->id }})" size="xs" variant="ghost" icon="pencil-square" aria-label="Ubah ulasan" class="cursor-pointer" />
                                    <flux:button wire:click="confirmDelete({{ $review->id }})" size="xs" variant="ghost" icon="trash" aria-label="Hapus ulasan" class="cursor-pointer" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-16 text-center text-gray-500 dark:text-zinc-400">{{ $this->hasFilters() ? 'Tidak ada ulasan yang cocok.' : 'Belum ada ulasan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 p-5 dark:border-zinc-800 sm:p-6">
            <p class="text-xs text-gray-500 dark:text-zinc-400">Menampilkan {{ $this->reviews->count() }} dari {{ $this->reviews->total() }}</p>
            {{ $this->reviews->links() }}
        </div>
    </div>

    <flux:modal name="review-form" class="w-full md:w-[32rem]">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">Ubah Ulasan</flux:heading>
                @if ($this->editingReview)
                    <flux:subheading>{{ $this->editingReview->product->name }} · {{ $this->editingReview->user->name }}</flux:subheading>
                @endif
            </div>

            <flux:select wire:model="editRating" label="Bintang">
                @foreach (range(5, 1) as $star)
                    <flux:select.option value="{{ $star }}">{{ $star }} Bintang</flux:select.option>
                @endforeach
            </flux:select>

            <flux:textarea wire:model="editBody" label="Ulasan" rows="4" maxlength="1000" />

            @if ($this->editingReview && $this->editingReview->images->isNotEmpty())
                <div>
                    <flux:label>Foto</flux:label>
                    <div class="mt-2 grid grid-cols-3 gap-3">
                        @foreach ($this->editingReview->images as $image)
                            @php $marked = in_array($image->id, $removeImageIds, true); @endphp
                            <div class="relative" wire:key="edit-image-{{ $image->id }}">
                                <img src="{{ $image->url }}" alt="Foto ulasan {{ $loop->iteration }}" @class(['aspect-square w-full rounded-lg border border-gray-200 object-cover dark:border-zinc-700', 'opacity-40' => $marked]) />
                                <button type="button" wire:click="toggleRemoveImage({{ $image->id }})" aria-pressed="{{ $marked ? 'true' : 'false' }}"
                                        class="absolute inset-x-1 bottom-1 cursor-pointer rounded-md px-2 py-1 text-xs font-semibold {{ $marked ? 'bg-white/90 text-gray-700' : 'bg-red-600/90 text-white' }}">
                                    {{ $marked ? 'Batal hapus' : 'Hapus foto' }}
                                </button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="grid grid-cols-2 gap-2">
                <flux:modal.close><flux:button type="button" variant="outline" class="w-full cursor-pointer">Batal</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" :loading="false" class="w-full cursor-pointer"><span wire:loading.remove wire:target="save">Simpan</span><span wire:loading wire:target="save">Memproses...</span></flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="review-delete" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Hapus Ulasan</flux:heading>
                <flux:subheading>Yakin untuk menghapus ulasan ini beserta fotonya? Tindakan ini tidak dapat dibatalkan.</flux:subheading>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <flux:modal.close><flux:button variant="outline" class="w-full cursor-pointer">Tidak</flux:button></flux:modal.close>
                <flux:button wire:click="delete" variant="danger" class="w-full cursor-pointer"><span wire:loading.remove wire:target="delete">Ya, hapus</span><span wire:loading wire:target="delete">Memproses...</span></flux:button>
            </div>
        </div>
    </flux:modal>
</div>
