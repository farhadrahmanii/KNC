<div
    x-data="{
        ready: false,
        note: 'د ګوتې نښې ریډر کتل کېږي...',
        attempt: 0,
        slot: null,
        press: 1,
        state: 'waiting',
        message: '',
        async init() {
            this.ready = await fingerprintHelper.isReady();
            this.note = this.ready ? '' : (fingerprintHelper.available ? fingerprintHelper.errors.unavailable : 'په دې سایټ کې د ګوتې نښه فعاله نه ده.');
        },
        enroll(slot) {
            this.slot = slot;
            this.$dispatch('open-modal', { id: 'fingerprint' });
            this.retry();
        },
        async retry() {
            const attempt = ++this.attempt;
            this.state = 'waiting';

            try {
                for (this.press = 1; this.press <= 3; this.press++) {
                    this.message = `ګوته پر ریډر کېږدئ او بیا یې پورته کړئ (${this.press} له 3).`;
                    const { template } = await fingerprintHelper.call('/enroll', { press: this.press });

                    if (attempt !== this.attempt) {
                        return;
                    }

                    if (template && ! await $wire.save(this.slot, template)) {
                        throw new Error(fingerprintHelper.errors.not_saved);
                    }
                }

                this.state = 'success';
                this.message = 'د ګوتې نښه ثبت شوه.';
                setTimeout(() => attempt === this.attempt && this.$dispatch('close-modal', { id: 'fingerprint' }), 1200);
            } catch (error) {
                if (attempt === this.attempt) {
                    this.state = 'error';
                    this.message = error.message;
                }
            }
        },
        cancel() {
            this.attempt++;
        },
    }"
>
    @include('filament.fingerprint.helper')

    <x-filament::section aside>
        <x-slot name="heading">
            د ګوتې نښه
        </x-slot>
        <x-slot name="description">
            تر دوو ګوتو پورې ثبت کړئ. له ثبت وروسته به د ننوتلو لپاره پټنوم او ګوته دواړه اړین وي.
        </x-slot>

        <div class="grid gap-y-4">
            @foreach (\App\Models\UserFingerprint::SLOTS as $slot)
                @php($enrolled = in_array($slot, $enrolledSlots))

                <div class="flex items-center justify-between gap-3" wire:key="slot-{{ $slot }}">
                    <span class="text-sm text-gray-950 dark:text-white">
                        {{ $slot === 1 ? 'لومړۍ ګوته' : 'دویمه ګوته' }}:
                        {{ $enrolled ? 'ثبت شوې' : 'نه ده ثبت شوې' }}
                    </span>

                    <x-filament::button
                        color="gray"
                        icon="heroicon-o-finger-print"
                        x-on:click="enroll({{ $slot }})"
                        x-bind:disabled="! ready"
                        x-bind:style="! ready && 'opacity: .6; cursor: not-allowed'"
                    >
                        {{ $enrolled ? 'بدلول' : 'ثبتول' }}
                    </x-filament::button>
                </div>
            @endforeach

            <p x-show="note" class="text-sm text-gray-500 dark:text-gray-400" x-text="note"></p>
        </div>
    </x-filament::section>

    @include('filament.fingerprint.popup', ['heading' => 'خپله ګوته ثبت کړئ', 'presses' => true])
</div>
