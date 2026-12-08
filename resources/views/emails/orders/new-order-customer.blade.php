@extends('emails.layout')

@php($transfer = $order->usesManualTransfer())

@section('eyebrow', 'Pesanan Anda')
@section('preheader', $transfer
    ? 'Pesanan '.$order->order_number.' telah kami terima. Transfer '.rupiah($order->grand_total).' sebelum '.tanggal_id($order->paymentDueAt()).'.'
    : 'Pesanan '.$order->order_number.' telah kami terima. Selesaikan pembayaran '.rupiah($order->grand_total).'.')
@section('heading', 'Terima kasih, '.$order->customer_name.'!')

@section('content')
    <x-email::text>
        Pesanan Anda telah kami terima dan saat ini <x-email::strong>menunggu pembayaran</x-email::strong>.
        Selesaikan pembayaran agar pesanan Anda segera kami proses.
    </x-email::text>

    <x-email::callout tone="warning" label="Nomor Pesanan" :value="$order->order_number" badge="MENUNGGU PEMBAYARAN" />

    @if ($transfer)
        <x-email::callout tone="brand" label="Total yang harus ditransfer" :value="rupiah($order->grand_total)" size="xl"
                          :note="$order->unique_code > 0 ? 'Termasuk kode unik '.$order->unique_code : null" />

        <x-email::bank-accounts :accounts="app(\App\Services\Payments\ManualTransferSettings::class)->bankAccounts()" />

        <x-email::text>
            Transfer sebelum <x-email::strong>{{ tanggal_id($order->paymentDueAt()) }}</x-email::strong>.
            Setelah itu unggah bukti transfer di halaman pesanan.
        </x-email::text>

        <x-email::button :href="route('checkout.success', $order)">Unggah Bukti Transfer</x-email::button>
    @else
        <x-email::callout tone="brand" label="Total yang harus dibayar" :value="rupiah($order->grand_total)" size="xl" />

        <x-email::button :href="route('checkout.success', $order)">Bayar Sekarang</x-email::button>
    @endif

    <x-email::order-summary :order="$order" />
    <x-email::shipping :order="$order" heading="Dikirim Ke" />
@endsection
