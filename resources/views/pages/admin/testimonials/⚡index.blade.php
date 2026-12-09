<?php

use App\Models\Testimonial;
use App\Services\TestimonialService;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Testimoni')] #[Layout('layouts::admin')] class extends Component
{
    use WithFileUploads;
    use WithPagination;

    public array $photos = [];

    public ?int $editingId = null;

    public string $name = '';

    public ?string $role = null;

    public string|int|null $rating = null;

    public string $content = '';

    public bool $is_active = true;

    public string|int $sort_order = 0;

    public $photo = null;

    public ?string $existingImage = null;

    public ?int $deletingId = null;

    #[Computed]
    public function testimonials()
    {
        return Testimonial::query()->ordered()->paginate(15);
    }

    #[Computed]
    public function activeCount(): int
    {
        return Testimonial::query()->where('is_active', true)->count();
    }

    public function updatedPhotos(): void
    {
        $this->resetValidation('photos');
    }

    public function updatedPhoto(): void
    {
        $this->resetValidation('photo');
    }

    public function addPhotos(TestimonialService $service): void
    {
        $this->validate([
            'photos' => ['required', 'array', 'min:1', 'max:'.Testimonial::MAX_ITEMS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], attributes: [
            'photos' => 'foto',
            'photos.*' => 'foto',
        ]);

        try {
            $created = $service->createFromPhotos($this->photos);
        } catch (RuntimeException $exception) {
            $this->addError('photos', $exception->getMessage());

            return;
        }

        $this->reset('photos');
        unset($this->testimonials, $this->activeCount);
        Flux::toast(variant: 'success', text: $created->count().' testimoni ditambahkan.');
    }

    public function removePhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
        $this->resetValidation(['photos', 'photos.*']);
    }

    public function edit(int $id): void
    {
        $testimonial = Testimonial::query()->findOrFail($id);
        $this->resetValidation();
        $this->editingId = $testimonial->id;
        $this->name = (string) $testimonial->name;
        $this->role = $testimonial->role;
        $this->rating = $testimonial->rating;
        $this->content = (string) $testimonial->content;
        $this->is_active = $testimonial->is_active;
        $this->sort_order = $testimonial->sort_order;
        $this->existingImage = $testimonial->image;
        $this->photo = null;
        Flux::modal('testimonial-form')->show();
    }

    public function save(TestimonialService $service): void
    {
        if ($this->editingId === null) {
            return;
        }

        $testimonial = Testimonial::query()->findOrFail($this->editingId);

        $validated = $this->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'role' => ['nullable', 'string', 'max:80'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'content' => ['nullable', 'string', 'max:400'],
            'is_active' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], attributes: [
            'name' => 'nama',
            'role' => 'peran',
            'rating' => 'rating',
            'content' => 'isi testimoni',
            'sort_order' => 'urutan',
            'photo' => 'foto',
        ]);

        try {
            $service->update($testimonial, [
                'name' => filled($validated['name']) ? trim($validated['name']) : null,
                'role' => filled($validated['role']) ? trim($validated['role']) : null,
                'rating' => filled($validated['rating']) ? (int) $validated['rating'] : null,
                'content' => filled($validated['content']) ? trim($validated['content']) : null,
                'is_active' => $this->is_active,
                'sort_order' => (int) $validated['sort_order'],
            ], $this->photo);
        } catch (RuntimeException $exception) {
            $this->addError('photo', $exception->getMessage());

            return;
        }

        unset($this->testimonials, $this->activeCount);
        Flux::modal('testimonial-form')->close();
        $this->resetForm();
        Flux::toast(variant: 'success', text: 'Testimoni disimpan.');
    }

    public function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'role', 'rating', 'content', 'is_active', 'sort_order', 'photo', 'existingImage']);
        $this->resetValidation();
    }

    public function toggleActive(int $id, TestimonialService $service): void
    {
        $testimonial = Testimonial::query()->findOrFail($id);
        $service->setActive($testimonial, ! $testimonial->is_active);
        unset($this->testimonials, $this->activeCount);
        Flux::toast(variant: 'success', text: $testimonial->is_active ? 'Testimoni ditampilkan.' : 'Testimoni disembunyikan.');
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $id;
        Flux::modal('testimonial-delete')->show();
    }

    public function delete(TestimonialService $service): void
    {
        if ($this->deletingId) {
            $service->delete(Testimonial::query()->findOrFail($this->deletingId));
            unset($this->testimonials, $this->activeCount);
            Flux::toast(variant: 'success', text: 'Testimoni dihapus.');
        }

        Flux::modal('testimonial-delete')->close();
        $this->reset('deletingId');
    }
}; ?>

