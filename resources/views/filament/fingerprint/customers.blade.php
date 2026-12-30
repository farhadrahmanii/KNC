{{-- Shared by the customer fingers page and the finger search popup. --}}
@include('filament.fingerprint.helper')

<script>
    window.customerFingers = {
        async request(url, method, body = null) {
            let response;

            try {
                response = await fetch(url, {
                    method,
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': @js(csrf_token()),
                    },
                    body: body === null ? null : JSON.stringify(body),
                });
            } catch {
                throw new Error('له سرور سره اړیکه ونه شوه. بیا هڅه وکړئ.');
            }

            if (response.ok) {
                return response.json();
            }

            if (response.status === 422) {
                const data = await response.json();
                throw new Error(Object.values(data.errors ?? {})[0]?.[0] ?? data.message);
            }

            throw new Error({
                413: 'د ګوتې انځور ډېر لوی دی. بیا هڅه وکړئ.',
                419: 'پاڼه زړه شوې ده. بیا یې پرانیزئ.',
                429: 'هڅې ډېرې شوې. یوه دقیقه وروسته بیا هڅه وکړئ.',
            }[response.status] ?? 'کار ونه شو. پاڼه بیا پرانیزئ او بیا هڅه وکړئ.');
        },
        // Brings the helper's memory up to date. After a helper restart it has nothing, so it gets everything.
        async sync() {
            const { synced_at } = await fingerprintHelper.call('/sync');
            const url = @js(route('customer.fingerprint.templates', absolute: false));

            await fingerprintHelper.call('/sync', await this.request(
                synced_at ? url + '?since=' + encodeURIComponent(synced_at) : url,
                'GET',
            ));
        },
    };
</script>
