@props(['label', 'value', 'difference' => null, 'icon' => null, 'tone' => 'primary'])
<x-ui.metric :label="$label" :value="$value" :hint="$difference" :icon="$icon" :tone="$tone" />
