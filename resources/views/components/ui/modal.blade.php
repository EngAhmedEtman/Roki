@props(['title'])<details {{ $attributes->class(['ui-card']) }}><summary>{{ $title }}</summary><div>{{ $slot }}</div></details>
