<?php

use App\Models\Setting;
use App\Services\Payments\ManualTransferSettings;
use App\Services\SettingService;
use Flux\Flux;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Pengaturan')] #[Layout('layouts::admin')] class extends Component
{
    public array $values = [];

    public array $fields = [
        'site_name' => ['label' => 'Nama Situs'],
        'site_tagline' => ['label' => 'Tagline'],
        'site_email' => ['label' => 'Email Customer Service'],
        'site_phone' => ['label' => 'Nomor Telepon'],
        'site_whatsapp' => ['label' => 'Nomor WhatsApp'],
        'site_address' => ['label' => 'Alamat'],
        'site_hours' => ['label' => 'Jam Operasional'],
        'site_maps_url' => ['label' => 'Link Google Maps'],
        'origin_district_id' => ['label' => 'ID Kelurahan Pengiriman (Jangan Diubah)'],
    ];

    public array $paymentFields = [
        'expiry_order' => ['label' => 'Batas Waktu Pembayaran (menit)'],
    ];

    public array $uniqueCodeFields = [
        'unique_code_min' => ['label' => 'Kode Unik Minimal'],
        'unique_code_max' => ['label' => 'Kode Unik Maksimal'],
    ];

    public array $bankAccounts = [];

    public bool $uniqueCodeEnabled = true;

    private const MAX_BANK_ACCOUNTS = 5;

    private const UNIQUE_CODE_DEFAULTS = [
        'unique_code_min' => '1',
        'unique_code_max' => '999',
    ];

    public function mount(ManualTransferSettings $transfer): void
    {
        foreach ([...array_keys($this->fields), ...array_keys($this->paymentFields), ...array_keys($this->uniqueCodeFields)] as $key) {
            $this->values[$key] = (string) Setting::query()->where('key', $key)->value('value');
        }

        foreach (self::UNIQUE_CODE_DEFAULTS as $key => $default) {
            if ($this->values[$key] === '') {
                $this->values[$key] = $default;
            }
        }

        $this->bankAccounts = $transfer->bankAccounts();
        $this->uniqueCodeEnabled = $transfer->uniqueCodeEnabled();
    }

    public function addBankAccount(): void
    {
        if (count($this->bankAccounts) >= self::MAX_BANK_ACCOUNTS) {
            return;
        }

        $this->bankAccounts[] = ['bank' => '', 'number' => '', 'holder' => ''];
    }

    public function removeBankAccount(int $index): void
    {
        unset($this->bankAccounts[$index]);

        $this->bankAccounts = array_values($this->bankAccounts);
    }

    public function save(): void
    {
        $this->validate(
            [
                'values.site_name' => ['required', 'string', 'max:255'],
                'values.site_email' => ['nullable', 'email'],
                'values.site_maps_url' => ['nullable', 'url'],
                'values.origin_district_id' => ['nullable', 'integer', 'min:1'],
                'values.expiry_order' => ['required', 'integer', 'min:15'],
                'values.unique_code_min' => ['required', 'integer', 'min:1'],
                'values.unique_code_max' => ['required', 'integer', 'gte:values.unique_code_min', 'max:9999'],
                'bankAccounts' => ['array', 'max:'.self::MAX_BANK_ACCOUNTS],
                'bankAccounts.*.bank' => ['required', 'string', 'max:50'],
                'bankAccounts.*.number' => ['required', 'string', 'regex:/^[0-9 ]+$/', 'max:30'],
                'bankAccounts.*.holder' => ['required', 'string', 'max:100'],
            ],
            attributes: [
                'values.site_name' => 'nama situs',
                'values.site_email' => 'email',
                'values.site_maps_url' => 'link Google Maps',
                'values.origin_district_id' => 'ID kelurahan asal',
                'values.expiry_order' => 'batas waktu pembayaran',
                'values.unique_code_min' => 'kode unik minimal',
                'values.unique_code_max' => 'kode unik maksimal',
                'bankAccounts' => 'rekening tujuan',
                'bankAccounts.*.bank' => 'nama bank',
                'bankAccounts.*.number' => 'nomor rekening',
                'bankAccounts.*.holder' => 'atas nama',
            ],
        );

        foreach ($this->values as $key => $value) {
            if ($this->fields[$key]['readonly'] ?? false) {
                continue;
            }

            SettingService::set($key, $value);
        }

        $accounts = array_map(fn (array $account): array => [
            'bank' => trim((string) $account['bank']),
            'number' => trim((string) $account['number']),
            'holder' => trim((string) $account['holder']),
        ], array_values($this->bankAccounts));

        SettingService::set('bank_accounts', json_encode($accounts));
        SettingService::set('unique_code_enabled', $this->uniqueCodeEnabled ? '1' : '0');
        $this->bankAccounts = $accounts;

        Flux::toast(variant: 'success', text: 'Pengaturan disimpan & cache diperbarui.');
    }
}; ?>

@php
    $infoKeys = ['site_name', 'site_tagline', 'site_email', 'site_phone', 'site_whatsapp', 'site_address', 'site_hours', 'site_maps_url'];
@endphp

