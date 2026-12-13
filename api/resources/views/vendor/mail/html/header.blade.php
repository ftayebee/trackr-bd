@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" class="logo-link" style="display: inline-block;">
{!! $slot !!}
</a>
</td>
</tr>
