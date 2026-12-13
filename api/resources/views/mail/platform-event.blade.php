<x-mail::message reason="You're receiving this because this address is on an email channel in Trackr's admin notifications.">
# {{ $summary }}

{{ $occurredAt->toDayDateTimeString() }} UTC · `{{ $event }}`

@if ($rows)
<x-mail::table>
| Field | Value |
| :-- | :-- |
@foreach ($rows as $key => $value)
| {{ $key }} | {{ $value }} |
@endforeach
</x-mail::table>
@endif
</x-mail::message>
