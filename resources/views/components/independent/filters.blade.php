@props(['count' => 0])
<details class="iw-filters" wire:ignore.self x-data @independent-filters-applied.window="$el.open = false" @click.outside="$el.open = false" @keydown.escape.stop="$el.open = false">
    <summary class="btn btn-outline"><i data-lucide="sliders-horizontal" aria-hidden="true"></i>التصفية المتقدمة @if($count)<b class="iw-count">{{ $count }}</b>@endif<i data-lucide="chevron-down" aria-hidden="true"></i></summary>
    <div class="iw-filter-popover"><form wire:submit="applyFilters" data-no-lock>
        <header><strong>التصفية المتقدمة</strong><button type="button" class="btn btn-ghost btn-icon btn-sm" @click="$el.closest('details').open = false" aria-label="إغلاق التصفية"><i data-lucide="x" aria-hidden="true"></i></button></header>
        <div class="iw-fields">{{ $slot }}</div>
        <footer><button type="submit" class="btn btn-primary" wire:loading.attr="disabled">تطبيق التصفية</button><button type="button" class="btn btn-ghost" wire:click="clearFilters">مسح الفلاتر</button></footer>
    </form></div>
</details>
