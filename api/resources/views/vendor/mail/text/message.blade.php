@props(['reason' => null])
@php($brand = \App\Support\MailBranding::footer())
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="\App\Support\MailBranding::homeUrl()">
            Trackr
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
---
@if ($reason)
{{ $reason }}

@endif
@if ($brand['support'])
Questions? Write to {{ $brand['support'] }}.

@endif
© {{ date('Y') }} {{ $brand['name'] }}@if ($brand['address']), {{ $brand['address'] }}@endif
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
