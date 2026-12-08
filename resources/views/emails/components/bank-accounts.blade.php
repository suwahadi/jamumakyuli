@props(['accounts', 'heading' => 'Rekening Tujuan'])
@if ($accounts !== [])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px; border:1px solid {{ $line }}; border-radius:8px; border-collapse:separate; overflow:hidden;">
    <tr>
        <td style="background-color:{{ $creamDeep }}; padding:11px 16px; border-bottom:1px solid {{ $line }};">
            <span style="font-size:11px; font-weight:700; letter-spacing:0.05em; text-transform:uppercase; color:{{ $muted }};">{{ $heading }}</span>
        </td>
    </tr>
    @foreach ($accounts as $account)
        <tr>
            <td style="padding:12px 16px;{{ $loop->last ? '' : ' border-bottom:1px solid '.$line.';' }}">
                <span style="font-size:11px; font-weight:700; letter-spacing:0.05em; text-transform:uppercase; color:{{ $muted }};">{{ $account['bank'] }}</span><br>
                <span style="font-size:17px; font-weight:700; letter-spacing:0.04em; color:{{ $ink }}; font-family:'Courier New',Courier,monospace;">{{ $account['number'] }}</span><br>
                <span style="font-size:13px; color:{{ $muted }};">a.n. {{ $account['holder'] }}</span>
            </td>
        </tr>
    @endforeach
</table>
@endif
