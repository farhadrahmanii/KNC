<script>
    window.fingerprintHelper = {
        available: @js(\App\Http\Controllers\FingerprintLoginController::isAvailable()),
        errors: {
            unavailable: 'د ګوتې نښې ریډر اوس شتون نه لري.',
            no_reader: 'د ګوتې نښې ریډر ونه موندل شو.',
            timeout: 'وخت پای ته ورسېد. بیا هڅه وکړئ.',
            poor_quality: 'د ګوتې نښه روښانه نه وه. بیا هڅه وکړئ.',
            glass_not_clear: 'ګوته له ریډر پورته کړئ او ښیښه یې پاکه کړئ. بیا هڅه وکړئ.',
            different_finger: 'دا بله ګوته ده. له سره پیل وکړئ او درې واړه ځله هماغه یوه ګوته کېږدئ.',
            not_found: 'د ګوتې مرستندوی پروګرام زوړ دی. پر دې کمپیوټر یې بیا نصب کړئ.',
            wrong_count: 'د ګوتو شمېر سم نه دی. ټولې غوښتل شوې ګوتې یو ځای کېږدئ.',
            wrong_hand: 'دا بل لاس دی. سم لاس کېږدئ.',
            one_finger_reader: 'دا ریډر یوازې یوه ګوته اخلي. هره ګوته جلا ثبت کړئ.',
            not_saved: 'د ګوتې نښه ثبت نه شوه. بیا هڅه وکړئ.',
        },
        async call(path, body = null) {
            let data;

            try {
                const response = await fetch(@js(config('services.fingerprint.helper_url')) + path, body === null ? {} : {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(body),
                });
                data = await response.json();
            } catch {
                throw new Error(this.errors.unavailable);
            }

            if (data.error) {
                throw new Error(this.errors[data.error] ?? this.errors.unavailable);
            }

            return data;
        },
        async isReady() {
            if (! this.available) {
                return false;
            }

            try {
                return (await this.call('/health')).reader === true;
            } catch {
                return false;
            }
        },
    };
</script>
