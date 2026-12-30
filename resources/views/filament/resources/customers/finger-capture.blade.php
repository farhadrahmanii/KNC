{{--
    The ten finger panel. The fingers page and the new customer form both show it.
    $slots: the ten slots by finger number. $storeUrl and $missingUrl: where a finger is saved, with __finger__ for the number.
    $exclude: the helper skips cached fingers that start with this, so a customer does not match themself. $skipUrl: the way out, or null.
    The page around it gives $wire.otherCustomer(id).
--}}
@php
    use App\Models\CustomerFingerprint;

    $exclude ??= null;
    $skipUrl ??= null;
    $inForm ??= false;
@endphp

@include('filament.fingerprint.customers')
@include('filament.resources.customers.finger-styles')

<div
    wire:ignore
    class="grid gap-y-4"
    x-data="{
        slots: @js($slots),
        names: @js(CustomerFingerprint::FINGERS),
        reasons: @js(CustomerFingerprint::MISSING_REASONS),
        short: { 1: 'بټه', 2: 'شهادت', 3: 'منځنۍ', 4: 'ګوتمۍ', 5: 'کوچنۍ', 6: 'بټه', 7: 'شهادت', 8: 'منځنۍ', 9: 'ګوتمۍ', 10: 'کوچنۍ' },
        // Drawn like two hands laid on a table, thumbs in the middle.
        hands: [
            { name: 'ښی لاس', fingers: [5, 4, 3, 2, 1] },
            { name: 'کیڼ لاس', fingers: [6, 7, 8, 9, 10] },
        ],
        // The order staff follow on a reader that takes several fingers at once. Fingers run left to right on the glass.
        groups: [
            { key: 'right_four', fingers: [2, 3, 4, 5], name: 'د ښي لاس څلور ګوتې' },
            { key: 'thumbs', fingers: [6, 1], name: 'دواړه بټې ګوتې' },
            { key: 'left_four', fingers: [10, 9, 8, 7], name: 'د کیڼ لاس څلور ګوتې' },
        ],
        step: null,
        guided: false,
        capturing: false,
        takesGroups: false,
        ready: false,
        note: 'د ګوتې نښې ریډر کتل کېږي...',
        attempt: 0,
        finger: null,
        state: 'waiting',
        message: '',
        pending: null,
        other: null,
        reason: 'cut',
        get done() {
            return Object.values(this.slots).filter((slot) => slot.status).length;
        },
        async init() {
            let health = {};

            if (fingerprintHelper.available) {
                try {
                    health = await fingerprintHelper.call('/health');
                } catch {
                    // The note below tells staff the reader is not there.
                }
            }

            this.ready = health.reader === true;
            this.takesGroups = health.groups === true;
            this.note = this.ready ? '' : (fingerprintHelper.available ? fingerprintHelper.errors.unavailable : 'په دې سایټ کې د ګوتې نښه فعاله نه ده.');
        },
        url(route, finger) {
            return route.replace('__finger__', finger);
        },
        warn(message) {
            new FilamentNotification().title(message).danger().send();
        },
        // The fingers of a group that still exist, so a finger marked «نشته» is not asked for.
        expected(group) {
            return group.fingers.filter((finger) => this.slots[finger].status !== 'missing');
        },
        groupFrom(start) {
            const step = this.groups.findIndex((group, index) => index >= start && this.expected(group).length > 0);

            return step === -1 ? null : step;
        },
        // done, current (the next one to press) or waiting. The step list is coloured by this.
        groupState(index) {
            const running = this.capturing && this.step !== null;

            if (running && index === this.step) {
                return 'current';
            }

            if (this.groups[index].fingers.every((finger) => this.slots[finger].status)) {
                return 'done';
            }

            const open = this.groups.findIndex((group) => group.fingers.some((finger) => ! this.slots[finger].status));

            return ! running && index === open ? 'current' : 'waiting';
        },
        groupHint(index) {
            return { done: 'بشپړ شو', current: 'اوس دا پړاو', waiting: 'وروسته' }[this.groupState(index)];
        },
        // The slots the reader is waiting for right now.
        active(finger) {
            if (! this.capturing) {
                return false;
            }

            return this.step === null ? Number(this.finger) === finger : this.expected(this.groups[this.step]).includes(finger);
        },
        open() {
            this.capturing = true;
            this.$dispatch('open-modal', { id: 'customer-finger-capture' });
            this.retry();
        },
        close() {
            this.$dispatch('close-modal', { id: 'customer-finger-capture' });
        },
        capture(finger) {
            this.step = null;
            this.guided = false;
            this.finger = finger;
            this.open();
        },
        // The main button. On a reader that takes groups it runs 4, 2, 4. On a one finger reader it walks through the empty slots.
        start() {
            if (this.takesGroups) {
                const open = this.groups.findIndex((group) => group.fingers.some((finger) => ! this.slots[finger].status));

                this.step = this.groupFrom(open === -1 ? 0 : open);

                if (this.step !== null) {
                    this.open();
                }

                return;
            }

            this.step = null;
            this.guided = true;
            this.finger = this.nextEmpty() ?? 1;
            this.open();
        },
        nextEmpty() {
            return Object.keys(this.names).map(Number).find((finger) => ! this.slots[finger].status) ?? null;
        },
        // After a saved press: the next group, the next empty finger, or the end.
        next() {
            if (this.step !== null) {
                this.step = this.groupFrom(this.step + 1);

                return this.step === null ? this.close() : this.open();
            }

            const finger = this.guided ? this.nextEmpty() : null;

            if (finger === null) {
                return this.close();
            }

            this.finger = finger;
            this.open();
        },
        async retry() {
            const attempt = ++this.attempt;
            const group = this.step === null ? null : this.groups[this.step];
            const fingers = group ? this.expected(group) : [Number(this.finger)];

            this.capturing = true;
            this.state = 'waiting';
            this.message = group
                ? 'پړاو ' + (this.step + 1) + ' / 3: ' + (fingers.length === group.fingers.length ? group.name : fingers.map((finger) => this.names[finger]).join('، ')) + ' یو ځای پر ریډر کېږدئ او بیا یې پورته کړئ.'
                : this.names[this.finger] + ' پر ریډر کېږدئ او بیا یې پورته کړئ.';

            try {
                await customerFingers.sync();

                if (attempt !== this.attempt) {
                    return;
                }

                const result = await fingerprintHelper.call('/capture', {
                    exclude: @js($exclude),
                    ...(group ? { group: group.key, fingers } : {}),
                });

                // The popup was closed while the reader waited, so this press is dropped.
                if (attempt !== this.attempt) {
                    return;
                }

                const presses = group ? result.fingers : [{ ...result, finger: fingers[0] }];
                const match = presses.find((press) => press.match)?.match;
                const other = match ? await $wire.otherCustomer(parseInt(match)) : null;

                if (other) {
                    this.pending = presses;
                    this.other = other;
                    this.close();
                    this.$dispatch('open-modal', { id: 'customer-finger-duplicate' });

                    return;
                }

                await this.saveAll(presses);
                this.state = 'success';
                this.message = group ? 'د ګوتو نښې ثبت شوې.' : 'د ګوتې نښه ثبت شوه.';
                setTimeout(() => attempt === this.attempt && this.next(), 1000);
            } catch (error) {
                if (attempt === this.attempt) {
                    this.state = 'error';
                    this.message = error.message;
                }
            }
        },
        async saveAll(presses) {
            for (const press of presses) {
                await this.save(press);
            }
        },
        async save(press) {
            const slot = await customerFingers.request(this.url(@js($storeUrl), press.finger), 'POST', {
                template: press.template,
                image: press.image,
                reader: press.reader,
            });

            // Shows the press that was just taken, with no extra download.
            slot.image = 'data:image/png;base64,' + press.image;
            this.slots[slot.finger] = slot;
        },
        async keepDuplicate() {
            const presses = this.pending;
            this.dropDuplicate();

            try {
                await this.saveAll(presses);
            } catch (error) {
                this.warn(error.message);

                return;
            }

            this.next();
        },
        dropDuplicate() {
            this.pending = null;
            this.$dispatch('close-modal', { id: 'customer-finger-duplicate' });
        },
        askMissing(finger) {
            this.finger = finger;
            this.reason = this.slots[finger].reason ?? 'cut';
            this.$dispatch('open-modal', { id: 'customer-finger-missing' });
        },
        async saveMissing() {
            this.$dispatch('close-modal', { id: 'customer-finger-missing' });

            try {
                const slot = await customerFingers.request(this.url(@js($missingUrl), this.finger), 'POST', { reason: this.reason });
                this.slots[slot.finger] = slot;
            } catch (error) {
                this.warn(error.message);
            }
        },
        cancel() {
            this.attempt++;
            this.capturing = false;
        },
    }"