<form wire:submit="save" class="mx-auto max-w-[1000px]">
    <div class="mb-6">
        <h1 class="font-display text-2xl font-bold tracking-tight text-brand-dark dark:text-zinc-100 sm:text-[28px]">Pengaturan Situs</h1>
    </div>

    <div class="space-y-5 pb-24">
        <section class="rounded-xl border border-gray-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-zinc-800 sm:px-6">
                <h2 class="font-display text-base font-semibold tracking-tight text-brand-dark dark:text-zinc-100">Informasi Toko</h2>
                <p class="mt-1 text-xs text-gray-500 dark:text-zinc-400">Identitas toko yang tampil ke pelanggan.</p>
            </div>
            <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 sm:p-6">
                @foreach ($infoKeys as $key)
                    @include('partials.admin.settings-field', ['key' => $key, 'field' => $fields[$key], 'required' => $key === 'site_name'])
                @endforeach
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-zinc-800 sm:px-6">
                <h2 class="font-display text-base font-semibold tracking-tight text-brand-dark dark:text-zinc-100">Pengiriman</h2>
                <p class="mt-1 text-xs text-gray-500 dark:text-zinc-400">Titik asal pengiriman untuk menghitung ongkos kirim.</p>
            </div>
            <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 sm:p-6">
                @foreach (['origin_district_id'] as $key)
                    @include('partials.admin.settings-field', ['key' => $key, 'field' => $fields[$key]])
                @endforeach
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-zinc-800 sm:px-6">
                <h2 class="font-display text-base font-semibold tracking-tight text-brand-dark dark:text-zinc-100">Pembayaran</h2>
                <p class="mt-1 text-xs text-gray-500 dark:text-zinc-400">Rekening tujuan transfer, kode unik, dan batas waktu pembayaran.</p>
            </div>
            <div class="space-y-6 p-5 sm:p-6">
                <div>
                    <h3 class="text-sm font-semibold text-brand-dark dark:text-zinc-100">Rekening Tujuan</h3>
                    <div class="mt-3 space-y-3">
                        @forelse ($bankAccounts as $index => $account)
                            <div wire:key="rekening-{{ $index }}" class="grid grid-cols-1 gap-3 rounded-lg border border-gray-200 p-3 dark:border-zinc-800 sm:grid-cols-[1fr_1.4fr_1.4fr_auto] sm:items-start">
                                <div>
                                    <label for="bank-{{ $index }}" class="lbl">Bank <span class="req">*</span></label>
                                    <input type="text" id="bank-{{ $index }}" wire:model="bankAccounts.{{ $index }}.bank" placeholder="BCA" class="field">
                                    <flux:error name="bankAccounts.{{ $index }}.bank" />
                                </div>
                                <div>
                                    <label for="nomor-{{ $index }}" class="lbl">Nomor Rekening <span class="req">*</span></label>
                                    <input type="text" id="nomor-{{ $index }}" wire:model="bankAccounts.{{ $index }}.number" inputmode="numeric" class="field">
                                    <flux:error name="bankAccounts.{{ $index }}.number" />
                                </div>
                                <div>
                                    <label for="pemilik-{{ $index }}" class="lbl">Atas Nama <span class="req">*</span></label>
                                    <input type="text" id="pemilik-{{ $index }}" wire:model="bankAccounts.{{ $index }}.holder" class="field">
                                    <flux:error name="bankAccounts.{{ $index }}.holder" />
                                </div>
                                <div class="sm:pt-6">
                                    <flux:button type="button" wire:click="removeBankAccount({{ $index }})" variant="ghost" icon="trash" class="w-full cursor-pointer !text-rose-700 dark:!text-rose-400 sm:w-auto" aria-label="Hapus rekening">
                                        <span class="sm:sr-only">Hapus</span>
                                    </flux:button>
                                </div>
                            </div>
                        @empty
                            <p class="rounded-lg border border-dashed border-gray-300 px-4 py-3 text-sm text-gray-500 dark:border-zinc-700 dark:text-zinc-400">Belum ada rekening. Pembeli tidak bisa checkout sampai minimal satu rekening diisi.</p>
                        @endforelse
                    </div>
                    <flux:error name="bankAccounts" />
                    @if (count($bankAccounts) < 5)
                        <flux:button type="button" wire:click="addBankAccount" variant="outline" icon="plus" class="mt-3 cursor-pointer">Tambah Rekening</flux:button>
                    @endif
                </div>

                <div class="border-t border-gray-100 pt-5 dark:border-zinc-800">
                    <h3 class="text-sm font-semibold text-brand-dark dark:text-zinc-100">Kode Unik</h3>
                    <div class="mt-3">
                        <flux:checkbox wire:model="uniqueCodeEnabled" label="Aktifkan kode unik pada total transfer" />
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-4">
                        @foreach ($uniqueCodeFields as $key => $field)
                            @include('partials.admin.settings-field', ['key' => $key, 'field' => $field, 'required' => true])
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 border-t border-gray-100 pt-5 dark:border-zinc-800">
                    @foreach ($paymentFields as $key => $field)
                        @include('partials.admin.settings-field', ['key' => $key, 'field' => $field])
                    @endforeach
                </div>
            </div>
        </section>
    </div>

    <div class="sticky bottom-0 -mx-4 flex items-center justify-end gap-3 border-t border-gray-200 bg-white/90 px-4 py-3.5 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/90 sm:-mx-6 sm:px-6">
        <flux:button type="submit" variant="primary" class="cursor-pointer" :loading="false"><span wire:loading.remove wire:target="save">Simpan Perubahan</span><span wire:loading wire:target="save">Memproses...</span></flux:button>
    </div>
</form>
