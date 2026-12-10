{{-- Brand header: MyWallet + Finitrans logos, centered. Drop public/brand/finitrans.png to replace the text mark. --}}
@php
    $img = function (string $file) {
        $path = public_path("brand/$file");
        return is_file($path) ? 'data:image/png;base64,'.base64_encode(file_get_contents($path)) : null;
    };
    $mw = $img('mywallet.png');
    $ft = $img('finitrans.png');
@endphp
@if ($mw)<div class="watermark"><img src="{{ $mw }}" alt=""></div>@endif
<table class="logos"><tr>
    <td>@if ($mw)<img src="{{ $mw }}" alt="MyWallet" height="44">@else<span class="wm">My<span>Wallet</span></span>@endif</td>
    <td class="sep"></td>
    <td>@if ($ft)<img src="{{ $ft }}" alt="Finitrans" height="44">@else<span class="ft">FINITRANS</span>@endif</td>
</tr></table>
<div class="rule"></div>