<div>
    <div class="mb-6 flex items-center gap-3">
        <h1 class="font-display text-2xl font-bold tracking-tight text-brand-dark dark:text-zinc-100 sm:text-[28px]">Testimoni</h1>
        <span class="inline-flex items-center gap-1.5 rounded-md bg-brand-green/10 px-2.5 py-1 text-xs font-semibold text-brand-green">{{ $this->testimonials->total() }} / {{ Testimonial::MAX_ITEMS }}</span>
        <span class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $this->activeCount }} aktif</span>
    </div>

    <div class="mb-6 rounded-xl border border-gray-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-gray-100 px-5 py-4 dark:border-zinc-800 sm:px-6">
            <h2 class="font-display text-base font-semibold tracking-tight text-brand-dark dark:text-zinc-100">Tambah Testimoni</h2>
        </div>
        <form wire:submit="addPhotos" class="space-y-5 p-5 sm:p-6">
            @if ($photos)
                <div class="grid grid-cols-3 gap-3 sm:grid-cols-5 lg:grid-cols-8">
                    @foreach ($photos as $index => $upload)
                        <div class="relative" wire:key="upload-{{ $index }}-{{ $upload->getFilename() }}">
                            @if ($upload->isPreviewable())
                                <img src="{{ $upload->temporaryUrl() }}" alt="Pratinjau foto {{ $index + 1 }}" class="aspect-[3/4] w-full rounded-lg border border-gray-200 object-cover dark:border-zinc-700" />
                            @else
                                <div class="grid aspect-[3/4] w-full place-items-center rounded-lg border border-dashed border-red-300 text-xs text-red-500">Bukan gambar</div>
                            @endif
                            <flux:button type="button" size="xs" variant="filled" icon="x-mark" aria-label="Batalkan foto {{ $index + 1 }}" wire:click="removePhoto({{ $index }})" class="absolute right-1 top-1 cursor-pointer" />
                            <flux:error name="photos.{{ $index }}" />
                        </div>
                    @endforeach
                </div>
            @endif

            <div>
                <flux:input type="file" wire:model="photos" label="Foto testimoni" error:deep="false" multiple accept="image/jpeg,image/png,image/webp" />
                <x-admin.upload-progress />
            </div>

            <flux:button type="submit" variant="primary" class="w-full cursor-pointer" :loading="false" x-data="uploadGuard" x-bind:disabled="uploading"><span wire:loading.remove wire:target="addPhotos">Unggah</span><span wire:loading wire:target="addPhotos">Memproses...</span></flux:button>
        </form>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-sm">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50/60 text-left font-display text-xs font-bold uppercase tracking-wide text-gray-400 dark:border-zinc-800 dark:bg-zinc-800/40 dark:text-zinc-400">
                        <th class="px-5 py-3.5 sm:px-6">Foto</th>
                        <th class="px-3 py-3.5">Nama / Isi</th>
                        <th class="px-3 py-3.5 text-right">Urutan</th>
                        <th class="px-3 py-3.5">Status</th>
                        <th class="px-3 py-3.5 text-right sm:px-6">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-zinc-800">
                    @forelse ($this->testimonials as $testimonial)
                        <tr class="transition hover:bg-gray-50/70 dark:hover:bg-zinc-800/50" wire:key="testimonial-{{ $testimonial->id }}">
                            <td class="px-5 py-3.5 sm:px-6">
                                @if ($testimonial->image_url)
                                    <img src="{{ $testimonial->image_url }}" alt="Foto testimoni {{ $testimonial->name }}" class="h-16 w-12 rounded-md border border-gray-200 object-cover dark:border-zinc-700" />
                                @else
                                    <div class="grid h-16 w-12 place-items-center rounded-md border border-dashed border-gray-200 text-gray-300 dark:border-zinc-700 dark:text-zinc-600">
                                        <flux:icon.photo class="size-5" />
                                    </div>
                                @endif
                            </td>
                            <td class="max-w-md px-3 py-3.5">
                                <p class="font-semibold text-gray-800 dark:text-zinc-100">{{ $testimonial->name ?: '-' }}@if ($testimonial->role)<span class="font-normal text-gray-500 dark:text-zinc-400">, {{ $testimonial->role }}</span>@endif</p>
                                @if ($testimonial->rating)
                                    <p class="mt-0.5 text-xs font-bold text-brand-green">{{ str_repeat('★', $testimonial->rating).str_repeat('☆', 5 - $testimonial->rating) }}</p>
                                @endif
                                @if ($testimonial->content)
                                    <p class="mt-1 line-clamp-2 text-gray-600 dark:text-zinc-300">{{ $testimonial->content }}</p>
                                @endif
                            </td>
                            <td class="px-3 py-3.5 text-right"><span class="font-mono text-gray-600 dark:text-zinc-300">{{ $testimonial->sort_order }}</span></td>
                            <td class="px-3 py-3.5">
                                <button type="button" wire:click="toggleActive({{ $testimonial->id }})" class="cursor-pointer">
                                    @if ($testimonial->is_active)
                                        <span class="inline-flex items-center gap-1.5 rounded-md bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Aktif</span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-500 dark:bg-zinc-800 dark:text-zinc-400"><span class="h-1.5 w-1.5 rounded-full bg-gray-400 dark:bg-zinc-600"></span>Nonaktif</span>
                                    @endif
                                </button>
                            </td>
                            <td class="px-3 py-3.5 sm:px-6">
                                <div class="flex items-center justify-end gap-2">
                                    <flux:button wire:click="edit({{ $testimonial->id }})" size="xs" variant="ghost" icon="pencil-square" aria-label="Ubah testimoni" class="cursor-pointer" />
                                    <flux:button wire:click="confirmDelete({{ $testimonial->id }})" size="xs" variant="ghost" icon="trash" aria-label="Hapus testimoni" class="cursor-pointer" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-16 text-center text-gray-500 dark:text-zinc-400">Belum ada testimoni.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 p-5 dark:border-zinc-800 sm:p-6">
            <p class="text-xs text-gray-500 dark:text-zinc-400">Menampilkan {{ $this->testimonials->count() }} dari {{ $this->testimonials->total() }}</p>
            {{ $this->testimonials->links() }}
        </div>
    </div>

    <flux:modal name="testimonial-form" class="md:w-[32rem]">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">Ubah Testimoni</flux:heading>

            @php $preview = $photo ? ($photo->isPreviewable() ? $photo->temporaryUrl() : null) : ($existingImage ? Storage::disk('public')->url($existingImage) : null); @endphp
            <div>
                @if ($preview)
                    <div class="mb-3 w-32 overflow-hidden rounded-lg ring-1 ring-zinc-200 dark:ring-zinc-700">
                        <img src="{{ $preview }}" alt="Pratinjau foto testimoni" class="aspect-[3/4] w-full object-cover" />
                    </div>
                @elseif ($photo)
                    <div class="mb-3 grid aspect-[3/4] w-32 place-items-center rounded-lg bg-red-50 text-xs font-medium text-red-700 dark:bg-red-500/10 dark:text-red-400">Bukan gambar</div>
                @endif
                <flux:input type="file" wire:model="photo" label="Foto" accept="image/jpeg,image/png,image/webp" />
                <x-admin.upload-progress />
            </div>

            <div class="grid grid-cols-2 gap-4">
                <flux:input wire:model="name" label="Nama" placeholder="Budi Santoso" />
                <flux:input wire:model="role" label="Peran" placeholder="Pelanggan" />
            </div>

            <flux:textarea wire:model="content" label="Isi testimoni" placeholder="Alhamdulillah, sudah dua garis." rows="3" />

            <div class="grid grid-cols-2 items-start gap-4">
                <flux:select wire:model="rating" label="Rating">
                    <flux:select.option value="">Tanpa rating</flux:select.option>
                    @foreach (range(5, 1) as $star)
                        <flux:select.option value="{{ $star }}">{{ $star }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="sort_order" type="number" label="Urutan" min="0" />
            </div>

            <flux:checkbox wire:model="is_active" label="Tampil di beranda" />

            <div class="grid grid-cols-2 gap-2">
                <flux:modal.close><flux:button type="button" variant="outline" class="w-full cursor-pointer">Batal</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" :loading="false" class="w-full cursor-pointer" x-data="uploadGuard" x-bind:disabled="uploading"><span wire:loading.remove wire:target="save">Simpan</span><span wire:loading wire:target="save">Memproses...</span></flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="testimonial-delete" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Hapus Testimoni</flux:heading>
                <flux:subheading>Yakin untuk menghapus data ini? Tindakan ini tidak dapat dibatalkan.</flux:subheading>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <flux:modal.close><flux:button variant="outline" class="w-full">Tidak</flux:button></flux:modal.close>
                <flux:button wire:click="delete" variant="danger" class="w-full">Ya, hapus</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
