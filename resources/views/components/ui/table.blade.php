@props(['stack' => true])
<div class="table-wrap"><table {{ $attributes->class(['data-table', 'stack-mobile' => $stack]) }}>{{ $slot }}</table></div>
