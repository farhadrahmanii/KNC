@php($id ??= 'fingerprint')
{{-- $id names the modal, so two popups can share a page. The Alpine scope around this gives: state (waiting, success, error), message, retry(), cancel(), and press when $presses is on. --}}
<style>
    .fingerprint-scan {
        --scan: var(--primary-500);
        position: relative;
        display: grid;
        place-items: center;
        width: 8rem;
        height: 8rem;
        margin: 1rem auto;
        border-radius: 9999px;
        color: rgb(var(--scan));
        background: rgba(var(--scan), .12);
        transition: color .3s, background-color .3s;
    }

    .fingerprint-scan.success { --scan: var(--success-500); }
    .fingerprint-scan.error { --scan: var(--danger-500); }
    .fingerprint-scan svg { width: 4.5rem; height: 4.5rem; }

    .fingerprint-scan.waiting::before,
    .fingerprint-scan.waiting::after {
        content: '';
        position: absolute;
        inset: 0;
        border: 2px solid rgb(var(--scan));
        border-radius: inherit;
        opacity: 0;
        animation: fingerprint-pulse 2.4s ease-out infinite;
    }

    .fingerprint-scan.waiting::after { animation-delay: 1.2s; }
    .fingerprint-scan.error { animation: fingerprint-shake .35s; }

    .fingerprint-presses { display: flex; justify-content: center; gap: .5rem; }
    .fingerprint-presses span { width: 2rem; height: .25rem; border-radius: 9999px; background: rgba(var(--gray-500), .3); transition: background-color .3s; }
    .fingerprint-presses span.done { background: rgb(var(--success-500)); }

    @keyframes fingerprint-pulse {
        from { transform: scale(1); opacity: .6; }
        to { transform: scale(1.4); opacity: 0; }
    }

    @keyframes fingerprint-shake {
        25% { transform: translateX(-6px); }
        75% { transform: translateX(6px); }
    }

    @media (prefers-reduced-motion: reduce) {
        .fingerprint-scan, .fingerprint-scan::before, .fingerprint-scan::after { animation: none !important; }
    }
</style>

<div wire:ignore x-on:close-modal.window="$event.detail.id === @js($id) && cancel()">
    <x-filament::modal
        :id="$id"
        width="sm"
        alignment="center"
        footer-actions-alignment="center"
        :close-by-clicking-away="false"
        :heading="$heading"
    >
        <div class="text-center">
            <div class="fingerprint-scan" x-bind:class="state" aria-hidden="true">
                <x-filament::icon icon="heroicon-o-finger-print" x-show="state !== 'success'" />
                <x-filament::icon icon="heroicon-o-check" x-show="state === 'success'" x-cloak />
            </div>

            @if ($presses ?? false)
                <div class="fingerprint-presses" aria-hidden="true">
                    @foreach ([1, 2, 3] as $number)
                        <span x-bind:class="{ done: press > {{ $number }} }"></span>
                    @endforeach
                </div>
            @endif

            <p role="status" class="mt-4 text-sm text-gray-500 dark:text-gray-400" x-text="message"></p>
        </div>

        <x-slot name="footerActions">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: '{{ $id }}' })">
                بندول
            </x-filament::button>

            <x-filament::button x-cloak x-show="state === 'error'" x-on:click="retry()">
                ګوته بیا کېږدئ
            </x-filament::button>
        </x-slot>
    </x-filament::modal>
</div>
