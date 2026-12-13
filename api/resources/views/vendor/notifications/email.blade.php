<x-mail::message :reason="$reason ?? null">
{{-- Greeting --}}
@if (! empty($greeting))
# {{ $greeting }}
@else
# Hello,
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Summary table --}}
@if (! empty($summary))
<x-mail::table>
| Details | |
| :-- | :-- |
@foreach ($summary as $label => $value)
| {{ $label }} | **{{ $value }}** |
@endforeach
</x-mail::table>
@endif

{{-- Action Button --}}
@isset($actionText)
<x-mail::button :url="$actionUrl" :color="$level === 'error' ? 'error' : 'primary'">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ $salutation }}
@else
The Trackr team
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
If the "{{ $actionText }}" button doesn't work, copy this link into your browser:
<span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