>
    <div class="customer-fingers-progress" x-bind:class="{ complete: done === 10 }">
        <div class="customer-fingers-progress-text text-gray-950 dark:text-white">
            <span x-text="done === 10 ? 'ټولې لس ګوتې ثبت شوې' : 'ثبت شوې ګوتې'"></span>
            <span dir="ltr" x-text="done + ' / 10'"></span>
        </div>
        <div class="customer-fingers-bar" aria-hidden="true"><span x-bind:style="'width: ' + done * 10 + '%'"></span></div>
    </div>

    <p x-show="note" x-cloak role="status" class="text-sm text-danger-600 dark:text-danger-400" x-text="note"></p>

    {{-- A reader that takes several fingers: three presses. --}}
    <ol class="customer-finger-steps" x-show="takesGroups" x-cloak>
        <template x-for="(group, index) in groups" x-bind:key="group.key">
            <li x-bind:class="groupState(index)">
                <span class="customer-finger-step-number" x-text="groupState(index) === 'done' ? '✓' : index + 1"></span>
                <span class="customer-finger-step-text">
                    <strong class="text-gray-950 dark:text-white" x-text="group.name"></strong>
                    <small x-text="groupHint(index)"></small>
                </span>
            </li>
        </template>
    </ol>

    {{-- A one finger reader: the same three things for every finger. --}}
    <ol class="customer-finger-steps" x-show="ready && ! takesGroups" x-cloak>
        @foreach (['«پیل» ووهئ' => 'سیستم پخپله راتلونکې تشه ګوته ټاکي', 'ګوته پر ریډر کېږدئ' => 'هغه ګوته چې په کړکۍ کې لیکل شوې', 'انځور وګورئ' => 'که روښانه نه وي، «بیا» ووهئ'] as $title => $hint)
            <li class="waiting">
                <span class="customer-finger-step-number">{{ $loop->iteration }}</span>
                <span class="customer-finger-step-text">
                    <strong class="text-gray-950 dark:text-white">{{ $title }}</strong>
                    <small>{{ $hint }}</small>
                </span>
            </li>
        @endforeach
    </ol>

    <div class="customer-finger-start">
        <x-filament::button
            size="lg"
            icon="heroicon-o-finger-print"
            x-on:click="start()"
            x-bind:disabled="! ready"
            x-bind:style="! ready && 'opacity: .6; cursor: not-allowed'"
        >
            <span x-text="(done === 10 ? 'ټولې ګوتې بیا واخلئ' : (done > 0 ? 'ثبت ته دوام ورکړئ' : 'د ګوتو ثبت پیل کړئ')) + (takesGroups ? ' (۴، ۲، ۴)' : '')"></span>
        </x-filament::button>

        <p class="text-sm text-gray-500 dark:text-gray-400">
            که یوه ګوته نه وي، مخکې له پیل د هغې ګوتې لاندې «نشته» ووهئ. د یوې ګوتې د بیا اخیستلو لپاره «بیا» ووهئ.
        </p>
    </div>

    <div class="customer-hands">
        <template x-for="hand in hands" x-bind:key="hand.name">
            <div class="customer-hand">
                <div class="customer-hand-name text-gray-950 dark:text-white">
                    <span x-text="hand.name"></span>
                    <small dir="ltr" x-text="hand.fingers.filter((finger) => slots[finger].status).length + ' / 5'"></small>
                </div>

                <div class="customer-fingers">
                    <template x-for="finger in hand.fingers" x-bind:key="finger">
                        <div class="customer-finger" x-bind:class="[slots[finger].status, active(finger) && 'active']">
                            <span class="customer-finger-name text-gray-950 dark:text-white" x-text="short[finger]"></span>

                            <div class="customer-finger-picture">
                                <template x-if="slots[finger].status === 'enrolled'">
                                    <img x-bind:src="slots[finger].image" x-bind:alt="names[finger]" />
                                </template>
                                <template x-if="slots[finger].status === 'missing'">
                                    <span x-text="'نشته: ' + (reasons[slots[finger].reason] ?? '')"></span>
                                </template>
                                <template x-if="! slots[finger].status">
                                    <x-filament::icon icon="heroicon-o-finger-print" />
                                </template>
                            </div>

                            <div class="customer-finger-actions">
                                <x-filament::button
                                    size="xs"
                                    color="gray"
                                    x-on:click="capture(finger)"
                                    x-bind:disabled="! ready"
                                    x-bind:style="! ready && 'opacity: .6; cursor: not-allowed'"
                                >
                                    <span x-text="slots[finger].status === 'enrolled' ? 'بیا' : 'ثبتول'"></span>
                                </x-filament::button>

                                <x-filament::button
                                    size="xs"
                                    color="gray"
                                    x-on:click="askMissing(finger)"
                                    x-bind:disabled="! fingerprintHelper.available"
                                    x-bind:style="! fingerprintHelper.available && 'opacity: .6; cursor: not-allowed'"
                                >
                                    نشته
                                </x-filament::button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>

    @if ($inForm)
        <p x-show="done === 10" x-cloak role="status" class="text-sm font-semibold text-success-600 dark:text-success-400">
            ټولې لس ګوتې چمتو دي. اوس لاندې د فورمې «ثبت» تڼۍ ووهئ.
        </p>
    @endif

    @if ($skipUrl)
        <div>
            <x-filament::button tag="a" color="gray" :href="$skipUrl">
                <span x-text="done === 10 ? 'بشپړ شو، د پېرودونکی پاڼې ته' : 'اوس یې پرېږدئ (وروسته به یې بشپړ کړئ)'"></span>
            </x-filament::button>
        </div>
    @endif

    @include('filament.fingerprint.popup', ['id' => 'customer-finger-capture', 'heading' => 'د پېرودونکی ګوته ثبت کړئ'])

    <x-filament::modal
        id="customer-finger-duplicate"
        width="md"
        icon="heroicon-o-exclamation-triangle"
        icon-color="warning"
        :close-by-clicking-away="false"
        :close-button="false"
        heading="دا ګوته د بل پېرودونکی په نوم ثبت ده"
    >
        <p class="text-sm text-gray-950 dark:text-white">
            <span x-text="other?.name"></span>
            (<span dir="ltr" x-text="other?.customer_code"></span>)
        </p>
        <p class="text-sm">
            <a class="text-primary-600 underline dark:text-primary-400" target="_blank" x-bind:href="other?.url">د هغه پېرودونکی پاڼه پرانیزئ</a>
        </p>
        <p class="text-sm text-gray-500 dark:text-gray-400">ایا بیا هم غواړئ دا ګوته د دې پېرودونکی لپاره ثبت کړئ؟</p>

        <x-slot name="footerActions">
            <x-filament::button color="gray" x-on:click="dropDuplicate()">
                نه، مه یې ثبتوئ
            </x-filament::button>

            <x-filament::button color="warning" x-on:click="keepDuplicate()">
                هو، ثبت یې کړئ
            </x-filament::button>
        </x-slot>
    </x-filament::modal>

    <x-filament::modal id="customer-finger-missing" width="sm">
        <x-slot name="heading">
            <span x-text="names[finger] + ' نشته'"></span>
        </x-slot>

        <div class="grid gap-y-2">
            @foreach (CustomerFingerprint::MISSING_REASONS as $reason => $label)
                <label class="flex items-center gap-x-2 text-sm text-gray-950 dark:text-white">
                    <input type="radio" name="customer-finger-missing-reason" value="{{ $reason }}" x-model="reason" />
                    {{ $label }}
                </label>
            @endforeach
        </div>

        <x-slot name="footerActions">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'customer-finger-missing' })">
                بندول
            </x-filament::button>

            <x-filament::button x-on:click="saveMissing()">
                ثبتول
            </x-filament::button>
        </x-slot>
    </x-filament::modal>
</div>
