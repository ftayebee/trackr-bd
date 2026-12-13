@props(['reason' => null])
@php($brand = \App\Support\MailBranding::footer())
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="\App\Support\MailBranding::homeUrl()">
<img src="{{ \App\Support\MailBranding::logoUrl() }}" class="logo" width="200" height="52" alt="Trackr">
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
@if ($reason)
{{ $reason }}

@endif
@if ($brand['support'])
Questions? Write to [{{ $brand['support'] }}](mailto:{{ $brand['support'] }}).

@endif
© {{ date('Y') }} {{ $brand['name'] }}@if ($brand['address'])<br>{{ $brand['address'] }}@endif
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
