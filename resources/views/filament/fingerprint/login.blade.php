@if (\App\Http\Controllers\FingerprintLoginController::isAvailable())
    @include('filament.fingerprint.helper')

    <div
        wire:ignore
        x-data="{
            attempt: 0,
            state: 'waiting',
            message: '',
            async request(url, method, body = null) {
                const response = await fetch(url, {
                    method,
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': @js(csrf_token()),
                    },
                    body: body === null ? null : JSON.stringify(body),
                });

                if (response.ok) {
                    return response.json();
                }

                if (response.status === 422) {
                    throw new Error((await response.json()).message);
                }

                throw new Error({
                    403: 'وخت پای ته ورسېد. کړکۍ بنده کړئ او ایمېل او پټنوم بیا ولیکئ.',
                    429: 'هڅې ډېرې شوې. یوه دقیقه وروسته بیا هڅه وکړئ.',
                }[response.status] ?? 'ننوتل ونشول. پاڼه بیا پرانیزئ او بیا هڅه وکړئ.');
            },
            async retry() {
                const attempt = ++this.attempt;
                this.state = 'waiting';
                this.message = 'پټنوم سم دی. اوس خپله ګوته پر ریډر کېږدئ.';

                try {
                    const { nonce } = await this.request(@js(route('fingerprint.challenge', absolute: false)), 'POST');
                    const { templates } = await this.request(@js(route('fingerprint.templates', absolute: false)), 'GET');

                    if (attempt !== this.attempt) {
                        return;
                    }

                    const match = await fingerprintHelper.call('/identify', { templates, nonce });

                    // The popup was closed while the reader waited, so this finger must not sign in.
                    if (attempt !== this.attempt) {
                        return;
                    }

                    const { redirect } = await this.request(@js(route('fingerprint.login', absolute: false)), 'POST', match);
                    this.state = 'success';
                    this.message = 'ګوته تایید شوه. ننوځئ...';
                    window.location.assign(redirect);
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
        x-on:fingerprint-required.window="$dispatch('open-modal', { id: 'fingerprint' }); retry()"
    >
        <p class="text-center text-sm text-gray-500 dark:text-gray-400">
            له پټنوم وروسته به ستاسو ګوته هم وکتل شي.
        </p>

        @include('filament.fingerprint.popup', ['heading' => 'خپله ګوته تایید کړئ'])
    </div>
@endif
