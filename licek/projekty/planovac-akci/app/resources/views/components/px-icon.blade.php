@props(['name', 'size' => 24])
@php
    // Pixelové ikony 9×9. Každý znak je jeden pixel: tečka = nic, ostatní = barva z palety.
    $palette = ['#' => '#1E1B3A', 'a' => '#F4C542', 'b' => '#C9952A', 'w' => '#FFFDF6', 'r' => '#E4572E', 'g' => '#2E9E6B', 'c' => 'currentColor'];
    $icons = [
        'coin' => ['..#####..', '.#aaaaa#.', '#aawaaaa#', '#awaaaaa#', '#aaaaaaa#', '#aaaaaba#', '#aaaabba#', '.#aaaaa#.', '..#####..'],
        'logo' => ['#########', '#rrrrrrr#', '#rwwwrwr#', '#rwrwrwr#', '#rwwwrwr#', '#rwrrrrr#', '#rwrrrwr#', '#rrrrrrr#', '#########'],
        'sun' => ['....a....', '.a..a..a.', '..aaaaa..', '..aaaaa..', 'aaaaaaaaa', '..aaaaa..', '..aaaaa..', '.a..a..a.', '....a....'],
        'moon' => ['...cccc..', '..ccc....', '.ccc.....', '.ccc.....', '.ccc.....', '.cccc....', '..cccccc.', '...cccc..', '.........'],
        'check' => ['.........', '.......cc', '......cc.', '.....cc..', 'cc..cc...', '.cccc....', '..cc.....', '.........', '.........'],
        'pin' => ['..#####..', '.#rrrrr#.', '#rrwwwrr#', '#rrwwwrr#', '#rrrrrrr#', '.#rrrrr#.', '..#rrr#..', '...#r#...', '....#....'],
    ];
    $rows = $icons[$name] ?? $icons['coin'];
@endphp
<svg {{ $attributes->merge(['class' => 'px-icon']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 9 9" aria-hidden="true">@foreach ($rows as $y => $row)@foreach (str_split($row) as $x => $ch)@if ($ch !== '.')<rect x="{{ $x }}" y="{{ $y }}" width="1" height="1" fill="{{ $palette[$ch] }}"/>@endif @endforeach @endforeach</svg>
