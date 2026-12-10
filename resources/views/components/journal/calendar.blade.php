@props(['user', 'month', 'postDays', 'day' => null])
{{-- Month grid; days with readable entries link to ?day=. $month is the first of the month in the author's timezone. --}}
@php
    $lead = $month->dayOfWeek; // 0 = Sunday
    $cells = array_merge(array_fill(0, $lead, null), range(1, $month->daysInMonth));
@endphp
<table class="calendar">
    <caption>{{ $month->format('F Y') }}</caption>
    <thead><tr>@foreach (['S', 'M', 'T', 'W', 'T', 'F', 'S'] as $d)<th scope="col">{{ $d }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach (array_chunk($cells, 7) as $week)
        <tr>
            @foreach ($week as $n)
                @php($key = $n ? $month->format('Y-m-').sprintf('%02d', $n) : null)
                <td @class(['selected' => $key && $day?->format('Y-m-d') === $key])>
                    @if ($key && isset($postDays[$key]))
                        <a href="{{ route('profile', ['username' => $user->username, 'day' => $key]) }}" aria-label="Entries on {{ $month->copy()->day($n)->format('F j') }}">{{ $n }}</a>
                    @else
                        {{ $n }}
                    @endif
                </td>
            @endforeach
        </tr>
    @endforeach
    </tbody>
</table>
