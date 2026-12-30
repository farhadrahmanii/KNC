<x-filament::icon-button
    color="gray"
    icon="heroicon-o-finger-print"
    icon-size="lg"
    label="د ګوتې له لارې د پېرودونکی لټون"
    tooltip="د ګوتې له لارې د پېرودونکی لټون"
    x-data="{}"
    x-on:click="$dispatch('customer-finger-search', { mode: 'open' })"
/>
