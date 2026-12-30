<div>
    @if ($available)
        @include('filament.fingerprint.customers')

        {{-- Opened from anywhere with $dispatch('customer-finger-search', { mode }). open goes to the customer page, pick fires customer-finger-matched. --}}
        <div
            wire:ignore
            x-data="{
                attempt: 0,
                mode: 'open',
                state: 'waiting',
                message: '',
                start(mode) {
                    this.mode = mode;
                    this.$dispatch('open-modal', { id: 'customer-finger-search' });
                    this.retry();
                },
                async retry() {
                    const attempt = ++this.attempt;
                    this.state = 'waiting';
                    this.message = 'د پېرودونکی یوه ګوته پر ریډر کېږدئ.';

                    try {
                        await customerFingers.sync();

                        if (attempt !== this.attempt) {
                            return;
                        }

                        const { id } = await fingerprintHelper.call('/match', {});

                        // The popup was closed while the reader waited.
                        if (attempt !== this.attempt) {
                            return;
                        }

                        const found = await customerFingers.request(@js(route('customer.fingerprint.search', absolute: false)), 'POST', { id: id ?? null });

                        if (attempt !== this.attempt) {
                            return;
                        }

                        if (! found.customer_id) {
                            throw new Error('دا ګوته د هېڅ پېرودونکی سره سمون نه لري.');
                        }

                        this.state = 'success';
                        this.message = found.name + ' (' + found.customer_code + ')';

                        if (this.mode === 'pick') {
                            this.$dispatch('customer-finger-matched', { id: found.customer_id });
                            setTimeout(() => attempt === this.attempt && this.$dispatch('close-modal', { id: 'customer-finger-search' }), 800);
                        } else {
                            window.location.assign(found.url);
                        }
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
            x-on:customer-finger-search.window="start($event.detail.mode)"
        >
            @include('filament.fingerprint.popup', ['id' => 'customer-finger-search', 'heading' => 'د ګوتې له لارې د پېرودونکی لټون'])
        </div>
    @endif
</div>
