@props(['tone' => 'neutral', 'plain' => false])
<span {{ $attributes->class(['badge', 'tone-'.$tone, 'badge--plain' => $plain]) }}>{{ $slot }}</span>
