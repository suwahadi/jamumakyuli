@extends('emails.layout')

@section('eyebrow', 'Bukti Transfer')
@section('preheader', 'Bukti transfer pesanan '.$order->order_number.' menunggu verifikasi.')
@section('heading', 'Bukti transfer masuk')

@section('content')
    <x-email::text>
        <x-email::strong>{{ $order->customer_name }}</x-email::strong> mengunggah bukti transfer untuk pesanan
        <x-email::strong>{{ $order->order_number }}</x-email::strong>. Cocokkan dengan mutasi rekening, lalu tandai lunas.
    </x-email::text>

    <x-email::callout tone="warning" label="Nomor Pesanan" :value="$order->order_number" badge="MENUNGGU VERIFIKASI" />
    <x-email::callout tone="brand" label="Total yang harus masuk" :value="rupiah($order->grand_total)" size="xl"
                      :note="$order->unique_code > 0 ? 'Termasuk kode unik '.$order->unique_code : null" />

    <x-email::button :href="route('admin.orders.show', $order->order_number)" variant="admin">Periksa Pesanan</x-email::button>
@endsection
