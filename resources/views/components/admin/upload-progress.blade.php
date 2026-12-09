<div x-data="uploadGuard" x-show="uploading" x-cloak data-upload-progress role="status" {{ $attributes->class('mt-2') }}>
    <div class="flex items-center justify-between gap-3 text-xs font-semibold text-primary dark:text-emerald-400">
        <span x-text="progress < 100 ? 'Mengunggah…' : 'Menyiapkan pratinjau…'"></span>
        <span x-show="progress < 100" x-text="progress + '%'" class="font-mono tabular-nums"></span>
    </div>
    <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
        <div class="h-full rounded-full bg-primary transition-[width] duration-200 ease-out dark:bg-emerald-400" x-bind:style="{ width: progress + '%' }"></div>
    </div>
</div>
