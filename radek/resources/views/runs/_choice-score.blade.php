{{-- The average overall score a choice reached in the experiment; nothing when it was not measured. --}}
@if ($measured)
    <span class="choice-score" style="--share: {{ $measured['score'] }}%">
        <span class="sr-only">průměrné skóre v pokusu:</span> {{ \App\Support\LabResults::points($measured['score']) }}@include('runs._verdict')
    </span>
@endif
